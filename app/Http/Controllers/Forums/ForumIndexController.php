<?php

namespace App\Http\Controllers\Forums;

use App\Forums\ForumAccess;
use App\Forums\ForumPresenter;
use App\Forums\ForumRows;
use App\Http\Controllers\Controller;
use App\Models\Forum;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The forum index: each visible category with its visible forums.
 */
class ForumIndexController extends Controller
{
    public function __invoke(Request $request, ForumAccess $access, ForumPresenter $presenter, ForumRows $rows): Response
    {
        $user = $request->user();

        $categories = $access->visibleChildren($user, null)
            ->map(function (Forum $top) use ($access, $presenter, $user) {
                // A top-level forum outside any category shows as its own section.
                $forums = $top->isCategory() ? $access->visibleChildren($user, $top) : collect([$top]);

                return [
                    'id' => $top->id,
                    'name' => $top->name,
                    'url' => $top->url(),
                    'kind' => $top->kind->value,
                    'forums' => $forums->map(fn (Forum $forum) => $presenter->row($user, $forum))->all(),
                ];
            })
            ->filter(fn (array $category) => $category['forums'] !== [])
            ->values()
            ->all();

        return Inertia::render('forums/Index', [
            'categories' => $rows->finishCategories($user, $categories),
        ]);
    }
}
