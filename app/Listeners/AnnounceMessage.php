<?php

namespace App\Listeners;

use App\Events\MessagePosted;
use App\Events\PrivateMessageSent;
use App\Forums\Identity;
use App\Models\PrivateMessage;

/**
 * Tells participants reading a conversation that a message arrived (live).
 */
class AnnounceMessage
{
    public function handle(PrivateMessageSent $event): void
    {
        if ($event->startsConversation) {
            return;
        }

        $message = PrivateMessage::query()->with('user')->find($event->messageId);

        if ($message !== null) {
            MessagePosted::dispatch($message->conversation_id, $message->id, Identity::accountName($message->user));
        }
    }
}
