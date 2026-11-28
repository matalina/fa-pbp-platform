<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A site-wide suspension: what the member can't do, and until when.
 *
 * @property int $id
 * @property int $user_id
 * @property bool $posting
 * @property bool $chat
 * @property bool $messages
 * @property Carbon|null $until
 * @property string|null $reason
 * @property int|null $created_by
 * @property Carbon|null $lifted_at
 * @property int|null $lifted_by
 * @property Carbon|null $created_at
 */
class MemberSuspension extends Model
{
    /** What a suspension can cover. */
    public const SCOPES = ['posting', 'chat', 'messages'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'posting' => 'boolean',
            'chat' => 'boolean',
            'messages' => 'boolean',
            'until' => 'datetime',
            'lifted_at' => 'datetime',
        ];
    }

    /**
     * Not lifted and not run out.
     *
     * @param  Builder<MemberSuspension>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('lifted_at')->where(fn (Builder $q) => $q->whereNull('until')->orWhere('until', '>', now()));
    }

    public function isActive(): bool
    {
        return $this->lifted_at === null && ($this->until === null || $this->until->isFuture());
    }

    public function covers(string $scope): bool
    {
        return in_array($scope, self::SCOPES, true) && (bool) $this->getAttribute($scope);
    }

    /**
     * @return list<string>
     */
    public function scopes(): array
    {
        return array_values(array_filter(self::SCOPES, fn (string $s) => $this->covers($s)));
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
