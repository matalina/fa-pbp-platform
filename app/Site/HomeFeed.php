<?php

namespace App\Site;

use App\Chat\ChatPresence;
use App\Formatting\NsfwQuotes;
use App\Forums\ForumAccess;
use App\Forums\Identity;
use App\Forums\ThreadVisibility;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Models\WikiPage;
use App\Search\Excerpt;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\DB;

/**
 * What the home page lists, each filtered by what the visitor may see:
 * the newest Current Events threads with their opening lines, the most
 * recently active forum threads, and the latest wiki changes. Private
 * forums, hidden and moved threads and (for those who can't see them)
 * NSFW threads never show.
 */
class HomeFeed
{
    public const CURRENT_EVENTS = 5;

    public const LATEST = 10;

    public function __construct(
        private ForumAccess $access,
        private ThreadVisibility $visibility,
        private SiteSettings $settings,
    ) {}

    /**
     * @return array{forum: array{name: string, url: string}|null, threads: array<int, array<string, mixed>>}
     */
    public function currentEvents(?User $viewer): array
    {
        $forum = $this->access->find($this->settings->currentEventsForumId());

        if ($forum === null || ! $this->access->canView($viewer, $forum)) {
            return ['forum' => null, 'threads' => []];
        }

        $threads = $this->visibility->limitThreads(Thread::query()->where('forum_id', $forum->id)->whereNull('moved_to_id'), $viewer)
            ->with(['user', 'character'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::CURRENT_EVENTS)->get();

        $first = Post::query()->whereIn('id', $threads->pluck('first_post_id')->filter())->get()->keyBy('id');
        $adult = $this->visibility->canSeeNsfw($viewer);
        $quotes = app(NsfwQuotes::class);

        return [
            'forum' => ['name' => $forum->name, 'url' => $forum->url()],
            'threads' => $threads->map(function (Thread $thread) use ($first, $adult, $quotes) {
                $post = $first[$thread->first_post_id] ?? null;
                $text = $post === null || ($post->is_nsfw && ! $adult) || $post->visible !== Post::VISIBLE
                    ? ''
                    : self::opening($adult ? $post->message : $quotes->stripFromSource($post->message));

                return [
                    'id' => $thread->id,
                    'title' => $thread->subject,
                    'url' => $thread->url(),
                    'by' => Identity::name($thread->user, $thread->character),
                    'at' => $thread->created_at?->toIso8601String(),
                    'excerpt' => $text !== '' ? $text : null,
                    'replies' => $thread->replies,
                ];
            })->values()->all(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function latestThreads(?User $viewer): array
    {
        $threads = $this->visibility->limitThreads(
            Thread::query()->whereIn('forum_id', $this->access->visibleIds($viewer))->whereNull('moved_to_id')->whereNotNull('last_post_at'),
            $viewer,
        )->with(['lastPosterUser', 'lastPosterCharacter'])
            ->orderByDesc('last_post_at')->orderByDesc('id')
            ->limit(self::LATEST)->get();

        return $threads->map(fn (Thread $thread) => [
            'id' => $thread->id,
            'title' => $thread->subject,
            'url' => "/forums/t/{$thread->id}/last",
            'by' => Identity::name($thread->lastPosterUser, $thread->lastPosterCharacter),
            'forum' => $this->access->find($thread->forum_id)?->name,
            'at' => $thread->last_post_at?->toIso8601String(),
        ])->values()->all();
    }

    /**
     * The 10 most recently created or edited wiki pages (all public).
     *
     * @return array<int, array{title: string, url: string, at: string|null, isNew: bool}>
     */
    public function latestWiki(): array
    {
        return WikiPage::query()->published()->orderByDesc('updated_at')->orderByDesc('id')
            ->limit(self::LATEST)->get(['id', 'kind', 'title', 'slug', 'created_at', 'updated_at', 'revisions_count'])
            ->map(fn (WikiPage $p) => [
                'title' => $p->title,
                'url' => $p->url(),
                'at' => $p->updated_at?->toIso8601String(),
                'isNew' => $p->revisions_count <= 1,
            ])->values()->all();
    }

    /**
     * How many members are in chat right now, for signed-in members (chat
     * is members only). A count, so nobody hidden is given away.
     */
    public function inChat(?User $viewer): ?int
    {
        if ($viewer === null || $viewer->isDeletedMember()) {
            return null;
        }

        return DB::table('chat_presences')
            ->where('last_seen_at', '>=', now()->subSeconds(ChatPresence::STALE_AFTER))
            ->distinct()->count('user_id');
    }

    /**
     * A thread's opening lines: its first post as plain text, without
     * images, spoilers or quotes.
     */
    public static function opening(string $message, int $length = 280): string
    {
        $message = (string) preg_replace('#\[(img|video|quote)[^\]]*\].*?\[/\1\]#is', ' ', $message);
        $message = (string) preg_replace('#!\[[^\]]*\]\([^)]*\)#', ' ', $message);
        $message = (string) preg_replace('#\[([^\]]+)\]\((https?://[^)]+)\)#', '$1', $message);

        return Excerpt::make($message, [], $length);
    }
}
