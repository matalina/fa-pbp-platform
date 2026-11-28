<?php

namespace App\Search\Areas;

use App\Forums\Identity;
use App\Models\ConversationParticipant;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Search\Excerpt;
use App\Search\SearchArea;
use App\Search\SearchQuery;
use App\Search\SearchResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Private messages, searchable only by their participants: the query
 * itself is limited to conversations the viewer is in now (not ones they
 * left), so nothing else can ever come back. Staff get no wider view.
 * A message is found by its text, a conversation by its subject (which
 * finds its first message).
 */
class MessageSearch implements SearchArea
{
    public function key(): string
    {
        return 'messages';
    }

    public function label(): string
    {
        return 'Private messages';
    }

    public function availableTo(?User $viewer): bool
    {
        return $viewer !== null && ! $viewer->isDeletedMember();
    }

    public function search(SearchQuery $query, ?User $viewer, int $perPage, int $page): LengthAwarePaginator
    {
        $messages = PrivateMessage::query()
            ->select('private_messages.*')
            ->join('conversations', 'conversations.id', '=', 'private_messages.conversation_id')
            ->whereIn('private_messages.conversation_id', ConversationParticipant::query()
                ->select('conversation_id')
                ->where('user_id', $viewer->id ?? 0)
                ->whereNull('left_at'))
            ->written()
            ->where(function (Builder $where) use ($query) {
                $where->where(fn (Builder $text) => $query->match($text, ['private_messages.message']))
                    ->orWhere(fn (Builder $subject) => $subject
                        ->whereRaw('private_messages.id = (select min(first.id) from private_messages as first where first.conversation_id = conversations.id)')
                        ->where(fn (Builder $s) => $query->match($s, ['conversations.subject'])));
            })
            ->with(['conversation', 'user', 'aboutCharacter'])
            ->orderByDesc('private_messages.created_at')->orderByDesc('private_messages.id');

        // Forum filters don't apply: a message isn't in a forum.
        if ($query->forumId !== null) {
            $messages->whereRaw('1 = 0');
        }

        if ($query->by !== null) {
            $query->by['kind'] === 'a'
                ? $messages->where('private_messages.user_id', $query->by['id'])
                // Messages are never sent as characters; this finds those about one.
                : $messages->where('private_messages.about_character_id', $query->by['id']);
        }

        if ($query->from !== null) {
            $messages->where('private_messages.created_at', '>=', $query->from->copy()->startOfDay());
        }

        if ($query->to !== null) {
            $messages->where('private_messages.created_at', '<=', $query->to->copy()->endOfDay());
        }

        $terms = [...$query->words(), ...$query->phrases()];

        return $messages->paginate($perPage, ['*'], 'page', $page)->through(fn (PrivateMessage $message) => new SearchResult(
            title: $message->conversation->subject,
            url: $message->url(),
            excerpt: Excerpt::make($message->message, $terms),
            meta: [
                Identity::accountName($message->user),
                'Private message',
                $message->aboutCharacter ? "Re: {$message->aboutCharacter->name}" : null,
            ],
            at: $message->created_at?->toIso8601String(),
        ));
    }
}
