<?php

namespace App\Http\Controllers\Chat;

use App\Chat\ChatBot;
use App\Chat\ChatPresence;
use App\Chat\ChatPresenter;
use App\Chat\ChatReads;
use App\Chat\SpeakAs;
use App\Http\Controllers\Controller;
use App\Models\ChatCategory;
use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\ChatRestriction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The chat room: the channel list, one channel's recent history, who's
 * here, and the message box. Members only.
 */
class ChatController extends Controller
{
    public const PAGE = 50;

    use ResolvesChatAccess;

    public function __construct(
        private ChatPresenter $presenter,
        private ChatReads $reads,
    ) {}

    /**
     * /chat puts everyone in the default channel.
     */
    public function index(Request $request): RedirectResponse
    {
        $user = $request->user();
        $default = $this->chat()->defaultChannel();
        $channel = $default !== null && $this->chat()->canView($user, $default)
            ? $default
            : $this->chat()->visibleTo($user)->first();

        abort_if($channel === null, 404);

        return redirect($channel->url());
    }

    public function show(Request $request, SpeakAs $speakAs, ChatPresence $presence, ChatBot $bot, string $slug): Response
    {
        $user = $request->user();
        $channel = $this->channel($user, $slug);
        $moderator = $this->chat()->moderatesChannel($user, $channel);

        // From a notification: the history around that message.
        $around = (int) $request->query('m', 0);
        $messages = $around > 0 && $this->messageQuery($channel, $moderator)->whereKey($around)->exists()
            ? $this->around($channel, $moderator, $around)
            : $this->messageQuery($channel, $moderator)->orderByDesc('id')->limit(self::PAGE)->get()->reverse()->values();

        ChatPresenter::load($messages);
        $latest = (int) ($messages->max('id') ?? 0);

        if ($latest > 0) {
            $this->reads->markRead($user, $channel, max($latest, (int) $channel->last_message_id));
        }

        return Inertia::render('chat/Room', [
            'channel' => [
                'id' => $channel->id,
                'name' => $channel->name,
                'slug' => $channel->slug,
                'topic' => $channel->topic,
                'isIc' => $channel->is_ic,
                'isPrivate' => $channel->view_access->value === 'groups',
            ],
            'sidebar' => $this->sidebar($user, $channel),
            'messages' => $this->presenter->cards($messages, $user, $moderator),
            'hasOlder' => $messages->isNotEmpty() && $this->messageQuery($channel, $moderator)->where('id', '<', $messages->first()->id)->exists(),
            'highlight' => $around > 0 ? $around : null,
            // Accounts waiting for approval speak as themselves (SpeakAs offers them no characters).
            'speakAs' => $this->chat()->canPost($user, $channel) ? $speakAs->options($user, $channel) : [],
            'cannotPost' => $this->chat()->whyNotPost($user, $channel),
            'roster' => $presence->roster($user, $channel, $moderator),
            'moderator' => $moderator,
            'restrictions' => $moderator ? $this->restrictions($channel) : [],
            'botName' => $bot->name(),
            'maxLength' => ChatMessage::MAX_LENGTH,
            'isStaff' => $user->isStaff(),
        ]);
    }

    /**
     * Newer messages (after an id) or older ones (before an id), as JSON.
     */
    public function messages(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $channel = $this->channel($user, $slug);
        $moderator = $this->chat()->moderatesChannel($user, $channel);
        $after = (int) $request->query('after', 0);
        $before = (int) $request->query('before', 0);

        $query = $this->messageQuery($channel, $moderator);

        if ($before > 0) {
            $messages = $query->where('id', '<', $before)->orderByDesc('id')->limit(self::PAGE)->get()->reverse()->values();
        } else {
            $messages = $query->where('id', '>', $after)->orderBy('id')->limit(self::PAGE * 2)->get();
        }

        ChatPresenter::load($messages);

        if ($before === 0 && $messages->isNotEmpty()) {
            $this->reads->markRead($user, $channel, (int) $messages->max('id'));
        }

        return response()->json([
            'messages' => $this->presenter->cards($messages, $user, $moderator),
            'hasOlder' => $before > 0 && $messages->isNotEmpty()
                && $this->messageQuery($channel, $moderator)->where('id', '<', $messages->first()->id)->exists(),
        ]);
    }

