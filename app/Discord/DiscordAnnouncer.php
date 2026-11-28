<?php

namespace App\Discord;

use App\Enums\ForumAccessLevel;
use App\Forums\ForumAccess;
use App\Forums\Identity;
use App\Jobs\SendDiscordMessage;
use App\Models\Character;
use App\Models\DiscordChannel;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;

/**
 * Posts forum activity to the community's Discord, as the old forum's
 * webhooks plugin did: new threads and replies (title, who posted it as
 * account or character, and a link), and optionally newly approved
 * characters.
 *
 * Only forums everyone can read are ever sent: a forum (or one above it)
 * that is members-only or for chosen groups never is, whatever staff
 * picked. NSFW threads and posts, and anything hidden, are never sent.
 * No post text is sent, only the title and a link.
 */
class DiscordAnnouncer
{
    /** Ascendancy orange. */
    private const COLOUR = 0xE53E09;

    public function __construct(private ForumAccess $access) {}

    /**
     * Whether a forum may ever be sent to Discord: it and every forum
     * above it can be read by everyone, visitors included.
     */
    public function isPublic(Forum $forum): bool
    {
        foreach ([...$forum->ancestorIds(), $forum->id] as $id) {
            $current = $id === $forum->id ? $forum : $this->access->find($id);

            if ($current === null || ! $current->is_active || $current->view_access !== ForumAccessLevel::Everyone) {
                return false;
            }
        }

        return true;
    }

    public function post(int $postId, bool $startsThread): void
    {
        $post = Post::query()->with(['thread', 'user', 'character'])->find($postId);

        if ($post === null || ! $this->sendable($post)) {
            return;
        }

        $forum = $this->access->find($post->forum_id);

        if ($forum === null || ! $this->isPublic($forum)) {
            return;
        }

        $channels = DiscordChannel::query()
            ->where('is_active', true)
            ->where($startsThread ? 'send_threads' : 'send_posts', true)
            ->whereHas('forums', fn ($query) => $query->where('forums.id', $forum->id))
            ->get();

        if ($channels->isEmpty()) {
            return;
        }

        $who = Identity::name($post->user, $post->character, $post->author_name);
        $payload = $this->message(
            title: $post->thread->subject,
            url: $this->absolute($startsThread ? $post->thread->url() : $post->url()),
            description: $startsThread ? "New thread in **{$this->clean($forum->name)}**" : "New reply in **{$this->clean($forum->name)}**",
            author: $who,
            footer: $startsThread ? 'Started by '.$who : 'Posted by '.$who,
        );

        foreach ($channels as $channel) {
            SendDiscordMessage::dispatch($channel->id, $payload);
        }
    }

    public function characterApproved(Character $character): void
    {
        if (! $character->isPublic()) {
            return;
        }

        $owner = $character->owner;
        $payload = $this->message(
            title: $character->name,
            url: $this->absolute($character->url()),
            description: 'A new character has been approved.',
            author: $character->name,
            footer: $owner !== null && ! $owner->isDeletedMember() ? 'Played by '.$owner->name : 'Shared character',
        );

        foreach (DiscordChannel::query()->where('is_active', true)->where('send_characters', true)->get() as $channel) {
            SendDiscordMessage::dispatch($channel->id, $payload);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function testMessage(): array
    {
        return $this->message(
            title: 'The First Age is connected',
            url: $this->absolute('/forums'),
            description: 'Staff set up this channel to hear about new forum activity.',
            author: 'The First Age',
            footer: 'Test message',
        );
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

    /**
     * @return array<string, mixed>
     */
    private function message(string $title, string $url, string $description, string $author, string $footer): array
    {
        return [
            'username' => 'The First Age',
            // Nobody gets pinged, whatever a title says (@everyone, @here, roles).
            'allowed_mentions' => ['parse' => []],
            'embeds' => [[
                'title' => mb_substr($title, 0, 256),
                'url' => $url,
                'description' => mb_substr($description, 0, 400),
                'color' => self::COLOUR,
                'author' => ['name' => mb_substr($author, 0, 256)],
                'footer' => ['text' => mb_substr($footer, 0, 200)],
                'timestamp' => now()->toIso8601String(),
            ]],
        ];
    }

    private function absolute(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    /**
     * Forum names inside **bold**: keep Discord's markdown from breaking.
     */
    private function clean(string $text): string
    {
        return str_replace(['*', '_', '`', '~', '|'], '', $text);
    }
}
