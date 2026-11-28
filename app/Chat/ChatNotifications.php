<?php

namespace App\Chat;

use App\Enums\NotificationKind;
use App\Forums\Identity;
use App\Mentions\Mentions;
use App\Models\ChatMessage;
use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\Notifier;

/**
 * @mentions in chat, in the app only. A mention reaches the account, or
 * the character's owner, only if they can read the channel (a mention in
 * a private room tells nobody outside it). An edit tells only people
 * newly mentioned.
 */
class ChatNotifications
{
    public function __construct(private Notifier $notifier, private Mentions $mentions, private ChatAccess $access) {}

    /**
     * @param  array<int, array{kind: string, id: int}>  $before  mentions the message had before an edit
     */
    public function mentioned(ChatMessage $message, array $before): void
    {
        $channel = $this->access->find($message->channel_id);

        if ($channel === null || $message->user_id === null) {
            return;
        }

        $already = array_map(fn (array $m) => $m['user']->id.':'.($m['character_id'] ?? 0), $this->mentions->recipients($before));
        $told = [];

        foreach ($this->mentions->recipients($this->mentions->inXml($message->parsed)) as $recipient) {
            $user = $recipient['user'];
            $key = $user->id.':'.($recipient['character_id'] ?? 0);

            if (in_array($key, $already, true) || isset($told[$user->id]) || ! $this->access->canView($user, $channel)) {
                continue;
            }

            $told[$user->id] = true;
            $this->notifier->send($user, NotificationKind::Chat, [
                'subject_key' => "chat:{$message->id}",
                'character_id' => $recipient['character_id'],
                'actor_user_id' => $message->user_id,
                'actor_character_id' => $message->character_id,
                'data' => [
                    'chat_message_id' => $message->id,
                    'channel' => $channel->name,
                    'url' => $channel->url().'?m='.$message->id,
                ],
            ]);
        }
    }

    /**
     * A hidden or deleted message's mentions go away for everyone.
     */
    public function forget(ChatMessage $message): void
    {
        $this->notifier->forget(NotificationKind::Chat, "chat:{$message->id}");
    }

    public function stillVisible(User $user, UserNotification $notification): bool
    {
        $id = $notification->data['chat_message_id'] ?? null;
        $message = is_int($id) ? ChatMessage::query()->shown()->find($id) : null;
        $channel = $message !== null ? $this->access->find($message->channel_id) : null;

        return $channel !== null && $this->access->canView($user, $channel);
    }

    public function text(UserNotification $notification): string
    {
        $actor = Identity::name($notification->actorUser, $notification->actorCharacter);
        $channel = (string) ($notification->data['channel'] ?? 'chat');

        return $notification->character !== null
            ? "{$actor} mentioned {$notification->character->name} in {$channel} chat"
            : "{$actor} mentioned you in {$channel} chat";
    }
}
