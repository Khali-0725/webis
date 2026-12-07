<?php

namespace App\Policies;

use App\Models\ProviderWorkExperience;
use App\Models\User;

/**
 * Checks whether the signed-in user may work with a provider work experience record.
 */
class ProviderWorkExperiencePolicy
{
    /**
     * Returns whether the supplied user may update the provider work experience record. Laravel
     * uses the boolean to allow or reject the action.
     */
    public function update(User $user, ProviderWorkExperience $experience): bool
    {
        return $user->providerProfile?->id === $experience->provider_profile_id;
    }

    /**
     * Returns whether the supplied user may delete the provider work experience record. Laravel
     * uses the boolean to allow or reject the action.
     */
    public function delete(User $user, ProviderWorkExperience $experience): bool
    {
        return $this->update($user, $experience);
    }
}
