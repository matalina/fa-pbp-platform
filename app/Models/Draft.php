<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A post being written, saved every few seconds so nothing is lost.
 *
 * @property int $id
 * @property int $user_id
 * @property string $key forum:{id}, thread:{id} or post:{id}; for private messages pm:0 (a new conversation), conversation:{id} (a reply) or message:{id} (an edit); block-editor pages wiki:{id} (wiki:0 a new page), bio:{characterId} and site pages page:{id} (page:0 a new one)
 * @property string|null $subject
 * @property string $message
 * @property string|null $identity
 * @property Carbon|null $updated_at
 */
class Draft extends Model
{
    public const KEY_PATTERN = '/^(forum|thread|post|pm|conversation|message|wiki|bio|page):\d{1,10}$/';

    protected $fillable = ['user_id', 'key', 'subject', 'message', 'identity'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function forget(User $user, string $key): void
    {
        static::query()->where('user_id', $user->id)->where('key', $key)->delete();
    }

    /**
     * @return array{subject: string|null, message: string, identity: string|null, savedAt: string|null}|null
     */
    public static function forPage(?User $user, string $key): ?array
    {
        $draft = $user ? static::query()->where('user_id', $user->id)->where('key', $key)->first() : null;

        return $draft === null ? null : [
            'subject' => $draft->subject,
            'message' => $draft->message,
            'identity' => $draft->identity,
            'savedAt' => $draft->updated_at?->toIso8601String(),
        ];
    }
}