    /**
     * One message, after a live "changed" (null when it's gone for this viewer).
     */
    public function message(Request $request, int $message): JsonResponse
    {
        $user = $request->user();
        $model = ChatMessage::query()->find($message);
        $channel = $model !== null ? $this->chat()->find($model->channel_id) : null;

        abort_if($channel === null || ! $this->chat()->canView($user, $channel), 404);

        $moderator = $this->chat()->moderatesChannel($user, $channel);

        if ($model->isHidden() && ! $moderator) {
            return response()->json(['message' => null]);
        }

        ChatPresenter::load(collect([$model]));

        return response()->json(['message' => $this->presenter->cards([$model], $user, $moderator)[0]]);
    }

    /**
     * Unread counts for the channel list, after live activity elsewhere.
     */
    public function unread(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['unread' => $this->reads->unread($user, $this->chat()->visibleTo($user)->keys()->all())]);
    }

    public function read(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $channel = $this->channel($user, $slug);
        $id = (int) $request->input('id', 0);

        if ($id > 0 && $id <= (int) $channel->last_message_id) {
            $this->reads->markRead($user, $channel, $id);
        }

        return response()->json(['ok' => true]);
    }

    private function channel(User $user, string $slug): ChatChannel
    {
        $channel = $this->chat()->findBySlug($slug);
        abort_if($channel === null || ! $this->chat()->canView($user, $channel), 404);

        return $channel;
    }

    /**
     * @return Builder<ChatMessage>
     */
    private function messageQuery(ChatChannel $channel, bool $moderator): Builder
    {
        return ChatMessage::query()->where('channel_id', $channel->id)->when(! $moderator, fn (Builder $q) => $q->shown());
    }

    /**
     * @return Collection<int, ChatMessage>
     */
    private function around(ChatChannel $channel, bool $moderator, int $id)
    {
        $before = $this->messageQuery($channel, $moderator)->where('id', '<', $id)->orderByDesc('id')->limit(self::PAGE / 2)->get();
        $after = $this->messageQuery($channel, $moderator)->where('id', '>=', $id)->orderBy('id')->limit(self::PAGE / 2)->get();

        return $before->reverse()->values()->merge($after)->values();
    }

    /**
     * Channels the member can read, under their categories, with new-message counts.
     *
     * @return array<int, array{name: string|null, channels: array<int, array<string, mixed>>}>
     */
    private function sidebar(User $user, ChatChannel $current): array
    {
        $channels = $this->chat()->visibleTo($user);
        $unread = $this->reads->unread($user, $channels->keys()->all());
        $categories = ChatCategory::query()->orderBy('position')->orderBy('id')->get()->keyBy('id');
        $groups = [];

        foreach ($channels as $channel) {
            $key = $channel->category_id !== null && $categories->has($channel->category_id) ? $channel->category_id : 0;
            $groups[$key] ??= ['name' => $key ? $categories[$key]->name : null, 'channels' => []];
            $groups[$key]['channels'][] = [
                'id' => $channel->id,
                'name' => $channel->name,
                'url' => $channel->url(),
                'isIc' => $channel->is_ic,
                'isPrivate' => $channel->view_access->value === 'groups',
                'current' => $channel->id === $current->id,
                'unread' => $channel->id === $current->id ? 0 : ($unread[$channel->id] ?? 0),
            ];
        }

        return array_values($groups);
    }

    /**
     * Mutes and removals in force here, for the channel's moderators.
     *
     * @return array<int, array<string, mixed>>
     */
    private function restrictions(ChatChannel $channel): array
    {
        return ChatRestriction::query()->active()->with(['user', 'by'])->where('channel_id', $channel->id)->latest('id')->get()
            ->map(fn (ChatRestriction $r) => [
                'id' => $r->id,
                'kind' => $r->kind,
                'account' => $r->user->name ?? 'Unknown member',
                'until' => $r->until?->toIso8601String(),
                'by' => $r->by->name ?? null,
                'reason' => $r->reason,
            ])->all();
    }
}
