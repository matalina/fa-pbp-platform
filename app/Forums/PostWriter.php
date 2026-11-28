<?php

namespace App\Forums;

use App\Events\PostEdited;
use App\Events\PostPublished;
use App\Formatting\AttachmentRenderer;
use App\Formatting\PostFormatter;
use App\Mentions\Mentions;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Post;
use App\Models\PostRevision;
use App\Models\Thread;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Writes threads and posts and keeps the MyBB-style counters (replies,
 * last post, forum thread and post counts) in step.
 */
class PostWriter
{
    public function __construct(private Subscriptions $subscriptions, private PostFormatter $formatter, private Mentions $mentions) {}

    /**
     * @param  array{nsfw?: bool, past_life_id?: int|null}  $options
     */
    public function startThread(User $user, Forum $forum, string $subject, string $message, ?Character $as, array $options = []): Thread
    {
        return DB::transaction(function () use ($user, $forum, $subject, $message, $as, $options) {
            $thread = Thread::create([
                'forum_id' => $forum->id,
                'subject' => $subject,
                'user_id' => $user->id,
                'character_id' => $as?->id,
                'is_nsfw' => (bool) ($options['nsfw'] ?? false),
                'last_post_at' => now(),
            ]);

            // Ticking the thread marks the whole thread, not its first post.
            $post = $this->addPost($user, $thread, $message, $as, [...$options, 'nsfw' => false]);
            $thread->forceFill(['first_post_id' => $post->id])->save();

            return $thread;
        });
    }

    /**
     * @param  array{nsfw?: bool, past_life_id?: int|null}  $options
     */
    public function reply(User $user, Thread $thread, string $message, ?Character $as, array $options = []): Post
    {
        return DB::transaction(fn () => $this->addPost($user, $thread, $message, $as, $options));
    }

    /**
     * Edits a post, keeping the version it replaces (edit history is
     * public). Moderators give a reason, shown under the post.
     */
    public function edit(User $editor, Post $post, string $message, ?string $subject = null, ?string $reason = null, bool $byModerator = false): void
    {
        $message = $this->mentions->normalise($message);
        $before = $this->mentions->inXml($post->parsed);

        DB::transaction(function () use ($editor, $post, $message, $subject, $reason, $byModerator) {
            $isFirst = $post->thread->first_post_id === $post->id;

            if ($message !== $post->message || ($isFirst && $subject !== null && $subject !== $post->thread->subject)) {
                PostRevision::create([
                    'post_id' => $post->id,
                    'subject' => $isFirst ? $post->thread->subject : null,
                    'message' => $post->message,
                    'format' => $post->format,
                    'edited_by' => $editor->id,
                    'reason' => $reason,
                    'by_moderator' => $byModerator,
                ]);
            }

            $post->forceFill([
                'message' => $message,
                'parsed' => $this->formatter->parse($message, $post->format),
                'edited_at' => now(),
                'edited_by' => $editor->id,
                'edit_reason' => $reason,
                'edited_by_moderator' => $byModerator,
            ])->save();

            $this->attachUploads($post);

            if ($subject !== null && $post->thread->first_post_id === $post->id) {
                $post->thread->forceFill(['subject' => $subject])->save();
            }
        });

        // Someone newly @mentioned by the edit hears about it.
        PostEdited::dispatch($post->id, $before);
    }

    /**
     * Changes who a post shows as. Thread starter and last-poster details
     * follow when the post is the first or the last one.
     */
    public function changeIdentity(Post $post, ?Character $as): void
    {
        DB::transaction(function () use ($post, $as) {
            $post->forceFill(['character_id' => $as?->id])->save();
            $thread = $post->thread;

            if ($thread->first_post_id === $post->id) {
                $thread->character_id = $as?->id;
            }

            if ($thread->last_post_id === $post->id) {
                $thread->last_poster_character_id = $as?->id;
            }

            $thread->save();
        });
    }

