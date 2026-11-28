<?php

namespace App\Http\Controllers\Staff;

use App\Concerns\ProfileValidationRules;
use App\Enums\ApprovalStatus;
use App\Enums\Permission;
use App\Forums\Identity;
use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\Group;
use App\Models\MemberSuspension;
use App\Models\ModerationEntry;
use App\Models\Post;
use App\Models\User;
use App\Moderation\ModerationLog;
use App\Moderation\Suspensions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Members, for staff: find any login, see its characters, groups and
 * recent activity, rename it, and suspend or ban it. Emails show to
 * admins only. Admin rights are never set here (see fa:upgrade's check
 * and config/fa-import.php).
 */
class MemberAdminController extends Controller
{
    use ProfileValidationRules;

    public const PER_PAGE = 50;

    public const FILTERS = ['all', 'pending', 'suspended', 'banned', 'staff', 'admins'];

    public function index(Request $request): Response
    {
        $viewer = $request->user();
        $q = trim((string) $request->query('q', ''));
        $show = in_array($request->query('show'), self::FILTERS, true) ? (string) $request->query('show') : 'all';
        $staff = Group::query()->where('slug', Group::STAFF)->value('id');

        $members = User::query()
            ->whereNull('merged_into_id')
            ->when($q !== '', function (Builder $query) use ($q, $viewer) {
                $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';
                $owners = Character::query()->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(alias_name) like ?', [$like])->pluck('user_id')->filter();

                $query->where(fn (Builder $query) => $query
                    ->whereRaw('lower(name) like ?', [$like])
                    ->orWhereIn('id', $owners)
                    ->when($viewer->is_admin, fn (Builder $query) => $query->orWhereRaw('lower(email) like ?', [$like]))
                    ->orWhere('id', ctype_digit($q) ? (int) $q : -1));
            })
            ->when($show === 'pending', fn (Builder $query) => $query->where('approval_status', ApprovalStatus::Pending)->whereNull('deleted_member_at'))
            ->when($show === 'suspended', fn (Builder $query) => $query->whereIn('id', MemberSuspension::query()->active()->select('user_id')))
            ->when($show === 'banned', fn (Builder $query) => $query->whereNotNull('banned_at'))
            ->when($show === 'admins', fn (Builder $query) => $query->where('is_admin', true))
            ->when($show === 'staff', fn (Builder $query) => $query->whereIn('id', fn ($sub) => $sub->select('user_id')->from('group_user')->where('group_id', $staff ?? 0)))
            ->withCount('characters')
            ->with('groups:id,name')
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $suspended = MemberSuspension::query()->active()->whereIn('user_id', collect($members->items())->pluck('id'))->pluck('user_id')->flip();

        return Inertia::render('staff/Members', [
            'members' => collect($members->items())->map(fn (User $m) => [
                'id' => $m->id,
                'name' => Identity::accountName($m),
                'url' => "/staff/members/{$m->id}",
                'email' => $viewer->is_admin ? $m->email : null,
                'characters' => (int) $m->characters_count,
                'groups' => $m->groups->pluck('name')->all(),
                'status' => $this->status($m),
                'isAdmin' => $m->is_admin,
                'suspended' => $suspended->has($m->id),
                'joined' => $m->created_at?->toIso8601String(),
                'lastActive' => $m->last_active_at?->toIso8601String(),
            ])->all(),
            'pagination' => ['current' => $members->currentPage(), 'last' => $members->lastPage(), 'total' => $members->total()],
            'filters' => ['q' => $q, 'show' => $show],
            'canSeeEmail' => (bool) $viewer->is_admin,
        ]);
    }

    public function show(Request $request, User $member, Suspensions $suspensions): Response
    {
        $viewer = $request->user();
        abort_if($member->merged_into_id !== null, 404);

        $posts = Post::query()->where('user_id', $member->id)->with(['thread:id,subject', 'character:id,name'])
            ->latest('created_at')->limit(10)->get(['id', 'thread_id', 'character_id', 'created_at', 'visible']);

        $log = ModerationEntry::query()->with('user')->where('target_user_id', $member->id)->latest('id')->limit(30)->get();

        return Inertia::render('staff/Member', [
            'member' => [
                'id' => $member->id,
                'name' => Identity::accountName($member),
                'profileUrl' => $member->profileUrl(),
                'email' => $viewer->is_admin ? $member->email : null,
                'status' => $this->status($member),
                'approvalNote' => $member->approval_note,
                'isAdmin' => $member->is_admin,
                'isStaff' => $member->isStaff(),
                'bypass' => $member->bypass_approval,
                'mybbUid' => $member->mybb_uid,
                'joined' => $member->created_at?->toIso8601String(),
                'lastActive' => $member->last_active_at?->toIso8601String(),
                'birthdate' => $member->birthdate?->toDateString(),
                'banned' => $member->banned_at !== null ? [
                    'at' => $member->banned_at->toIso8601String(),
                    'reason' => $member->ban_reason,
                ] : null,
                'deleted' => $member->isDeletedMember(),
            ],
            'characters' => Character::query()->where('user_id', $member->id)->orderBy('name')->get()
                ->map(fn (Character $c) => ['id' => $c->id, 'name' => $c->name, 'status' => $c->status->value, 'url' => $c->url()])->all(),
            'groups' => $member->groups()->orderBy('name')->get(['groups.id', 'groups.name', 'groups.slug'])
                ->map(fn (Group $g) => ['id' => $g->id, 'name' => $g->name])->all(),
            'allGroups' => $viewer->can(Permission::ManageGroups->value)
                ? Group::query()->orderBy('name')->get(['id', 'name'])->map(fn (Group $g) => ['id' => $g->id, 'name' => $g->name])->all()
                : null,
            'suspensions' => MemberSuspension::query()->with('creator')->where('user_id', $member->id)->latest('id')->limit(20)->get()
                ->map(fn (MemberSuspension $s) => [
                    'id' => $s->id,
                    'scopes' => $s->scopes(),
                    'until' => $s->until?->toIso8601String(),
                    'reason' => $s->reason,
                    'by' => Identity::accountName($s->creator),
                    'at' => $s->created_at?->toIso8601String(),
                    'active' => $s->isActive(),
                    'lifted' => $s->lifted_at?->toIso8601String(),
                ])->all(),
            'posts' => $posts->map(fn (Post $p) => [
                'id' => $p->id,
                'url' => "/forums/p/{$p->id}",
                'thread' => $p->thread?->subject,
                'as' => $p->character?->name,
                'at' => $p->created_at?->toIso8601String(),
                'hidden' => $p->visible !== Post::VISIBLE,
            ])->all(),
            'log' => $log->map(fn (ModerationEntry $e) => [
                'id' => $e->id,
                'action' => ModerationLog::label($e->action),
                'by' => Identity::accountName($e->user),
                'at' => $e->created_at?->toIso8601String(),
                'reason' => $e->reason,
            ])->all(),
            'refusal' => $suspensions->refusal($viewer, $member),
            'lengths' => array_keys(Suspensions::LENGTHS),
            'can' => [
                'bypass' => $viewer->can(Permission::ApproveCharacters->value),
                'groups' => $viewer->can(Permission::ManageGroups->value),
                'merge' => (bool) $viewer->is_admin,
                'approve' => $viewer->can(Permission::ApproveAccounts->value),
            ],
        ]);
    }

