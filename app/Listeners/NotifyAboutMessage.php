<?php

namespace App\Listeners;

use App\Events\PrivateMessageSent;
use App\Messages\MessageNotifications;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells a conversation's participants about a new message (on the queue).
 */
class NotifyAboutMessage implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(private MessageNotifications $notifications) {}

    public function handle(PrivateMessageSent $event): void
    {
        $this->notifications->sent($event->messageId, $event->startsConversation);
    }
}
