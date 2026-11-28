<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line in a chat channel, said as the account or one of its approved
 * characters, or by FAbot (no user). The text is stored as typed, with
 * its parsed XML beside it, like posts.
 *
 * @property int $id
 * @property int $channel_id
 * @property int|null $user_id
 * @property int|null $character_id
 * @property string $kind
 * @property string $message
 * @property string|null $parsed
 * @property array<string, mixed>|null $data
 * @property Carbon|null $edited_at
 * @property Carbon|null $hidden_at
 * @property int|null $hidden_by
 * @property Carbon|null $created_at
 */
class ChatMessage extends Model
{
    public const MESSAGE = 'message';

    /** "/me waves": shown as "Name waves". */
    public const EMOTE = 'emote';

    /** FAbot: a welcome or a saying. */
    public const BOT = 'bot';

    /** FAbot: a new forum thread or reply. */
    public const ANNOUNCE = 'announce';

    public const MAX_LENGTH = 2000;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'edited_at' => 'datetime',
            'hidden_at' => 'datetime',
        ];
    }

    public function isFromBot(): bool
    {
        return in_array($this->kind, [self::BOT, self::ANNOUNCE], true);
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /**
     * @param  Builder<ChatMessage>  $query
     */
    public function scopeShown(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    /**
     * @return BelongsTo<ChatChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(ChatChannel::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Character, $this>
     */
    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function url(): string
    {
        return "/chat/m/{$this->id}";
    }
}
