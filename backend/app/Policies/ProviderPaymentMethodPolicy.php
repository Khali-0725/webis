<?php

namespace App\Policies;

use App\Enums\BookingStatus;
use App\Models\Payment;
use App\Models\ProviderPaymentMethod;
use App\Models\User;

/**
 * Checks whether the signed-in user may work with a provider payment method record.
 */
class ProviderPaymentMethodPolicy
{
    /**
     * Returns whether the supplied user may update the provider payment method record. Laravel
     * uses the boolean to allow or reject the action.
     */
    public function update(User $user, ProviderPaymentMethod $method): bool
    {
        return $user->providerProfile?->id === $method->provider_profile_id;
    }

    /**
     * Returns whether the supplied user may delete the provider payment method record. Laravel
     * uses the boolean to allow or reject the action.
     */
    public function delete(User $user, ProviderPaymentMethod $method): bool
    {
        return $this->update($user, $method);
    }

    /**
     * The QR image itself is gated separately from the owner-only management
     * endpoints: a client may see it once they actually have an accepted
     * booking paid through this method, not just because they know its id.
     */
    public function viewQr(User $user, ProviderPaymentMethod $method): bool
    {
        if ($this->update($user, $method) || $user->isAdmin()) {
            return true;
        }

        return Payment::query()
            ->where('provider_payment_method_id', $method->id)
            ->where('client_id', $user->id)
            ->whereHas('booking', fn ($q) => $q->whereIn('status', [BookingStatus::Accepted->value, BookingStatus::InProgress->value, BookingStatus::Completed->value]))
            ->exists();
    }
}
