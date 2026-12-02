<?php

namespace App\Http\Controllers\Site;

use App\Enums\ForumKind;
use App\Forums\ForumAccess;
use App\Forums\ThreadVisibility;
use App\Http\Controllers\Controller;
use App\Models\Forum;
use App\Models\Thread;
use App\Models\ThreadSummary;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Story: every in-character thread the visitor can see, in the order
 * it began, forward or reverse. It replaces story.thefirstage.org/the-story.
 */
class StoryController extends Controller
{
    public const PER_PAGE = 100;

    public function __invoke(Request $request, ForumAccess $access, ThreadVisibility $visibility): Response
    {
        $user = $request->user();
        $reverse = $request->query('order') === 'reverse';
        $ic = $access->all()->filter(fn (Forum $f) => ! $f->isCategory() && $f->kind === ForumKind::Ic)->keys()->all();
        $forums = array_values(array_intersect($ic, $access->visibleIds($user)));

        $threads = $visibility->limitThreads(Thread::query(), $user)
            ->whereIn('threads.forum_id', $forums)
            ->whereNull('moved_to_id')
            ->where('is_sticky', false)
            ->orderBy('threads.created_at', $reverse ? 'desc' : 'asc')
            ->orderBy('threads.id', $reverse ? 'desc' : 'asc')
            ->paginate(self::PER_PAGE, ['threads.id', 'threads.forum_id', 'threads.subject', 'threads.created_at', 'threads.last_post_at', 'threads.replies'])
            ->withQueryString();

        $ids = collect($threads->items())->pluck('id');
        $summaries = ThreadSummary::eventsFor($ids);
        $people = ThreadSummary::peopleFor($ids);

        return Inertia::render('site/Story', [
            'threads' => collect($threads->items())->map(fn (Thread $t) => [
                'id' => $t->id,
                'subject' => $t->subject,
                'url' => $t->url(),
                'forum' => ($f = $access->find($t->forum_id)) ? ['name' => $f->name, 'url' => $f->url()] : null,
                'startedAt' => $t->created_at?->toIso8601String(),
                'lastAt' => $t->last_post_at?->toIso8601String(),
                'posts' => $t->replies + 1,
                'summary' => $summaries[$t->id] ?? null,
                'people' => $people[$t->id] ?? [],
            ])->all(),
            'order' => $reverse ? 'reverse' : 'forward',
            'pagination' => ['current' => $threads->currentPage(), 'last' => $threads->lastPage(), 'total' => $threads->total()],
        ]);
    }
}
