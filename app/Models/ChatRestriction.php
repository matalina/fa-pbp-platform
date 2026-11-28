<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A moderator's mute (can read, can't speak) or removal (can't open the
 * channel) of one member in one channel, for a set time or until lifted.
 *
 * @property int $id
 * @property int $channel_id
 * @property int $user_id
 * @property string $kind
 * @property Carbon|null $until
 * @property int|null $by_user_id
 * @property string|null $reason
 * @property Carbon|null $lifted_at
 * @property Carbon|null $created_at
 */
class ChatRestriction extends Model
{
    public const MUTE = 'mute';

    public const REMOVE = 'remove';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['until' => 'datetime', 'lifted_at' => 'datetime'];
    }

    /**
     * In force now: not lifted, and not run out.
     *
     * @param  Builder<ChatRestriction>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('lifted_at')
            ->where(fn (Builder $query) => $query->whereNull('until')->orWhere('until', '>', now()));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_user_id');
    }
}
