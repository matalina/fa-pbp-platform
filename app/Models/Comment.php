<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A comment on a character's page or a wiki page, written in BBCode or
 * Markdown like a post, as the member's account or one of their
 * characters.
 *
 * @property int $id
 * @property string $commentable_type
 * @property int $commentable_id
 * @property int|null $user_id
 * @property int|null $character_id
 * @property string $message
 * @property Carbon|null $edited_at
 * @property int|null $edited_by
 * @property int|null $from_post_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Comment extends Model
{
    public const CHARACTER = 'character';

    public const WIKI_PAGE = 'wiki_page';

    public const MAX_MESSAGE = 20_000;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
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
