<?php

namespace App\Policies;

use App\Models\Service;
use App\Models\User;

/**
 * Checks whether the signed-in user may work with a service record.
 */
class ServicePolicy
{
    /**
     * Returns whether the supplied user may update the service record. Laravel uses the boolean to
     * allow or reject the action.
     */
    public function update(User $user, Service $service): bool
    {
        return $user->providerProfile?->id === $service->provider_profile_id;
    }

    /**
     * Returns whether the supplied user may delete the service record. Laravel uses the boolean to
     * allow or reject the action.
     */
    public function delete(User $user, Service $service): bool
    {
        return $this->update($user, $service);
    }

    /**
     * Returns whether the supplied user may restore the service record. Laravel uses the boolean
     * to allow or reject the action.
     */
    public function restore(User $user, Service $service): bool
    {
        return $this->update($user, $service);
    }
}
