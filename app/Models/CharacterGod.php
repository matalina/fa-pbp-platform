<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reborn god a character claims, e.g. Hades (Greek).
 *
 * @property int $id
 * @property int $character_id
 * @property string $god
 * @property string|null $pantheon
 * @property string $god_key
 * @property int $position
 */
class CharacterGod extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (CharacterGod $god) {
            $god->god = self::tidy($god->god);
            $god->pantheon = self::tidy((string) $god->pantheon) ?: null;
            $god->god_key = self::keyFor($god->god, $god->pantheon);
        });
    }

    /**
     * Gods match on name and pantheon, ignoring capitals: Hades (Greek)
     * and Hades (Roman) are different claims.
     */
    public static function keyFor(string $god, ?string $pantheon): string
    {
        return mb_strtolower(self::tidy($god).'|'.self::tidy((string) $pantheon));
    }

    private static function tidy(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    public function label(): string
    {
        return $this->pantheon ? "{$this->god} ({$this->pantheon})" : $this->god;
    }

    /**
     * @return BelongsTo<Character, $this>
     */
    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }
}
