<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells a member's open pages how many conversations now have unread
 * messages, so the header's Messages count updates live. Count only.
 */
class InboxChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $userId, public int $unread) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("App.Models.User.{$this->userId}");
    }

    public function broadcastAs(): string
    {
        return 'messages.changed';
    }

    /**
     * @return array{unread: int}
     */
    public function broadcastWith(): array
    {
        return ['unread' => $this->unread];
    }
}
