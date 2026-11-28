<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A version a post had before an edit replaced it. Edit history is public.
 *
 * @property int $id
 * @property int $post_id
 * @property string|null $subject
 * @property string $message
 * @property string $format
 * @property int|null $edited_by
 * @property string|null $reason
 * @property bool $by_moderator
 * @property Carbon|null $created_at
 */
class PostRevision extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['by_moderator' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }
}
