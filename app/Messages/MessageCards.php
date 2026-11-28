<?php

namespace App\Messages;

use App\Formatting\Formatter;
use App\Formatting\PostFormatter;
use App\Forums\Identity;
use App\Models\Character;
use App\Models\PrivateMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Turns a page of messages into what the conversation page shows: the
 * sender's account card (a deleted member shows as "Deleted member"), the
 * "re: [character]" link, the text rendered like a post, and notices for
 * people added or leaving.
 */
class MessageCards
{
    public function __construct(private PostFormatter $postFormatter, private Formatter $formatter) {}

    /**
     * @param  Collection<int, PrivateMessage>  $messages
     * @return array<int, array<string, mixed>>
     */
    public function cards(?User $viewer, Collection $messages, int $firstNumber, bool $canWrite): array
    {
        $messages->loadMissing(['user', 'aboutCharacter', 'editor']);
        $messages->loadCount('revisions');
        $html = $this->render($messages->reject(fn (PrivateMessage $m) => $m->isNotice()));
        $names = $this->noticeNames($messages);
        $number = $firstNumber;

        return $messages->values()->map(function (PrivateMessage $message) use ($viewer, $html, $names, $canWrite, &$number) {
            if ($message->isNotice()) {
                return [
                    'id' => $message->id,
                    'kind' => $message->kind,
                    'createdAt' => $message->created_at?->toIso8601String(),
                    'text' => $this->noticeText($message, $names),
                ];
            }

            $mine = $viewer !== null && $message->user_id === $viewer->id;

            return [
                'id' => $message->id,
                'kind' => PrivateMessage::MESSAGE,
                'number' => $number++,
                'url' => $message->url(),
                'createdAt' => $message->created_at?->toIso8601String(),
                'editedAt' => $message->edited_at?->toIso8601String(),
                'html' => $html[$message->id] ?? '',
                'author' => Identity::card($message->user, null),
                'about' => $this->about($message->aboutCharacter),
                'aboutId' => $message->about_character_id,
                'isMine' => $mine,
                'canEdit' => $mine && $canWrite,
                'source' => $message->message,
                'format' => $message->format,
                'edit' => $message->edited_at === null ? null : [
                    'reason' => $message->edit_reason,
                    'historyUrl' => ($message->revisions_count ?? 0) > 0 ? "/messages/m/{$message->id}/history" : null,
                ],
            ];
        })->all();
    }

    /**
     * @param  iterable<PrivateMessage>  $messages
     * @return array<int, string> message id => HTML
     */
    public function render(iterable $messages): array
    {
        $raw = [];
        $posters = [];
        $names = [];

        foreach ($messages as $message) {
            if ($message->parsed === null) {
                $message->parsed = $this->postFormatter->parse($message->message, $message->format);
                $message->saveQuietly();
            }

            $raw[$message->id] = $this->formatter->render($message->parsed);
            // Sent as the account: character tags fall back to the theme's colour.
            $posters[$message->id] = null;
            $names[$message->id] = Identity::accountName($message->user);
        }

        return $raw === [] ? [] : $this->postFormatter->finish($raw, $posters, $names);
    }

    /**
     * @return array{id: int, name: string, url: string|null}|null
     */
    public function about(?Character $character): ?array
    {
        if ($character === null) {
            return null;
        }

        // Drafts and rejected characters have no public page to link.
        return [
            'id' => $character->id,
            'name' => $character->name,
            'url' => $character->isPublic() ? $character->url() : null,
        ];
    }

    /**
     * @param  Collection<int, PrivateMessage>  $messages
     * @return array<int, string> user id => account name
     */
    private function noticeNames(Collection $messages): array
    {
        $ids = [];

        foreach ($messages as $message) {
            if ($message->kind === PrivateMessage::ADDED) {
                $ids = [...$ids, ...array_map('intval', (array) ($message->data['user_ids'] ?? []))];
            }
        }

        return User::query()->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (User $u) => [$u->id => Identity::accountName($u)])->all();
    }

    /**
     * @param  array<int, string>  $names
     */
    private function noticeText(PrivateMessage $message, array $names): string
    {
        $by = Identity::accountName($message->user);

        if ($message->kind === PrivateMessage::LEFT) {
            return "{$by} left the conversation.";
        }

        $added = array_map(fn ($id) => $names[$id] ?? 'Unknown member', $message->data['user_ids'] ?? []);
        $list = count($added) > 1
            ? implode(', ', array_slice($added, 0, -1)).' and '.end($added)
            : ($added[0] ?? 'someone');

        return "{$by} added {$list}.";
    }
}
