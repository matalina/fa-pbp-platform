<?php

namespace App\Notifications;

use App\Chat\ChatAccess;
use App\Enums\ApprovalStatus;
use App\Enums\CharacterStatus;
use App\Enums\NotificationKind;
use App\Enums\Permission;
use App\Forums\ForumAccess;
use App\Messages\MessageAccess;
use App\Models\Character;
use App\Models\ClaimRequest;
use App\Models\Group;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Notifications about the staff side: items arriving in the approval
 * queue (for staff who can approve them), reports (for the moderators of
 * that forum), and the decisions members hear about.
 *
 * Queue and report notifications disappear for everyone once one of them
 * deals with the item, so the bell never holds stale work. The hooks are
 * model events (registered in AppServiceProvider), so every way into or
 * out of the queue is covered.
 */
class StaffNotifications
{
    public function __construct(private Notifier $notifier) {}

    public static function register(): void
    {
        Character::saved(function (Character $character) {
            if (! $character->wasChanged('status') && ! $character->wasRecentlyCreated) {
                return;
            }

            $staff = app(self::class);
            $before = $character->getOriginal('status');

            if ($character->status === CharacterStatus::Pending) {
                $staff->queued("character:{$character->id}", Permission::ApproveCharacters, ['character_id' => $character->id, 'actor_user_id' => $character->user_id]);
            } elseif ($before === CharacterStatus::Pending) {
                $staff->notifier->forget(NotificationKind::Queue, "character:{$character->id}");
            }
        });

        ClaimRequest::saved(function (ClaimRequest $claim) {
            $staff = app(self::class);

            if ($claim->wasRecentlyCreated && ($claim->status ?? ClaimRequest::PENDING) === ClaimRequest::PENDING) {
                $staff->queued("claim:{$claim->id}", Permission::ApproveCharacters, ['actor_user_id' => $claim->user_id, 'data' => ['name' => $claim->character_name]]);
            } elseif ($claim->wasChanged('status') && $claim->status !== ClaimRequest::PENDING) {
                $staff->notifier->forget(NotificationKind::Queue, "claim:{$claim->id}");
            }
        });

        // A new account joins the queue once its email address is confirmed.
        User::saved(function (User $user) {
            $staff = app(self::class);
            $waiting = $user->approval_status === ApprovalStatus::Pending && $user->email_verified_at !== null && ! $user->isDeletedMember();

            if ($waiting && ($user->wasChanged('email_verified_at') || $user->wasChanged('approval_status') || $user->wasRecentlyCreated)) {
                $staff->queued("account:{$user->id}", Permission::ApproveAccounts, ['actor_user_id' => $user->id]);
            } elseif (! $waiting && ($user->wasChanged('approval_status') || $user->wasChanged('deleted_member_at'))) {
                $staff->notifier->forget(NotificationKind::Queue, "account:{$user->id}");
            }
        });

        Report::saved(function (Report $report) {
            $staff = app(self::class);

            if ($report->wasRecentlyCreated && ($report->status ?? Report::OPEN) === Report::OPEN) {
                $staff->reported($report);
            } elseif ($report->wasChanged('status') && $report->status !== Report::OPEN) {
                $staff->notifier->forget(NotificationKind::Report, "report:{$report->id}");
            }
        });
    }

    /**
     * @param  array{character_id?: int|null, actor_user_id?: int|null, data?: array<string, mixed>}  $attributes
     */
    public function queued(string $subjectKey, Permission $permission, array $attributes): void
    {
        // Already waiting (e.g. saved twice): tell nobody twice.
        $this->notifier->forget(NotificationKind::Queue, $subjectKey);

        foreach ($this->notifier->holdersOf($permission->value) as $user) {
            $this->notifier->send($user, NotificationKind::Queue, ['subject_key' => $subjectKey, ...$attributes]);
        }
    }

