<?php

namespace App\Search;

/**
 * One thing found: its title and link, a short excerpt, a few details
 * (who posted it, where) and when.
 */
final class SearchResult
{
    /**
     * @param  array<int, string|null>  $meta  empty ones are left out
     */
    public function __construct(
        public readonly string $title,
        public readonly string $url,
        public readonly string $excerpt = '',
        array $meta = [],
        public readonly ?string $at = null,
    ) {
        $this->meta = array_values(array_filter($meta, fn (?string $m) => $m !== null && $m !== ''));
    }

    /** @var array<int, string> */
    public readonly array $meta;
}
