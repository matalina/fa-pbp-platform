<?php

namespace App\Messages;

use App\Events\PrivateMessageEdited;
use App\Events\PrivateMessageSent;
use App\Formatting\PostFormatter;
use App\Mentions\Mentions;
use App\Models\Character;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Post;
use App\Models\PrivateMessage;
use App\Models\PrivateMessageRevision;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Starts conversations, sends and edits messages, and keeps each
 * participant's own state (read, muted, archived, left).
 */
class ConversationWriter
{
    public function __construct(
        private PostFormatter $formatter,
        private Mentions $mentions,
        private MessageAccess $access,
        private Blocks $blocks,
    ) {}

    /**
     * @param  Collection<int, User>  $recipients
     */
    public function start(User $sender, Collection $recipients, string $subject, string $message, ?Character $about = null): Conversation
    {
        $recipients = $this->checkRecipients($sender, $recipients, 'to');

        return DB::transaction(function () use ($sender, $recipients, $subject, $message, $about) {
            $conversation = Conversation::create([
                'subject' => $subject,
                'user_id' => $sender->id,
            ]);

            foreach ([$sender, ...$recipients->all()] as $user) {
                ConversationParticipant::create([
                    'conversation_id' => $conversation->id,
                    'user_id' => $user->id,
                    'added_by' => $user->id === $sender->id ? null : $sender->id,
                ]);
            }

            $this->addMessage($sender, $conversation, $message, $about, true);

            return $conversation;
        });
    }

    public function reply(User $sender, Conversation $conversation, string $message, ?Character $about = null): PrivateMessage
    {
        return DB::transaction(fn () => $this->addMessage($sender, $conversation, $message, $about, false));
    }

    /**
     * Edits your own message, keeping the version it replaces; the
     * participants can see earlier versions, as with posts.
     */
    public function edit(User $editor, PrivateMessage $message, string $text, ?string $reason = null, ?Character $about = null, bool $changeAbout = false): void
    {
        $text = $this->mentions->normalise($text);
        $before = $this->mentions->inXml($message->parsed);

        DB::transaction(function () use ($editor, $message, $text, $reason, $about, $changeAbout) {
            if ($text !== $message->message) {
                PrivateMessageRevision::create([
                    'private_message_id' => $message->id,
                    'message' => $message->message,
                    'format' => $message->format,
                    'edited_by' => $editor->id,
                    'reason' => $reason,
                ]);
            }

            $message->forceFill([
                'message' => $text,
                'parsed' => $this->formatter->parse($text, $message->format),
                'edited_at' => now(),
                'edited_by' => $editor->id,
                'edit_reason' => $reason,
                ...($changeAbout ? ['about_character_id' => $about?->id] : []),
            ])->save();
        });

        PrivateMessageEdited::dispatch($message->id, $before);
    }

    /**
     * Adds people (any participant may). They see the whole conversation;
     * a notice in it says who added whom.
     *
     * @param  Collection<int, User>  $users
     */
    public function addParticipants(User $by, Conversation $conversation, Collection $users): void
    {
        $users = $this->checkRecipients($by, $users, 'users', $conversation);

        DB::transaction(function () use ($by, $conversation, $users) {
            foreach ($users as $user) {
                $existing = ConversationParticipant::query()->where('conversation_id', $conversation->id)->where('user_id', $user->id)->first();

                if ($existing !== null) {
                    // Someone who left comes back; they read on from where they were.
                    $existing->forceFill(['left_at' => null, 'archived_at' => null, 'added_by' => $by->id])->save();
                } else {
                    ConversationParticipant::create([
                        'conversation_id' => $conversation->id,
                        'user_id' => $user->id,
                        'added_by' => $by->id,
                    ]);
                }
            }

            $this->notice($by, $conversation, PrivateMessage::ADDED, ['user_ids' => $users->pluck('id')->all()]);
        });

        foreach ($users as $user) {
            app(MessageNotifications::class)->added($user, $conversation, $by);
        }
    }

    /**
     * Leaving takes the conversation out of your inbox for good (unless
     * someone adds you again); the others carry on.
     */
    public function leave(User $user, Conversation $conversation): void
    {
        DB::transaction(function () use ($user, $conversation) {
            ConversationParticipant::query()->where('conversation_id', $conversation->id)->where('user_id', $user->id)
                ->update(['left_at' => now()]);
            $this->notice($user, $conversation, PrivateMessage::LEFT);
        });

        app(MessageNotifications::class)->forgetFor($user, $conversation);
        app(Inbox::class)->changed($user);
    }

