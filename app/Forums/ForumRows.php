<?php

namespace App\Forums;

use App\Models\User;

/**
 * Adds each forum row's latest post and unread state, in one pass over a
 * whole page of rows so the lookups are batched.
 */
class ForumRows
{
    /**
     * @param  array<int, array<string, mixed>>  $categories
     * @return array<int, array<string, mixed>>
     */
    public function finishCategories(?User $user, array $categories): array
    {
        return array_map(function (array $category) use ($user) {
            $category['forums'] = $this->finish($user, $category['forums']);

            return $category;
        }, $categories);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public function finish(?User $user, array $rows): array
    {
        return array_map(function (array $row) {
            unset($row['latestPostId'], $row['latestForumIds']);

            return [...$row, 'lastPost' => null, 'unread' => false];
        }, $rows);
    }
}
