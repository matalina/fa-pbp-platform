<?php

namespace App\Broadcasting;

use App\Models\Conversation;
use App\Models\User;

/**
 * messages.conversation.{id}: new messages, live, for the conversation's
 * current participants only. Moderators looking at a reported
 * conversation don't get live updates; nor does anyone who left.
 */
class ConversationChannel
{
    public function join(User $user, int $conversation): bool
    {
        $model = Conversation::query()->find($conversation);

        return $model !== null && $model->hasMember($user);
    }
}
