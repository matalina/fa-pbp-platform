<?php

namespace App\Http\Controllers\Moderation;

use App\Forums\ForumAccess;
use App\Http\Controllers\Controller;
use App\Models\Forum;
use App\Models\Group;
use App\Moderation\ModerationLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Which groups moderate which forums. Staff moderate everywhere already;
 * a group given a forum also moderates the forums below it.
 */
class ForumModeratorController extends Controller
{
    public function index(ForumAccess $access): Response
    {
        $assigned = DB::table('forum_moderators')->get()->groupBy('forum_id')
            ->map(fn ($rows) => $rows->pluck('group_id')->map(fn ($id) => (int) $id)->values()->all());

        return Inertia::render('moderation/ForumModerators', [
            'forums' => $access->all()->map(fn (Forum $f) => [
                'id' => $f->id,
                'name' => $f->name,
                'depth' => count($f->ancestorIds()),
                'isCategory' => $f->isCategory(),
                'groups' => $assigned[$f->id] ?? [],
            ])->values()->all(),
            'groups' => Group::query()->where('slug', '!=', Group::STAFF)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Group $g) => ['id' => $g->id, 'name' => $g->name])->all(),
        ]);
    }

    public function update(Request $request, ModerationLog $log, Forum $forum): RedirectResponse
    {
        $data = $request->validate([
            'groups' => ['array'],
            'groups.*' => ['integer', 'exists:groups,id'],
        ]);

        $groups = array_values(array_unique(array_map('intval', $data['groups'] ?? [])));
        $before = DB::table('forum_moderators')->where('forum_id', $forum->id)->pluck('group_id')->map(fn ($id) => (int) $id)->all();

        DB::transaction(function () use ($forum, $groups) {
            DB::table('forum_moderators')->where('forum_id', $forum->id)->delete();
            DB::table('forum_moderators')->insert(array_map(fn (int $id) => ['forum_id' => $forum->id, 'group_id' => $id], $groups));
        });

        $log->record($request->user(), 'moderators.update', null, null, ['forum_id' => $forum->id, 'forum' => $forum->name, 'before' => $before, 'after' => $groups]);

        return back();
    }
}
