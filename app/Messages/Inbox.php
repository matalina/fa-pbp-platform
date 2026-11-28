<?php

namespace App\Messages;

use App\Events\InboxChanged;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * A member's conversations: the inbox and the archive, and the number with
 * unread messages for the header. Muted conversations still show as
 * unread in the list but don't count in the header; archived ones come
 * back to the inbox when a newer message arrives.
 */
class Inbox
{
    public const INBOX = 'inbox';

    public const ARCHIVED = 'archived';

    /**
     * Conversations the member is in, with their own participant columns
     * (my_read_at, my_muted_at, my_archived_at) alongside.
     *
     * @return Builder<Conversation>
     */
    public function query(User $user, string $folder = self::INBOX): Builder
    {
        $query = Conversation::query()
            ->select('conversations.*', 'me.read_at as my_read_at', 'me.muted_at as my_muted_at', 'me.archived_at as my_archived_at')
            ->join('conversation_participants as me', function (JoinClause $join) use ($user) {
                $join->on('me.conversation_id', '=', 'conversations.id')
                    ->where('me.user_id', '=', $user->id)
                    ->whereNull('me.left_at');
            });

        if ($folder === self::ARCHIVED) {
            $query->whereNotNull('me.archived_at')
                ->where(fn (Builder $q) => $q->whereNull('conversations.last_message_at')
                    ->orWhereColumn('conversations.last_message_at', '<=', 'me.archived_at'));
        } else {
            $query->where(fn (Builder $q) => $q->whereNull('me.archived_at')
                ->orWhereColumn('conversations.last_message_at', '>', 'me.archived_at'));
        }

        return $query->orderByDesc('conversations.last_message_at')->orderByDesc('conversations.id');
    }

    /**
     * How many conversations have messages the member hasn't read (muted
     * ones left out), for the header.
     */
    public function unreadCount(User $user): int
    {
        return ConversationParticipant::query()
            ->join('conversations', 'conversations.id', '=', 'conversation_participants.conversation_id')
            ->where('conversation_participants.user_id', $user->id)
            ->whereNull('conversation_participants.left_at')
            ->whereNull('conversation_participants.muted_at')
            ->whereNotNull('conversations.last_message_at')
            ->where(fn ($q) => $q->whereNull('conversations.last_sender_id')->orWhere('conversations.last_sender_id', '!=', $user->id))
            ->where(fn ($q) => $q->whereNull('conversation_participants.read_at')
                ->orWhereColumn('conversation_participants.read_at', '<', 'conversations.last_message_at'))
            ->count();
    }

    public static function isUnread(Conversation $conversation, User $user): bool
    {
        $readAt = $conversation->getAttribute('my_read_at');

        return $conversation->last_message_at !== null
            && $conversation->last_sender_id !== $user->id
            && ($readAt === null || $conversation->last_message_at->greaterThan($readAt));
    }

    /**
     * Tells the member's open pages the new count, live.
     */
    public function changed(User $user): void
    {
        event(new InboxChanged($user->id, $this->unreadCount($user)));
    }
}
