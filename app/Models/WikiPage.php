<?php

namespace App\Models;

use App\Site\SitePages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A page written in the block editor: a public wiki page (past lives are
 * wiki pages too), a character's bio page, or a main site page (see
 * App\Site\SitePages). The content is the cleaned HTML the editor reads
 * and writes (see App\Wiki\WikiHtml).
 *
 * @property int $id
 * @property string $kind
 * @property string $title
 * @property string|null $slug
 * @property string|null $section
 * @property int $position
 * @property string $content
 * @property string|null $summary
 * @property string|null $search_text
 * @property bool $is_past_life
 * @property int|null $past_life_of_id
 * @property string|null $past_life_avatar
 * @property string|null $template
 * @property bool $is_draft
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int $revisions_count
 * @property int|null $wp_post_id
 * @property int|null $site_wp_post_id
 * @property int|null $source_thread_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WikiPage extends Model
{
    public const WIKI = 'wiki';

    public const BIO = 'bio';

    public const SITE = 'site';

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'kind' => self::WIKI,
        'content' => '',
        'is_past_life' => false,
        'is_draft' => false,
        'position' => 0,
        'revisions_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'is_past_life' => 'boolean',
            'is_draft' => 'boolean',
            'revisions_count' => 'integer',
            'position' => 'integer',
        ];
    }

    public function isBio(): bool
    {
        return $this->kind === self::BIO;
    }

    public function isSite(): bool
    {
        return $this->kind === self::SITE;
    }

    public function url(): string
    {
        if ($this->isSite()) {
            return SitePages::url((string) $this->slug);
        }

        if ($this->isBio()) {
            $character = $this->bioOf;

            return $character !== null ? $character->url() : '/characters';
        }

        return '/wiki/'.$this->slug;
    }

    /**
     * @param  Builder<WikiPage>  $query
     */
    public function scopeWiki(Builder $query): void
    {
        $query->where('wiki_pages.kind', self::WIKI);
    }

    /**
     * @param  Builder<WikiPage>  $query
     */
    public function scopeSite(Builder $query): void
    {
        $query->where('wiki_pages.kind', self::SITE);
    }

    /**
     * Pages anyone can read: published wiki pages.
     *
     * @param  Builder<WikiPage>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('wiki_pages.kind', self::WIKI)->where('wiki_pages.is_draft', false);
    }

    /**
     * @return BelongsToMany<WikiCategory, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(WikiCategory::class, 'wiki_category_page')->orderBy('name');
    }

    /**
     * @return HasMany<WikiRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(WikiRevision::class)->latest('id');
    }

    /**
     * The current character a past life was an earlier life of.
     *
     * @return BelongsTo<Character, $this>
     */
    public function pastLifeOf(): BelongsTo
    {
        return $this->belongsTo(Character::class, 'past_life_of_id');
    }

    /**
     * The character whose bio this is.
     *
     * @return HasOne<Character, $this>
     */
    public function bioOf(): HasOne
    {
        return $this->hasOne(Character::class, 'bio_page_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
