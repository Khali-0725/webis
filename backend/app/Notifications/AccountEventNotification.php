<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Builds the account event notification notification sent through Laravel's configured delivery
 * channels.
 */
class AccountEventNotification extends Notification
{
    use Queueable;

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
