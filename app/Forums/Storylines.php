<?php

namespace App\Forums;

use App\Models\Thread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Linked threads and scene tags.
 *
 * A thread can say it follows (or comes before) another, so a storyline
 * reads in order; both threads show the link. The thread's starter and
 * the forum's moderators can add and remove links, and set the tags:
 * Complete (the scene is finished) and Closed (not open to new characters
 * joining). Tags are labels only; locking stays a moderator tool.
 *
 * Readers only see links to threads they could open themselves.
 */
class Storylines
{
    public function __construct(private ForumAccess $access, private PostAudience $audience) {}

    /**
     * The starter or a moderator of the thread's forum (an approved account).
     */
    public function canEdit(?User $user, Thread $thread): bool
    {
        if ($user === null || ! $user->isApproved()) {
            return false;
        }

        $forum = $this->access->find($thread->forum_id);

        return ($thread->user_id === $user->id && $this->audience->canSeeThread($user, $thread))
            || ($forum !== null && $this->access->moderatesForum($user, $forum));
    }

    /**
     * Links a thread to another: "follows" (the other came first) or
     * "precedes" (the other continues it).
     */
    public function link(User $by, Thread $thread, Thread $other, string $direction): void
    {
        if ($other->id === $thread->id) {
            throw ValidationException::withMessages(['thread' => 'A thread can’t follow itself.']);
        }

        if ($other->moved_to_id !== null || (! $this->audience->canSeeThread($by, $other) && ! $this->moderatorCanSee($by, $other))) {
            throw ValidationException::withMessages(['thread' => 'That thread wasn’t found.']);
        }

        [$earlier, $later] = $direction === 'follows' ? [$other, $thread] : [$thread, $other];
        $now = now();

        DB::table('thread_links')->insertOrIgnore([
            'earlier_thread_id' => $earlier->id,
            'later_thread_id' => $later->id,
            'created_by' => $by->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Removes a link from either end (the starter of either thread, or a
     * moderator of either forum).
     */
    public function unlink(User $by, int $linkId): void
    {
        $link = DB::table('thread_links')->where('id', $linkId)->first();
        abort_if($link === null, 404);

        $ends = Thread::query()->whereIn('id', [$link->earlier_thread_id, $link->later_thread_id])->get();
        abort_unless($ends->contains(fn (Thread $end) => $this->canEdit($by, $end)), 403);

        DB::table('thread_links')->where('id', $linkId)->delete();
    }

    /**
     * @return array{follows: array<int, array{linkId: int, id: int, subject: string, url: string}>, continuedIn: array<int, array{linkId: int, id: int, subject: string, url: string}>}
     */
    public function linksFor(?User $viewer, Thread $thread): array
    {
        $rows = DB::table('thread_links')
            ->where('earlier_thread_id', $thread->id)
            ->orWhere('later_thread_id', $thread->id)
            ->orderBy('id')
            ->get();
        $others = Thread::query()
            ->whereIn('id', $rows->map(fn (object $r) => $r->earlier_thread_id === $thread->id ? $r->later_thread_id : $r->earlier_thread_id))
            ->get()->keyBy('id');
        $out = ['follows' => [], 'continuedIn' => []];

        foreach ($rows as $row) {
            $follows = $row->later_thread_id === $thread->id;
            $other = $others->get($follows ? $row->earlier_thread_id : $row->later_thread_id);

            if ($other === null || ! ($this->audience->canSeeThread($viewer, $other) || $this->moderatorCanSee($viewer, $other))) {
                continue;
            }

            $out[$follows ? 'follows' : 'continuedIn'][] = [
                'linkId' => (int) $row->id,
                'id' => $other->id,
                'subject' => $other->subject,
                'url' => $other->url(),
            ];
        }

        return $out;
    }

    /**
     * Threads to pick from when linking: by title, id or address, among
     * those the member can see.
     *
     * @return array<int, array{id: int, subject: string, forum: string}>
     */
    public function lookup(?User $viewer, string $typed): array
    {
        $typed = trim($typed);
        $id = preg_match('#(?:/t/|^)(\d+)(?:/|$)#', $typed, $m) ? (int) $m[1] : null;

        $threads = Thread::query()
            ->whereIn('forum_id', $this->access->visibleIds($viewer))
            ->where('visible', Thread::VISIBLE)
            ->whereNull('moved_to_id')
            ->where(fn ($query) => $id !== null
                ? $query->whereKey($id)
                : $query->where('subject', 'like', '%'.$typed.'%'))
            ->orderByDesc('last_post_at')
            ->limit(10)
            ->get();

        return $threads
            ->filter(fn (Thread $t) => $this->audience->canSeeThread($viewer, $t))
            ->map(fn (Thread $t) => ['id' => $t->id, 'subject' => $t->subject, 'forum' => (string) $this->access->find($t->forum_id)?->name])
            ->values()->all();
    }

    /**
     * Hidden threads stay visible (and linkable) for their forum's moderators.
     */
    private function moderatorCanSee(?User $user, Thread $thread): bool
    {
        $forum = $this->access->find($thread->forum_id);

        return $forum !== null && $thread->visible === Thread::HIDDEN && $this->access->moderatesForum($user, $forum);
    }
}
