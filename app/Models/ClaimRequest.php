<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member asking staff to move a character onto their login, when they
 * no longer know the old account's password.
 *
 * @property int $id
 * @property int $user_id
 * @property string $character_name
 * @property string|null $note
 * @property string $status
 * @property int|null $character_id
 * @property int|null $handled_by
 * @property string|null $handled_note
 * @property Carbon|null $handled_at
 * @property Carbon|null $created_at
 */
class ClaimRequest extends Model
{
    public const PENDING = 'pending';

    public const DONE = 'done';

    public const DECLINED = 'declined';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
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
}
