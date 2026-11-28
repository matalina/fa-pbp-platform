<?php

namespace App\Chat;

use App\Models\ChatBotLine;
use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\Cache;

/**
 * FAbot, the built-in chat bot that replaces the old IRC one. It greets
 * people when they join a channel with a random welcome, and answers with
 * a random saying when someone says its name ("How are you, {name}?"
 * when they also say hi, hey or hello). Staff change its name,
 * avatar, welcomes and sayings, and pick the channels it speaks in.
 *
 * Its messages are saved in the channel's history like anyone's. It never
 * greets members who hide from Who's online (that would show they're
 * there), and greets each person in a channel at most once every few
 * hours.
 */
class ChatBot
{
    public const DEFAULT_NAME = 'FAbot';

    public const NAME_SETTING = 'chat_bot_name';

    public const AVATAR_SETTING = 'chat_bot_avatar';

    public const GREET_AGAIN_AFTER_HOURS = 6;

    /** The old IRC bot's answer to "hi FAbot". */
    public const GREETING_REPLY = 'How are you, {name}?';

    public function __construct(private SiteSettings $settings) {}

    public function name(): string
    {
        $name = trim((string) $this->settings->get(self::NAME_SETTING, self::DEFAULT_NAME));

        return $name !== '' ? $name : self::DEFAULT_NAME;
    }

    public function avatar(): ?string
    {
        $avatar = $this->settings->get(self::AVATAR_SETTING);

        return is_string($avatar) && $avatar !== '' ? $avatar : null;
    }

    /**
     * Whether a message talks to the bot: its name as a word, any capitals.
     */
    public function isAddressedIn(string $text): bool
    {
        // A mention token's name part doesn't count twice, but still counts.
        $text = (string) preg_replace('/@"([^"\n]{1,80})"#[ac]\d{1,10}/', '$1', $text);

        return (bool) preg_match('/(?<![\p{L}\p{N}_])'.preg_quote($this->name(), '/').'(?![\p{L}\p{N}_])/iu', $text);
    }

    /**
     * Whether a message says hi, hey or hello, as whole words (so "this"
     * and "they" don't count).
     */
    public function isGreetingIn(string $text): bool
    {
        return (bool) preg_match('/(?<![\p{L}\p{N}_])(?:hi|hey|hello)(?![\p{L}\p{N}_])/iu', $text);
    }

    /**
     * Answers someone who talked to it: "How are you?" to a greeting,
     * otherwise a random saying.
     */
    public function reply(ChatChannel $channel, string $toName, bool $greeting = false): ?ChatMessage
    {
        if (! $channel->bot_enabled) {
            return null;
        }

        return $greeting
            ? app(ChatWriter::class)->botSay($channel, str_replace('{name}', $this->plain($toName), self::GREETING_REPLY))
            : $this->say($channel, ChatBotLine::SAYING, $toName);
    }

    /**
     * Greets someone who just joined, unless they hide, can't speak here,
     * or were greeted lately.
     */
    public function welcome(ChatChannel $channel, User $user, string $name): ?ChatMessage
    {
        if (! $channel->bot_enabled || $user->hide_online || ! app(ChatAccess::class)->canPost($user, $channel)) {
            return null;
        }

        if (! ChatBotLine::query()->where('kind', ChatBotLine::WELCOME)->exists()) {
            return null;
        }

        if (! Cache::add("chat-welcomed:{$channel->id}:{$user->id}", true, now()->addHours(self::GREET_AGAIN_AFTER_HOURS))) {
            return null;
        }

        return $this->say($channel, ChatBotLine::WELCOME, $name);
    }

    private function say(ChatChannel $channel, string $kind, string $toName): ?ChatMessage
    {
        $line = ChatBotLine::query()->where('kind', $kind)->inRandomOrder()->first();

        if ($line === null) {
            return null;
        }

        return app(ChatWriter::class)->botSay($channel, str_replace('{name}', $this->plain($toName), $line->text));
    }

    /**
     * Plain text: the name someone chose can't add formatting to the line.
     */
    private function plain(string $name): string
    {
        return str_replace(['[', ']'], ['(', ')'], $name);
    }
}
