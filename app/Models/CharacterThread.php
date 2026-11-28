<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A change to a character's Story list: a thread added (the character
 * took part without posting as itself) or hidden (it posted but wasn't
 * really part of it). Posts and threads themselves never change.
 *
 * @property int $id
 * @property int $character_id
 * @property int $thread_id
 * @property string $action
 * @property int|null $user_id
 */
class CharacterThread extends Model
{
    public const ADDED = 'added';

    public const HIDDEN = 'hidden';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Thread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(Thread::class);
    }
}
