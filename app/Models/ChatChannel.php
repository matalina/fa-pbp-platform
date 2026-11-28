<?php

namespace App\Models;

use App\Enums\ForumAccessLevel;
use Database\Factories\ChatChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A chat channel. Channels sit under categories (no sub-channels) and use
 * the forums' visibility rules, except that chat is never open to
 * visitors: view and post are "members" or "groups".
 *
 * @property int $id
 * @property int|null $category_id
 * @property string $name
 * @property string $slug
 * @property string|null $topic
 * @property bool $is_ic
 * @property ForumAccessLevel $view_access
 * @property ForumAccessLevel $post_access
 * @property bool $is_default
 * @property bool $bot_enabled
 * @property int $position
 * @property int|null $last_message_id
 */
#[Fillable([
    'category_id', 'name', 'slug', 'topic', 'is_ic', 'view_access', 'post_access', 'is_default', 'bot_enabled', 'position',
])]
class ChatChannel extends Model
{
    /** @use HasFactory<ChatChannelFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_ic' => false,
        'view_access' => 'members',
        'post_access' => 'members',
        'is_default' => false,
        'bot_enabled' => true,
        'position' => 0,
    ];

    protected function casts(): array
    {
        return [
            'is_ic' => 'boolean',
            'is_default' => 'boolean',
            'bot_enabled' => 'boolean',
            'view_access' => ForumAccessLevel::class,
            'post_access' => ForumAccessLevel::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ChatChannel $channel) {
            if (blank($channel->getAttribute('slug'))) {
                $channel->slug = static::uniqueSlug($channel->name, $channel->id);
            }
        });
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'channel';
        $slug = $base;
        $n = 2;

        while (static::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = "{$base}-{$n}";
            $n++;
        }

        return $slug;
    }

    public function url(): string
    {
        return "/chat/{$this->slug}";
    }

    /**
     * @return BelongsTo<ChatCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ChatCategory::class);
    }

    /**
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'chat_channel_group_access', 'channel_id')
            ->withPivot(['can_view', 'can_post']);
    }

    /**
     * @return BelongsToMany<Group, $this>
     */
    public function moderatorGroups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'chat_channel_moderators', 'channel_id');
    }

    /**
     * @return HasMany<ChatMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'channel_id');
    }
}
