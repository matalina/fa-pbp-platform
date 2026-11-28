<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member's report of a post, for the moderators of its forum.
 *
 * @property int $id
 * @property int|null $reporter_id
 * @property string $kind
 * @property int|null $post_id
 * @property int|null $private_message_id
 * @property int|null $conversation_id
 * @property int|null $chat_message_id
 * @property int|null $chat_channel_id
 * @property int|null $forum_id
 * @property string $reason
 * @property string $status
 * @property int|null $handled_by
 * @property string|null $handled_note
 * @property Carbon|null $handled_at
 * @property Carbon|null $created_at
 */
class Report extends Model
{
    public const OPEN = 'open';

    public const HANDLED = 'handled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /**
     * @return BelongsTo<PrivateMessage, $this>
     */
    public function privateMessage(): BelongsTo
    {
        return $this->belongsTo(PrivateMessage::class);
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<ChatMessage, $this>
     */
    public function chatMessage(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class);
    }

    /**
     * @return BelongsTo<ChatChannel, $this>
     */
    public function chatChannel(): BelongsTo
    {
        return $this->belongsTo(ChatChannel::class);
    }
}
