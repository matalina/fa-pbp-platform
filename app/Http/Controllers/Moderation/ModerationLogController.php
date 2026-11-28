<?php

namespace App\Http\Controllers\Moderation;

use App\Chat\ChatAccess;
use App\Forums\ForumAccess;
use App\Forums\Identity;
use App\Http\Controllers\Controller;
use App\Models\ModerationEntry;
use App\Models\Thread;
use App\Models\User;
use App\Moderation\ModerationLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The moderation log: every action with who, what, when and why. Staff
 * see and search all of it; other moderators see their own forums.
 */
class ModerationLogController extends Controller
{
    public const PER_PAGE = 50;

    /** What the audit log shows: actions on people, groups, setup and settings. */
    public const ADMIN_ACTIONS = [
        'member.suspend', 'member.lift', 'member.ban', 'member.unban', 'member.rename', 'account.merge',
        'group.create', 'group.update', 'group.delete', 'group.add', 'group.remove',
        'forum.create', 'forum.update', 'forum.delete', 'moderators.update', 'bypass.on', 'bypass.off',
        'settings.update', 'chat.trim',
    ];

    public function index(Request $request, ForumAccess $access): Response
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $action = (string) $request->query('action', '');
        // The audit log: admin and staff actions on people, groups and setup.
        $admin = $request->query('area') === 'admin';

        $entries = ModerationEntry::query()
            ->with('user')
            ->when(! $access->moderates($user), fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereIn('forum_id', $access->moderatedIds($user))
                ->orWhereIn('chat_channel_id', app(ChatAccess::class)->moderatedIds($user))))
            ->when($action !== '', fn (Builder $query) => $query->where('action', $action))
            ->when($admin, fn (Builder $query) => $query->whereIn('action', self::ADMIN_ACTIONS))
            ->when($q !== '', function (Builder $query) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $userIds = User::query()->where('name', 'like', $like)->pluck('id');

                $query->where(fn (Builder $query) => $query
                    ->where('reason', 'like', $like)
                    ->orWhereIn('user_id', $userIds)
                    ->orWhereIn('target_user_id', $userIds)
                    ->orWhere('thread_id', ctype_digit($q) ? (int) $q : -1)
                    ->orWhere('post_id', ctype_digit($q) ? (int) $q : -1));
            })
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $threads = Thread::query()->whereIn('id', collect($entries->items())->pluck('thread_id')->filter()->unique())
            ->get(['id', 'subject'])->keyBy('id');
        $targets = User::query()->whereIn('id', collect($entries->items())->pluck('target_user_id')->filter()->unique())
            ->get()->keyBy('id');

        return Inertia::render('moderation/Log', [
            'entries' => collect($entries->items())->map(fn (ModerationEntry $e) => [
                'id' => $e->id,
                'action' => ModerationLog::label($e->action),
                'by' => Identity::accountName($e->user),
                'at' => $e->created_at?->toIso8601String(),
                'reason' => $e->reason,
                'forum' => $e->forum_id ? $access->find($e->forum_id)?->name : null,
                'thread' => $e->thread_id && $threads->has($e->thread_id)
                    ? ['subject' => $threads[$e->thread_id]->subject, 'url' => $threads[$e->thread_id]->url()]
                    : null,
                'postUrl' => $e->post_id ? "/forums/p/{$e->post_id}" : null,
                'target' => $e->target_user_id && $targets->has($e->target_user_id) ? Identity::accountName($targets[$e->target_user_id]) : null,
                'details' => $e->details,
            ])->all(),
            'pagination' => ['current' => $entries->currentPage(), 'last' => $entries->lastPage(), 'total' => $entries->total()],
            'filters' => ['q' => $q, 'action' => $action, 'area' => $admin ? 'admin' : ''],
            'actions' => collect(['post.edit', 'post.hide', 'post.restore', 'post.delete', 'post.identity', 'thread.lock', 'thread.unlock',
                'thread.pin', 'thread.unpin', 'thread.move', 'thread.rename', 'thread.hide', 'thread.restore', 'thread.delete',
                'thread.merge', 'thread.split', 'report.handle', 'moderators.update',
                'chat.hide', 'chat.restore', 'chat.delete', 'chat.mute', 'chat.remove', 'chat.lift', 'chat.trim',
                'member.suspend', 'member.lift', 'member.ban', 'member.unban', 'member.rename', 'account.merge',
                'group.create', 'group.update', 'group.delete', 'group.add', 'group.remove',
                'forum.create', 'forum.update', 'forum.delete', 'bypass.on', 'bypass.off', 'settings.update'])
                ->map(fn (string $a) => ['value' => $a, 'label' => ModerationLog::label($a)])->all(),
        ]);
    }
}
