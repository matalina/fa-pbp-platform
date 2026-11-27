<?php

namespace App\Forums;

use App\Models\Forum;
use App\Models\User;

/**
 * Turns forums into the rows the forum index and forum pages show.
 * Counts include every visible sub-forum, as MyBB shows them.
 */
class ForumPresenter
{
    public function __construct(private ForumAccess $access) {}

    /**
     * @return array<string, mixed>
     */
    public function row(?User $user, Forum $forum): array
    {
        $visible = array_flip($this->access->visibleIds($user));
        $family = array_values(array_filter(
            $this->access->withDescendants($forum),
            fn (int $id) => isset($visible[$id]),
        ));
        $forums = array_map(fn (int $id) => $this->access->find($id), $family);
        $forums = array_filter($forums);

        $latest = collect($forums)
            ->filter(fn (Forum $f) => $f->last_post_at !== null)
            ->sortByDesc(fn (Forum $f) => $f->last_post_at)
            ->first();

        return [
            'id' => $forum->id,
            'name' => $forum->name,
            'url' => $forum->url(),
            'description' => $forum->description,
            'kind' => $forum->kind->value,
            'isOpen' => $forum->is_open,
            'threads' => array_sum(array_map(fn (Forum $f) => $f->threads, $forums)),
            'posts' => array_sum(array_map(fn (Forum $f) => $f->posts, $forums)),
            'latestPostId' => $latest?->last_post_id,
            'latestForumIds' => $family,
            'subforums' => $this->access->visibleChildren($user, $forum)
                ->map(fn (Forum $child) => ['id' => $child->id, 'name' => $child->name, 'url' => $child->url()])
                ->all(),
        ];
    }

    /**
     * @return list<array{id: int, name: string, url: string}>
     */
    public function breadcrumb(Forum $forum): array
    {
        $crumbs = [];

        foreach ($forum->ancestorIds() as $id) {
            $ancestor = $this->access->find($id);

            if ($ancestor !== null) {
                $crumbs[] = ['id' => $ancestor->id, 'name' => $ancestor->name, 'url' => $ancestor->url()];
            }
        }

        return $crumbs;
    }
}
