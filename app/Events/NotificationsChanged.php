<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells a member's open pages their unread count changed, so the bell
 * updates live. Carries only the count: the list is fetched (and checked
 * against what they may see) when they open it.
 */
class NotificationsChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $userId, public int $unread) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("App.Models.User.{$this->userId}");
    }

    public function broadcastAs(): string
    {
        return 'notifications.changed';
    }

    /**
     * @return array{unread: int}
     */
    public function broadcastWith(): array
    {
        return ['unread' => $this->unread];
    }
}
