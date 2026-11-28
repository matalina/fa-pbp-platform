<?php

namespace App\Models;

use App\Enums\NotificationKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One in-app notification for one member.
 *
 * @property int $id
 * @property int $user_id
 * @property NotificationKind $kind
 * @property string|null $subject_key
 * @property int|null $thread_id
 * @property int|null $post_id
 * @property int|null $character_id
 * @property int|null $actor_user_id
 * @property int|null $actor_character_id
 * @property int $count
 * @property array<string, mixed>|null $data
 * @property Carbon|null $read_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UserNotification extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => NotificationKind::class,
            'data' => 'array',
            'count' => 'integer',
            'read_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<UserNotification>  $query
     */
    public function scopeUnread(Builder $query): void
    {
        $query->whereNull('read_at');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Thread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(Thread::class);
    }

    /**
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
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
    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * @return BelongsTo<Character, $this>
     */
    public function actorCharacter(): BelongsTo
    {
        return $this->belongsTo(Character::class, 'actor_character_id');
    }
}
