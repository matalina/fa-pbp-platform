<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A private message was sent (fired once it is saved). Listeners:
 * participants' notifications and the live alert in the conversation.
 */
class PrivateMessageSent
{
    use Dispatchable;

    public function __construct(public int $messageId, public bool $startsConversation) {}
}
