<?php

namespace App\Messages;

use App\Enums\NotificationKind;
use App\Forums\Identity;
use App\Mentions\Mentions;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\Notifier;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who hears about a private message: its conversation's other current
 * participants, unless they muted it. Like replies in a thread, unread
 * messages in one conversation share one notification ("3 new messages
 * in …") until it's read.
 *
 * A message is private, so an @mention in it only reaches people in the
 * conversation (as a mention in their notification); anyone else named
 * hears nothing.
 */
class MessageNotifications
{
    public function __construct(private Notifier $notifier, private Mentions $mentions, private Inbox $inbox) {}

    public function sent(int $messageId, bool $startsConversation): void
    {
        $message = PrivateMessage::query()->with('conversation')->find($messageId);

        if ($message === null || $message->isNotice()) {
            return;
        }

        $conversation = $message->conversation;
        $mentioned = $this->mentionedUserIds($message);

        foreach ($this->audience($conversation) as $participant) {
            $user = $participant->user;

            if ($user->id === $message->user_id) {
                continue;
            }

            $this->inbox->changed($user);

            if ($participant->muted_at !== null) {
                continue;
            }

            $this->tell($user, $conversation, $message, $startsConversation ? 'started' : 'message', in_array($user->id, $mentioned, true));
        }
    }

    /**
     * After an edit: only participants newly mentioned are told.
     *
     * @param  array<int, array{kind: string, id: int}>  $before
     */
    public function edited(int $messageId, array $before): void
    {
        $message = PrivateMessage::query()->with('conversation')->find($messageId);

        if ($message === null) {
            return;
        }

        $already = array_map(fn (array $m) => $m['user']->id, $this->mentions->recipients($before));
        $now = $this->mentionedUserIds($message);

        foreach ($this->audience($message->conversation) as $participant) {
            $user = $participant->user;

            if (in_array($user->id, $now, true) && ! in_array($user->id, $already, true) && $participant->muted_at === null) {
                $this->tell($user, $message->conversation, $message, 'message', true);
            }
        }
    }

    /**
     * Someone was added to a conversation.
     */
    public function added(User $user, Conversation $conversation, User $by): void
    {
        $this->inbox->changed($user);
        $this->notifier->send($user, NotificationKind::Message, [
            'subject_key' => $this->key($conversation),
            'actor_user_id' => $by->id,
            'data' => ['conversation_id' => $conversation->id, 'event' => 'added', 'url' => "/messages/{$conversation->id}"],
        ]);
    }

    /**
     * Reading the conversation clears its notification.
     */
    public function read(User $user, Conversation $conversation): void
    {
        UserNotification::query()->unread()
            ->where('user_id', $user->id)
            ->where('kind', NotificationKind::Message)
            ->where('subject_key', $this->key($conversation))
            ->get()
            ->each(fn (UserNotification $n) => $this->notifier->markRead($n));
    }

    /**
     * Leaving or muting takes its notifications away.
     */
    public function forgetFor(User $user, Conversation $conversation): void
    {
        UserNotification::query()
            ->where('user_id', $user->id)
            ->where('kind', NotificationKind::Message)
            ->where('subject_key', $this->key($conversation))
            ->delete();
        $this->notifier->touch($user->id);
    }

    /**
     * The bell's text for a message notification, with today's subject.
     */
    public function text(UserNotification $notification, ?Conversation $conversation): string
    {
        $subject = $conversation->subject ?? 'a conversation';
        $actor = Identity::accountName($notification->actorUser);
        $data = $notification->data ?? [];

        return match (true) {
            ($data['event'] ?? null) === 'added' => "{$actor} added you to {$subject}",
            $notification->count > 1 => "{$notification->count} new messages in {$subject}",
            (bool) ($data['mention'] ?? false) => "{$actor} mentioned you in {$subject}",
            ($data['event'] ?? null) === 'started' => "{$actor} sent you a message: {$subject}",
            default => "{$actor} replied in {$subject}",
        };
    }

    /**
     * Whether the member should still see a message notification: they're
     * in the conversation and haven't muted it.
     */
    public function stillVisible(User $user, UserNotification $notification): bool
    {
        $id = $notification->data['conversation_id'] ?? null;

        return is_int($id) && Conversation::query()->whereKey($id)
            ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id)->whereNull('left_at')->whereNull('muted_at'))
            ->exists() && ! $user->isDeletedMember();
    }

    private function tell(User $user, Conversation $conversation, PrivateMessage $message, string $event, bool $mention): void
    {
        if (! $this->notifier->wants($user, NotificationKind::Message)) {
            return;
        }

        $existing = UserNotification::query()->unread()
            ->where('user_id', $user->id)
            ->where('kind', NotificationKind::Message)
            ->where('subject_key', $this->key($conversation))
            ->first();

        if ($existing !== null) {
            $data = $existing->data ?? [];
            $existing->forceFill([
                'count' => $existing->count + 1,
                'actor_user_id' => $message->user_id,
                'data' => [...$data, 'mention' => ($data['mention'] ?? false) || $mention],
            ])->save();
            $this->notifier->touch($user->id);

            return;
        }

        $this->notifier->send($user, NotificationKind::Message, [
            'subject_key' => $this->key($conversation),
            'actor_user_id' => $message->user_id,
            'data' => [
                'conversation_id' => $conversation->id,
                'event' => $event,
                'mention' => $mention,
                // The first message they haven't read.
                'url' => "/messages/{$conversation->id}/unread",
            ],
        ]);
    }

    /**
     * The conversation's current participants (deleted members left out).
     *
     * @return Collection<int, ConversationParticipant>
     */
    private function audience(Conversation $conversation): Collection
    {
        return ConversationParticipant::query()->with('user')
            ->where('conversation_id', $conversation->id)
            ->whereNull('left_at')
            ->whereHas('user', fn ($q) => $q->whereNull('deleted_member_at'))
            ->get();
    }

    /**
     * @return array<int, int> participants a message @mentions
     */
    private function mentionedUserIds(PrivateMessage $message): array
    {
        return array_values(array_unique(array_map(
            fn (array $m) => $m['user']->id,
            $this->mentions->recipients($this->mentions->inXml($message->parsed)),
        )));
    }

    private function key(Conversation $conversation): string
    {
        return "conversation:{$conversation->id}";
    }
}
