<?php

namespace App\Moderation;

use App\Models\ModerationEntry;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;

/**
 * Records every moderator action with who, what, where, when and why.
 */
class ModerationLog
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function record(User $by, string $action, Thread|Post|null $subject = null, ?string $reason = null, array $details = [], ?int $targetUserId = null): ModerationEntry
    {
        $thread = $subject instanceof Post ? $subject->thread : $subject;

        return ModerationEntry::create([
            'user_id' => $by->id,
            'action' => $action,
            'forum_id' => $subject?->forum_id,
            'thread_id' => $thread?->id,
            'post_id' => $subject instanceof Post ? $subject->id : null,
            'target_user_id' => $targetUserId ?? $subject?->user_id,
            'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            'details' => $details === [] ? null : $details,
        ]);
    }

    /**
     * What each action is called on the log page.
     */
    public static function label(string $action): string
    {
        return match ($action) {
            'post.edit' => 'Edited a post',
            'post.hide' => 'Hid a post',
            'post.restore' => 'Restored a post',
            'post.delete' => 'Deleted a post for good',
            'post.identity' => 'Changed who a post shows as',
            'thread.lock' => 'Locked a thread',
            'thread.unlock' => 'Unlocked a thread',
            'thread.pin' => 'Pinned a thread',
            'thread.unpin' => 'Unpinned a thread',
            'thread.move' => 'Moved a thread',
            'thread.rename' => 'Renamed a thread',
            'thread.hide' => 'Hid a thread',
            'thread.restore' => 'Restored a thread',
            'thread.delete' => 'Deleted a thread for good',
            'thread.merge' => 'Merged threads',
            'thread.split' => 'Split posts into a new thread',
            'report.handle' => 'Handled a report',
            'moderators.update' => 'Changed forum moderators',
            'chat.hide' => 'Hid a chat message',
            'chat.restore' => 'Restored a chat message',
            'chat.delete' => 'Deleted a chat message for good',
            'chat.mute' => 'Muted someone in chat',
            'chat.remove' => 'Removed someone from a chat channel',
            'chat.lift' => 'Lifted a chat mute or removal',
            'chat.trim' => 'Trimmed chat history',
            'member.suspend' => 'Suspended a member',
            'member.lift' => 'Lifted a suspension',
            'member.ban' => 'Banned a member',
            'member.unban' => 'Lifted a ban',
            'member.rename' => 'Renamed an account',
            'account.merge' => 'Merged accounts',
            'group.create' => 'Created a group',
            'group.update' => 'Changed a group',
            'group.delete' => 'Deleted a group',
            'group.add' => 'Added someone to a group',
            'group.remove' => 'Took someone out of a group',
            'forum.create' => 'Created a forum',
            'forum.update' => 'Changed a forum',
            'forum.delete' => 'Deleted a forum',
            'bypass.on' => 'Let an account skip approval',
            'bypass.off' => 'Stopped an account skipping approval',
            'settings.update' => 'Changed site settings',
            default => $action,
        };
    }
}
