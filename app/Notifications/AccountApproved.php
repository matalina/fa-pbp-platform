<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emailed when staff approve a new account.
 */
class AccountApproved extends Notification
{
    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your First Age account is approved')
            ->greeting("Welcome, {$notifiable->name}!")
            ->line('Staff have approved your account. You can now post, chat, send messages and submit characters for approval.')
            ->action('Visit The First Age', url('/'));
    }
}
