<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Builds the password reset code notification notification sent through Laravel's configured
 * delivery channels.
 */
class PasswordResetCodeNotification extends Notification
{
    /**
     * Stores the dependencies or values needed by this object. Receives $code.
     */
    public function __construct(public readonly string $code) {}

    /**
     * Handles via for password reset code notification. Receives $notifiable.
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    /**
     * Handles to mail for password reset code notification. Receives $notifiable.
     */
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your SERBISYOLINK password reset code')
            ->greeting('Reset your SERBISYOLINK password')
            ->line('Enter this six-digit code on the SERBISYOLINK password reset screen:')
            ->line($this->code)
            ->line('This code expires in 10 minutes. If you did not request it, you can ignore this email.');
    }
}
