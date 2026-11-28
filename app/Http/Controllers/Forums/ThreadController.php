<?php

namespace App\Http\Controllers\Forums;

use App\Forums\ForumAccess;
use App\Forums\ForumPresenter;
use App\Forums\Identity;
use App\Forums\PostCards;
use App\Forums\PostingIdentity;
use App\Forums\ReadTracker;
use App\Forums\Storylines;
use App\Forums\Subscriptions;
use App\Forums\ThreadVisibility;
use App\Http\Controllers\Controller;
use App\Models\Draft;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;
use App\Notifications\Notifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A thread page, and the links that jump into one: a post's permalink,
 * the first unread post and the last post.
 */
class ThreadController extends Controller
{
    public const PER_PAGE = 20;

    public function __construct(
        private ForumAccess $access,
        private ThreadVisibility $visibility,
    ) {}

    public function show(
        Request $request,
        ForumPresenter $presenter,
        PostCards $cards,
        PostingIdentity $identities,
        ReadTracker $reads,
        Subscriptions $subscriptions,
        int $thread,
        ?string $slug = null,
    ): Response|RedirectResponse {
        $user = $request->user();
        [$model, $forum] = $this->find($request, $thread);

        // MyBB's "Moved:" stubs send readers on to the thread itself.
        if ($model->moved_to_id !== null) {
            return redirect("/forums/t/{$model->moved_to_id}", 301);
        }

        if ($slug !== $model->slug()) {
            return redirect($model->url().($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301);
        }

        $moderates = $this->access->moderatesForum($user, $forum);
        $posts = $this->posts($request, $model, $moderates)->paginate(self::PER_PAGE)->withQueryString();

        if ($posts->currentPage() > $posts->lastPage()) {
            return redirect($model->url().'?page='.$posts->lastPage());
        }

        Thread::query()->whereKey($model->id)->toBase()->increment('views');

        $newest = collect($posts->items())->max('created_at');

        if ($user !== null && $newest !== null) {
            $reads->markThreadRead($user, $model, $newest);
            // Reading the thread clears its "new replies" notification.
            app(Notifier::class)->readThread($user, $model);
        }

        $canReply = $this->access->canPost($user, $forum) && (! $model->is_closed || $moderates);

        return Inertia::render('forums/Thread', [
            'thread' => [
                'id' => $model->id,
                'subject' => $model->subject,
                'url' => $model->url(),
                'kind' => $forum->kind->value,
                'isClosed' => $model->is_closed,
                'isSticky' => $model->is_sticky,
                'isNsfw' => $model->is_nsfw,
                'canToggleNsfw' => $user !== null && $user->isApproved() && ($model->user_id === $user->id || $moderates),
                'readerSeesNsfw' => $this->visibility->canSeeNsfw($user),
                'startedBy' => Identity::name($model->user, $model->character),
                'subscribed' => $user ? $subscriptions->isSubscribed($user, $model) : null,
                'isHidden' => $model->visible === Thread::HIDDEN,
                'canReport' => $user !== null && $user->isApproved(),
                'isComplete' => $model->is_complete,
                'isSceneClosed' => $model->is_scene_closed,
                'canEditStory' => app(Storylines::class)->canEdit($user, $model),
                'links' => app(Storylines::class)->linksFor($user, $model),
            ],
            // Moderators of this forum get the thread and post tools.
            'moderation' => $moderates ? [
                'forums' => $this->access->all()
                    ->filter(fn (Forum $f) => ! $f->isCategory() && $this->access->moderatesForum($user, $f))
                    ->map(fn (Forum $f) => ['id' => $f->id, 'name' => str_repeat('— ', count($f->ancestorIds())).$f->name])
                    ->values()->all(),
            ] : null,
            'forum' => ['id' => $forum->id, 'name' => $forum->name, 'url' => $forum->url()],
            'breadcrumb' => [...$presenter->breadcrumb($forum), ['id' => $forum->id, 'name' => $forum->name, 'url' => $forum->url()]],
            'posts' => $cards->cards($request, $model, $posts->getCollection(), ($posts->currentPage() - 1) * self::PER_PAGE + 1),
            'pagination' => [
                'current' => $posts->currentPage(),
                'last' => $posts->lastPage(),
                'total' => $posts->total(),
            ],
            'reply' => $canReply && $user !== null ? [
                'identities' => $identities->options($user, forum: $forum),
                'default' => $identities->default($user, $forum, $model),
                'draft' => Draft::forPage($user, "thread:{$model->id}"),
                'allowsNsfw' => true,
                'ownIdentities' => $identities->options($user, includeShared: false),
            ] : null,
            'ownIdentities' => $user?->isApproved() ? $identities->options($user, includeShared: false) : [],
        ]);
    }

    /**
     * /forums/p/{post}: the page of its thread that holds the post.
     */
    public function post(Request $request, int $post): RedirectResponse
    {
        $model = Post::query()->visible()->findOrFail($post);
        [$thread] = $this->find($request, $model->thread_id);

        return redirect($this->pageUrl($request, $thread, $model));
    }

    /**
     * The first post the member hasn't read, or the last one.
     */
    public function firstUnread(Request $request, ReadTracker $reads, int $thread): RedirectResponse
    {
        $user = $request->user();
        [$model] = $this->find($request, $thread);

        if ($user === null) {
            return redirect($model->url());
        }

        $mark = $reads->forumMark($user, $model->forum_id);
        $read = DB::table('thread_reads')->where('user_id', $user->id)->where('thread_id', $model->id)->value('read_at');

        if ($read !== null && Carbon::parse($read)->greaterThan($mark)) {
            $mark = Carbon::parse($read);
        }

        $first = $this->posts($request, $model)->where('posts.created_at', '>', $mark)->first();

        return $first !== null ? redirect($this->pageUrl($request, $model, $first)) : $this->last($request, $thread);
    }

    public function last(Request $request, int $thread): RedirectResponse
    {
        [$model] = $this->find($request, $thread);
        $last = $this->posts($request, $model)->reorder()->orderByDesc('posts.created_at')->orderByDesc('posts.id')->first();

        return redirect($last !== null ? $this->pageUrl($request, $model, $last) : $model->url());
    }

    /**
     * @return array{0: Thread, 1: Forum}
     */
    private function find(Request $request, int $thread): array
    {
        $model = Thread::query()->with(['user', 'character'])->find($thread);
        $forum = $model ? $this->access->find($model->forum_id) : null;

        // A bio thread now lives on its character (an NPC bio on its wiki page).
        if ($model?->redirect_to !== null && ($forum === null || ! $this->access->canView($request->user(), $forum))) {
            throw new HttpResponseException(redirect($model->redirect_to, 301));
        }

        abort_if(
            $model === null || $forum === null
            || ! $this->access->canView($request->user(), $forum)
            || ! $this->visibility->canSeeThread($request->user(), $model, $this->access->moderatesForum($request->user(), $forum)),
            404,
        );

        return [$model, $forum];
    }

    /**
     * @return Builder<Post>
     */
    private function posts(Request $request, Thread $thread, bool $withHidden = false): Builder
    {
        // Hidden posts stay visible to moderators, marked as hidden.
        return Post::query()->whereIn('posts.visible', $withHidden ? [Post::VISIBLE, Post::HIDDEN] : [Post::VISIBLE])
            ->where('thread_id', $thread->id)
            ->orderBy('posts.created_at')->orderBy('posts.id');
    }

    private function pageUrl(Request $request, Thread $thread, Post $post): string
    {
        $before = $this->posts($request, $thread)
            ->where(fn (Builder $query) => $query
                ->where('posts.created_at', '<', $post->created_at)
                ->orWhere(fn (Builder $query) => $query->where('posts.created_at', $post->created_at)->where('posts.id', '<', $post->id)))
            ->count();

        $page = intdiv($before, self::PER_PAGE) + 1;

        return $thread->url().($page > 1 ? "?page={$page}" : '')."#pid{$post->id}";
    }
}
