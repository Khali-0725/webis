<?php

namespace App\Policies;

use App\Models\ProviderAvailabilityException;
use App\Models\User;

/**
 * Checks whether the signed-in user may work with a provider availability exception record.
 */
class ProviderAvailabilityExceptionPolicy
{
    /**
     * Returns whether the supplied user may update the provider availability exception record.
     * Laravel uses the boolean to allow or reject the action.
     */
    public function update(User $user, ProviderAvailabilityException $exception): bool
    {
        return $user->providerProfile?->id === $exception->provider_profile_id;
    }

    /**
     * Returns whether the supplied user may delete the provider availability exception record.
     * Laravel uses the boolean to allow or reject the action.
     */
    public function delete(User $user, ProviderAvailabilityException $exception): bool
    {
        return $this->update($user, $exception);
    }
}
