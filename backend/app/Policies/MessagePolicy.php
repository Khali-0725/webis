<?php

namespace App\Policies;

use App\Models\Message;
use App\Models\User;

/**
 * Checks whether the signed-in user may work with a message record.
 */
class MessagePolicy
{
    /**
     * Only the sender may edit or unsend their own message. The
     * ConversationPolicy::view check on the parent runs first in the
     * controller, so a non-participant never reaches this.
     */
    public function update(User $user, Message $message): bool
    {
        return ! $message->is_automated && $user->id === $message->sender_id;
    }

    /**
     * Returns whether the supplied user may delete the message record. Laravel uses the boolean to
     * allow or reject the action.
     */
    public function delete(User $user, Message $message): bool
    {
        return $this->update($user, $message);
    }
}
