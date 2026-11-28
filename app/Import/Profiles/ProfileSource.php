<?php

namespace App\Import\Profiles;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Where profile data comes from: MyBB's profile fields and, optionally,
 * the Character Statistics page in WordPress. Read-only.
 */
class ProfileSource
{
    public function __construct(
        private string $mybbConnection,
        private string $mybbPrefix = 'mybb_',
        private ?string $wordpressConnection = null,
        private string $wordpressPrefix = 'wp_',
        private string $statisticsTitle = 'Character Statistics',
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('fa-import.mybb.connection'),
            config('fa-import.mybb.prefix'),
            config('fa-import.wordpress.connection'),
            config('fa-import.wordpress.prefix'),
            config('fa-import.profiles.statistics_page', 'Character Statistics'),
        );
    }

    /**
     * MyBB userfields rows with anything filled in, keyed by uid.
     *
     * @return Collection<int, stdClass>
     */
    public function profileFields(): Collection
    {
        return DB::connection($this->mybbConnection)->table($this->mybbPrefix.'userfields')
            ->get(['ufid', 'fid5', 'fid6', 'fid7', 'fid8', 'fid9'])
            ->filter(fn (stdClass $row) => collect(['fid5', 'fid6', 'fid7', 'fid8', 'fid9'])
                ->contains(fn (string $f) => ! in_array(trim((string) $row->{$f}), ['', '-none-'], true)))
            ->keyBy(fn (stdClass $row) => (int) $row->ufid);
    }

    /**
     * The published Character Statistics page's HTML, or null without WordPress.
     */
    public function statisticsHtml(): ?string
    {
        if ($this->wordpressConnection === null) {
            return null;
        }

        $html = DB::connection($this->wordpressConnection)->table($this->wordpressPrefix.'posts')
            ->where('post_title', $this->statisticsTitle)
            ->where('post_status', 'publish')
            ->orderByDesc('post_modified')
            ->value('post_content');

        return is_string($html) ? $html : null;
    }
}
