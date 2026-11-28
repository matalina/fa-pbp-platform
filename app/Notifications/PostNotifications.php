<?php

namespace App\Notifications;

use App\Enums\NotificationKind;
use App\Forums\PostAudience;
use App\Mentions\Mentions;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who hears about a new post, and how: an @mention or a quote first, and
 * otherwise a "new replies" notification for subscribers. Everyone is
 * checked against what they may see (private forums, hidden posts, NSFW
 * for under-18s), and nobody is told about their own post.
 */
class PostNotifications
{
    public function __construct(private Notifier $notifier, private PostAudience $audience, private Mentions $mentionParser) {}

    public function published(int $postId): void
    {
        $post = Post::query()->with('thread')->find($postId);

        if ($post === null || ! $this->isLive($post)) {
            return;
        }

        $told = [(int) $post->user_id => true];

        foreach ($this->mentions($post) as $mention) {
            $this->tell($told, $mention['user'], $post, NotificationKind::Mention, ['character_id' => $mention['character_id']]);
        }

        foreach ($this->quotedAuthors($post) as $user) {
            $this->tell($told, $user, $post, NotificationKind::Quote);
        }

        $subscribers = User::query()
            ->whereIn('id', DB::table('thread_subscriptions')->where('thread_id', $post->thread_id)->where('subscribed', true)->select('user_id'))
            ->whereNotIn('id', array_keys($told))
            ->get();

        foreach ($subscribers as $user) {
            if ($this->audience->canSee($user, $post)) {
                $this->notifier->reply($user, $post->thread, $post->id, $post->user_id, $post->character_id);
            }
        }
    }

    /**
     * After an edit: only people newly mentioned are told.
     *
     * @param  array<int, array{kind: string, id: int}>  $before  the mentions before the edit
     */
    public function edited(Post $post, array $before): void
    {
        if (! $this->isLive($post)) {
            return;
        }

        $alreadyMentioned = array_map(fn (array $m) => $m['user']->id, $this->mentionParser->recipients($before));
        $told = [(int) $post->user_id => true] + array_fill_keys($alreadyMentioned, true);

        foreach ($this->mentions($post) as $mention) {
            $this->tell($told, $mention['user'], $post, NotificationKind::Mention, ['character_id' => $mention['character_id']]);
        }
    }

    /**
     * @return array<int, int> ids of the members a post mentions
     */
    public function mentionedUserIds(Post $post): array
    {
        return array_values(array_unique(array_map(fn (array $m) => $m['user']->id, $this->mentions($post))));
    }

    /**
     * A post anyone could still be told about: shown, in a shown thread.
     */
    private function isLive(Post $post): bool
    {
        return (int) $post->getAttribute('visible') === Post::VISIBLE
            && $post->thread->visible === Thread::VISIBLE
            && $post->thread->moved_to_id === null;
    }

    /**
     * @param  array<int, bool>  $told
     * @param  array{character_id?: int|null}  $extra
     */
    private function tell(array &$told, User $user, Post $post, NotificationKind $kind, array $extra = []): void
    {
        if (isset($told[$user->id]) || ! $this->audience->canSee($user, $post)) {
            return;
        }

        $told[$user->id] = true;
        $this->notifier->send($user, $kind, [
            'subject_key' => "post:{$post->id}",
            'thread_id' => $post->thread_id,
            'post_id' => $post->id,
            'character_id' => $extra['character_id'] ?? null,
            'actor_user_id' => $post->user_id,
            'actor_character_id' => $post->character_id,
        ]);
    }

    /**
     * @return array<int, array{user: User, character_id: int|null}>
     */
    private function mentions(Post $post): array
    {
        return $this->mentionParser->recipients($this->mentionParser->inXml($post->parsed));
    }

    /**
     * The logins that wrote the posts this one quotes ([quote pid=…]).
     *
     * @return iterable<User>
     */
    private function quotedAuthors(Post $post): iterable
    {
        if ($post->parsed === null || ! preg_match_all('/<QUOTE\b[^>]*\bpid="(\d+)"/', $post->parsed, $matches)) {
            return [];
        }

        $userIds = Post::query()->whereIn('id', array_map('intval', $matches[1]))->whereNotNull('user_id')->pluck('user_id');

        return User::query()->whereIn('id', $userIds)->get();
    }
}
