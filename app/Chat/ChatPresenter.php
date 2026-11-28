<?php

namespace App\Chat;

use App\Formatting\Formatter;
use App\Formatting\PostFormatter;
use App\Forums\Identity;
use App\Models\Character;
use App\Models\ChatMessage;
use App\Models\User;
use App\Support\CssColour;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Chat messages as the page shows them: who said it (the character in
 * their speech colour, the account, or FAbot), when, and the rendered
 * text. Moderators also get hidden messages, marked hidden.
 */
class ChatPresenter
{
    public function __construct(
        private Formatter $formatter,
        private PostFormatter $posts,
        private ChatBot $bot,
    ) {}

    /**
     * @param  iterable<ChatMessage>  $messages
     * @return array<int, array<string, mixed>>
     */
    public function cards(iterable $messages, User $viewer, bool $moderator): array
    {
        $messages = collect($messages);
        $raw = [];
        $posters = [];
        $names = [];

        foreach ($messages as $message) {
            if ($message->kind === ChatMessage::ANNOUNCE) {
                continue;
            }

            if ($message->parsed === null) {
                $message->parsed = app(ChatWriter::class)->parse($message->message);
                $message->saveQuietly();
            }

            $raw[$message->id] = $this->formatter->render($message->parsed);
            $posters[$message->id] = $message->character_id;
            $names[$message->id] = $message->character->name ?? $message->user->name ?? null;
        }

        $html = $raw === [] ? [] : $this->posts->finish($raw, $posters, $names);

        return $messages->map(fn (ChatMessage $m) => $this->card($m, $html[$m->id] ?? null, $viewer, $moderator))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function card(ChatMessage $message, ?string $html, User $viewer, bool $moderator): array
    {
        $mine = $message->user_id === $viewer->id && ! $message->isFromBot();

        return [
            'id' => $message->id,
            'kind' => $message->kind,
            'html' => $message->kind === ChatMessage::ANNOUNCE ? $this->announcement($message) : (string) $html,
            'at' => $message->created_at?->toIso8601String(),
            'edited' => $message->edited_at !== null,
            'hidden' => $message->isHidden(),
            'who' => $this->speaker($message->isFromBot() ? null : $message->user, $message->character, $message->isFromBot()),
            'mine' => $mine,
            // Only the writer edits; moderators hide and delete.
            'source' => $mine ? $message->message : null,
            'canReport' => ! $mine && ! $message->isFromBot(),
            'canModerate' => $moderator,
        ];
    }

    /**
     * Who said something, for messages and the people list.
     *
     * @return array{kind: string, name: string, initials: string, avatar: string|null, url: string|null, style: string, owner: string|null}
     */
    public function speaker(?User $user, ?Character $character, bool $bot = false): array
    {
        if ($bot) {
            $name = $this->bot->name();

            return ['kind' => 'bot', 'name' => $name, 'initials' => Identity::initials($name), 'avatar' => Identity::avatarUrl($this->bot->avatar()),
                'url' => null, 'style' => '', 'owner' => null];
        }

        $card = Identity::card($user, $character);

        return [
            'kind' => $card['kind'],
            'name' => $card['name'],
            'initials' => $card['initials'],
            'avatar' => $card['avatar'],
            'url' => $card['url'],
            'style' => $this->colours($character),
            // Chat is for members, who may see who plays a character.
            'owner' => $character !== null ? Identity::accountName($character->owner) : null,
        ];
    }

    /**
     * A character's speech colours as the CSS variables the .fa-ct class reads.
     */
    public function colours(?Character $character): string
    {
        if ($character === null) {
            return '';
        }

        $dark = CssColour::normalise($character->speech_color_dark);
        $light = CssColour::normalise($character->speech_color_light) ?? $dark;
        $vars = array_filter([$light !== null ? "--fa-cl:{$light}" : null, $dark !== null ? "--fa-cd:{$dark}" : null]);

        return implode(';', $vars);
    }

    /**
     * "New thread in Forum: Title, by Name", linked.
     */
    private function announcement(ChatMessage $message): string
    {
        $data = $message->data ?? [];
        $what = ($data['starts'] ?? false) ? 'New thread' : 'New reply';

        return sprintf(
            '<p>%s in <strong>%s</strong>: <a href="%s">%s</a>, by %s</p>',
            $what,
            e((string) ($data['forum'] ?? '')),
            e((string) ($data['url'] ?? '#')),
            e((string) ($data['title'] ?? '')),
            e((string) ($data['who'] ?? '')),
        );
    }

    /**
     * Eager loads for a set of messages.
     *
     * @param  Collection<int, ChatMessage>  $messages
     */
    public static function load(Collection $messages): void
    {
        EloquentCollection::make($messages->all())->load(['user', 'character.owner']);
    }
}
