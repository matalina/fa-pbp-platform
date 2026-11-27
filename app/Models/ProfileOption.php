<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A value on one of the staff-managed profile lists: a loyalty (CCD,
 * Atharim…) or a talent (Dreamwalker, Prophet…).
 *
 * @property int $id
 * @property string $kind
 * @property string $name
 * @property string $name_key
 * @property int $position
 * @property Pivot|null $pivot
 */
class ProfileOption extends Model
{
    public const LOYALTY = 'loyalty';

    public const TALENT = 'talent';

    public const KINDS = [self::LOYALTY, self::TALENT];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (ProfileOption $option) {
            $option->name = trim((string) preg_replace('/\s+/u', ' ', $option->name));
            $option->name_key = mb_strtolower($option->name);
        });
    }

    /**
     * @param  Builder<ProfileOption>  $query
     */
    public function scopeOfKind(Builder $query, string $kind): void
    {
        $query->where('kind', $kind)->orderBy('position')->orderBy('name');
    }

    public static function findByName(string $kind, string $name): ?self
    {
        return static::where('kind', $kind)->where('name_key', mb_strtolower(trim($name)))->first();
    }
}
