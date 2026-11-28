<?php

namespace App\Chat;

use App\Enums\ForumAccessLevel;
use App\Enums\Permission;
use App\Forums\ForumAccess;
use App\Forums\Identity;
use App\Models\ChatChannel;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\DB;

/**
 * FAbot announces new forum threads and replies in the default channel
 * (the one everyone lands in at /chat): the title, who posted it (account
 * or character) and a link, never the text.
 *
 * A post is only announced if everyone who can read that channel can see
 * it: a members-only forum is fine in a members' channel, but a forum for
 * chosen groups is announced only if every reader of the channel is in
 * one of them. NSFW and hidden posts are never announced.
 */
class ChatAnnouncer
{
    public const SETTING = 'chat_announce_posts';

    public function __construct(
        private ChatAccess $chat,
        private ForumAccess $forums,
        private ChatWriter $writer,
        private SiteSettings $settings,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get(self::SETTING, true);
    }

    public function post(int $postId, bool $startsThread): void
    {
        $channel = $this->chat->defaultChannel();

        if ($channel === null || ! $this->enabled()) {
            return;
        }

        $post = Post::query()->with(['thread', 'user', 'character'])->find($postId);

        if ($post === null || ! $this->sendable($post)) {
            return;
        }

        $forum = $this->forums->find($post->forum_id);

        if ($forum === null || ! $this->everyReaderSees($channel, $forum)) {
            return;
        }

        $this->writer->announce($channel, [
            'starts' => $startsThread,
            'forum' => $forum->name,
            'title' => $post->thread->subject,
            'url' => $startsThread ? $post->thread->url() : $post->url(),
            'who' => Identity::name($post->user, $post->character, $post->author_name),
            'post_id' => $post->id,
        ]);
    }

    /**
     * Whether everyone who can read the channel can read the forum.
     */
    public function everyReaderSees(ChatChannel $channel, Forum $forum): bool
    {
        if ($this->openToMembers($forum)) {
            return true;
        }

        // A members' channel is read by every member, and this forum isn't for all of them.
        if ($channel->view_access !== ForumAccessLevel::Groups) {
            return false;
        }

        foreach ($this->readersOf($channel) as $user) {
            if (! $this->forums->canView($user, $forum)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every member can read it: it and every forum above it are open,
     * active and for everyone or members.
     */
    private function openToMembers(Forum $forum): bool
    {
        foreach ([...$forum->ancestorIds(), $forum->id] as $id) {
            $current = $id === $forum->id ? $forum : $this->forums->find($id);

            if ($current === null || ! $current->is_active || $current->is_archived
                || $current->view_access === ForumAccessLevel::Groups) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return iterable<User>
     */
    private function readersOf(ChatChannel $channel): iterable
    {
        $groupIds = DB::table('chat_channel_group_access')->where('channel_id', $channel->id)->where('can_view', true)->pluck('group_id')
            ->merge(DB::table('chat_channel_moderators')->where('channel_id', $channel->id)->pluck('group_id'))
            ->merge(DB::table('group_permissions')->where('permission', Permission::ModerateChat->value)->pluck('group_id'))
            ->merge(Group::query()->where('slug', Group::STAFF)->pluck('id'))
            ->unique()->all();

        return User::query()
            ->whereNull('deleted_member_at')
            ->where(fn ($query) => $query->where('is_admin', true)
                ->orWhereHas('groups', fn ($groups) => $groups->whereIn('groups.id', $groupIds)))
            ->lazy()
            ->filter(fn (User $user) => $this->chat->canView($user, $channel));
    }

    private function sendable(Post $post): bool
    {
        $thread = $post->thread;

        return (int) $post->getAttribute('visible') === Post::VISIBLE
            && $thread->visible === Thread::VISIBLE
            && $thread->moved_to_id === null
            && ! $thread->is_nsfw
            && ! $post->is_nsfw;
    }
}
