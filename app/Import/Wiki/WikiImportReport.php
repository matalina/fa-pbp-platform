<?php

namespace App\Import\Wiki;

/**
 * What a run of the wiki import did: counts, and short lists for staff
 * (page titles and addresses only, never member data).
 */
class WikiImportReport
{
    /** @var array<string, int> */
    public array $counts = [];

    /** @var list<string> */
    public array $notes = [];

    /** @var array<string, string> address => why it couldn't be fetched */
    public array $failedImages = [];

    /** @var list<array{post: string, page: string|null, added: int}> */
    public array $mythos = [];

    /** @var array<string, array{count: int, examples: list<int>}> */
    public array $unmappedLinks = [];

    public function add(string $key, int $by = 1): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + $by;
    }

    public function set(string $key, int $value): void
    {
        $this->counts[$key] = $value;
    }

    public function get(string $key): int
    {
        return $this->counts[$key] ?? 0;
    }

    public function note(string $note): void
    {
        $this->notes[] = $note;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        ksort($this->counts);

        return [
            'counts' => $this->counts,
            'notes' => $this->notes,
            'mythos' => $this->mythos,
            'failed_images' => $this->failedImages,
            'unmapped_links' => $this->unmappedLinks,
        ];
    }
}
