<?php

namespace App\Models;

use App\Enums\ChannelerLevel;
use App\Enums\CharacterStatus;
use Database\Factories\CharacterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A character. Imported characters keep their MyBB uid as their id, so
 * every old post, thread and message still points at the right one.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $name
 * @property string $name_key
 * @property string|null $alias_name
 * @property string|null $alias_key
 * @property bool $keep_name
 * @property string|null $secrets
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
 * @property string|null $age
 * @property string|null $origin
 * @property string|null $occupation
 * @property bool $is_deceased
 * @property string|null $physical_description
 * @property string|null $psychological_description
 * @property string|null $powers
 * @property string|null $talents_other
 * @property bool $is_reborn
 * @property bool $is_channeler
 * @property int|null $current_strength
 * @property int|null $potential_strength
 * @property ChannelerLevel|null $channeler_level
 * @property int|null $bio_thread_id
 * @property int|null $bio_page_id
 * @property string|null $legacy_wiki_slug
 * @property Carbon|null $submitted_at
 * @property Carbon|null $profile_edited_at
 * @property Carbon|null $profile_imported_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'first_name', 'last_name', 'status', 'avatar', 'signature',
    'speech_color_light', 'speech_color_dark',
    'age', 'origin', 'occupation', 'is_deceased', 'physical_description',
    'psychological_description', 'powers', 'secrets', 'talents_other', 'is_reborn',
    'is_channeler', 'current_strength', 'potential_strength', 'channeler_level',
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
            'submitted_at' => 'datetime',
            'profile_edited_at' => 'datetime',
            'profile_imported_at' => 'datetime',
            'is_deceased' => 'boolean',
            'keep_name' => 'boolean',
            'is_reborn' => 'boolean',
            'is_channeler' => 'boolean',
            'current_strength' => 'integer',
            'potential_strength' => 'integer',
            'channeler_level' => ChannelerLevel::class,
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

    public function slug(): string
    {
        return Str::slug($this->name) ?: 'character';
    }

    public function url(): string
    {
        return "/characters/{$this->id}/{$this->slug()}";
    }

    /**
     * Characters that can post or speak: approved ones. Retired characters
     * keep their pages and posts.
     */
    public function isPublic(): bool
    {
        return in_array($this->status, [CharacterStatus::Approved, CharacterStatus::Retired], true);
    }

    /**
     * @param  Builder<Character>  $query
     */
    public function scopePublicProfiles(Builder $query): void
    {
        $query->whereIn('characters.status', [CharacterStatus::Approved, CharacterStatus::Retired]);
    }

    /**
     * @return BelongsToMany<ProfileOption, $this, Pivot>
     */
    public function options(): BelongsToMany
    {
        return $this->belongsToMany(ProfileOption::class)->withPivot(['detail', 'position'])->orderByPivot('position');
    }

    /**
     * @return HasMany<CharacterGod, $this>
     */
    public function gods(): HasMany
    {
        return $this->hasMany(CharacterGod::class)->orderBy('position');
    }

    /**
     * @return HasMany<CharacterOtherLife, $this>
     */
    public function otherLives(): HasMany
    {
        return $this->hasMany(CharacterOtherLife::class)->orderBy('position');
    }

    /**
     * @return HasMany<CharacterEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(CharacterEvent::class)->latest('id');
    }

    /**
     * @return BelongsTo<Thread, $this>
     */
    public function bioThread(): BelongsTo
    {
        return $this->belongsTo(Thread::class, 'bio_thread_id');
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
        // The main (dark-mode) colour serves light mode too unless a light one is set.
        return $mode === 'light' ? ($this->speech_color_light ?? $this->speech_color_dark) : $this->speech_color_dark;
    }
}
