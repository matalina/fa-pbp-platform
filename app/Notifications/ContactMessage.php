<?php

namespace App\Notifications;

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A visitor's message from the Contact staff form, emailed to the site's
 * admin address. It's never stored: the email is the only copy.
 */
class ContactMessage extends Notification
{
    public function __construct(public string $name, public string $email, public string $body) {}

    /**
     * @return array<int, string>
     */
    public function via(AnonymousNotifiable $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(AnonymousNotifiable $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject("Contact form: {$this->name}")
            ->replyTo($this->email, $this->name)
            ->greeting('A message from the Contact staff form')
            ->line("From: {$this->name} <{$this->email}>");

        foreach (preg_split('/\R{2,}/', trim($this->body)) ?: [] as $paragraph) {
            $message->line($paragraph);
        }

        return $message->salutation('Reply to this email to answer them.');
    }
}
