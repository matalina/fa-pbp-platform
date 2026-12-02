<?php

namespace App\Characters;

use App\Forums\ForumAccess;
use App\Forums\ThreadVisibility;
use App\Models\Character;
use App\Models\CharacterThread;
use App\Models\Post;
use App\Models\Thread;
use App\Models\ThreadSummary;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Story: every thread someone posted in, with its forum and dates,
 * linking to their first post there. Only threads the reader may see, and
 * no sticky threads (forum descriptions and notices), as on the Story page.
 */
class StoryList
{
    public function __construct(private ForumAccess $access, private ThreadVisibility $visibility) {}

    /**
     * A character's Story: the threads it posted in, adjusted by its owner
     * or staff. Added threads join it in story order; hidden ones leave it.
     * Whoever may adjust the list ($curator) still sees hidden threads,
     * marked, so they can be put back.
     *
     * @return list<array<string, mixed>>
     */
    public function forCharacter(?User $viewer, Character $character, bool $curator = false): array
    {
        $rows = $this->threads($viewer, fn (Builder $q) => $q->where('posts.character_id', $character->id));
        $changes = CharacterThread::query()->where('character_id', $character->id)->get()->keyBy('thread_id');

        if ($changes->isEmpty()) {
            return $this->withSummaries(array_map(fn (array $row) => [...$row, 'curation' => null], $rows));
        }

        $out = [];

        foreach ($rows as $row) {
            $change = $changes->get($row['id']);

            if ($change?->action === CharacterThread::HIDDEN) {
                if ($curator) {
                    $out[] = [...$row, 'curation' => CharacterThread::HIDDEN];
                }

                continue;
            }

            $out[] = [...$row, 'curation' => null];
        }

        $posted = array_column($rows, 'id');
        $added = $changes->where('action', CharacterThread::ADDED)->keys()->diff($posted);

        if ($added->isNotEmpty()) {
            $threads = $this->visibility->limitThreads(Thread::query(), $viewer)
                ->whereIn('threads.id', $added)
                ->whereIn('threads.forum_id', $this->access->visibleIds($viewer))
                ->whereNull('moved_to_id')
                ->where('is_sticky', false)
                ->get(['id', 'forum_id', 'subject', 'created_at', 'last_post_at', 'replies']);

            foreach ($threads as $thread) {
                $forum = $this->access->find($thread->forum_id);
                $out[] = [
                    'id' => $thread->id,
                    'subject' => $thread->subject,
                    'url' => $thread->url(),
                    'forum' => $forum ? ['name' => $forum->name, 'url' => $forum->url()] : null,
                    'firstAt' => $thread->created_at?->toIso8601String(),
                    'lastAt' => $thread->last_post_at?->toIso8601String(),
                    'posts' => 0,
                    'curation' => CharacterThread::ADDED,
                ];
            }
        }

        usort($out, fn (array $a, array $b) => strcmp((string) $a['firstAt'], (string) $b['firstAt']));

        return $this->withSummaries($out);
    }

    /**
     * Threads the summaries say a character was in or was talked about in,
     * other than those already on its Story list. Only threads the reader
     * may see, oldest first.
     *
     * @param  list<int>  $except  thread ids already on the Story list
     * @return list<array{id: int, subject: string, url: string, forum: array{name: string, url: string}|null, firstAt: string|null, role: string, summary: list<array{text: string, url: string|null}>|null}>
     */
    public function mentions(?User $viewer, Character $character, array $except): array
    {
        $roles = DB::table('thread_summary_characters')
            ->where('character_id', $character->id)
            ->whereNotIn('thread_id', $except)
            ->pluck('role', 'thread_id');

        if ($roles->isEmpty()) {
            return [];
        }

        $threads = $this->visibility->limitThreads(Thread::query(), $viewer)
            ->whereIn('threads.id', $roles->keys())
            ->whereIn('threads.forum_id', $this->access->visibleIds($viewer))
            ->whereNull('moved_to_id')
            ->where('is_sticky', false)
            ->orderBy('threads.created_at')
            ->orderBy('threads.id')
            ->get(['id', 'forum_id', 'subject', 'created_at']);

        $events = ThreadSummary::eventsFor($threads->pluck('id'));

        $out = [];

        foreach ($threads as $thread) {
            $forum = $this->access->find($thread->forum_id);
            $out[] = [
                'id' => $thread->id,
                'subject' => $thread->subject,
                'url' => $thread->url(),
                'forum' => $forum ? ['name' => $forum->name, 'url' => $forum->url()] : null,
                'firstAt' => $thread->created_at?->toIso8601String(),
                'role' => (string) $roles->get($thread->id),
                'summary' => $events[$thread->id] ?? null,
            ];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withSummaries(array $rows): array
    {
        $events = ThreadSummary::eventsFor(array_column($rows, 'id'));

        return array_map(fn (array $row) => [...$row, 'summary' => $events[$row['id']] ?? null], $rows);
    }

    /**
     * @param  callable(Builder<Post>): mixed  $scope  narrows the posts (by character or account)
     * @return list<array{id: int, subject: string, url: string, forum: array{name: string, url: string}|null, firstAt: string|null, lastAt: string|null, posts: int}>
     */
    public function threads(?User $viewer, callable $scope): array
    {
        $forums = $this->access->visibleIds($viewer);

        $query = Post::query()->visible()->whereIn('posts.forum_id', $forums);
        $scope($query);

        /** @var Collection<int, Collection<int, Post>> $byThread */
        $byThread = $query->orderBy('posts.created_at')->orderBy('posts.id')
            ->get(['posts.id', 'posts.thread_id', 'posts.created_at'])
            ->groupBy('thread_id');

        if ($byThread->isEmpty()) {
            return [];
        }

        $threads = $this->visibility->limitThreads(Thread::query(), $viewer)
            ->whereIn('threads.id', $byThread->keys())
            ->whereNull('moved_to_id')
            ->where('is_sticky', false)
            ->get(['id', 'forum_id', 'subject'])
            ->keyBy('id');

        $rows = [];

        foreach ($byThread as $threadId => $posts) {
            $thread = $threads->get($threadId);

            if ($thread === null) {
                continue;
            }

            /** @var Post $first */
            $first = $posts->first();
            $forum = $this->access->find($thread->forum_id);

            $rows[] = [
                'id' => $thread->id,
                'subject' => $thread->subject,
                'url' => $first->url(),
                'forum' => $forum ? ['name' => $forum->name, 'url' => $forum->url()] : null,
                'firstAt' => $first->created_at?->toIso8601String(),
                'lastAt' => $posts->last()?->created_at?->toIso8601String(),
                'posts' => $posts->count(),
            ];
        }

        usort($rows, fn (array $a, array $b) => strcmp((string) $a['firstAt'], (string) $b['firstAt']));

        return $rows;
    }
}
