<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One entry in a character's history: a submission, a staff decision with
 * its note, a retirement, or a change to the profile.
 *
 * @property int $id
 * @property int $character_id
 * @property int|null $user_id
 * @property string $action
 * @property string|null $note
 * @property array<string, array{0: mixed, 1: mixed}>|null $changes
 * @property Carbon|null $created_at
 */
class CharacterEvent extends Model
{
    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const RETIRED = 'retired';

    public const REACTIVATED = 'reactivated';

    public const EDITED = 'edited';

    public const IMPORTED = 'imported';

    public const CLAIMED = 'claimed';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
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
