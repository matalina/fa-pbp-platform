<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Forums\Identity;
use App\Http\Controllers\Controller;
use App\Models\ChatChannel;
use App\Models\Forum;
use App\Models\Group;
use App\Models\User;
use App\Moderation\ModerationLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Groups: create them, add and remove members, grant permissions. Forum
 * and channel access is chosen on each forum and channel, and listed
 * here. Staff and Wiki editors are built in and can't be deleted.
 * Admin rights are not a permission: they sit on the login.
 */
class GroupController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Groups', [
            'groups' => Group::query()->withCount('members')->orderByDesc('is_builtin')->orderBy('name')->get()
                ->map(fn (Group $g) => [
                    'id' => $g->id,
                    'name' => $g->name,
                    'description' => $g->description,
                    'builtin' => $g->is_builtin,
                    'members' => (int) $g->members_count,
                    'permissions' => $g->permissions()->map(fn (Permission $p) => $p->label())->all(),
                ])->all(),
        ]);
    }

    public function store(Request $request, ModerationLog $log): RedirectResponse
    {
        $data = $this->validated($request);
        $slug = $this->freeSlug(Str::slug($data['name']) ?: 'group');

        $group = Group::create(['name' => $data['name'], 'slug' => $slug, 'description' => $data['description'] ?? null, 'is_builtin' => false]);
        $group->grant(...array_map(fn (string $p) => Permission::from($p), $data['permissions'] ?? []));
        $log->record($request->user(), 'group.create', null, null, ['group' => $group->name]);

        return to_route('admin.groups.show', $group);
    }

    public function show(Group $group): Response
    {
        $forums = DB::table('forum_group_access')->where('group_id', $group->id)->get()->keyBy('forum_id');
        $channels = DB::table('chat_channel_group_access')->where('group_id', $group->id)->get()->keyBy('channel_id');

        return Inertia::render('admin/Group', [
            'group' => [
                'id' => $group->id,
                'name' => $group->name,
                'description' => $group->description,
                'builtin' => $group->is_builtin,
                'permissions' => $group->permissions()->map(fn (Permission $p) => $p->value)->all(),
            ],
            'members' => $group->members()->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id,
                'name' => Identity::accountName($u),
                'url' => "/staff/members/{$u->id}",
            ])->all(),
            'allPermissions' => array_map(fn (Permission $p) => ['value' => $p->value, 'label' => $p->label()], Permission::cases()),
            'forums' => Forum::query()->whereIn('id', $forums->keys())->orderBy('name')->get(['id', 'name', 'slug'])->map(fn (Forum $f) => [
                'name' => $f->name,
                'url' => "/admin/forums/{$f->id}",
                'view' => (bool) $forums[$f->id]->can_view,
                'post' => (bool) $forums[$f->id]->can_post,
            ])->all(),
            'channels' => ChatChannel::query()->whereIn('id', $channels->keys())->orderBy('name')->get(['id', 'name'])->map(fn (ChatChannel $c) => [
                'name' => $c->name,
                'view' => (bool) ($channels[$c->id]->can_view ?? true),
                'post' => (bool) ($channels[$c->id]->can_post ?? true),
            ])->all(),
        ]);
    }

    public function update(Request $request, Group $group, ModerationLog $log): RedirectResponse
    {
        $data = $this->validated($request, $group);
        $before = $group->permissions()->map(fn (Permission $p) => $p->value)->all();
        $after = $data['permissions'] ?? [];

        $group->forceFill(['name' => $data['name'], 'description' => $data['description'] ?? null])->save();
        $group->revoke(...array_map(fn (string $p) => Permission::from($p), array_diff($before, $after)));
        $group->grant(...array_map(fn (string $p) => Permission::from($p), array_diff($after, $before)));
        $this->flush($group);

        $log->record($request->user(), 'group.update', null, null, [
            'group' => $group->name,
            'granted' => array_values(array_diff($after, $before)),
            'revoked' => array_values(array_diff($before, $after)),
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Group saved.']);

        return back();
    }

    public function addMember(Request $request, Group $group, ModerationLog $log): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        $user = User::findByName($data['name']);

        if ($user === null || $user->isDeletedMember() || $user->merged_into_id !== null) {
            return back()->withErrors(['name' => 'No account has that name.']);
        }

        $group->members()->syncWithoutDetaching([$user->id]);
        $user->flushPermissionCache();
        $log->record($request->user(), 'group.add', null, null, ['group' => $group->name], $user->id);

        return back();
    }

    public function removeMember(Request $request, Group $group, User $user, ModerationLog $log): RedirectResponse
    {
        abort_if($group->slug === Group::STAFF && $user->id === $request->user()->id && ! $request->user()->is_admin, 403, 'Ask an admin to take you out of Staff.');

        $group->members()->detach($user->id);
        $user->flushPermissionCache();
        $log->record($request->user(), 'group.remove', null, null, ['group' => $group->name], $user->id);

        return back();
    }

    public function destroy(Request $request, Group $group, ModerationLog $log): RedirectResponse
    {
        abort_if($group->is_builtin, 403, 'Built-in groups can’t be deleted.');

        $members = $group->members()->get();
        $name = $group->name;
        $group->delete();
        $members->each(fn (User $u) => $u->flushPermissionCache());
        $log->record($request->user(), 'group.delete', null, null, ['group' => $name, 'members' => $members->count()]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Deleted the group {$name}."]);

        return to_route('admin.groups');
    }

    /**
     * @return array{name: string, description?: string|null, permissions?: list<string>}
     */
    private function validated(Request $request, ?Group $group = null): array
    {
        /** @var array{name: string, description?: string|null, permissions?: list<string>} */
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('groups', 'name')->ignore($group?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::enum(Permission::class)],
        ]);
    }

    private function freeSlug(string $slug): string
    {
        for ($base = $slug, $n = 2; Group::query()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    private function flush(Group $group): void
    {
        $group->members()->get()->each(fn (User $u) => $u->flushPermissionCache());
    }
}
