<?php

namespace App\Http\Controllers\Members;

use App\Characters\CharacterPresenter;
use App\Enums\Permission;
use App\Formatting\PostFormatter;
use App\Forums\ForumAccess;
use App\Forums\Identity;
use App\Forums\ThreadVisibility;
use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An account's profile page: about, groups, recent OOC activity, and (for
 * signed-in members only) the characters it plays.
 */
class MemberController extends Controller
{
    public function show(
        Request $request,
        CharacterPresenter $presenter,
        PostFormatter $formatter,
        ForumAccess $access,
        ThreadVisibility $visibility,
        User $user,
        ?string $slug = null,
    ): Response|RedirectResponse {
        $viewer = $request->user();
        $isSelf = $viewer?->id === $user->id;

        // Deleted members have no page; accounts still waiting for staff are
        // seen only by themselves and staff.
        abort_if($user->isDeletedMember(), 404);

        // An old login whose character its player claimed: its page is theirs now.
        if ($user->merged_into_id !== null && ($target = User::find($user->merged_into_id)) !== null) {
            return redirect($target->profileUrl(), 301);
        }
        abort_unless($user->isApproved() || $isSelf || $viewer?->isStaff(), 404);

        $canonical = $user->profileUrl();

        if ('/members/'.$user->id.'/'.$slug !== $canonical) {
            return redirect($canonical, 301);
        }

        $member = $viewer !== null && ! $viewer->isDeletedMember();
        $forums = $access->visibleIds($viewer);

        $asAccount = Post::query()->visible()->where('posts.user_id', $user->id)->whereNull('posts.character_id');

        $activity = (clone $asAccount)
            ->whereIn('posts.forum_id', $forums)
            ->whereHas('thread', fn (Builder $q) => $visibility->limitThreads($q, $viewer))
            ->when(! $visibility->canSeeNsfw($viewer), fn (Builder $q) => $q->where('posts.is_nsfw', false))
            ->with('thread:id,subject,forum_id')
            ->latest('posts.created_at')->latest('posts.id')
            ->limit(10)
            ->get(['posts.id', 'posts.thread_id', 'posts.created_at']);

        return Inertia::render('members/Show', [
            'member' => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar' => Identity::avatarUrl($user->avatar),
                'initials' => Identity::initials($user->name),
                'signatureHtml' => $user->signature ? $formatter->renderText($user->signature, null, $user->name) : null,
                'joinedAt' => $user->created_at?->toIso8601String(),
                'lastActiveAt' => $user->last_active_at?->isPast() ? $user->last_active_at->toIso8601String() : null,
                'postCount' => (clone $asAccount)->count(),
                // Characters' posts count only for members, who may see who plays whom.
                'allPostCount' => $member ? Post::query()->visible()->where('posts.user_id', $user->id)->count() : null,
                'groups' => $user->groups()->orderBy('name')->get(['groups.id', 'name', 'slug'])
                    ->map(fn (Group $group) => ['name' => $group->name, 'slug' => $group->slug])->all(),
                'isAdmin' => $user->is_admin,
                'isSelf' => $isSelf,
            ],
            'characters' => $member
                ? $user->characters()->publicProfiles()->orderBy('first_name')->orderBy('last_name')->get()
                    ->map(fn (Character $c) => $presenter->summary($c, $viewer))->all()
                : null,
            'staffTools' => $viewer?->hasPermission(Permission::ApproveCharacters) && ! $isSelf
                ? ['bypass' => $user->bypass_approval]
                : null,
            'activity' => $activity->map(fn (Post $post) => [
                'id' => $post->id,
                'url' => $post->url(),
                'subject' => $post->thread->subject,
                'forum' => $access->find($post->thread->forum_id)?->name,
                'at' => $post->created_at?->toIso8601String(),
            ])->all(),
        ]);
    }
}
