<?php

namespace App\Chat;

use App\Events\ChatActivity;
use App\Formatting\CharacterTags;
use App\Formatting\Formatter;
use App\Jobs\ChatBotReply;
use App\Mentions\Mentions;
use App\Models\Character;
use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\User;
use App\Moderation\ModerationLog;
use Illuminate\Support\Facades\DB;

/**
 * Saves what people say in chat, and what moderators do to it. Every
 * change is sent live to the channel (the event carries only an id; pages
 * fetch the message under their own access rules).
 */
class ChatWriter
{
    public function __construct(
        private Formatter $formatter,
        private Mentions $mentions,
        private ChatNotifications $notifications,
        private ChatReads $reads,
        private ModerationLog $log,
    ) {}

    /**
     * The stored XML for chat text: BBCode and Markdown for short messages.
     */
    public function parse(string $text): string
    {
        CharacterTags::flush();

        return $this->formatter->parse($text, 'chat');
    }

    /**
     * A member says something, as their account or a character. "/me …"
     * is an emote ("Nox shakes the snow off").
     */
    public function say(User $user, ChatChannel $channel, string $text, ?Character $character): ChatMessage
    {
        $text = trim($text);
        $kind = ChatMessage::MESSAGE;

        if (preg_match('#^/me\s+(.+)$#su', $text, $m)) {
            $kind = ChatMessage::EMOTE;
            $text = trim($m[1]);
        }

        $text = $this->mentions->normalise($text);

        $message = DB::transaction(function () use ($user, $channel, $text, $character, $kind) {
            $message = ChatMessage::create([
                'channel_id' => $channel->id,
                'user_id' => $user->id,
                'character_id' => $character?->id,
                'kind' => $kind,
                'message' => $text,
                'parsed' => $this->parse($text),
            ]);

            $channel->forceFill(['last_message_id' => $message->id])->saveQuietly();

            return $message;
        });

        $this->reads->markRead($user, $channel, $message->id);
        ChatActivity::dispatch($channel->id, ChatActivity::POSTED, $message->id);
        $this->notifications->mentioned($message, []);

        $bot = app(ChatBot::class);

        if ($channel->bot_enabled && $bot->isAddressedIn($text)) {
            ChatBotReply::dispatch($channel->id, $character->name ?? $user->name, $bot->isGreetingIn($text))
                ->delay(now()->addSecond())->afterCommit();
        }

        return $message;
    }

    /**
     * The writer changes their own message. It's marked edited; the
     * earlier text is kept for moderators.
     */
    public function edit(ChatMessage $message, string $text): ChatMessage
    {
        $text = $this->mentions->normalise(trim($text));

        if ($text === $message->message) {
            return $message;
        }

        $before = $this->mentions->inXml($message->parsed);

        DB::transaction(function () use ($message, $text) {
            DB::table('chat_message_revisions')->insert([
                'chat_message_id' => $message->id,
                'message' => $message->message,
                'created_at' => now(),
            ]);

            $message->forceFill([
                'message' => $text,
                'parsed' => $this->parse($text),
                'edited_at' => now(),
            ])->save();
        });

        ChatActivity::dispatch($message->channel_id, ChatActivity::CHANGED, $message->id);
        $this->notifications->mentioned($message, $before);

        return $message;
    }

    public function botSay(ChatChannel $channel, string $text): ChatMessage
    {
        return $this->botMessage($channel, ChatMessage::BOT, $text);
    }

    /**
     * FAbot announces a new forum thread or reply.
     *
     * @param  array{starts: bool, forum: string, title: string, url: string, who: string, post_id: int}  $data
     */
    public function announce(ChatChannel $channel, array $data): ChatMessage
    {
        $text = ($data['starts'] ? 'New thread' : 'New reply')." in {$data['forum']}: {$data['title']}, by {$data['who']}";

        return $this->botMessage($channel, ChatMessage::ANNOUNCE, $text, $data);
    }

    public function hide(User $by, ChatMessage $message, ?string $reason): void
    {
        $message->forceFill(['hidden_at' => now(), 'hidden_by' => $by->id])->save();
        $this->logged($by, 'chat.hide', $message, $reason);
        ChatActivity::dispatch($message->channel_id, ChatActivity::CHANGED, $message->id);
        $this->notifications->forget($message);
    }

    public function restore(User $by, ChatMessage $message): void
    {
        $message->forceFill(['hidden_at' => null, 'hidden_by' => null])->save();
        $this->logged($by, 'chat.restore', $message, null);
        ChatActivity::dispatch($message->channel_id, ChatActivity::CHANGED, $message->id);
    }

    /**
     * Gone for good. The log keeps who said it, never the text.
     */
    public function delete(User $by, ChatMessage $message, ?string $reason): void
    {
        $this->logged($by, 'chat.delete', $message, $reason);
        $this->notifications->forget($message);
        $channelId = $message->channel_id;
        $id = $message->id;
        $message->delete();
        ChatActivity::dispatch($channelId, ChatActivity::DELETED, $id);
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    private function botMessage(ChatChannel $channel, string $kind, string $text, ?array $data = null): ChatMessage
    {
        $message = ChatMessage::create([
            'channel_id' => $channel->id,
            'kind' => $kind,
            'message' => $text,
            'parsed' => $kind === ChatMessage::ANNOUNCE ? null : $this->parse($text),
            'data' => $data,
        ]);

        $channel->forceFill(['last_message_id' => $message->id])->saveQuietly();
        ChatActivity::dispatch($channel->id, ChatActivity::POSTED, $message->id);

        return $message;
    }

    private function logged(User $by, string $action, ChatMessage $message, ?string $reason): void
    {
        $entry = $this->log->record($by, $action, null, $reason, [
            'chat_message_id' => $message->id,
            'channel' => $message->channel->name ?? null,
        ], $message->user_id);

        $entry->forceFill(['chat_channel_id' => $message->channel_id])->save();
    }
}
