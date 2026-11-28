<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The version a private message had before an edit, for its
 * conversation's participants only.
 *
 * @property int $id
 * @property int $private_message_id
 * @property string $message
 * @property string $format
 * @property int|null $edited_by
 * @property string|null $reason
 * @property Carbon|null $created_at
 */
class PrivateMessageRevision extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<PrivateMessage, $this>
     */
    public function privateMessage(): BelongsTo
    {
        return $this->belongsTo(PrivateMessage::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }
}
