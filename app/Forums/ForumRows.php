<?php

namespace App\Forums;

use App\Models\Post;
use App\Models\Thread;
use App\Models\User;

/**
 * Adds each forum row's latest post and unread state, in one pass over a
 * whole page of rows so the lookups are batched.
 */
class ForumRows
{
    public function __construct(private ReadTracker $reads, private ThreadVisibility $visibility) {}

    /**
     * @param  array<int, array<string, mixed>>  $categories
     * @return array<int, array<string, mixed>>
     */
    public function finishCategories(?User $user, array $categories): array
    {
        $rows = array_merge(...array_map(fn (array $category) => $category['forums'], $categories ?: [['forums' => []]]));
        $finished = $this->finish($user, $rows);
        $byId = array_column($finished, null, 'id');

        return array_map(function (array $category) use ($byId) {
            $category['forums'] = array_map(fn (array $row) => $byId[$row['id']], $category['forums']);

            return $category;
        }, $categories);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public function finish(?User $user, array $rows): array
    {
        if (! $this->visibility->canSeeNsfw($user)) {
            $rows = $this->withoutNsfwLatest($rows);
        }

        $postIds = array_filter(array_column($rows, 'latestPostId'));
        $posts = Post::query()->whereIn('id', $postIds)->with(['thread', 'user', 'character'])->get()->keyBy('id');

        $allForums = array_values(array_unique(array_merge(...array_column($rows, 'latestForumIds') ?: [[]])));
        $unreadForums = $this->reads->unreadForums($user, $allForums, function ($query) use ($user): void {
            $this->visibility->limitThreads($query, $user);
        });

        return array_map(function (array $row) use ($posts, $unreadForums) {
            $post = $posts->get($row['latestPostId']);
            $unread = false;

            foreach ($row['latestForumIds'] as $id) {
                $unread = $unread || isset($unreadForums[$id]);
            }

            unset($row['latestPostId'], $row['latestForumIds']);

            return [
                ...$row,
                'unread' => $unread,
                'lastPost' => $post === null || $post->thread === null ? null : [
                    'threadTitle' => $post->thread->subject,
                    'url' => $post->url(),
                    'by' => Identity::name($post->user, $post->character),
                    'at' => $post->created_at?->toIso8601String(),
                ],
            ];
        }, $rows);
    }

    /**
     * For readers who can't see NSFW threads, each row's latest post comes
     * from its newest thread that isn't NSFW.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function withoutNsfwLatest(array $rows): array
    {
        $forumIds = array_values(array_unique(array_merge(...array_column($rows, 'latestForumIds') ?: [[]])));
        $latest = Thread::query()->visible()->where('is_nsfw', false)->whereIn('forum_id', $forumIds)
            ->selectRaw('forum_id, max(last_post_at) as latest_at')->groupBy('forum_id')
            ->pluck('latest_at', 'forum_id');

        return array_map(function (array $row) use ($latest) {
            $best = null;

            foreach ($row['latestForumIds'] as $id) {
                $at = $latest[$id] ?? null;

                if ($at !== null && ($best === null || $at > $best[1])) {
                    $best = [$id, $at];
                }
            }

            $row['latestPostId'] = $best === null ? null : Thread::query()->visible()->where('is_nsfw', false)
                ->where('forum_id', $best[0])->where('last_post_at', $best[1])->value('last_post_id');

            return $row;
        }, $rows);
    }
}
