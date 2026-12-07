<?php

namespace App\Http\Controllers\Api\Provider;

use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Provider\StorePaymentMethodRequest;
use App\Http\Requests\Provider\UpdatePaymentMethodRequest;
use App\Http\Resources\ProviderPaymentMethodResource;
use App\Models\ProviderPaymentMethod;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Handles payment method API requests and returns responses to the React application.
 */
class PaymentMethodController extends Controller
{

    /**
     * Returns the current payment information for the provider who owns the session.
     * This response includes the decrypted account number and uses a private, no-store cache policy.
     */
    public function information(Request $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()->firstOrFail();

        return ApiResponse::ok($this->informationPayload($this->currentInformation($profile)))->header('Cache-Control', 'private, no-store');
    }

    /**
     * Validates the account holder, account number, and optional QR upload before saving.
     * Locks the provider profile and updates or creates the current method. A booking that already
     * references a prior method keeps that reference.
     */
    public function saveInformation(Request $request): JsonResponse
    {
        $data = $request->validate([
            'account_name' => ['required', 'string', 'max:150'],
            'account_number' => ['required', 'string', 'regex:/^[0-9]{4,34}$/'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'accepts_online_payments' => ['sometimes', 'boolean'],
            'qr_image' => ['nullable', \Illuminate\Validation\Rules\File::types(config('webis.uploads.image_mimes'))->max(config('webis.uploads.image_max_kb'))],
        ]);

        $profile = $request->user()->providerProfile()->firstOrFail();
        $uploaded = $request->file('qr_image')?->store('payment-qr', config('webis.uploads.disk'));
        if ($uploaded === false) {
            throw DomainException::unprocessable('The payment QR code could not be saved. Try uploading it again.');
        }
        try {
            $method = DB::transaction(function () use ($profile, $data, $uploaded) {
                $profile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();
                $current = $this->currentInformation($profile);
                $qr = $uploaded ?: $current?->qr_image_path;
                $attributes = [
                    'type' => $current?->type ?? \App\Enums\PaymentMethodType::QRCODE,
                    'account_name' => $data['account_name'],
                    'account_number' => $data['account_number'],
                    'account_ref_masked' => '**** '.substr($data['account_number'], -4),
                    'instructions' => $data['instructions'] ?? null,
                    'qr_image_path' => $qr,
                    'is_default' => true,
                    'is_active' => ($qr !== null || ($current?->is_active ?? false))
                        && ($data['accepts_online_payments'] ?? ($uploaded !== null || ($current?->is_active ?? false))),
                ];

                if ($current && ! $current->payments()->withTrashed()->exists()) {
                    $profile->paymentMethods()->whereKeyNot($current->id)->where('is_default', true)->update(['is_default' => false]);
                    $current->fill($attributes)->save();

                    return $current;
                }

                $profile->paymentMethods()->where('is_default', true)->update(['is_default' => false]);

                // A payment keeps the instructions and QR it was created with.
                return $profile->paymentMethods()->create($attributes);
            });
        } catch (\Throwable $exception) {
            if ($uploaded) {
                \Illuminate\Support\Facades\Storage::disk(config('webis.uploads.disk'))->delete($uploaded);
            }

            throw $exception;
        }

        return ApiResponse::ok($this->informationPayload($method), 'Payment information saved.')->header('Cache-Control', 'private, no-store');
    }

    /**
     * Finds the provider’s current supported payment method using default, active, and record order.
     */
    private function currentInformation(\App\Models\ProviderProfile $profile): ?ProviderPaymentMethod
    {
        return $profile->paymentMethods()->supported()->orderByDesc('is_default')->orderByDesc('is_active')->latest('id')->first();
    }

    /**
     * Builds the owner-only response for the Payment Information form. Other booking and payment
     * resources expose the masked reference instead of the full account number.
     */
    private function informationPayload(?ProviderPaymentMethod $method): ?array
    {
        if (! $method) {
            return null;
        }

        return [
            'account_name' => $method->account_name,
            'account_number' => $method->account_number,
            'account_ref_masked' => $method->account_ref_masked,
            'instructions' => $method->instructions,
            'accepts_online_payments' => $method->is_active,
            'qr_image_url' => $method->qr_image_path ? '/api/files/payment-qr/'.$method->id : null,
        ];
    }

    /**
     * Lists payment method records for the caller. It reads matching records, returns the standard
     * API response. Receives $request.
     */
    public function index(Request $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()->firstOrFail();
        $methods = $profile->paymentMethods()->supported()->orderByDesc('is_default')->get();

        return ApiResponse::ok(ProviderPaymentMethodResource::collection($methods));
    }

    /**
     * Creates a payment method record from the submitted input. It groups changes in a database
     * transaction, reads matching records, saves changes through the database or model layer, uses
     * the configured file storage, returns the standard API response. Receives $request.
     */
    public function store(StorePaymentMethodRequest $request): JsonResponse
    {
        $profile = $request->user()->providerProfile()->firstOrFail();
        $data = $request->safe()->except('qr_image');

        if ($request->hasFile('qr_image')) {
            $data['qr_image_path'] = $request->file('qr_image')->store('payment-qr', config('webis.uploads.disk'));
        }

        $method = DB::transaction(function () use ($profile, $data) {
            if (! empty($data['is_default'])) {
                $profile->paymentMethods()->update(['is_default' => false]);
            }

            return $profile->paymentMethods()->create($data);
        });

        // ->fresh(): DB-default columns we didn't pass (is_active) aren't
        // reflected on the in-memory model right after create() - same trap
        // documented for Booking/Conversation in earlier phases.
        return ApiResponse::created(new ProviderPaymentMethodResource($method->fresh()), 'Payment method added.');
    }

    /**
     * Applies the requested payment method changes. It checks permission, groups changes in a
     * database transaction, saves changes through the database or model layer, uses the configured
     * file storage, returns the standard API response. Receives $request, $method.
     */
    public function update(UpdatePaymentMethodRequest $request, ProviderPaymentMethod $method): JsonResponse
    {
        $this->authorize('update', $method);
        if ($method->type === \App\Enums\PaymentMethodType::Bank) {
            return ApiResponse::error('This payment method has been retired.', [], 404);
        }

        $data = $request->safe()->except('qr_image');

        if ($request->hasFile('qr_image')) {
            $data['qr_image_path'] = $request->file('qr_image')->store('payment-qr', config('webis.uploads.disk'));
        }

        DB::transaction(function () use ($method, $data) {
            if (! empty($data['is_default'])) {
                $method->providerProfile->paymentMethods()->where('id', '!=', $method->id)->update(['is_default' => false]);
            }

            $method->update($data);
        });

        return ApiResponse::ok(new ProviderPaymentMethodResource($method->fresh()), 'Payment method updated.');
    }

    /**
     * Handles toggle for payment method. It checks permission, saves changes through the database
     * or model layer, returns the standard API response. Receives $request, $method.
     */
    public function toggle(Request $request, ProviderPaymentMethod $method): JsonResponse
    {
        $this->authorize('update', $method);
        if ($method->type === \App\Enums\PaymentMethodType::Bank) {
            return ApiResponse::error('This payment method has been retired.', [], 404);
        }

        $method->update(['is_active' => ! $method->is_active]);

        return ApiResponse::ok(new ProviderPaymentMethodResource($method->fresh()), 'Payment method updated.');
    }

    /**
     * Returns the requested payment method record. It checks permission, returns the standard API
     * response. Receives $request, $method.
     */
    public function show(Request $request, ProviderPaymentMethod $method): JsonResponse
    {
        $this->authorize('update', $method);
        if ($method->type === \App\Enums\PaymentMethodType::Bank) {
            return ApiResponse::error('This payment method has been retired.', [], 404);
        }

        return ApiResponse::ok(new ProviderPaymentMethodResource($method));
    }

    /**
     * Soft delete. Refused while an online payment is still pending against
     * it - the client would lose the QR they're about to pay to. Settled
     * payments keep resolving it through Payment::paymentMethod()
     * ->withTrashed().
     */
    public function destroy(Request $request, ProviderPaymentMethod $method): JsonResponse
    {
        $this->authorize('delete', $method);

        $inFlight = $method->payments()
            ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::ProofSubmitted->value])
            ->whereHas('booking', fn ($q) => $q->slotBlocking())
            ->exists();

        if ($inFlight) {
            throw DomainException::conflict('This payment method still has bookings waiting to be paid through it. Deactivate it instead until they settle.');
        }

        DB::transaction(function () use ($method) {
            $wasDefault = $method->is_default;
            $method->delete();

            // Promote another active method so online bookings keep working.
            if ($wasDefault) {
                $method->providerProfile->paymentMethods()->supported()->active()->orderBy('id')->first()?->update(['is_default' => true]);
            }
        });

        return ApiResponse::noContent('Payment method deleted.');
    }
}
