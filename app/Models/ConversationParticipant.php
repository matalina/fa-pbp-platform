<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One member's place in a conversation: how far they've read, and whether
 * they muted, archived or left it. Each person's choices affect only them.
 *
 * @property int $conversation_id
 * @property int $user_id
 * @property int|null $added_by
 * @property Carbon|null $read_at
 * @property Carbon|null $muted_at
 * @property Carbon|null $archived_at
 * @property Carbon|null $left_at
 * @property Carbon|null $created_at
 */
class ConversationParticipant extends Model
{
    protected $guarded = [];

    public $incrementing = false;

    protected $primaryKey = null;

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'muted_at' => 'datetime',
            'archived_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    /**
     * Saves by the composite key (conversation, user).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query): Builder
    {
        return $query->where('conversation_id', $this->getAttribute('conversation_id'))
            ->where('user_id', $this->getAttribute('user_id'));
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->left_at === null;
    }

    public function isMuted(): bool
    {
        return $this->muted_at !== null;
    }
}
