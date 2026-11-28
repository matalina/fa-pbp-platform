<?php

namespace App\Http\Controllers\Messages;

use App\Forums\Identity;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Forums\PostingController;
use App\Messages\Blocks;
use App\Messages\ConversationWriter;
use App\Messages\Inbox;
use App\Messages\MessageAccess;
use App\Messages\MessageCards;
use App\Messages\MessageNotifications;
use App\Models\Character;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Draft;
use App\Models\PrivateMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The inbox, starting a conversation, a conversation's page, and the
 * links that jump into one: a message's permalink, the first unread
 * message and the last one.
 */
class ConversationController extends Controller
{
    public const PER_PAGE = 20;

    public function __construct(private MessageAccess $access) {}

    public function index(Request $request, Inbox $inbox): Response
    {
        $user = $request->user();
        $folder = $request->query('folder') === Inbox::ARCHIVED ? Inbox::ARCHIVED : Inbox::INBOX;
        $page = $inbox->query($user, $folder)->with('lastSender')->paginate(25)->withQueryString();

        $others = $this->othersIn($page->getCollection(), $user);

        return Inertia::render('messages/Inbox', [
            'folder' => $folder,
            'conversations' => $page->getCollection()->map(function (Conversation $c) use ($user, $others) {
                $unread = Inbox::isUnread($c, $user);
                $names = $others[$c->id] ?? [];

                return [
                    'id' => $c->id,
                    'subject' => $c->subject,
                    'url' => $unread ? "/messages/{$c->id}/unread" : $c->url(),
                    'with' => array_slice($names, 0, 3),
                    'withMore' => max(0, count($names) - 3),
                    'messages' => $c->messages_count,
                    'unread' => $unread,
                    'muted' => $c->getAttribute('my_muted_at') !== null,
                    'archived' => $c->getAttribute('my_archived_at') !== null,
                    'last' => $c->last_message_at === null ? null : [
                        'by' => Identity::accountName($c->lastSender),
                        'at' => $c->last_message_at->toIso8601String(),
                    ],
                ];
            })->values()->all(),
            'pagination' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
            'unread' => $inbox->unreadCount($user),
            'canSend' => $this->access->canSend($user),
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->access->canSend($user), 403);

        // /messages/new?to=7 starts with someone filled in (from their page).
        $to = $request->integer('to');
        $recipient = $to > 0 ? User::query()->find($to) : null;

        return Inertia::render('messages/NewConversation', [
            'to' => $recipient !== null && $recipient->id !== $user->id && $this->access->canReceive($recipient)
                ? [['id' => $recipient->id, 'name' => $recipient->name, 'detail' => 'Account']]
                : [],
            'draft' => Draft::forPage($user, 'pm:0'),
            'maxPeople' => MessageAccess::MAX_PARTICIPANTS - 1,
        ]);
    }

    public function store(Request $request, ConversationWriter $writer): RedirectResponse
    {
        abort_unless($this->access->canSend($request->user()), 403);

        $data = $request->validate([
            'to' => ['required', 'array', 'min:1', 'max:'.(MessageAccess::MAX_PARTICIPANTS - 1)],
            'to.*' => ['integer'],
            'subject' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:'.PostingController::MAX_MESSAGE],
            'about' => ['nullable', 'integer'],
        ], [
            'to.required' => 'Pick at least one member to send it to.',
            'subject.required' => 'Give the conversation a subject.',
        ]);

        $recipients = User::query()->whereIn('id', $data['to'])->get();

        if ($recipients->count() !== count(array_unique($data['to']))) {
            return back()->withErrors(['to' => 'One of those members wasn’t found.']);
        }

        $conversation = $writer->start($request->user(), $recipients, trim($data['subject']), $data['message'], $this->about($data['about'] ?? null));
        Draft::forget($request->user(), 'pm:0');

        return redirect($conversation->url());
    }

    public function show(Request $request, MessageCards $cards, ConversationWriter $writer, Blocks $blocks, int $conversation): Response|RedirectResponse
    {
        $user = $request->user();
        $model = $this->find($request, $conversation);
        $member = $this->access->isMember($user, $model);

        $messages = $this->messages($model)->paginate(self::PER_PAGE)->withQueryString();

        if ($messages->currentPage() > $messages->lastPage()) {
            return redirect($model->url().'?page='.$messages->lastPage());
        }

        $me = $model->participant($user);
        $newest = collect($messages->items())->max('created_at');

        if ($member && $newest !== null) {
            $writer->markRead($user, $model, $newest);
            app(MessageNotifications::class)->read($user, $model);
        }

        $numberBefore = $this->messages($model)->written()
            ->where('private_messages.id', '<', collect($messages->items())->min('id') ?? 0)->count();
        $people = $model->participants()->with('user')->orderBy('created_at')->get();
        $blocked = $blocks->blockedIds($user);

        return Inertia::render('messages/Conversation', [
            'conversation' => [
                'id' => $model->id,
                'subject' => $model->subject,
                'url' => $model->url(),
                'muted' => $me?->muted_at !== null,
                'archived' => $me?->archived_at !== null,
                'isMember' => $member,
                // A moderator reading a reported conversation: read-only.
                'asModerator' => ! $member,
            ],
            'people' => $people->filter->isActive()->map(fn ($p) => [
                'id' => $p->user_id,
                'name' => Identity::accountName($p->user),
                'url' => $p->user !== null && ! $p->user->isDeletedMember() ? $p->user->profileUrl() : null,
                'isMe' => $p->user_id === $user->id,
                'blocked' => in_array($p->user_id, $blocked, true),
                'canBlock' => $member && $p->user_id !== $user->id && $p->user !== null && ! $p->user->isStaff() && ! $p->user->isDeletedMember(),
            ])->values()->all(),
            'messages' => $cards->cards($user, $messages->getCollection(), $numberBefore + 1, $member && $this->access->canSend($user)),
            'pagination' => [
                'current' => $messages->currentPage(),
                'last' => $messages->lastPage(),
                'total' => $messages->total(),
            ],
            'reply' => $member && $this->access->canSend($user) ? [
                'draft' => Draft::forPage($user, "conversation:{$model->id}"),
            ] : null,
            'maxPeople' => MessageAccess::MAX_PARTICIPANTS,
            // Reporting a message arrives with the safety tools.
            'canReport' => false,
        ]);
    }

    /**
     * /messages/m/{message}: the page of its conversation that holds it.
     */
    public function message(Request $request, int $message): RedirectResponse
    {
        $model = PrivateMessage::query()->findOrFail($message);
        $conversation = $this->find($request, $model->conversation_id);

        return redirect($this->pageUrl($conversation, $model));
    }

    /**
     * The first message the member hasn't read, or the last one.
     */
    public function firstUnread(Request $request, int $conversation): RedirectResponse
    {
        $model = $this->find($request, $conversation);
        $readAt = $model->participant($request->user())?->read_at;

        $first = $this->messages($model)->written()
            ->when($readAt !== null, fn (Builder $q) => $q->where('private_messages.created_at', '>', $readAt))
            ->where(fn (Builder $q) => $q->whereNull('private_messages.user_id')->orWhere('private_messages.user_id', '!=', $request->user()->id))
            ->first();

        return $first !== null ? redirect($this->pageUrl($model, $first)) : $this->last($request, $conversation);
    }

    public function last(Request $request, int $conversation): RedirectResponse
    {
        $model = $this->find($request, $conversation);
        $last = $this->messages($model)->reorder()->orderByDesc('private_messages.created_at')->orderByDesc('private_messages.id')->first();

        return redirect($last !== null ? $this->pageUrl($model, $last) : $model->url());
    }

    public function find(Request $request, int $conversation): Conversation
    {
        $model = Conversation::query()->find($conversation);

        // Not yours: it doesn't exist, as far as you can tell.
        abort_if($model === null || ! $this->access->canView($request->user(), $model), 404);

        return $model;
    }

    public function pageUrl(Conversation $conversation, PrivateMessage $message): string
    {
        $before = $this->messages($conversation)
            ->where(fn (Builder $query) => $query
                ->where('private_messages.created_at', '<', $message->created_at)
                ->orWhere(fn (Builder $query) => $query->where('private_messages.created_at', $message->created_at)->where('private_messages.id', '<', $message->id)))
            ->count();

        $page = intdiv($before, self::PER_PAGE) + 1;

        return $conversation->url().($page > 1 ? "?page={$page}" : '')."#m{$message->id}";
    }

    /**
     * @return Builder<PrivateMessage>
     */
    private function messages(Conversation $conversation): Builder
    {
        return PrivateMessage::query()->where('conversation_id', $conversation->id)
            ->orderBy('private_messages.created_at')->orderBy('private_messages.id');
    }

    private function about(?int $id): ?Character
    {
        if ($id === null) {
            return null;
        }

        $character = Character::query()->publicProfiles()->find($id);

        abort_if($character === null, 422, 'That character wasn’t found.');

        return $character;
    }

    /**
     * The other people in each conversation, by name.
     *
     * @param  Collection<int, Conversation>  $conversations
     * @return array<int, array<int, string>>
     */
    private function othersIn(Collection $conversations, User $user): array
    {
        $out = [];

        $rows = ConversationParticipant::query()
            ->with('user')
            ->whereIn('conversation_id', $conversations->pluck('id'))
            ->whereNull('left_at')
            ->where('user_id', '!=', $user->id)
            ->orderBy('created_at')
            ->get();

        foreach ($rows as $row) {
            $out[$row->conversation_id][] = Identity::accountName($row->user);
        }

        return $out;
    }
}
