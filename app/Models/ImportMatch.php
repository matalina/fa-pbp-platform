<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of the import's matching list.
 *
 * @property int $id
 * @property string $kind
 * @property string $source_key
 * @property string $source_label
 * @property int|null $character_id
 * @property string $status
 * @property array<string, mixed>|null $data
 * @property int|null $decided_by
 */
class ImportMatch extends Model
{
    public const STATISTICS = 'statistics';

    public const BIO_THREAD = 'bio_thread';

    /** A character's old wiki page ("Characters - 1st Age"). */
    public const WIKI_PAGE = 'wiki_page';

    /** A past-life wiki page and the current character it was a life of. */
    public const PAST_LIFE = 'past_life';

    /** Matched by the import on its own. */
    public const AUTO = 'auto';

    /** A likely match the import wasn't sure of. */
    public const SUGGESTED = 'suggested';

    public const UNMATCHED = 'unmatched';

    /** Staff chose this character; re-runs keep it. */
    public const CONFIRMED = 'confirmed';

    /** Staff said this row belongs to no character; re-runs keep that too. */
    public const IGNORED = 'ignored';

    /** Choices a re-run never overwrites. */
    public const DECIDED = [self::CONFIRMED, self::IGNORED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function isDecided(): bool
    {
        return in_array($this->status, self::DECIDED, true);
    }

    /**
     * @return BelongsTo<Character, $this>
     */
    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }
}
