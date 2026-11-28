<?php

namespace App\Search\Areas;

use App\Formatting\NsfwQuotes;
use App\Forums\ForumAccess;
use App\Forums\Identity;
use App\Forums\ThreadVisibility;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Search\Excerpt;
use App\Search\SearchArea;
use App\Search\SearchQuery;
use App\Search\SearchResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Forum posts and thread titles. A post is found by its text; a thread's
 * title finds its first post. Only posts the viewer could read: forums
 * they can view, shown (not hidden or moved) posts and threads, and no
 * NSFW for under-18s, members without a birthdate or visitors.
 */
class ForumSearch implements SearchArea
{
    public function __construct(private ForumAccess $access, private ThreadVisibility $visibility) {}

    public function key(): string
    {
        return 'forums';
    }

    public function label(): string
    {
        return 'Forums';
    }

    public function availableTo(?User $viewer): bool
    {
        return true;
    }

    public function search(SearchQuery $query, ?User $viewer, int $perPage, int $page): LengthAwarePaginator
    {
        $forums = $this->access->visibleIds($viewer);

        if ($query->forumId !== null) {
            $forum = $this->access->find($query->forumId);
            $forums = $forum === null ? [] : array_values(array_intersect($forums, $this->access->withDescendants($forum)));
        }

        $posts = Post::query()
            ->select('posts.*')
            ->join('threads', 'threads.id', '=', 'posts.thread_id')
            ->whereIn('posts.forum_id', $forums)
            ->where('posts.visible', Post::VISIBLE)
            ->where('threads.visible', Thread::VISIBLE)
            ->whereNull('threads.moved_to_id')
            ->where(function (Builder $where) use ($query) {
                $where->where(fn (Builder $text) => $query->match($text, ['posts.message']))
                    ->orWhere(fn (Builder $title) => $title->whereColumn('threads.first_post_id', 'posts.id')
                        ->where(fn (Builder $subject) => $query->match($subject, ['threads.subject'])));
            })
            ->with(['thread', 'user', 'character'])
            ->orderByDesc('posts.created_at')->orderByDesc('posts.id');

        if (! $this->visibility->canSeeNsfw($viewer)) {
            $posts->where('threads.is_nsfw', false)->where('posts.is_nsfw', false);
        }

        if ($query->by !== null) {
            $query->by['kind'] === 'c'
                ? $posts->where('posts.character_id', $query->by['id'])
                // Posted as the account itself (not as one of its characters).
                : $posts->where('posts.user_id', $query->by['id'])->whereNull('posts.character_id');
        }

        if ($query->from !== null) {
            $posts->where('posts.created_at', '>=', $query->from->copy()->startOfDay());
        }

        if ($query->to !== null) {
            $posts->where('posts.created_at', '<=', $query->to->copy()->endOfDay());
        }

        $terms = [...$query->words(), ...$query->phrases()];
        $adult = $this->visibility->canSeeNsfw($viewer);
        $quotes = app(NsfwQuotes::class);

        return $posts->paginate($perPage, ['*'], 'page', $page)->through(fn (Post $post) => new SearchResult(
            title: $post->thread->subject,
            url: $post->url(),
            // Quotes of NSFW posts stay out of the excerpt for those who can't see them.
            excerpt: Excerpt::make($adult ? $post->message : $quotes->stripFromSource($post->message), $terms),
            meta: [
                Identity::name($post->user, $post->character, $post->author_name),
                $this->access->find($post->forum_id)?->name,
                $post->thread->first_post_id === $post->id ? 'First post' : null,
            ],
            at: $post->created_at?->toIso8601String(),
        ));
    }
}
