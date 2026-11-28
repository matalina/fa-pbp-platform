<?php

namespace App\Moderation;

use App\Forums\PostWriter;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * What moderators do to posts and threads. Every action is logged, and
 * thread and forum counters are kept right.
 */
class Moderator
{
    public function __construct(private PostWriter $writer, private ModerationLog $log) {}

    public function editPost(User $by, Post $post, string $message, ?string $subject, string $reason): void
    {
        $this->writer->edit($by, $post, $message, $subject, $reason, byModerator: true);
        $this->log->record($by, 'post.edit', $post, $reason);
    }

    /**
     * Hidden posts stay visible to moderators, marked as hidden, until
     * deleted for good. The first post stands for its thread: hide that.
     */
    public function hidePost(User $by, Post $post, ?string $reason): void
    {
        $this->refuseFirstPost($post, 'hide');
        $this->setPostVisibility($post, Post::HIDDEN);
        $this->log->record($by, 'post.hide', $post, $reason);
    }

    public function restorePost(User $by, Post $post): void
    {
        $this->setPostVisibility($post, Post::VISIBLE);
        $this->log->record($by, 'post.restore', $post);
    }

    public function deletePost(User $by, Post $post, ?string $reason): void
    {
        $this->refuseFirstPost($post, 'delete');
        $thread = $post->thread;

        // The log keeps enough to see what was removed.
        $this->log->record($by, 'post.delete', $post, $reason, [
            'author_user_id' => $post->user_id,
            'character_id' => $post->character_id,
            'posted_at' => $post->created_at?->toIso8601String(),
            'excerpt' => Str::limit($post->message, 500),
        ]);

        DB::transaction(function () use ($post, $thread) {
            $post->delete();
            $this->recount($thread);
        });
    }

    /**
     * Shows a post as another character (any character: fixing an import
     * slip, say) or as an account. A character's own posts belong to its
     * owner, so the author login follows unless it's a shared character.
     */
    public function changePostIdentity(User $by, Post $post, ?Character $as, ?User $account, ?string $reason): void
    {
        $before = ['user_id' => $post->user_id, 'character_id' => $post->character_id];

        DB::transaction(function () use ($post, $as, $account) {
            $userId = match (true) {
                $as !== null && ! $as->is_shared && $as->user_id !== null => $as->user_id,
                $as === null && $account !== null => $account->id,
                default => $post->user_id,
            };

            $post->forceFill(['user_id' => $userId])->save();
            $this->writer->changeIdentity($post, $as);
            $thread = $post->thread->refresh();

            if ($thread->first_post_id === $post->id) {
                $thread->forceFill(['user_id' => $userId])->save();
            }

            if ($thread->last_post_id === $post->id) {
                $thread->forceFill(['last_poster_user_id' => $userId])->save();
            }
        });

        $this->log->record($by, 'post.identity', $post, $reason, [
            'before' => $before,
            'after' => ['user_id' => $post->user_id, 'character_id' => $post->character_id],
        ]);
    }

    public function lock(User $by, Thread $thread, bool $closed, ?string $reason = null): void
    {
        $thread->forceFill(['is_closed' => $closed])->save();
        $this->log->record($by, $closed ? 'thread.lock' : 'thread.unlock', $thread, $reason);
    }

    public function pin(User $by, Thread $thread, bool $sticky): void
    {
        $thread->forceFill(['is_sticky' => $sticky])->save();
        $this->log->record($by, $sticky ? 'thread.pin' : 'thread.unpin', $thread);
    }

    public function rename(User $by, Thread $thread, string $subject, ?string $reason): void
    {
        $old = $thread->subject;
        $thread->forceFill(['subject' => $subject])->save();
        $this->log->record($by, 'thread.rename', $thread, $reason, ['from' => $old, 'to' => $subject]);
    }

    public function move(User $by, Thread $thread, Forum $to, ?string $reason): void
    {
        $from = Forum::find($thread->forum_id);

        DB::transaction(function () use ($thread, $to, $from) {
            $thread->forceFill(['forum_id' => $to->id])->save();
            Post::query()->where('thread_id', $thread->id)->update(['forum_id' => $to->id]);
            $this->writer->recountForum($to);

            if ($from !== null) {
                $this->writer->recountForum($from);
            }
        });

        $this->log->record($by, 'thread.move', $thread, $reason, ['from' => $from?->name, 'from_id' => $from?->id, 'to' => $to->name, 'to_id' => $to->id]);
    }

    public function hideThread(User $by, Thread $thread, ?string $reason): void
    {
        $this->setThreadVisibility($thread, Thread::HIDDEN);
        $this->log->record($by, 'thread.hide', $thread, $reason);
    }