    /**
     * Staff rename any account at any time; mentions follow, as they're
     * stored by id.
     */
    public function rename(Request $request, User $member, ModerationLog $log): RedirectResponse
    {
        abort_if($member->isDeletedMember() || $member->merged_into_id !== null, 404);
        abort_if($member->is_admin && ! $request->user()->is_admin, 403);

        $data = $request->validate(['name' => $this->nameRules($member->id)], [], ['name' => 'account name']);
        $old = $member->name;

        if ($old === $data['name']) {
            return back();
        }

        $member->forceFill(['name' => $data['name']])->save();
        $log->record($request->user(), 'member.rename', null, null, ['from' => $old, 'to' => $member->name], $member->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Renamed to {$member->name}."]);

        return back();
    }

    public function suspend(Request $request, User $member, Suspensions $suspensions): RedirectResponse
    {
        $this->guard($request, $member, $suspensions);

        $data = $request->validate([
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => [Rule::in(MemberSuspension::SCOPES)],
            'length' => ['required', Rule::in(array_keys(Suspensions::LENGTHS))],
            'reason' => ['required', 'string', 'max:1000'],
        ], ['scopes.required' => 'Choose what to suspend.', 'scopes.min' => 'Choose what to suspend.']);

        $suspensions->suspend($request->user(), $member, $data['scopes'], Suspensions::LENGTHS[$data['length']], $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$member->name} is suspended."]);

        return back();
    }

    public function lift(Request $request, User $member, MemberSuspension $suspension, Suspensions $suspensions): RedirectResponse
    {
        abort_unless($suspension->user_id === $member->id, 404);
        $this->guard($request, $member, $suspensions);

        $suspensions->lift($request->user(), $suspension);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Suspension lifted.']);

        return back();
    }

    public function ban(Request $request, User $member, Suspensions $suspensions): RedirectResponse
    {
        $this->guard($request, $member, $suspensions);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $suspensions->ban($request->user(), $member, $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$member->name} is banned and signed out."]);

        return back();
    }

    public function unban(Request $request, User $member, Suspensions $suspensions): RedirectResponse
    {
        $this->guard($request, $member, $suspensions);

        $suspensions->unban($request->user(), $member);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$member->name} can sign in again."]);

        return back();
    }

    public function addGroup(Request $request, User $member, ModerationLog $log): RedirectResponse
    {
        $data = $request->validate(['group_id' => ['required', 'integer', Rule::exists('groups', 'id')]]);
        $group = Group::query()->findOrFail((int) $data['group_id']);
        abort_if($member->isDeletedMember() || $member->merged_into_id !== null, 422);

        $member->groups()->syncWithoutDetaching([$group->id]);
        $member->flushPermissionCache();
        $log->record($request->user(), 'group.add', null, null, ['group' => $group->name], $member->id);

        return back();
    }

    public function removeGroup(Request $request, User $member, Group $group, ModerationLog $log): RedirectResponse
    {
        abort_if($group->slug === Group::STAFF && $member->id === $request->user()->id && ! $request->user()->is_admin, 403, 'Ask an admin to take you out of Staff.');

        $member->groups()->detach($group->id);
        $member->flushPermissionCache();
        $log->record($request->user(), 'group.remove', null, null, ['group' => $group->name], $member->id);

        return back();
    }

    private function guard(Request $request, User $member, Suspensions $suspensions): void
    {
        $refusal = $suspensions->refusal($request->user(), $member);
        abort_if($refusal !== null, 403, $refusal ?? '');
    }

    private function status(User $member): string
    {
        return match (true) {
            $member->isDeletedMember() => 'deleted',
            $member->banned_at !== null => 'banned',
            default => $member->approval_status->value,
        };
    }
}
