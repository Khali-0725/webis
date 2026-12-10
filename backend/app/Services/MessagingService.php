<?php

namespace App\Services;

use App\Enums\ViolationAction;
use App\Enums\ViolationCategory;
use App\Exceptions\DomainException;
use App\Models\Booking;
use App\Models\ChatViolation;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Support\Realtime;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Implements messaging service logic used by the Laravel application.
 */
class MessagingService
{
    /**
     * Stores the dependencies or values needed by this object. Receives $moderation.
     */
    public function __construct(private readonly ChatModerationService $moderation) {}

    /**
     * Resolves the *other* participant server-side - the caller never gets
     * to name an arbitrary user id directly.
     *
     * @param  array{provider_profile_id?: int, booking_id?: int}  $data
     */
    public function startOrGetConversation(User $actor, array $data): Conversation
    {
        if (! empty($data['provider_profile_id'])) {
            if (! $actor->isClient()) {
                throw DomainException::forbidden('Only a client can start a conversation from a provider profile.');
            }

            $providerProfile = ProviderProfile::findOrFail($data['provider_profile_id']);
            if (! $providerProfile->isVerified() || ! $providerProfile->is_accepting_bookings
                || ! $providerProfile->user?->canAccessAccount()) {
                throw DomainException::forbidden('This provider is not available for a new conversation.');
            }

            // ->fresh(): a freshly-inserted model doesn't reflect columns
            // left to their DB default (client_unread_count, etc.) - see the
            // identical Booking::create() trap noted in Phase 5.
            $conversation = Conversation::firstOrCreate(
                ['client_id' => $actor->id, 'provider_user_id' => $providerProfile->user_id],
            );
            if ($conversation->wasRecentlyCreated && $providerProfile->welcome_message) {
                $this->send($conversation, $providerProfile->user, $providerProfile->welcome_message, false, true);
            }
            return $conversation->fresh();
        }

        if (! empty($data['booking_id'])) {
            $booking = Booking::with('providerProfile')->findOrFail($data['booking_id']);

            if ($actor->isProvider() && $actor->providerProfile?->id !== $booking->provider_profile_id) {
                throw DomainException::forbidden('You do not own this booking.');
            }

            if ($actor->isClient() && $actor->id !== $booking->client_id) {
                throw DomainException::forbidden('This is not your booking.');
            }

            $conversation = Conversation::firstOrCreate(
                ['client_id' => $booking->client_id, 'provider_user_id' => $booking->providerProfile->user_id],
                ['booking_id' => $booking->id],
            );
            if ($conversation->wasRecentlyCreated && $booking->providerProfile->welcome_message) {
                $this->send($conversation, $booking->providerProfile->user, $booking->providerProfile->welcome_message, false, true);
            }
            return $conversation->fresh();
        }

        throw DomainException::unprocessable('A provider or a booking is required to start a conversation.');
    }

