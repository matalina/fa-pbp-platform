<?php

namespace App\Models;

use App\Enums\ForumAccessLevel;
use App\Enums\ForumKind;
use App\Enums\ForumType;
use Database\Factories\ForumFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A category or a forum. Imported rows keep their MyBB fid.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property ForumType $type
 * @property ForumKind $kind
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string $parentlist
 * @property int $disporder
 * @property bool $is_active
 * @property bool $is_open
 * @property ForumAccessLevel $view_access
 * @property ForumAccessLevel $post_access
 * @property bool $allows_past_lives
 * @property bool $is_archived
 * @property int $threads
 * @property int $posts
 * @property int|null $last_post_id
 * @property Carbon|null $last_post_at
 */
#[Fillable([
    'parent_id', 'type', 'kind', 'name', 'description', 'disporder', 'is_active', 'is_open',
    'view_access', 'post_access', 'allows_past_lives',
])]
class Forum extends Model
{
    /** @use HasFactory<ForumFactory> */
    use HasFactory;

    /** @var array<string, mixed> the table's defaults, so new models match saved rows */
    protected $attributes = [
        'is_active' => true,
        'is_open' => true,
        'allows_past_lives' => false,
        'view_access' => 'everyone',
        'post_access' => 'members',
        'parentlist' => '',
        'disporder' => 0,
        'threads' => 0,
        'posts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => ForumType::class,
            'kind' => ForumKind::class,
            'view_access' => ForumAccessLevel::class,
            'post_access' => ForumAccessLevel::class,
            'is_active' => 'boolean',
            'is_open' => 'boolean',
            'allows_past_lives' => 'boolean',
            'is_archived' => 'boolean',
            'last_post_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Forum $forum) {
            $forum->slug = Str::slug($forum->name) ?: 'forum';
        });

        // The parent list needs the id, so it's written once the row exists.
        static::saved(function (Forum $forum) {
            $list = $forum->buildParentlist();

            if ($forum->parentlist !== $list) {
                $forum->parentlist = $list;
                $forum->saveQuietly();
            }
        });
    }

    public function buildParentlist(): string
    {
        $parent = $this->parent_id ? static::find($this->parent_id) : null;

        return ltrim(($parent?->buildParentlist() ?? '').','.$this->id, ',');
    }

    /**
     * @return array<int, int> ancestor ids, outermost first, without this forum
     */
    public function ancestorIds(): array
    {
        $ids = array_map('intval', array_filter(explode(',', $this->parentlist)));
        array_pop($ids);

        return $ids;
    }

    public function isCategory(): bool
    {
        return $this->type === ForumType::Category;
    }

    public function url(): string
    {
        return "/forums/{$this->id}/{$this->slug}";
    }

    /**
     * @return BelongsTo<Forum, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Forum::class, 'parent_id');
    }

    /**
     * @return HasMany<Forum, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Forum::class, 'parent_id')->orderBy('disporder')->orderBy('id');
    }

    /**
     * Groups chosen for a forum whose view or post access is "groups".
     *
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'forum_group_access')
            ->withPivot(['can_view', 'can_post']);
    }
}
