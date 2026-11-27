<?php

namespace App\Http\Controllers\Forums;

use App\Forums\ForumAccess;
use App\Forums\ReadTracker;
use App\Forums\Subscriptions;
use App\Forums\ThreadRows;
use App\Forums\ThreadVisibility;
use App\Http\Controllers\Controller;
use App\Models\Thread;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The standard views (New posts since your last visit, Today's posts),
 * Mark all read, and the thread subscription toggle.
 */
class ThreadListController extends Controller
{
    public const PER_PAGE = 25;

    public function __construct(
        private ForumAccess $access,
        private ThreadVisibility $visibility,
        private ThreadRows $rows,
    ) {}

    public function newPosts(Request $request, ReadTracker $reads): Response
    {
        $user = $request->user();
        // Since the last visit, but never before everything was last marked read.
        $baseline = $reads->baseline($user);
        $since = $user->last_visit_at !== null && $user->last_visit_at->greaterThan($baseline) ? $user->last_visit_at : $baseline;

        return $this->listing($request, 'New posts', 'Threads with posts since your last visit.', $since, 'new');
    }

    public function today(Request $request): Response
    {
        return $this->listing($request, 'Today’s posts', 'Threads with posts in the last 24 hours.', now()->subDay(), 'today');
    }

    public function markAllRead(Request $request, ReadTracker $reads): RedirectResponse
    {
        $reads->markAllRead($request->user());
        $request->user()->forceFill(['last_visit_at' => now()])->save();

        return back();
    }

    public function markForumRead(Request $request, ReadTracker $reads, int $forum): RedirectResponse
    {
        $model = $this->access->find($forum);
        abort_if($model === null || ! $this->access->canView($request->user(), $model), 404);

        $reads->markForumsRead($request->user(), $this->access->withDescendants($model));

        return back();
    }

    public function subscribe(Request $request, Subscriptions $subscriptions, int $thread): RedirectResponse
    {
        $model = Thread::query()->findOrFail($thread);
        $forum = $this->access->find($model->forum_id);
        abort_if($forum === null || ! $this->access->canView($request->user(), $forum)
            || ! $this->visibility->canSeeThread($request->user(), $model), 404);

        $data = $request->validate(['subscribed' => ['required', 'boolean']]);
        $subscriptions->set($request->user(), $model, (bool) $data['subscribed']);

        return back();
    }

    private function listing(Request $request, string $title, string $description, Carbon|\DateTimeInterface $since, string $view): Response
    {
        $user = $request->user();

        $query = Thread::query()
            ->whereIn('forum_id', $this->access->visibleIds($user))
            ->where('last_post_at', '>', $since)
            ->orderByDesc('last_post_at');

        $threads = $this->visibility->limitThreads($query, $user)
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('forums/ThreadList', [
            'view' => $view,
            'title' => $title,
            'description' => $description,
            'since' => Carbon::instance($since)->toIso8601String(),
            'threads' => $this->rows->rows($user, $threads->getCollection(), withForum: true),
            'pagination' => ['current' => $threads->currentPage(), 'last' => $threads->lastPage(), 'total' => $threads->total()],
        ]);
    }
}