    /**
     * Handles send for messaging. It groups changes in a database transaction, saves changes through the database or model layer. Receives $conversation, $sender, $body, $confirmOverride, $automated.
     *
     * @return array{status: 'sent'|'blocked'|'requires_confirmation', message?: Message}
     */
    public function send(Conversation $conversation, User $sender, string $body, bool $confirmOverride = false, bool $automated = false): array
    {
        if (! $this->canSendWhileMuted($sender, $automated)) {
            return ['status' => 'blocked'];
        }
        $result = $this->moderation->evaluate($body);

        // Deliberately outside the transaction below: throwing from inside a
        // DB::transaction() closure rolls back everything written in it,
        // which would silently undo the very violation row this branch
        // exists to create. A single Eloquent create() is already atomic on
        // its own and needs no wrapping transaction.
        if ($result['tier'] === 'blocked') {
            $this->logViolation($conversation, $sender, $body, $result, ViolationAction::Blocked);

            if ($result['matched_rule'] === 'profanity') {
                throw DomainException::unprocessable('This message was not sent because it contains inappropriate language. Please edit it and try again.');
            }

            throw DomainException::unprocessable(
                "This message wasn't sent because it looks like it contains contact information. "
                .'SERBISYOLINK keeps bookings and payments on the platform for your protection.',
            );
        }

        $outcome = DB::transaction(function () use ($conversation, $sender, $body, $confirmOverride, $result, $automated) {
            // Serialize message writes with mutes issued against the same account.
            $currentSender = User::withTrashed()->whereKey($sender->id)->lockForUpdate()->firstOrFail();
            if (! $this->canSendWhileMuted($currentSender, $automated)) {
                return ['status' => 'blocked'];
            }
            $tier = $result['tier'];
            $escalated = $this->isEscalated($sender);

            if ($escalated) {
                $tier = 'flagged';
            }

            if ($tier === 'warned' && ! $confirmOverride) {
                return ['status' => 'requires_confirmation'];
            }

            $message = $conversation->messages()->create([
                'sender_id' => $sender->id,
                'body' => $body,
                'moderation_status' => $tier,
                'is_automated' => $automated,
            ]);

            if ($tier === 'warned' || $tier === 'flagged') {
                $this->logViolation(
                    $conversation,
                    $sender,
                    $body,
                    $result,
                    $tier === 'flagged' ? ViolationAction::Flagged : ViolationAction::Warned,
                    $message,
                );
            }

            $this->bumpUnreadForRecipient($conversation, $sender);

            return ['status' => 'sent', 'message' => $message];
        });

        if ($outcome['status'] === 'sent') {
            Realtime::push(
                [$this->otherParticipantId($conversation, $sender)],
                'messages',
                ['conversation_id' => $conversation->id],
            );

            if ($sender->isClient() && ! $automated && ($reply = $this->automaticReply($conversation, $body))) {
                $provider = User::withTrashed()->find($conversation->provider_user_id);
                if ($provider) {
                    try {
                        $this->send($conversation, $provider, $reply, false, true);
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                }
            }
        }

        return $outcome;
    }

    private function canSendWhileMuted(User $sender, bool $automated = false): bool
    {
        $until = $sender->activeChatMuteUntil();
        if (! $until) {
            return true;
        }
        if ($automated) {
            return false;
        }

        throw DomainException::forbidden('Chat is muted until '.$until->copy()->setTimezone('Asia/Manila')->format('F j, Y g:i A').' (Philippine time).');
    }

    /**
     * Handles automatic reply for messaging. Receives $conversation, $body.
     */
    private function automaticReply(Conversation $conversation, string $body): ?string
    {
        $question = trim($body);

        if (preg_match('/^(hi|hello|hey|kumusta|kamusta|magandang araw)[!.?]*$/iu', $question)) {
            return 'Hello! Thanks for your message. Ask about availability or leave your question here.';
        }

        if (! preg_match('/\b(is (this|the|your) service available|are you available|available pa|may available|may slot)\b/iu', $question)) {
            return null;
        }

        $provider = User::withTrashed()->find($conversation->provider_user_id);
        $profile = $provider?->providerProfile;
        $available = $provider?->canAccessAccount()
            && $profile?->isVerified()
            && $profile->is_accepting_bookings;

        return $available
            ? 'The provider is currently accepting bookings. Please check an available time slot before booking.'
            : 'The provider is currently unavailable. Please check again later.';
    }

    /**
     * Editing re-runs the same moderation as sending: a blocked edit is
     * refused (and logged) exactly like a blocked send, and a warn-tier
     * edit needs the same explicit confirmation. Nothing about the unread
     * counters changes - the message already exists on both sides.
     *
     * @return array{status: 'sent'|'requires_confirmation', message?: Message}
     */
    public function edit(Message $message, User $editor, string $body, bool $confirmOverride = false): array
    {
        $this->canSendWhileMuted($editor);
        $result = $this->moderation->evaluate($body);
        $conversation = $message->conversation;

        if ($result['tier'] === 'blocked') {
            $this->logViolation($conversation, $editor, $body, $result, ViolationAction::Blocked);

            if ($result['matched_rule'] === 'profanity') {
                throw DomainException::unprocessable('This edit was not saved because it contains inappropriate language. Please edit it and try again.');
            }

            throw DomainException::unprocessable(
                "This edit wasn't saved because it looks like it contains contact information. "
                .'SERBISYOLINK keeps bookings and payments on the platform for your protection.',
            );
        }

        $tier = $this->isEscalated($editor) ? 'flagged' : $result['tier'];

        if ($tier === 'warned' && ! $confirmOverride) {
            return ['status' => 'requires_confirmation'];
        }

        DB::transaction(function () use ($message, $editor, $body, $tier, $result, $conversation) {
            $currentEditor = User::whereKey($editor->id)->lockForUpdate()->firstOrFail();
            $this->canSendWhileMuted($currentEditor);
            $message->forceFill(['body' => $body, 'moderation_status' => $tier, 'edited_at' => now()])->save();

            if ($tier === 'warned' || $tier === 'flagged') {
                $this->logViolation(
                    $conversation,
                    $editor,
                    $body,
                    $result,
                    $tier === 'flagged' ? ViolationAction::Flagged : ViolationAction::Warned,
                    $message,
                );
            }
        });

        Realtime::push(
            [$this->otherParticipantId($conversation, $editor)],
            'messages',
            ['conversation_id' => $conversation->id],
        );

        return ['status' => 'sent', 'message' => $message->fresh()];
    }

    /**
     * Unsend (soft delete). If the recipient hadn't read it yet their
     * unread counter is decremented so the badge doesn't point at a
     * message that no longer shows.
     */
    public function unsend(Message $message, User $sender): void
    {
        $conversation = $message->conversation;

        DB::transaction(function () use ($message, $sender, $conversation) {
            $wasUnread = $message->read_at === null;

            $message->delete();

            if ($wasUnread) {
                $column = $conversation->client_id === $sender->id ? 'provider_unread_count' : 'client_unread_count';
                $conversation->where('id', $conversation->id)->where($column, '>', 0)->decrement($column);
            }

            $latest = $conversation->messages()->latest('id')->first();
            $conversation->forceFill(['last_message_at' => $latest?->created_at])->save();
        });

        Realtime::push(
            [$this->otherParticipantId($conversation, $sender)],
            'messages',
            ['conversation_id' => $conversation->id],
        );
    }

    /**
     * Mark read. It groups changes in a database transaction, saves changes through the database
     * or model layer. Receives $conversation, $reader.
     */
    public function markRead(Conversation $conversation, User $reader): void
    {
        DB::transaction(function () use ($conversation, $reader) {
            $conversation->messages()
                ->where('sender_id', '!=', $reader->id)
                ->unread()
                ->update(['read_at' => now()]);

            if ($conversation->client_id === $reader->id) {
                $conversation->forceFill(['client_unread_count' => 0])->save();
            } else {
                $conversation->forceFill(['provider_unread_count' => 0])->save();
            }
        });

        // The other side's thread shows read receipts (read_at), so it is the
        // one whose view changed here.
        Realtime::push(
            [$this->otherParticipantId($conversation, $reader)],
            'messages',
            ['conversation_id' => $conversation->id],
        );
    }

    /**
     * Handles other participant id for messaging. Receives $conversation, $user.
     */
    private function otherParticipantId(Conversation $conversation, User $user): int
    {
        return $conversation->client_id === $user->id
            ? $conversation->provider_user_id
            : $conversation->client_id;
    }

    /**
     * Finds the unread count used by messaging. Receives $user.
     */
    public function unreadCountFor(User $user): int
    {
        return (int) $user->clientConversations()->sum('client_unread_count')
            + (int) $user->providerConversations()->sum('provider_unread_count');
    }

    /**
     * "3+ warnings or 2+ blocks inside 24h escalates the user into the admin
     * queue" (§9.3) - a property of the sender's recent history, not of the
     * current message's own content.
     */
    private function isEscalated(User $sender): bool
    {
        $since = Carbon::now()->subHours((int) config('chat.escalation.window_hours', 24));

        $warnCount = ChatViolation::where('user_id', $sender->id)
            ->where('action_taken', ViolationAction::Warned)
            ->where('created_at', '>=', $since)
            ->count();

        $blockCount = ChatViolation::where('user_id', $sender->id)
            ->where('action_taken', ViolationAction::Blocked)
            ->where('created_at', '>=', $since)
            ->count();

        return $warnCount >= (int) config('chat.escalation.warn_threshold', 3)
            || $blockCount >= (int) config('chat.escalation.block_threshold', 2);
    }

    /**
     * Log violation. It saves changes through the database or model layer. Receives $conversation, $sender, $body, $result, $action, $message.
     *
     * @param  array{tier: string, category: ?ViolationCategory, matched_rule: ?string, severity: mixed}  $result
     */
    private function logViolation(
        Conversation $conversation,
        User $sender,
        string $body,
        array $result,
        ViolationAction $action,
        ?Message $message = null,
    ): void {
        ChatViolation::create([
            'user_id' => $sender->id,
            'conversation_id' => $conversation->id,
            'message_id' => $message?->id,
            'attempted_body' => $body,
            'category' => $result['category'] ?? ViolationCategory::Other,
            'matched_rule' => $result['matched_rule'] ?? 'escalation:24h',
            'severity' => $result['severity'] ?? 'medium',
            'action_taken' => $action,
        ]);
    }

    /**
     * Handles bump unread for recipient for messaging. It saves changes through the database or
     * model layer. Receives $conversation, $sender.
     */
    private function bumpUnreadForRecipient(Conversation $conversation, User $sender): void
    {
        if ($conversation->client_id === $sender->id) {
            $conversation->increment('provider_unread_count');
        } else {
            $conversation->increment('client_unread_count');
        }

        $conversation->forceFill(['last_message_at' => now()])->save();
    }
}
