<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of the moderation log: who did what, where, when and why.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $action
 * @property int|null $forum_id
 * @property int|null $thread_id
 * @property int|null $post_id
 * @property int|null $chat_channel_id
 * @property int|null $target_user_id
 * @property string|null $reason
 * @property array<string, mixed>|null $details
 * @property Carbon|null $created_at
 */
class ModerationEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'moderation_log';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
