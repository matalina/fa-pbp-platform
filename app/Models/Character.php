<?php

namespace App\Models;

use App\Enums\CharacterStatus;
use Database\Factories\CharacterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A character. Imported characters keep their MyBB uid as their id, so
 * every old post, thread and message still points at the right one.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $name
 * @property string $name_key
 * @property string $first_name
 * @property string|null $last_name
 * @property CharacterStatus $status
 * @property bool $is_shared
 * @property string|null $avatar
 * @property string|null $signature
 * @property string|null $speech_color_light
 * @property string|null $speech_color_dark
 * @property Carbon|null $approved_at
 * @property string|null $legacy_password
 * @property string|null $legacy_salt
 * @property string|null $legacy_password_type
 * @property int|null $mybb_as_uid
 */
#[Fillable([
    'first_name', 'last_name', 'status', 'avatar', 'signature',
    'speech_color_light', 'speech_color_dark',
])]
#[Hidden(['legacy_password', 'legacy_salt', 'legacy_password_type'])]
class Character extends Model
{
    /** @use HasFactory<CharacterFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => CharacterStatus::class,
            'is_shared' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Character $character) {
            $first = self::tidy($character->first_name);
            $last = self::tidy((string) $character->last_name);

            $character->first_name = $first;
            $character->last_name = $last === '' ? null : $last;
            $character->name = trim($first.' '.$last);
            $character->name_key = self::keyFor($character->name);
        });
    }

    /**
     * The key that makes full names unique, ignoring capitals and spacing.
     */
    public static function keyFor(string $name): string
    {
        return mb_strtolower(self::tidy($name));
    }

    public static function nameTaken(string $name, ?int $ignoreId = null): bool
    {
        return static::query()
            ->where('name_key', self::keyFor($name))
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }

    private static function tidy(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isApproved(): bool
    {
        return $this->status === CharacterStatus::Approved;
    }

    /**
     * @param  Builder<Character>  $query
     */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', CharacterStatus::Approved);
    }

    /**
     * Characters a login may post as in the forums: its own approved
     * characters plus the shared NPCs. Logins awaiting approval get none.
     *
     * @param  Builder<Character>  $query
     */
    public function scopeForumPostAsFor(Builder $query, User $user): void
    {
        if (! $user->isApproved()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->approved()->where(fn (Builder $query) => $query
            ->where('user_id', $user->id)
            ->orWhere('is_shared', true));
    }

    /**
     * Characters a login may speak as in chat: its own approved characters
     * only. Shared NPCs are for forum posts, never chat.
     *
     * @param  Builder<Character>  $query
     */
    public function scopeChatSpeakAsFor(Builder $query, User $user): void
    {
        if (! $user->isApproved()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->approved()->where('user_id', $user->id)->where('is_shared', false);
    }

    /**
     * The speech colour for a mode, or null to use the theme's text colour.
     */
    public function speechColour(string $mode): ?string
    {
        return $mode === 'light' ? $this->speech_color_light : $this->speech_color_dark;
    }
}
