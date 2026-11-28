<?php

namespace App\Forums;

use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Turns threads into the rows forum pages and the New posts and Today's
 * posts lists show.
 */
class ThreadRows
{
    public function __construct(private ReadTracker $reads, private ForumAccess $access) {}

    /**
     * @param  Collection<int, Thread>  $threads
     * @return array<int, array<string, mixed>>
     */
    public function rows(?User $user, Collection $threads, bool $withForum = false): array
    {
        $threads->loadMissing(['user', 'character.owner', 'lastPosterUser', 'lastPosterCharacter']);
        $unread = $this->reads->unreadMap($user, $threads);

        return $threads->map(function (Thread $thread) use ($unread, $withForum) {
            $forum = $withForum ? $this->access->find($thread->forum_id) : null;

            return [
                'id' => $thread->id,
                'subject' => $thread->subject,
                'url' => $thread->moved_to_id ? "/forums/t/{$thread->moved_to_id}" : $thread->url(),
                'isMoved' => $thread->moved_to_id !== null,
                'newUrl' => "/forums/t/{$thread->id}/new",
                'startedBy' => Identity::name($thread->user, $thread->character),
                'startedAt' => $thread->created_at?->toIso8601String(),
                'replies' => $thread->replies,
                'views' => $thread->views,
                'isSticky' => $thread->is_sticky,
                'isClosed' => $thread->is_closed,
                'isHidden' => $thread->visible === Thread::HIDDEN,
                'isNsfw' => (bool) ($thread->getAttribute('is_nsfw') ?? false),
                'isComplete' => (bool) ($thread->getAttribute('is_complete') ?? false),
                'isSceneClosed' => (bool) ($thread->getAttribute('is_scene_closed') ?? false),
                'unread' => $unread[$thread->id] ?? false,
                'lastPost' => $thread->last_post_at === null ? null : [
                    'by' => Identity::name($thread->lastPosterUser, $thread->lastPosterCharacter),
                    'at' => $thread->last_post_at->toIso8601String(),
                    'url' => "/forums/t/{$thread->id}/last",
                ],
                'forum' => $forum === null ? null : ['id' => $forum->id, 'name' => $forum->name, 'url' => $forum->url()],
            ];
        })->values()->all();
    }
}
