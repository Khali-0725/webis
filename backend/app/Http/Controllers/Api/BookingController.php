<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\StoreBookingRequest;
use App\Http\Requests\Booking\UpdateBookingRequest;
use App\Http\Resources\BookingLocationResource;
use App\Http\Resources\BookingResource;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Services\BookingService;
use App\Services\BookingStateMachine;
use App\Support\Api\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TrashFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Not audience-namespaced: a client and a provider act on the same
 * `bookings` resource, scoped entirely by BookingPolicy and by who the
 * caller is - see routes/api.php for the shared `role:client,provider,admin`
 * group this sits under.
 */
class BookingController extends Controller
{
    /**
     * Stores the dependencies or values needed by this object. Receives $bookingService,
     * $stateMachine.
     */
    public function __construct(
        private readonly BookingService $bookingService,
        private readonly BookingStateMachine $stateMachine,
    ) {}

    /**
     * Creates a booking record from the submitted input. It uses validated input, saves changes
     * through the database or model layer, returns the standard API response. Receives $request.
     */
    public function store(StoreBookingRequest $request): JsonResponse
    {
        $booking = $this->bookingService->create($request->user(), $request->validated());

        return ApiResponse::created(new BookingResource($booking), 'Booking request sent.');
    }

    /**
     * Returns a page of bookings for the signed-in caller after applying search and filters.
     * Derives client/provider scope from the account. Date bounds apply inclusively to scheduled dates.
     * Admin and provider booking reports reuse this endpoint and its payment-status field.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Booking::query()->with(['service.category', 'providerProfile.user', 'client']);

        // Only admin gets the trash view - a client/provider never sees a
        // row that was deleted from under them.
        if ($user->isAdmin()) {
            $query->with(['payment' => fn ($payment) => $payment->withTrashed()]);
            TrashFilter::apply($query, $request);
        }

        if ($user->isProvider()) {
            $profile = $user->providerProfile()->firstOrFail();
            $query->forProvider($profile->id)->with('payment');
        } elseif ($user->isClient()) {
            $query->forClient($user->id);
        }

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(BookingStatus::values())],
            'provider_id' => ['nullable', 'integer', 'exists:provider_profiles,id'],
            'category_id' => ['nullable', 'integer', 'exists:service_categories,id'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])],
        ]);

        if (! empty($validated['status'])) {
            $query->withStatus(BookingStatus::from($validated['status']));
        }

        if ($search = trim($validated['search'] ?? '')) {
            $query->where(function ($query) use ($search) {
                $query->where('booking_code', 'like', '%'.$search.'%')
                    ->orWhereHas('client', function ($client) use ($search) {
                        foreach (preg_split('/\s+/', $search) as $word) {
                            $client->where(fn ($name) => $name->where('first_name', 'like', '%'.$word.'%')->orWhere('last_name', 'like', '%'.$word.'%'));
                        }
                    });
            });
        }

        if ($user->isAdmin() && ! empty($validated['provider_id'])) {
            $query->where('provider_profile_id', $validated['provider_id']);
        }
        if (! empty($validated['category_id'])) {
            $query->whereHas('service', fn ($service) => $service->where('service_category_id', $validated['category_id']));
        }
        if (! empty($validated['start_date'])) {
            $query->whereDate('scheduled_date', '>=', $validated['start_date']);
        }
        if (! empty($validated['end_date'])) {
            $query->whereDate('scheduled_date', '<=', $validated['end_date']);
        }

        $perPage = min($request->integer('per_page', config('webis.pagination.default')), config('webis.pagination.max'));

        $direction = ($validated['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc';
        if ($user->isAdmin() && $request->string('trashed')->toString() === 'only') {
            $query->orderBy('deleted_at', $direction)->orderBy('id', $direction);
        } else {
            // Booking lists show newest requests first. Scheduled service time
            // is separate from the time the client submitted the request.
            $query->orderBy('created_at', $direction)->orderBy('id', $direction);
        }

        return ApiResponse::paginated(
            $query->paginate($perPage),
            BookingResource::class
        );
    }

    /**
     * Loads one booking after BookingPolicy grants access to the caller.
     * Uses BookingResource for the main response and adds the exact location only when the location
     * policy allows it.
     */
    public function show(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('view', $booking);

        $booking->load(['service.category', 'providerProfile.user', 'client', 'statusHistories.changedByUser']);

        $data = (new BookingResource($booking))->resolve();
        $location = $request->user()->can('viewLocation', $booking)
            ? $booking->location()->with('barangay')->first()
            : null;
        $data['location'] = $location ? (new BookingLocationResource($location))->resolve() : null;

        return ApiResponse::ok($data);
    }

