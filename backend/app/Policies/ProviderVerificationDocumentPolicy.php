<?php

namespace App\Policies;

use App\Models\ProviderVerificationDocument;
use App\Models\User;

/**
 * Checks whether the signed-in user may work with a provider verification document record.
 */
class ProviderVerificationDocumentPolicy
{
    /**
     * Returns whether the supplied user may view the provider verification document record.
     * Laravel uses the boolean to allow or reject the action.
     */
    public function delete(User $user, ProviderVerificationDocument $document): bool
    {
        return $user->isProvider() && $user->providerProfile?->id === $document->provider_profile_id && $document->isOptionalManaged();
    }

    public function view(User $user, ProviderVerificationDocument $document): bool
    {
        return $user->isAdmin() || $user->providerProfile?->id === $document->provider_profile_id;
    }
}