    public function restoreThread(User $by, Thread $thread): void
    {
        $this->setThreadVisibility($thread, Thread::VISIBLE);
        $this->log->record($by, 'thread.restore', $thread);
    }

    public function deleteThread(User $by, Thread $thread, ?string $reason): void
    {
        $forum = Forum::find($thread->forum_id);

        $this->log->record($by, 'thread.delete', $thread, $reason, [
            'subject' => $thread->subject,
            'posts' => Post::query()->where('thread_id', $thread->id)->count(),
            'started_at' => $thread->created_at?->toIso8601String(),
        ]);

        DB::transaction(function () use ($thread, $forum) {
            // Threads that were merged into this one now point nowhere.
            Thread::query()->where('moved_to_id', $thread->id)->delete();
            $thread->delete();

            if ($forum !== null) {
                $this->writer->recountForum($forum);
            }
        });
    }

    /**
     * Moves every post of one thread into another; the old thread's
     * address then leads to the one it was merged into.
     */
    public function merge(User $by, Thread $from, Thread $into, ?string $reason): void
    {
        if ($from->id === $into->id) {
            throw ValidationException::withMessages(['into' => 'Pick a different thread to merge into.']);
        }

        DB::transaction(function () use ($from, $into) {
            Post::query()->where('thread_id', $from->id)->update(['thread_id' => $into->id, 'forum_id' => $into->forum_id]);
            DB::table('thread_subscriptions')->where('thread_id', $from->id)
                ->whereNotIn('user_id', DB::table('thread_subscriptions')->where('thread_id', $into->id)->pluck('user_id'))
                ->update(['thread_id' => $into->id]);
            DB::table('thread_subscriptions')->where('thread_id', $from->id)->delete();

            $from->forceFill(['moved_to_id' => $into->id, 'replies' => 0, 'last_post_id' => null, 'first_post_id' => null])->save();
            $this->recount($into);

            if (($forum = Forum::find($from->forum_id)) !== null) {
                $this->writer->recountForum($forum);
            }
        });

        $this->log->record($by, 'thread.merge', $into, $reason, ['from_thread_id' => $from->id, 'from_subject' => $from->subject]);
    }

    /**
     * Splits chosen replies off into a new thread.
     *
     * @param  list<int>  $postIds
     */
    public function split(User $by, Thread $thread, array $postIds, string $subject, Forum $forum, ?string $reason): Thread
    {
        $posts = Post::query()->where('thread_id', $thread->id)->whereIn('id', $postIds)
            ->whereKeyNot((int) $thread->first_post_id)
            ->orderBy('created_at')->orderBy('id')->get();

        if ($posts->isEmpty()) {
            throw ValidationException::withMessages(['posts' => 'Choose at least one reply (not the first post) to split off.']);
        }

        $new = DB::transaction(function () use ($thread, $posts, $subject, $forum) {
            /** @var Post $first */
            $first = $posts->first();
            $new = Thread::create([
                'forum_id' => $forum->id,
                'subject' => $subject,
                'user_id' => $first->user_id,
                'character_id' => $first->character_id,
                'is_nsfw' => $thread->is_nsfw,
                'created_at' => $first->created_at,
                'last_post_at' => $first->created_at,
            ]);

            Post::query()->whereIn('id', $posts->pluck('id'))->update(['thread_id' => $new->id, 'forum_id' => $forum->id]);
            $new->forceFill(['first_post_id' => $first->id])->save();

            $this->recount($thread);
            $this->recount($new);

            return $new;
        });

        $this->log->record($by, 'thread.split', $new, $reason, [
            'from_thread_id' => $thread->id,
            'from_subject' => $thread->subject,
            'post_ids' => $posts->pluck('id')->all(),
        ]);

        return $new;
    }

    private function refuseFirstPost(Post $post, string $what): void
    {
        if ($post->thread->first_post_id === $post->id) {
            throw ValidationException::withMessages(['post' => "The first post stands for the whole thread: {$what} the thread instead."]);
        }
    }

    private function setPostVisibility(Post $post, int $visible): void
    {
        DB::transaction(function () use ($post, $visible) {
            $post->forceFill(['visible' => $visible])->save();
            $this->recount($post->thread);
        });
    }

    private function setThreadVisibility(Thread $thread, int $visible): void
    {
        DB::transaction(function () use ($thread, $visible) {
            $thread->forceFill(['visible' => $visible])->save();

            if (($forum = Forum::find($thread->forum_id)) !== null) {
                $this->writer->recountForum($forum);
            }
        });
    }

    private function recount(Thread $thread): void
    {
        $this->writer->recountThread($thread->refresh());

        if (($forum = Forum::find($thread->forum_id)) !== null) {
            $this->writer->recountForum($forum);
        }
    }
}
