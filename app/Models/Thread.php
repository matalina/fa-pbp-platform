<?php

namespace App\Models;

use Database\Factories\ThreadFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A thread. Imported threads keep their MyBB tid.
 *
 * @property int $id
 * @property int $forum_id
 * @property string $subject
 * @property int|null $user_id
 * @property int|null $character_id
 * @property int|null $first_post_id
 * @property int|null $last_post_id
 * @property Carbon|null $last_post_at
 * @property int|null $last_poster_user_id
 * @property int|null $last_poster_character_id
 * @property int $replies
 * @property int $views
 * @property bool $is_closed
 * @property bool $is_sticky
 * @property bool $is_nsfw
 * @property bool $is_complete
 * @property bool $is_scene_closed
 * @property int $visible
 * @property int|null $moved_to_id
 * @property string|null $redirect_to
 * @property Carbon|null $created_at
 */
class Thread extends Model
{
    /** @use HasFactory<ThreadFactory> */
    use HasFactory;

    public const VISIBLE = 1;

    /** Hidden by a moderator: moderators still see it. */
    public const HIDDEN = -1;

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'replies' => 0,
        'views' => 0,
        'is_closed' => false,
        'is_sticky' => false,
        'is_nsfw' => false,
        'is_complete' => false,
        'is_scene_closed' => false,
        'visible' => self::VISIBLE,
    ];

    protected function casts(): array
    {
        return [
            'last_post_at' => 'datetime',
            'is_closed' => 'boolean',
            'is_sticky' => 'boolean',
            'is_nsfw' => 'boolean',
            'is_complete' => 'boolean',
            'is_scene_closed' => 'boolean',
            'visible' => 'integer',
        ];
    }

    public function slug(): string
    {
        return Str::slug($this->subject) ?: 'thread';
    }

    public function url(): string
    {
        return "/forums/t/{$this->id}/{$this->slug()}";
    }

    /**
     * @param  Builder<Thread>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('threads.visible', self::VISIBLE);
    }

    /**
     * @return BelongsTo<Forum, $this>
     */
    public function forum(): BelongsTo
    {
        return $this->belongsTo(Forum::class);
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function lastPosterUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_poster_user_id');
    }

    /**
     * @return BelongsTo<Character, $this>
     */
    public function lastPosterCharacter(): BelongsTo
    {
        return $this->belongsTo(Character::class, 'last_poster_character_id');
    }

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }
}
