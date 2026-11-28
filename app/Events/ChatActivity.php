<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something changed in a chat channel: a new message, an edited, hidden
 * or deleted one, or who's here. Sent straight away (not queued) so chat
 * stays live. The channel is authorised by App\Broadcasting\ChatChannelBroadcast
 * (whoever can read the channel); the payload carries an id, never text:
 * pages fetch the message under their own access rules.
 */
class ChatActivity implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public const POSTED = 'posted';

    public const CHANGED = 'changed';

    public const DELETED = 'deleted';

    public const ROSTER = 'roster';

    public function __construct(public int $channelId, public string $type, public ?int $messageId = null) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("chat.channel.{$this->channelId}");
    }

    public function broadcastAs(): string
    {
        return 'chat.activity';
    }

    /**
     * @return array{type: string, id: int|null}
     */
    public function broadcastWith(): array
    {
        return ['type' => $this->type, 'id' => $this->messageId];
    }
}