    /**
     * Returns the exact booking address and pin after policy authorization.
     * The dedicated endpoint creates an audit entry for an administrator’s location access.
     */
    public function location(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('viewLocation', $booking);

        if ($request->user()->isAdmin()) {
            AuditLog::create([
                'actor_id' => $request->user()->id,
                'action' => 'booking.location.viewed',
                'auditable_type' => Booking::class,
                'auditable_id' => $booking->id,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        $location = $booking->location()->with('barangay')->firstOrFail();

        return ApiResponse::ok(new BookingLocationResource($location));
    }

    /**
     * Handles accept for booking. It checks permission. Receives $request, $booking.
     */
    public function accept(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('accept', $booking);

        $updated = $this->stateMachine->transition($booking, BookingStatus::Accepted, $request->user());

        return $this->respond($updated, 'Booking accepted.');
    }

    /**
     * Handles reject for booking. It uses validated input, checks permission. Receives $request,
     * $booking.
     */
    public function reject(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('reject', $booking);

        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $updated = $this->stateMachine->transition($booking, BookingStatus::Rejected, $request->user(), $validated['reason'] ?? null);

        return $this->respond($updated, 'Booking rejected.');
    }

    /**
     * Handles cancel for booking. It uses validated input, checks permission. Receives $request,
     * $booking.
     */
    public function cancel(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('cancel', $booking);

        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $updated = $this->stateMachine->transition($booking, BookingStatus::Cancelled, $request->user(), $validated['reason'] ?? null);

        return $this->respond($updated, 'Booking cancelled.');
    }

    /**
     * Update status. It uses validated input, checks permission. Receives $request, $booking.
     */
    public function updateStatus(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('updateStatus', $booking);

        $validated = $request->validate([
            'to' => ['required', Rule::in([BookingStatus::InProgress->value, BookingStatus::Completed->value, BookingStatus::Disputed->value])],
        ]);

        $updated = $this->stateMachine->transition($booking, BookingStatus::from($validated['to']), $request->user());

        return $this->respond($updated, 'Booking status updated.');
    }

    /**
     * Applies the requested booking changes. It uses validated input, checks permission, saves
     * changes through the database or model layer. Receives $request, $booking.
     */
    public function update(UpdateBookingRequest $request, Booking $booking): JsonResponse
    {
        $this->authorize('update', $booking);

        $updated = $this->bookingService->update($booking, $request->validated());

        return $this->respond($updated, 'Booking updated.');
    }

    /**
     * Soft delete - see BookingPolicy::delete for who may. The payment,
     * status history and location rows stay attached for the audit trail.
     */
    public function destroy(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('delete', $booking);

        $booking->delete();

        if ($request->user()->isAdmin()) {
            AuditLogger::record($request->user(), 'booking.deleted', $booking, [], $request);
        }

        return ApiResponse::noContent('Booking moved to trash.');
    }

    /**
     * Restores an archived booking record. It checks permission, changes the record’s stored or
     * archived state, records an audit entry. Receives $request, $booking.
     */
    public function restore(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('restore', $booking);

        if (! $booking->trashed()) {
            throw DomainException::conflict('This booking is not deleted.');
        }

        $booking->restore();

        AuditLogger::record($request->user(), 'booking.restored', $booking, [], $request);

        return $this->respond($booking, 'Booking restored.');
    }

    /**
     * Handles respond for booking. It returns the standard API response. Receives $booking,
     * $message.
     */
    private function respond(Booking $booking, string $message): JsonResponse
    {
        return ApiResponse::ok(
            new BookingResource($booking->load(['service.category', 'providerProfile.user', 'client'])),
            $message
        );
    }
}
