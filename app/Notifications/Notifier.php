<?php

namespace App\Notifications;

use App\Enums\NotificationKind;
use App\Events\NotificationsChanged;
use App\Models\Thread;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Collection;

/**
 * Writes in-app notifications and tells the member's open pages, live.
 * There are no notification emails.
 *
 * Callers decide who may hear about what (PostAudience for forum content);
 * the Notifier only skips deleted members, people who turned the kind
 * off, and people notifying themselves.
 */
class Notifier
{
    /**
     * @param  array{subject_key?: string|null, thread_id?: int|null, post_id?: int|null, character_id?: int|null, actor_user_id?: int|null, actor_character_id?: int|null, data?: array<string, mixed>|null}  $attributes
     */
    public function send(User $user, NotificationKind $kind, array $attributes = []): ?UserNotification
    {
        if (! $this->wants($user, $kind) || ($attributes['actor_user_id'] ?? null) === $user->id) {
            return null;
        }

        $notification = UserNotification::create([
            'user_id' => $user->id,
            'kind' => $kind,
            ...$attributes,
        ]);

        $this->changed($user->id);

        return $notification;
    }

    /**
     * A new reply in a subscribed thread. Replies the member hasn't looked
     * at yet share one notification ("3 new replies"), which keeps
     * pointing at the first of them.
     */
    public function reply(User $user, Thread $thread, int $postId, int $actorUserId, ?int $actorCharacterId): void
    {
        if (! $this->wants($user, NotificationKind::Reply) || $actorUserId === $user->id) {
            return;
        }

        $existing = UserNotification::query()->unread()
            ->where('user_id', $user->id)
            ->where('kind', NotificationKind::Reply)
            ->where('subject_key', "thread:{$thread->id}")
            ->first();

        if ($existing !== null) {
            $existing->forceFill([
                'count' => $existing->count + 1,
                'actor_user_id' => $actorUserId,
                'actor_character_id' => $actorCharacterId,
            ])->save();
            $this->changed($user->id);

            return;
        }

        $this->send($user, NotificationKind::Reply, [
            'subject_key' => "thread:{$thread->id}",
            'thread_id' => $thread->id,
            'post_id' => $postId,
            'actor_user_id' => $actorUserId,
            'actor_character_id' => $actorCharacterId,
        ]);
    }

    /**
     * Removes notifications about something that no longer needs anyone,
     * such as a queue item staff have dealt with or a handled report.
     */
    public function forget(NotificationKind $kind, string $subjectKey): void
    {
        $query = UserNotification::query()->where('kind', $kind)->where('subject_key', $subjectKey);
        $users = (clone $query)->unread()->distinct()->pluck('user_id');
        $query->delete();

        $users->each(fn ($id) => $this->changed((int) $id));
    }

    /**
     * Reading a thread clears its "new replies" notification.
     */
    public function readThread(User $user, Thread $thread): void
    {
        $updated = UserNotification::query()->unread()
            ->where('user_id', $user->id)
            ->where('kind', NotificationKind::Reply)
            ->where('subject_key', "thread:{$thread->id}")
            ->update(['read_at' => now()]);

        if ($updated > 0) {
            $this->changed($user->id);
        }
    }

    public function markRead(UserNotification $notification): void
    {
        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
            $this->changed($notification->user_id);
        }
    }

    public function markAllRead(User $user): void
    {
        UserNotification::query()->unread()->where('user_id', $user->id)->update(['read_at' => now()]);
        $this->changed($user->id);
    }

    public function unreadCount(User $user): int
    {
        return UserNotification::query()->unread()->where('user_id', $user->id)->count();
    }

    public function wants(User $user, NotificationKind $kind): bool
    {
        return ! $user->isDeletedMember() && ! in_array($kind->value, $user->notifications_off ?? [], true);
    }

    /**
     * Everyone (not deleted) holding a permission: admins and members of
     * groups granted it.
     *
     * @return Collection<int, User>
     */
    public function holdersOf(string $permission): Collection
    {
        return User::query()
            ->whereNull('deleted_member_at')
            ->where(fn ($query) => $query->where('is_admin', true)
                ->orWhereHas('groups', fn ($groups) => $groups->whereIn('groups.id',
                    fn ($sub) => $sub->select('group_id')->from('group_permissions')->where('permission', $permission))))
            ->get();
    }

    /**
     * Tells the member's open pages their unread count changed.
     */
    public function touch(int $userId): void
    {
        $this->changed($userId);
    }

    private function changed(int $userId): void
    {
        event(new NotificationsChanged($userId, UserNotification::query()->unread()->where('user_id', $userId)->count()));
    }
}
