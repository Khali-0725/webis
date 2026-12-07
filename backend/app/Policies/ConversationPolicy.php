<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

/**
 * Checks whether the signed-in user may work with a conversation record.
 */
class ConversationPolicy
{
    /**
     * Returns whether the supplied user may view the conversation record. Laravel uses the boolean
     * to allow or reject the action.
     */
    public function view(User $user, Conversation $conversation): bool
    {
        return $conversation->hasParticipant($user->id);
    }
}
