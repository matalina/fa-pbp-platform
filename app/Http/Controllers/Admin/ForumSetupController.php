<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ForumAccessLevel;
use App\Enums\ForumKind;
use App\Enums\ForumType;
use App\Forums\PostWriter;
use App\Http\Controllers\Controller;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Post;
use App\Models\Thread;
use App\Moderation\ModerationLog;
use App\Support\SiteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Forum setup, like MyBB's: categories at the top, forums and sub-forums
 * under them as deep as needed, reordered with up and down, each with its
 * name, description, IC or OOC type, who can view and who can post. A
 * forum can be closed to new posts, or deleted once its threads have
 * moved elsewhere. Moderators are chosen on the Forum moderators page.
 */
class ForumSetupController extends Controller
{
    public function index(): Response
    {
        $forums = Forum::query()->orderBy('disporder')->orderBy('id')->get();

        return Inertia::render('admin/Forums', [
            'tree' => $this->tree($forums, null, 0),
        ]);
    }

    public function create(Request $request): Response
    {
        $parent = $request->integer('parent') ?: null;

        return $this->form(new Forum([
            'parent_id' => $parent,
            'type' => $parent ? ForumType::Forum : ForumType::Category,
            'kind' => ForumKind::Ooc,
            'view_access' => ForumAccessLevel::Everyone,
            'post_access' => ForumAccessLevel::Members,
            'is_open' => true,
            'is_active' => true,
        ]));
    }

    public function edit(Forum $forum): Response
    {
        return $this->form($forum);
    }