    /**
     * A report goes to the moderators who cover the post's forum.
     */
    public function reported(Report $report): void
    {
        if ($report->private_message_id !== null) {
            $this->reportedMessage($report);

            return;
        }

        if ($report->chat_channel_id !== null) {
            $this->reportedChat($report);

            return;
        }

        $access = app(ForumAccess::class);
        $forum = $report->forum_id ? $access->find($report->forum_id) : null;

        if ($forum === null) {
            return;
        }

        $groupIds = DB::table('forum_moderators')->whereIn('forum_id', [...$forum->ancestorIds(), $forum->id])->pluck('group_id')
            ->merge(DB::table('group_permissions')->where('permission', Permission::ModerateForums->value)->pluck('group_id'))
            ->merge(Group::query()->where('slug', Group::STAFF)->pluck('id'))
            ->unique()->all();

        $candidates = User::query()
            ->whereNull('deleted_member_at')
            ->where(fn ($query) => $query->where('is_admin', true)
                ->orWhereHas('groups', fn ($groups) => $groups->whereIn('groups.id', $groupIds)))
            ->get();

        foreach ($candidates as $user) {
            if ($access->moderatesForum($user, $forum)) {
                $this->notifier->send($user, NotificationKind::Report, [
                    'subject_key' => "report:{$report->id}",
                    'post_id' => $report->post_id,
                    'thread_id' => $report->post?->thread_id,
                    'actor_user_id' => $report->reporter_id,
                ]);
            }
        }
    }

    /**
     * A reported chat message goes to the channel's moderators: Staff,
     * the moderate-chat permission, and groups moderating that channel.
     */
    private function reportedChat(Report $report): void
    {
        $access = app(ChatAccess::class);
        $channel = $access->find((int) $report->chat_channel_id);

        if ($channel === null) {
            return;
        }

        $groupIds = DB::table('chat_channel_moderators')->where('channel_id', $channel->id)->pluck('group_id')
            ->merge(DB::table('group_permissions')->where('permission', Permission::ModerateChat->value)->pluck('group_id'))
            ->merge(Group::query()->where('slug', Group::STAFF)->pluck('id'))
            ->unique()->all();

        $candidates = User::query()
            ->whereNull('deleted_member_at')
            ->where(fn ($query) => $query->where('is_admin', true)
                ->orWhereHas('groups', fn ($groups) => $groups->whereIn('groups.id', $groupIds)))
            ->get();

        foreach ($candidates as $user) {
            if ($access->moderatesChannel($user, $channel)) {
                $this->notifier->send($user, NotificationKind::Report, [
                    'subject_key' => "report:{$report->id}",
                    'actor_user_id' => $report->reporter_id,
                    'data' => ['chat' => $channel->name],
                ]);
            }
        }
    }

    /**
     * A reported private message goes to the moderators who handle
     * messages: Staff and holders of the site-wide moderate-forums
     * permission, never forum-only moderators. The notification names
     * neither the conversation nor its text.
     */
    private function reportedMessage(Report $report): void
    {
        $access = app(MessageAccess::class);
        $groupIds = DB::table('group_permissions')->where('permission', Permission::ModerateForums->value)->pluck('group_id')
            ->merge(Group::query()->where('slug', Group::STAFF)->pluck('id'))
            ->unique()->all();

        $candidates = User::query()
            ->whereNull('deleted_member_at')
            ->where(fn ($query) => $query->where('is_admin', true)
                ->orWhereHas('groups', fn ($groups) => $groups->whereIn('groups.id', $groupIds)))
            ->get();

        foreach ($candidates as $user) {
            if ($access->moderatesMessages($user)) {
                $this->notifier->send($user, NotificationKind::Report, [
                    'subject_key' => "report:{$report->id}",
                    'actor_user_id' => $report->reporter_id,
                    'data' => ['message' => true],
                ]);
            }
        }
    }

    /**
     * The owner hears that staff approved or rejected their character,
     * with the note.
     */
    public function characterDecided(Character $character, User $by, bool $approved, ?string $note): void
    {
        if ($character->owner === null) {
            return;
        }

        $this->notifier->send($character->owner, NotificationKind::Character, [
            'subject_key' => "character:{$character->id}",
            'character_id' => $character->id,
            // Approving your own character (the bypass flag) needs no news.
            'actor_user_id' => $by->id,
            'data' => ['approved' => $approved, 'note' => $note],
        ]);
    }

    public function accountApproved(User $user, User $by): void
    {
        $this->notifier->send($user, NotificationKind::Account, [
            'subject_key' => "account:{$user->id}",
            'actor_user_id' => $by->id,
        ]);
    }
}
