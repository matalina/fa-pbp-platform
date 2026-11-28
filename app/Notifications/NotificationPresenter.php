<?php

namespace App\Notifications;

use App\Chat\ChatNotifications;
use App\Enums\NotificationKind;
use App\Forums\Identity;
use App\Forums\PostAudience;
use App\Messages\MessageNotifications;
use App\Models\Conversation;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Eloquent\Collection;

/**
 * Turns notifications into the bell's items, with today's names (so a
 * rename shows everywhere) and checked again against what the member may
 * see now: anything they can no longer open (a post hidden since, a forum
 * made private) is left out and deleted.
 */
class NotificationPresenter
{
    public function __construct(private PostAudience $audience) {}

    /**
     * @param  Collection<int, UserNotification>  $notifications
     * @return array<int, array{id: int, kind: string, text: string, detail: string|null, url: string, unread: bool, at: string|null}>
     */
    public function present(User $user, Collection $notifications): array
    {
        $notifications->loadMissing(['thread', 'post.thread', 'character', 'actorUser', 'actorCharacter']);
        $items = [];
        $gone = [];

        foreach ($notifications as $notification) {
            $item = $this->item($user, $notification);

            if ($item === null) {
                $gone[] = $notification->id;

                continue;
            }

            $items[] = $item;
        }

        if ($gone !== []) {
            UserNotification::query()->whereIn('id', $gone)->delete();
        }

        return $items;
    }

    /**
     * Where the notification leads.
     */
    public function target(UserNotification $notification): ?string
    {
        return match ($notification->kind) {
            NotificationKind::Reply, NotificationKind::Mention, NotificationKind::Quote => $notification->post?->url(),
            NotificationKind::Character => $notification->character?->url(),
            NotificationKind::Account => '/',
            NotificationKind::Queue => '/staff/approvals',
            NotificationKind::Report => '/moderation/reports',
            NotificationKind::Message, NotificationKind::Chat => is_string($notification->data['url'] ?? null) ? $notification->data['url'] : null,
        };
    }

    /**
     * Whether the member may still see what the notification is about.
     */
    public function stillVisible(User $user, UserNotification $notification): bool
    {
        return match ($notification->kind) {
            NotificationKind::Reply, NotificationKind::Mention, NotificationKind::Quote => $notification->post !== null
                && $this->audience->canSee($user, $notification->post),
            NotificationKind::Character => $notification->character !== null && $notification->character->user_id === $user->id,
            NotificationKind::Queue => $user->can('review-queue'),
            NotificationKind::Report => $user->can('moderate-any'),
            // Still in the conversation, and not muted.
            NotificationKind::Message => app(MessageNotifications::class)->stillVisible($user, $notification),
            // The message is still there and the member can still read its channel.
            NotificationKind::Chat => app(ChatNotifications::class)->stillVisible($user, $notification),
            NotificationKind::Account => true,
        };
    }

    /**
     * @return array{id: int, kind: string, text: string, detail: string|null, url: string, unread: bool, at: string|null}|null
     */
    private function item(User $user, UserNotification $notification): ?array
    {
        $url = $this->target($notification);

        if ($url === null || ! $this->stillVisible($user, $notification)) {
            return null;
        }

        $actor = Identity::name($notification->actorUser, $notification->actorCharacter);
        $thread = $notification->thread->subject ?? $notification->post->thread->subject ?? 'a thread';
        $data = $notification->data ?? [];
        $detail = null;

        $text = match ($notification->kind) {
            NotificationKind::Reply => $notification->count > 1
                ? "{$notification->count} new replies in {$thread}"
                : "{$actor} replied in {$thread}",
            NotificationKind::Mention => $notification->character !== null
                ? "{$actor} mentioned {$notification->character->name} in {$thread}"
                : "{$actor} mentioned you in {$thread}",
            NotificationKind::Quote => "{$actor} quoted your post in {$thread}",
            NotificationKind::Character => ($data['approved'] ?? false)
                ? 'Staff approved '.($notification->character->name ?? 'your character')
                : 'Staff did not approve '.($notification->character->name ?? 'your character'),
            NotificationKind::Account => 'Staff approved your account. Welcome to The First Age!',
            NotificationKind::Queue => $this->queueText($notification),
            NotificationKind::Report => ($data['message'] ?? false)
                ? Identity::accountName($notification->actorUser).' reported a private message'
                : (is_string($data['chat'] ?? null)
                ? Identity::accountName($notification->actorUser).' reported a message in '.$data['chat'].' chat'
                : Identity::accountName($notification->actorUser)." reported a post in {$thread}"),
            NotificationKind::Message => app(MessageNotifications::class)->text($notification, $this->conversation($notification)),
            NotificationKind::Chat => app(ChatNotifications::class)->text($notification),
        };

        if ($notification->kind === NotificationKind::Character && is_string($data['note'] ?? null) && $data['note'] !== '') {
            $detail = $data['note'];
        }

        return [
            'id' => $notification->id,
            'kind' => $notification->kind->value,
            'text' => $text,
            'detail' => $detail,
            'url' => "/notifications/{$notification->id}",
            'unread' => $notification->read_at === null,
            'at' => $notification->updated_at?->toIso8601String(),
        ];
    }

    private function conversation(UserNotification $notification): ?Conversation
    {
        $id = $notification->data['conversation_id'] ?? null;

        return is_int($id) ? Conversation::query()->find($id) : null;
    }

    private function queueText(UserNotification $notification): string
    {
        $key = (string) $notification->subject_key;
        $account = Identity::accountName($notification->actorUser);

        return match (true) {
            str_starts_with($key, 'character:') => ($notification->character->name ?? 'A character').' is waiting for approval',
            str_starts_with($key, 'claim:') => "{$account} asked to claim ".($notification->data['name'] ?? 'a character'),
            default => "New account {$account} is waiting for approval",
        };
    }
}
