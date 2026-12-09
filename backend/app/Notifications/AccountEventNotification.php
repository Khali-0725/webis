<?php

namespace App\Notifications;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Builds the account event notification notification sent through Laravel's configured delivery
 * channels.
 */
class AccountEventNotification extends Notification
{
    use Queueable;

    public const ADMIN_PROFILE_UPDATED = 'admin.profile_updated';
    public const ADMIN_PASSWORD_CHANGED = 'admin.password_changed';
    public const SUPER_ADMIN_EVENTS = [self::ADMIN_PROFILE_UPDATED, self::ADMIN_PASSWORD_CHANGED];

    /** Records a staff member's own account change for each active Super Admin. */
    public static function notifySuperAdmins(User $actor, string $event): void
    {
        if ($actor->role !== UserRole::Admin) {
            return;
        }

        $action = match ($event) {
            self::ADMIN_PROFILE_UPDATED => 'updated their account information',
            self::ADMIN_PASSWORD_CHANGED => 'changed their password',
        };
        $notification = new self($event, "{$actor->full_name} {$action}.", '/admin/notifications');
        User::where('role', UserRole::SuperAdmin->value)
            ->where('status', UserStatus::Active->value)
            ->whereNull('terminated_at')
            ->each(fn (User $recipient) => $recipient->notify($notification));
    }

    /**
     * Stores the dependencies or values needed by this object. Receives $event, $message, $url.
     */
    public function __construct(
        private readonly string $event,
        private readonly string $message,
        private readonly string $url,
    ) {}

    /**
     * Handles via for account event notification. Receives $notifiable.
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Handles to database for account event notification. Receives $notifiable.
     */
    public function toDatabase(object $notifiable): array
    {
        return ['event' => $this->event, 'message' => $this->message, 'url' => $this->url];
    }
}
