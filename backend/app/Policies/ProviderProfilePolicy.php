<?php

namespace App\Policies;

use App\Models\ProviderProfile;
use App\Models\User;

/**
 * Checks whether the signed-in user may work with a provider profile record.
 */
class ProviderProfilePolicy
{
    /**
     * Returns whether the supplied user may update the provider profile record. Laravel uses the
     * boolean to allow or reject the action.
     */
    public function update(User $user, ProviderProfile $profile): bool
    {
        return $user->id === $profile->user_id;
    }
}
