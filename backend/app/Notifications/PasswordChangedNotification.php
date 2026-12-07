<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Builds the password changed notification notification sent through Laravel's configured delivery
 * channels.
 */
class PasswordChangedNotification extends Notification
{
    /**
     * Handles via for password changed notification. Receives $notifiable.
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    /**
     * Handles to mail for password changed notification. Receives $notifiable.
     */
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your SERBISYOLINK password was changed')
            ->greeting('Password changed successfully')
            ->line('The password for your SERBISYOLINK account was changed successfully.')
            ->line('You can now sign in using your new password.')
            ->action('Sign in to SERBISYOLINK', rtrim(config('webis.frontend_url'), '/').'/login')
            ->line('If you did not make this change, use Forgot Password on the sign-in page to secure your account.');
    }
}
