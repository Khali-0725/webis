<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Checks whether the signed-in user may work with a user record.
 */
class UserPolicy
{
    /**
     * Returns whether the supplied user may view the user record. Laravel uses the boolean to
     * allow or reject the action.
     */
    public function view(User $actor, User $target): bool
    {
        return in_array($target->role->value, $actor->role->manageableUserRoles(), true);
    }

    public function manageAccount(User $actor, User $target): bool
    {
        return $this->view($actor, $target) && $target->id !== $actor->id;
    }

    /**
     * Returns whether the supplied user may manage the user record. Laravel uses the boolean to
     * allow or reject the action.
     */
    public function manage(User $actor, User $target): bool
    {
        // Moderation workflows outside User Management retain their existing permission.
        return $actor->isAdmin() && $actor->id !== $target->id
            && ($actor->isSuperAdmin() || ! in_array($target->role, [UserRole::Admin, UserRole::SuperAdmin], true));
    }

    /**
     * Returns whether the supplied user may force delete the user record. Laravel uses the boolean
     * to allow or reject the action.
     */
    public function forceDelete(User $actor, User $target): bool
    {
        return $actor->isSuperAdmin()
            && $this->manageAccount($actor, $target);
    }
}