    /**
     * Recounts a thread from its visible posts.
     */
    public function recountThread(Thread $thread): void
    {
        $posts = Post::query()->where('thread_id', $thread->id)->visible();
        $first = (clone $posts)->orderBy('created_at')->orderBy('id')->first(['id', 'user_id', 'character_id', 'created_at']);
        $last = (clone $posts)->orderByDesc('created_at')->orderByDesc('id')->first(['id', 'user_id', 'character_id', 'created_at']);

        $thread->forceFill([
            'first_post_id' => $first->id ?? $thread->first_post_id,
            'last_post_id' => $last?->id,
            'last_post_at' => $last->created_at ?? $thread->created_at,
            'last_poster_user_id' => $last?->user_id,
            'last_poster_character_id' => $last?->character_id,
            'replies' => max(0, (clone $posts)->count() - 1),
        ])->save();
    }

    /**
     * Recounts a forum's own threads and posts (sub-forums keep their own).
     */
    public function recountForum(Forum $forum): void
    {
        $threads = Thread::query()->where('forum_id', $forum->id)->visible()->whereNull('moved_to_id');
        $last = (clone $threads)->whereNotNull('last_post_at')->orderByDesc('last_post_at')->first(['last_post_id', 'last_post_at']);

        $forum->forceFill([
            'threads' => (clone $threads)->count(),
            'posts' => Post::query()->visible()->where('posts.forum_id', $forum->id)
                ->join('threads', 'threads.id', '=', 'posts.thread_id')->where('threads.visible', Thread::VISIBLE)->count(),
            'last_post_id' => $last?->last_post_id,
            'last_post_at' => $last?->last_post_at,
        ])->saveQuietly();
    }

    /**
     * Files a post places with [attachment=N] are recorded as its attachments.
     */
    private function attachUploads(Post $post): void
    {
        $ids = Upload::query()->whereIn('id', AttachmentRenderer::referencedIds($post->message))->pluck('id');

        DB::table('post_uploads')->insertOrIgnore(
            $ids->map(fn ($id) => ['post_id' => $post->id, 'upload_id' => $id])->all(),
        );
    }

    /**
     * @param  array{nsfw?: bool, past_life_id?: int|null}  $options
     */
    private function addPost(User $user, Thread $thread, string $message, ?Character $as, array $options): Post
    {
        // @Exact Name becomes a mention saved by id.
        $message = $this->mentions->normalise($message);
        $isFirst = $thread->first_post_id === null;

        $post = Post::create([
            'thread_id' => $thread->id,
            'forum_id' => $thread->forum_id,
            'reply_to' => $isFirst ? null : $thread->first_post_id,
            'subject' => $isFirst ? $thread->subject : null,
            'user_id' => $user->id,
            'character_id' => $as?->id,
            'past_life_id' => $options['past_life_id'] ?? null,
            'is_nsfw' => (bool) ($options['nsfw'] ?? false),
            'message' => $message,
            'parsed' => $this->formatter->parse($message, Post::FORMAT_MIXED),
            'format' => Post::FORMAT_MIXED,
        ]);

        $thread->forceFill([
            'last_post_id' => $post->id,
            'last_post_at' => $post->created_at,
            'last_poster_user_id' => $user->id,
            'last_poster_character_id' => $as?->id,
            'replies' => $isFirst ? 0 : $thread->replies + 1,
        ])->save();

        Forum::query()->whereKey($thread->forum_id)->update([
            'threads' => DB::raw('threads + '.($isFirst ? 1 : 0)),
            'posts' => DB::raw('posts + 1'),
            'last_post_id' => $post->id,
            'last_post_at' => $post->created_at,
        ]);

        $this->attachUploads($post);

        // Writing a post means you've read the thread up to it.
        app(ReadTracker::class)->markThreadRead($user, $thread, $post->created_at);
        $this->subscriptions->afterPosting($user, $thread);

        // Notifications, live alerts and Discord (queued, after the save commits).
        PostPublished::dispatch($post->id, $isFirst);

        return $post;
    }
}
