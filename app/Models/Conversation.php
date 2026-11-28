<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A private conversation: a private thread between accounts, with its
 * subject, participants and messages in order. Only its current
 * participants can open it (and moderators, once one of them reports a
 * message in it).
 *
 * @property int $id
 * @property string $subject
 * @property int|null $user_id who started it
 * @property int|null $last_message_id
 * @property Carbon|null $last_message_at
 * @property int|null $last_sender_id
 * @property int $messages_count
 * @property int|null $mybb_pmid
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Conversation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function url(): string
    {
        return "/messages/{$this->id}";
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function lastSender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_sender_id');
    }

    /**
     * @return HasMany<PrivateMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(PrivateMessage::class);
    }

    /**
     * @return HasMany<ConversationParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    /**
     * Everyone who is in it now (not those who left).
     *
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_participants')
            ->wherePivotNull('left_at')
            ->withPivot(['read_at', 'muted_at', 'archived_at', 'left_at', 'added_by'])
            ->withTimestamps();
    }

    public function participant(?User $user): ?ConversationParticipant
    {
        if ($user === null) {
            return null;
        }

        return ConversationParticipant::query()
            ->where('conversation_id', $this->id)
            ->where('user_id', $user->id)
            ->first();
    }

    /**
     * Whether the member is in the conversation now.
     */
    public function hasMember(?User $user): bool
    {
        return $user !== null && ! $user->isDeletedMember() && ConversationParticipant::query()
            ->where('conversation_id', $this->id)
            ->where('user_id', $user->id)
            ->whereNull('left_at')
            ->exists();
    }

    /**
     * Conversations the member is in now.
     *
     * @param  Builder<Conversation>  $query
     */
    public function scopeFor(Builder $query, User $user): void
    {
        $query->whereIn('conversations.id', ConversationParticipant::query()
            ->select('conversation_id')
            ->where('user_id', $user->id)
            ->whereNull('left_at'));
    }
}
