<?php

namespace App\Forums;

use App\Models\Thread;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Unread tracking, the MyBB way: a thread is unread when its last post is
 * newer than the latest of
 *   - the member's "everything before this is read" mark (Mark all read,
 *     or when the account was made or imported),
 *   - the forum's read mark (Mark this forum read), and
 *   - when they last read the thread itself.
 * Visitors who aren't logged in see everything as read.
 */
class ReadTracker
{
    /** @var array<int, array<int, CarbonInterface>> user id => forum id => read mark */
    private array $forumMarks = [];

    public function baseline(User $user): CarbonInterface
    {
        return $user->forums_read_at ?? $user->created_at ?? Carbon::createFromTimestamp(0);
    }

    public function forumMark(User $user, int $forumId): CarbonInterface
    {
        $marks = $this->forumMarks[$user->id] ??= DB::table('forum_reads')->where('user_id', $user->id)
            ->pluck('read_at', 'forum_id')
            ->map(fn ($value) => Carbon::parse($value))
            ->all();

        $baseline = $this->baseline($user);
        $forum = $marks[$forumId] ?? null;

        return $forum !== null && $forum->greaterThan($baseline) ? $forum : $baseline;
    }

    /**
     * Which of these threads are unread.
     *
     * @param  iterable<Thread>  $threads
     * @return array<int, bool> thread id => unread
     */
    public function unreadMap(?User $user, iterable $threads): array
    {
        $threads = collect($threads);

        if ($user === null || $threads->isEmpty()) {
            return $threads->mapWithKeys(fn (Thread $thread) => [$thread->id => false])->all();
        }

        $reads = DB::table('thread_reads')->where('user_id', $user->id)
            ->whereIn('thread_id', $threads->pluck('id'))
            ->pluck('read_at', 'thread_id');

        return $threads->mapWithKeys(function (Thread $thread) use ($user, $reads) {
            if ($thread->last_post_at === null) {
                return [$thread->id => false];
            }

            $mark = $this->forumMark($user, $thread->forum_id);
            $read = $reads[$thread->id] ?? null;

            if ($read !== null && Carbon::parse($read)->greaterThan($mark)) {
                $mark = Carbon::parse($read);
            }

            return [$thread->id => $thread->last_post_at->greaterThan($mark)];
        })->all();
    }

    /**
     * Forums (by id) holding at least one unread thread, among those given.
     *
     * @param  array<int, int>  $forumIds
     * @param  callable(Builder<Thread>): void|null  $scope  extra limits (NSFW)
     * @return array<int, bool>
     */
    public function unreadForums(?User $user, array $forumIds, ?callable $scope = null): array
    {
        if ($user === null || $forumIds === []) {
            return [];
        }

        $oldest = collect($forumIds)->map(fn (int $id) => $this->forumMark($user, $id))->min();

        $query = Thread::query()->visible()
            ->whereIn('forum_id', $forumIds)
            ->where('last_post_at', '>', $oldest)
            ->select(['id', 'forum_id', 'last_post_at']);

        if ($scope !== null) {
            $scope($query);
        }

        /** @var Collection<int, Thread> $candidates */
        $candidates = $query->get();
        $unread = $this->unreadMap($user, $candidates);

        return $candidates->filter(fn (Thread $thread) => $unread[$thread->id])
            ->mapWithKeys(fn (Thread $thread) => [$thread->forum_id => true])
            ->all();
    }

    public function markThreadRead(User $user, Thread $thread, ?CarbonInterface $upTo = null): void
    {
        $upTo ??= $thread->last_post_at ?? now();
        $current = DB::table('thread_reads')->where('user_id', $user->id)->where('thread_id', $thread->id)->value('read_at');

        if ($current !== null && Carbon::parse($current)->greaterThanOrEqualTo($upTo)) {
            return;
        }

        DB::table('thread_reads')->upsert(
            [['user_id' => $user->id, 'thread_id' => $thread->id, 'read_at' => $upTo]],
            ['user_id', 'thread_id'],
            ['read_at'],
        );
    }

    /**
     * @param  array<int, int>  $forumIds  a forum and the forums below it
     */
    public function markForumsRead(User $user, array $forumIds): void
    {
        $now = now();

        DB::table('forum_reads')->upsert(
            array_map(fn (int $id) => ['user_id' => $user->id, 'forum_id' => $id, 'read_at' => $now], $forumIds),
            ['user_id', 'forum_id'],
            ['read_at'],
        );

        unset($this->forumMarks[$user->id]);
    }

    public function markAllRead(User $user): void
    {
        $user->forceFill(['forums_read_at' => now()])->save();
        DB::table('thread_reads')->where('user_id', $user->id)->delete();
        DB::table('forum_reads')->where('user_id', $user->id)->delete();
        unset($this->forumMarks[$user->id]);
    }
}