    public function store(Request $request, ModerationLog $log): RedirectResponse
    {
        $data = $this->validated($request, null);
        $forum = new Forum;
        $forum->forceFill([
            ...$this->attributes($data, null),
            'disporder' => (int) Forum::query()->where('parent_id', $data['parent_id'] ?? null)->max('disporder') + 1,
        ])->save();
        $this->syncGroups($forum, $data);

        $log->record($request->user(), 'forum.create', null, null, ['forum' => $forum->name, 'forum_id' => $forum->id]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Created {$forum->name}."]);

        return to_route('admin.forums');
    }

    public function update(Request $request, Forum $forum, ModerationLog $log): RedirectResponse
    {
        $data = $this->validated($request, $forum);
        $movedParent = (int) ($data['parent_id'] ?? 0) !== (int) $forum->parent_id;
        $forum->forceFill($this->attributes($data, $forum));

        if ($movedParent) {
            $forum->disporder = (int) Forum::query()->where('parent_id', $data['parent_id'] ?? null)->max('disporder') + 1;
        }

        $forum->save();
        $this->syncGroups($forum, $data);

        // Sub-forums' parent lists follow a move.
        if ($movedParent) {
            $this->rebuildParentlists($forum);
        }

        $log->record($request->user(), 'forum.update', null, null, ['forum' => $forum->name, 'forum_id' => $forum->id]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Saved {$forum->name}."]);

        return to_route('admin.forums');
    }

    /**
     * Moves a forum one place up or down among its siblings.
     */
    public function move(Request $request, Forum $forum): RedirectResponse
    {
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $siblings = Forum::query()->where('parent_id', $forum->parent_id)->orderBy('disporder')->orderBy('id')->get()->values();
        $at = $siblings->search(fn (Forum $f) => $f->id === $forum->id);
        $to = $data['direction'] === 'up' ? $at - 1 : $at + 1;

        if ($at === false || ! isset($siblings[$to])) {
            return back();
        }

        $order = $siblings->all();
        [$order[$at], $order[$to]] = [$order[$to], $order[$at]];

        DB::transaction(function () use ($order) {
            foreach (array_values($order) as $i => $f) {
                Forum::query()->whereKey($f->id)->update(['disporder' => $i + 1]);
            }
        });

        return back();
    }

    /**
     * Deletes a forum after moving its threads into another one. A forum
     * with sub-forums must have them moved first.
     */
    public function destroy(Request $request, Forum $forum, ModerationLog $log, PostWriter $writer, SiteSettings $settings): RedirectResponse
    {
        if (Forum::query()->where('parent_id', $forum->id)->exists()) {
            return back()->withErrors(['target' => 'Move or delete its sub-forums first.']);
        }

        if ($forum->id === $settings->currentEventsForumId()) {
            return back()->withErrors(['target' => 'This is the Current Events forum. Choose another in Site settings first.']);
        }

        $hasThreads = Thread::query()->where('forum_id', $forum->id)->exists();
        $data = $request->validate([
            'target' => [$hasThreads ? 'required' : 'nullable', 'integer', Rule::exists('forums', 'id')->where('type', ForumType::Forum->value), Rule::notIn([$forum->id])],
        ], ['target.required' => 'Choose the forum its threads move to.']);

        $target = isset($data['target']) ? Forum::query()->find((int) $data['target']) : null;
        $moved = 0;

        DB::transaction(function () use ($forum, $target, &$moved) {
            if ($target !== null) {
                $moved = Thread::query()->where('forum_id', $forum->id)->update(['forum_id' => $target->id]);
                Post::query()->where('forum_id', $forum->id)->update(['forum_id' => $target->id]);
            }

            $forum->delete();
        });

        if ($target !== null) {
            $writer->recountForum($target);
        }

        $log->record($request->user(), 'forum.delete', null, null, ['forum' => $forum->name, 'forum_id' => $forum->id, 'threads_moved' => $moved, 'to' => $target?->name]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Deleted {$forum->name}".($moved ? " and moved {$moved} threads to {$target?->name}." : '.')]);

        return to_route('admin.forums');
    }

    private function form(Forum $forum): Response
    {
        $all = Forum::query()->orderBy('disporder')->orderBy('id')->get();
        $below = $forum->exists ? $this->descendantIds($all, $forum->id) : [];

        return Inertia::render('admin/ForumEdit', [
            'forum' => [
                'id' => $forum->exists ? $forum->id : null,
                'parent_id' => $forum->parent_id,
                'type' => $forum->type->value,
                'kind' => $forum->kind->value,
                'name' => (string) $forum->name,
                'description' => (string) $forum->description,
                'view_access' => $forum->view_access->value,
                'post_access' => $forum->post_access->value,
                'is_open' => (bool) $forum->is_open,
                'allows_past_lives' => (bool) $forum->allows_past_lives,
                'is_archived' => (bool) $forum->is_archived,
                'threads' => $forum->exists ? (int) Thread::query()->where('forum_id', $forum->id)->count() : 0,
                'hasChildren' => $forum->exists && $all->contains('parent_id', $forum->id),
                'groups' => $forum->exists ? $forum->groups()->get()->map(fn (Group $g) => [
                    'id' => $g->id,
                    'view' => (bool) $g->getRelationValue('pivot')->can_view,
                    'post' => (bool) $g->getRelationValue('pivot')->can_post,
                ])->all() : [],
                'url' => $forum->exists ? $forum->url() : null,
            ],
            // Where it can go: anywhere but itself and below itself.
            'parents' => $this->flat($all->reject(fn (Forum $f) => $f->id === $forum->id || in_array($f->id, $below, true))),
            // Where its threads can go if it is deleted.
            'targets' => $this->flat($all)->filter(fn (array $f) => $f['type'] === 'forum' && $f['id'] !== $forum->id)->values()->all(),
            'groups' => Group::query()->orderBy('name')->get(['id', 'name'])->map(fn (Group $g) => ['id' => $g->id, 'name' => $g->name])->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Forum $forum): array
    {
        $levels = array_map(fn (ForumAccessLevel $l) => $l->value, ForumAccessLevel::cases());

        return $request->validate([
            'type' => ['required', Rule::enum(ForumType::class)],
            'parent_id' => ['nullable', 'required_if:type,forum', 'integer', Rule::exists('forums', 'id')],
            'kind' => ['required', Rule::enum(ForumKind::class)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'view_access' => ['required', Rule::in($levels)],
            'post_access' => ['required', Rule::in(array_diff($levels, ['everyone']))],
            'is_open' => ['boolean'],
            'allows_past_lives' => ['boolean'],
            'is_archived' => ['boolean'],
            'groups' => ['nullable', 'array'],
            'groups.*.id' => ['required', 'integer', Rule::exists('groups', 'id')],
            'groups.*.view' => ['boolean'],
            'groups.*.post' => ['boolean'],
        ], ['parent_id.required_if' => 'A forum sits under a category or another forum.'], ['parent_id' => 'parent']);
    }

    /**
     * Checked after the rules: a forum can't move under itself.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?Forum $forum): array
    {
        $parent = $data['type'] === ForumType::Category->value ? null : ($data['parent_id'] ?? null);

        if ($forum !== null && $parent !== null) {
            $all = Forum::query()->get(['id', 'parent_id']);
            abort_if((int) $parent === $forum->id || in_array((int) $parent, $this->descendantIds($all, $forum->id), true), 422, 'A forum can’t go under itself.');
        }

        return [
            'parent_id' => $parent,
            'type' => $data['type'],
            'kind' => $data['kind'],
            'name' => trim((string) $data['name']),
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'view_access' => $data['view_access'],
            'post_access' => $data['post_access'],
            'is_open' => (bool) ($data['is_open'] ?? true),
            'allows_past_lives' => (bool) ($data['allows_past_lives'] ?? false),
            'is_archived' => (bool) ($data['is_archived'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncGroups(Forum $forum, array $data): void
    {
        $groups = collect((array) ($data['groups'] ?? []))->filter(fn (array $g) => ($g['view'] ?? false) || ($g['post'] ?? false))
            ->mapWithKeys(fn (array $g) => [(int) $g['id'] => ['can_view' => (bool) ($g['view'] ?? false) || (bool) ($g['post'] ?? false), 'can_post' => (bool) ($g['post'] ?? false)]]);

        $forum->groups()->sync($groups->all());
    }

    private function rebuildParentlists(Forum $forum): void
    {
        foreach (Forum::query()->where('parent_id', $forum->id)->get() as $child) {
            $child->parentlist = $child->buildParentlist();
            $child->saveQuietly();
            $this->rebuildParentlists($child);
        }
    }

    /**
     * @param  Collection<int, Forum>  $all
     * @return list<int>
     */
    private function descendantIds(Collection $all, int $id): array
    {
        $ids = [];

        foreach ($all->where('parent_id', $id) as $child) {
            $ids = [...$ids, $child->id, ...$this->descendantIds($all, $child->id)];
        }

        return $ids;
    }

    /**
     * @param  Collection<int, Forum>  $forums
     * @return list<array<string, mixed>>
     */
    private function tree(Collection $forums, ?int $parent, int $depth): array
    {
        $rows = [];
        $siblings = $forums->where('parent_id', $parent)->values();

        foreach ($siblings as $i => $forum) {
            $rows[] = [
                'id' => $forum->id,
                'name' => $forum->name,
                'type' => $forum->type->value,
                'kind' => $forum->kind->value,
                'view' => $forum->view_access->value,
                'post' => $forum->post_access->value,
                'isOpen' => (bool) $forum->is_open,
                'isArchived' => (bool) $forum->is_archived,
                'threads' => (int) $forum->threads,
                'depth' => $depth,
                'first' => $i === 0,
                'last' => $i === $siblings->count() - 1,
                'url' => $forum->url(),
            ];
            $rows = [...$rows, ...$this->tree($forums, $forum->id, $depth + 1)];
        }

        return $rows;
    }

    /**
     * Every forum in tree order, with its depth, for pickers.
     *
     * @param  Collection<int, Forum>  $forums
     * @return Collection<int, array{id: int, name: string, depth: int, type: string}>
     */
    private function flat(Collection $forums): Collection
    {
        $walk = function (?int $parent, int $depth) use (&$walk, $forums): array {
            $out = [];

            foreach ($forums->where('parent_id', $parent)->sortBy([['disporder', 'asc'], ['id', 'asc']]) as $f) {
                $out[] = ['id' => $f->id, 'name' => $f->name, 'depth' => $depth, 'type' => $f->type->value];
                $out = [...$out, ...$walk($f->id, $depth + 1)];
            }

            return $out;
        };

        return collect($walk(null, 0));
    }
}
