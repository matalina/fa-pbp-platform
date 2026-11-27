<?php

namespace App\Forums;

use App\Models\Post;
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
}
