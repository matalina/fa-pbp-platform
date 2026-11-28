<?php

namespace App\Messages;

use App\Enums\Permission;
use App\Models\Conversation;
use App\Models\Report;
use App\Models\User;

/**
 * Who may open a conversation, and who may be messaged.
 *
 * Private messages stay private: only the conversation's current
 * participants read it. Moderators (Staff and global forum moderators)
 * see a conversation only once one of its participants has reported a
 * message in it, and then only that conversation, read-only.
 */
class MessageAccess
{
    /** The most people one conversation can hold. */
    public const MAX_PARTICIPANTS = 20;

    public function canView(?User $user, Conversation $conversation): bool
    {
        return $this->isMember($user, $conversation) || $this->viewsAsModerator($user, $conversation);
    }

    public function isMember(?User $user, Conversation $conversation): bool
    {
        return $user !== null && $conversation->hasMember($user);
    }

    /**
     * A moderator looking at a reported conversation (not a participant).
     */
    public function viewsAsModerator(?User $user, Conversation $conversation): bool
    {
        return $this->moderatesMessages($user)
            && Report::query()->where('conversation_id', $conversation->id)->exists();
    }

    /**
     * Moderators who handle reported private messages: Staff and holders
     * of the site-wide moderate-forums permission (not forum-only ones).
     */
    public function moderatesMessages(?User $user): bool
    {
        return $user !== null && ! $user->isDeletedMember()
            && ($user->isStaff() || $user->can(Permission::ModerateForums->value));
    }

    /**
     * Whether the member can write messages at all.
     */
    public function canSend(?User $user): bool
    {
        return $user !== null && $user->isApproved();
    }

    /**
     * Whether someone can be put in a conversation: an approved, current
     * account (not a deleted member or a login merged into another).
     */
    public function canReceive(User $user): bool
    {
        return $user->isApproved() && $user->merged_into_id === null;
    }
}
