<?php

namespace App\Http\Controllers\Forums;

use App\Forums\ForumAccess;
use App\Forums\ForumPresenter;
use App\Forums\ForumRows;
use App\Forums\ThreadRows;
use App\Forums\ThreadVisibility;
use App\Http\Controllers\Controller;
use App\Models\Forum;
use App\Models\Thread;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One forum (or category): its sub-forums and threads, pinned first, then
 * by latest post.
 */
class ForumController extends Controller
{
    public const PER_PAGE = 25;

    public function show(
        Request $request,
        ForumAccess $access,
        ForumPresenter $presenter,
        ForumRows $rows,
        ThreadRows $threadRows,
        ThreadVisibility $visibility,
        int $forum,
        ?string $slug = null,
    ): Response|RedirectResponse {
        $user = $request->user();
        $model = $access->find($forum) ?? Forum::find($forum);

        abort_if($model === null || ! $access->canView($user, $model), 404);

        if ($slug !== $model->slug) {
            return redirect($model->url().($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301);
        }

        $subforums = $access->visibleChildren($user, $model)
            ->map(fn (Forum $child) => $presenter->row($user, $child))
            ->all();

        // Thread tags filter: complete, closed (to new characters), or open.
        $tag = in_array($request->query('tag'), ['complete', 'closed', 'open'], true) ? (string) $request->query('tag') : null;

        $threads = $visibility->limitThreads(Thread::query()->where('forum_id', $model->id), $user, $access->moderatesForum($user, $model))
            ->when($tag === 'complete', fn ($query) => $query->where('is_complete', true))
            ->when($tag === 'closed', fn ($query) => $query->where('is_scene_closed', true))
            ->when($tag === 'open', fn ($query) => $query->where('is_complete', false)->where('is_scene_closed', false))
            ->orderByDesc('is_sticky')
            ->orderByDesc('last_post_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('forums/Forum', [
            'forum' => [
                'id' => $model->id,
                'name' => $model->name,
                'url' => $model->url(),
                'description' => $model->description,
                'kind' => $model->kind->value,
                'isCategory' => $model->isCategory(),
                'isOpen' => $model->is_open,
                'canPost' => $access->canPost($user, $model),
            ],
            'breadcrumb' => $presenter->breadcrumb($model),
            'subforums' => $rows->finish($user, $subforums),
            'threads' => $threadRows->rows($user, $threads->getCollection()),
            'pagination' => ['current' => $threads->currentPage(), 'last' => $threads->lastPage(), 'total' => $threads->total()],
            'tag' => $tag,
        ]);
    }
}