    public function setMuted(User $user, Conversation $conversation, bool $muted): void
    {
        ConversationParticipant::query()->where('conversation_id', $conversation->id)->where('user_id', $user->id)
            ->update(['muted_at' => $muted ? now() : null]);

        if ($muted) {
            app(MessageNotifications::class)->forgetFor($user, $conversation);
        }

        app(Inbox::class)->changed($user);
    }

    public function setArchived(User $user, Conversation $conversation, bool $archived): void
    {
        ConversationParticipant::query()->where('conversation_id', $conversation->id)->where('user_id', $user->id)
            ->update(['archived_at' => $archived ? now() : null]);
    }

    /**
     * Marks the conversation read up to a message's time.
     */
    public function markRead(User $user, Conversation $conversation, CarbonInterface $upTo): void
    {
        $updated = ConversationParticipant::query()
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->where(fn ($query) => $query->whereNull('read_at')->orWhere('read_at', '<', $upTo))
            ->update(['read_at' => $upTo]);

        if ($updated > 0) {
            app(Inbox::class)->changed($user);
        }
    }

    /**
     * Recipients must be approved, current accounts; nobody who blocked the
     * sender; nobody already in the conversation.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    private function checkRecipients(User $sender, Collection $users, string $field, ?Conversation $conversation = null): Collection
    {
        $users = $users->reject(fn (User $user) => $user->id === $sender->id)->unique('id')->values();

        // Everyone in it now, including the sender.
        $already = $conversation !== null ? $conversation->members()->pluck('users.id')->map(fn ($id) => (int) $id)->all() : [$sender->id];

        if ($conversation !== null) {
            $users = $users->reject(fn (User $user) => in_array($user->id, $already, true))->values();
        }

        if ($users->isEmpty()) {
            throw ValidationException::withMessages([$field => $conversation ? 'Everyone you picked is already in the conversation.' : 'Pick at least one other member.']);
        }

        if (count($already) + $users->count() > MessageAccess::MAX_PARTICIPANTS) {
            throw ValidationException::withMessages([$field => 'A conversation can have up to '.MessageAccess::MAX_PARTICIPANTS.' people.']);
        }

        $unavailable = $users->reject(fn (User $user) => $this->access->canReceive($user));

        if ($unavailable->isNotEmpty()) {
            throw ValidationException::withMessages([$field => $unavailable->first()->name.' can’t receive messages.']);
        }

        $blocked = $this->blocks->blockedBy($sender, $users->pluck('id')->all());

        if ($blocked !== []) {
            // Said plainly, as other sites do; they can still reach staff.
            throw ValidationException::withMessages([$field => $users->firstWhere('id', $blocked[0])?->name.' isn’t taking messages from you.']);
        }

        return $users;
    }

    private function addMessage(User $sender, Conversation $conversation, string $text, ?Character $about, bool $isFirst): PrivateMessage
    {
        $text = $this->mentions->normalise($text);

        $message = PrivateMessage::create([
            'conversation_id' => $conversation->id,
            'user_id' => $sender->id,
            'about_character_id' => $about?->id,
            'message' => $text,
            'parsed' => $this->formatter->parse($text, Post::FORMAT_MIXED),
            'format' => Post::FORMAT_MIXED,
        ]);

        $this->touchConversation($conversation, $message);

        // Writing a message means you've read up to it; a new message
        // brings the conversation back out of everyone's archive.
        ConversationParticipant::query()->where('conversation_id', $conversation->id)->where('user_id', $sender->id)
            ->update(['read_at' => $message->created_at]);

        PrivateMessageSent::dispatch($message->id, $isFirst);

        return $message;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function notice(User $by, Conversation $conversation, string $kind, array $data = []): PrivateMessage
    {
        $notice = PrivateMessage::create([
            'conversation_id' => $conversation->id,
            'user_id' => $by->id,
            'kind' => $kind,
            'message' => '',
            'data' => $data === [] ? null : $data,
        ]);

        // Notices keep their place in order but don't make anything unread.
        $conversation->touch();

        return $notice;
    }

    private function touchConversation(Conversation $conversation, PrivateMessage $message): void
    {
        $conversation->forceFill([
            'last_message_id' => $message->id,
            'last_message_at' => $message->created_at,
            'last_sender_id' => $message->user_id,
            'messages_count' => $conversation->messages_count + 1,
        ])->save();
    }
}
