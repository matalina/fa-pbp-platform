<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A message in a conversation, always sent as the account. It may carry a
 * "re: [character]" reference, which links that character's profile
 * without sending as it. Notices (someone added people, someone left) are
 * messages too, so they sit in order with the rest.
 *
 * @property int $id
 * @property int $conversation_id
 * @property int|null $user_id
 * @property string $kind
 * @property int|null $about_character_id
 * @property string $message
 * @property string|null $parsed
 * @property string $format
 * @property array<string, mixed>|null $data
 * @property Carbon|null $edited_at
 * @property int|null $edited_by
 * @property string|null $edit_reason
 * @property int|null $mybb_pmid
 * @property int|null $revisions_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PrivateMessage extends Model
{
    public const MESSAGE = 'message';

    /** Someone added people (data.user_ids). */
    public const ADDED = 'added';

    /** Someone left. */
    public const LEFT = 'left';

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'kind' => self::MESSAGE,
        'format' => Post::FORMAT_MIXED,
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'edited_at' => 'datetime',
        ];
    }

    public function url(): string
    {
        return "/messages/m/{$this->id}";
    }

    public function isNotice(): bool
    {
        return $this->kind !== self::MESSAGE;
    }

    /**
     * Real messages, not the added/left notices.
     *
     * @param  Builder<PrivateMessage>  $query
     */
    public function scopeWritten(Builder $query): void
    {
        $query->where('private_messages.kind', self::MESSAGE);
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

    /**
     * @return BelongsTo<Character, $this>
     */
    public function aboutCharacter(): BelongsTo
    {
        return $this->belongsTo(Character::class, 'about_character_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    /**
     * @return HasMany<PrivateMessageRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(PrivateMessageRevision::class);
    }
}
