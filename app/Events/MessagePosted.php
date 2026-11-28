<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new message, for participants reading the conversation right now.
 * The channel is authorised by App\Broadcasting\ConversationChannel
 * (participants only); the payload holds the message id and the sender's
 * name, never the text.
 */
class MessagePosted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $conversationId, public int $messageId, public string $by) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("messages.conversation.{$this->conversationId}");
    }

    public function broadcastAs(): string
    {
        return 'message.posted';
    }

    /**
     * @return array{messageId: int, by: string}
     */
    public function broadcastWith(): array
    {
        return ['messageId' => $this->messageId, 'by' => $this->by];
    }
}
