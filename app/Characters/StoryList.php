<?php

namespace App\Characters;

use App\Forums\ForumAccess;
use App\Forums\ThreadVisibility;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The Story: every thread someone posted in, with its forum and dates,
 * linking to their first post there. Only threads the reader may see.
 */
class StoryList
{
    public function __construct(private ForumAccess $access, private ThreadVisibility $visibility) {}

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
