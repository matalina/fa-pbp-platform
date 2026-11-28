<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One saved version of a page: who saved it, when, and what it said.
 *
 * @property int $id
 * @property int $wiki_page_id
 * @property int|null $user_id
 * @property string $title
 * @property string $content
 * @property string|null $summary
 * @property array<string, mixed>|null $meta
 * @property bool $is_import
 * @property Carbon|null $created_at
 */
class WikiRevision extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'is_import' => 'boolean'];
    }

    /**
     * @return BelongsTo<WikiPage, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(WikiPage::class, 'wiki_page_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
