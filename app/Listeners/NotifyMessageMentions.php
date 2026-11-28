<?php

namespace App\Listeners;

use App\Events\PrivateMessageEdited;
use App\Messages\MessageNotifications;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * After a message is edited, participants newly @mentioned are told.
 */
class NotifyMessageMentions implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(private MessageNotifications $notifications) {}

    public function handle(PrivateMessageEdited $event): void
    {
        $this->notifications->edited($event->messageId, $event->mentionsBefore);
    }
}
