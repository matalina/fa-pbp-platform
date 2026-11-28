<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A Discord channel the site posts to, through its webhook. The webhook
 * address is a secret (anyone holding it can post as the site), so it is
 * stored encrypted and never sent to the browser.
 *
 * @property int $id
 * @property string $name
 * @property string $webhook_url
 * @property bool $send_threads
 * @property bool $send_posts
 * @property bool $send_characters
 * @property bool $is_active
 * @property Carbon|null $last_sent_at
 * @property string|null $last_error
 */
class DiscordChannel extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['webhook_url'];

    /** Discord's own webhook addresses only. */
    public const WEBHOOK_PATTERN = '#^https://(?:(?:canary|ptb)\.)?discord(?:app)?\.com/api/webhooks/\d{5,30}/[\w-]{20,120}$#';

    protected function casts(): array
    {
        return [
            'webhook_url' => 'encrypted',
            'send_threads' => 'boolean',
            'send_posts' => 'boolean',
            'send_characters' => 'boolean',
            'is_active' => 'boolean',
            'last_sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsToMany<Forum, $this>
     */
    public function forums(): BelongsToMany
    {
        return $this->belongsToMany(Forum::class, 'discord_channel_forum');
    }

    /**
     * The end of the address, so staff can tell webhooks apart.
     */
    public function maskedWebhook(): string
    {
        return '…'.substr($this->webhook_url, -6);
    }
}
