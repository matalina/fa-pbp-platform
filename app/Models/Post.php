<?php

namespace App\Models;

use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A post. Imported posts keep their MyBB pid. It always records the login
 * that wrote it (user_id) and, optionally, the character it was posted as.
 *
 * @property int $id
 * @property int $thread_id
 * @property int $forum_id
 * @property int|null $reply_to
 * @property string|null $subject
 * @property int|null $user_id
 * @property int|null $character_id
 * @property int|null $original_character_id
 * @property string|null $author_name
 * @property int|null $past_life_id
 * @property string $message
 * @property string|null $parsed
 * @property string $format
 * @property bool $include_signature
 * @property Carbon|null $edited_at
 * @property int|null $edited_by
 * @property string|null $edit_reason
 * @property bool $edited_by_moderator
 * @property int|null $revisions_count
 * @property int $visible
 * @property bool $is_nsfw
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    public const VISIBLE = 1;

    /** BBCode only, rendered as MyBB did: every imported post. */
    public const FORMAT_MYBB = 'mybb';

    /** BBCode and Markdown: new posts. */
    public const FORMAT_MIXED = 'mixed';

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'format' => self::FORMAT_MIXED,
        'include_signature' => true,
        'is_nsfw' => false,
        'visible' => self::VISIBLE,
    ];

    protected function casts(): array
    {
        return [
            'include_signature' => 'boolean',
            'is_nsfw' => 'boolean',
            'edited_at' => 'datetime',
            'edited_by_moderator' => 'boolean',
            'visible' => 'integer',
        ];
    }

    public function url(): string
    {
        return "/forums/p/{$this->id}";
    }

    /**
     * @param  Builder<Post>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('posts.visible', self::VISIBLE);
    }

    /**
     * @return BelongsTo<Thread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(Thread::class);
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
     * The past life it was posted as (Past Lives forum only): a wiki page.
     *
     * @return BelongsTo<WikiPage, $this>
     */
    public function pastLife(): BelongsTo
    {
        return $this->belongsTo(WikiPage::class, 'past_life_id');
    }

    /**
     * Files attached to the post, from the shared uploads library.
     *
     * @return BelongsToMany<Upload, $this>
     */
    public function uploads(): BelongsToMany
    {
        return $this->belongsToMany(Upload::class, 'post_uploads')->orderBy('uploads.id');
    }

    /**
     * @return BelongsTo<Character, $this>
     */
    public function originalCharacter(): BelongsTo
    {
        return $this->belongsTo(Character::class, 'original_character_id');
    }

    /** Hidden by a moderator (MyBB's soft delete): moderators still see it. */
    public const HIDDEN = -1;

    public function isHidden(): bool
    {
        // Not $this->visible: inside a model that is Eloquent's own property.
        return (int) $this->getAttribute('visible') === self::HIDDEN;
    }

    /**
     * Earlier versions, newest first.
     *
     * @return HasMany<PostRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(PostRevision::class)->latest('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }
}
