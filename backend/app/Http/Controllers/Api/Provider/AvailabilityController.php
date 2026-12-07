<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Controller;
use App\Http\Requests\Provider\StoreAvailabilityExceptionRequest;
use App\Http\Requests\Provider\UpdateAvailabilityExceptionRequest;
use App\Http\Requests\Provider\UpdateAvailabilityRulesRequest;
use App\Http\Resources\AvailabilityExceptionResource;
use App\Http\Resources\AvailabilityRuleResource;
use App\Models\ProviderAvailabilityException;
use App\Models\ProviderAvailabilityRule;
use App\Models\Booking;
use App\Exceptions\DomainException;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Handles availability API requests and returns responses to the React application.
 */
class AvailabilityController extends Controller
{
    /**
     * Handles holidays for availability. It uses validated input, reads matching records, returns
     * the standard API response. Receives $request.
     */
    public function holidays(Request $request): JsonResponse
    {
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'between:2026,2100']])['year'] ?? now('Asia/Manila')->year);
        $profile = $request->user()->providerProfile()->firstOrFail();
        $dates = config('holidays')[$year] ?? [];
        return ApiResponse::ok([
            'exclude_all_holidays' => $profile->exclude_all_holidays,
            'year' => $year,
            'dates' => collect($dates)->map(fn ($name, $date) => ['date' => $date, 'name' => $name])->values(),
            'calendar_available' => count($dates) > 0,
        ]);
    }

    /**
     * Update holidays. It uses validated input, reads matching records, saves changes through the
     * database or model layer, records an audit entry, returns the standard API response. Receives
     * $request.
     */
    public function updateHolidays(Request $request): JsonResponse
    {
        $data = $request->validate([
            'exclude_all_holidays' => ['required', 'boolean'],
            'confirm_existing_bookings' => ['sometimes', 'boolean'],
        ]);
        $profile = $request->user()->providerProfile()->firstOrFail();
        if ($data['exclude_all_holidays'] && ! $profile->exclude_all_holidays) {
            $dates = array_keys(array_merge(...array_values(config('holidays'))));
            $affected = Booking::where('provider_profile_id', $profile->id)
                ->whereDate('scheduled_date', '>=', now('Asia/Manila')->toDateString())
                ->whereIn(DB::raw('DATE(scheduled_date)'), $dates)->slotBlocking()->count();
            if ($affected > 0 && empty($data['confirm_existing_bookings'])) {
                throw DomainException::conflict("{$affected} future booking(s) fall on excluded holidays. Confirm to keep those bookings while blocking new ones.");
            }
        }
        $profile->forceFill(['exclude_all_holidays' => $data['exclude_all_holidays']])->save();
        \App\Support\AuditLogger::provider($request->user(), 'schedule_updated');
        return ApiResponse::ok(['exclude_all_holidays' => $profile->exclude_all_holidays], 'Holiday preference updated. Existing bookings remain unchanged.');
    }

    /**
     * Handles rules for availability. It reads matching records, returns the standard API
     * response. Receives $request.
     */
    public function rules(Request $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()->firstOrFail();
        $rules = $profile->availabilityRules()->orderBy('day_of_week')->get();

        return ApiResponse::ok(AvailabilityRuleResource::collection($rules));
    }

    /**
     * Update rules. It uses validated input, groups changes in a database transaction, locks rows
     * while the transaction is active, reads matching records, saves changes through the database
     * or model layer. Receives $request.
     */
    public function updateRules(UpdateAvailabilityRulesRequest $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()->firstOrFail();

        DB::transaction(function () use ($profile, $request) {
            $profile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $active = fn () => $profile->availabilityRules()->where('is_active', true)->get()->toBase()->map(fn ($row) => $row->day_of_week.' '.$row->start_time.'-'.$row->end_time);
            $before = $active();
            $profile->availabilityRules()->delete();

            foreach ($request->validated('rules') as $rule) {
                ProviderAvailabilityRule::create([
                    'provider_profile_id' => $profile->id,
                    'day_of_week' => $rule['day_of_week'],
                    'start_time' => $rule['start_time'],
                    'end_time' => $rule['end_time'],
                    'slot_minutes' => $rule['slot_minutes'],
                    'is_active' => $rule['is_active'] ?? true,
                ]);
            }
            $after = $active();
            \App\Support\AuditLogger::provider($request->user(), 'schedule_updated');
            foreach (['availability_added' => $after->diff($before), 'availability_removed' => $before->diff($after)] as $event => $changes) {
                if ($changes->isNotEmpty()) {
                    \App\Support\AuditLogger::provider($request->user(), $event);
                }
            }
        });

        $rules = $profile->availabilityRules()->orderBy('day_of_week')->get();

        return ApiResponse::ok(AvailabilityRuleResource::collection($rules), 'Availability updated successfully.');
    }

    /**
     * Handles exceptions for availability. It reads matching records, returns the standard API
     * response. Receives $request.
     */
    public function exceptions(Request $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()->firstOrFail();
        $exceptions = $profile->availabilityExceptions()->orderBy('date')->get();

        return ApiResponse::ok(AvailabilityExceptionResource::collection($exceptions));
    }

    /**
     * Handles store exception for availability. It uses validated input, reads matching records,
     * saves changes through the database or model layer, changes the record’s stored or archived
     * state, records an audit entry. Receives $request.
     */
    public function storeException(StoreAvailabilityExceptionRequest $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()->firstOrFail();

        // withTrashed(): UNIQUE(provider_profile_id, date) still holds for a
        // soft-deleted row, so re-adding the same day revives it instead of
        // colliding with it.
        $exception = $profile->availabilityExceptions()
            ->withTrashed()
            ->whereDate('date', $request->validated('date'))
            ->first();

        if ($exception) {
            if ($exception->trashed()) {
                $exception->restore();
            }

            $exception->update($request->validated());
        } else {
            $exception = $profile->availabilityExceptions()->create($request->validated());
        }

        \App\Support\AuditLogger::provider($request->user(), 'exception_added');
        return ApiResponse::created(new AvailabilityExceptionResource($exception), 'Exception saved.');
    }

    /**
     * Update exception. It uses validated input, checks permission, saves changes through the
     * database or model layer, records an audit entry, returns the standard API response. Receives
     * $request, $exception.
     */
    public function updateException(UpdateAvailabilityExceptionRequest $request, ProviderAvailabilityException $exception): JsonResponse
    {
        $this->authorize('update', $exception);

        $exception->update($request->validated());

        \App\Support\AuditLogger::provider($request->user(), 'exception_updated');
        return ApiResponse::ok(new AvailabilityExceptionResource($exception->fresh()), 'Exception updated.');
    }

    /**
     * Soft delete (the model uses SoftDeletes) - re-adding the same date
     * later revives the row, see storeException().
     */
    public function destroyException(Request $request, ProviderAvailabilityException $exception): JsonResponse
    {
        $this->authorize('delete', $exception);

        $exception->delete();

        \App\Support\AuditLogger::provider($request->user(), 'exception_removed');
        return ApiResponse::noContent('Exception removed.');
    }
}
