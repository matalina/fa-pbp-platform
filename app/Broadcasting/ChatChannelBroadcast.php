<?php

namespace App\Broadcasting;

use App\Chat\ChatAccess;
use App\Models\User;

/**
 * chat.channel.{id}: new, changed and deleted messages and presence
 * changes, live, for whoever can read the channel. Removed members are
 * shut out; muted ones still hear.
 */
class ChatChannelBroadcast
{
    public function __construct(private ChatAccess $access) {}

    public function join(User $user, int $channel): bool
    {
        $model = $this->access->find($channel);

        return $model !== null && $this->access->canView($user, $model);
    }
}
