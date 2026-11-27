<?php

namespace App\Import\MyBB;

/**
 * What a forum import run did. Holds counts, and lists for staff: links
 * that couldn't be mapped, files that couldn't be fetched, and anything
 * else that needs a look. Never holds emails or passwords.
 */
class ForumImportReport
{
    /** @var array<string, int> */
    public array $counts = [];

    /** @var array<string, array{count: int, examples: list<int>}> */
    public array $unmappedLinks = [];

    /** @var list<array{url: string, error: string, where: string}> */
    public array $failedFiles = [];

    /** @var list<string> */
    public array $notes = [];

    public function count(string $key, int $by = 1): void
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

    public function note(string $line): void
    {
        $this->notes[] = $line;
    }

    public function failed(string $url, string $error, string $where): void
    {
        $this->failedFiles[] = ['url' => $url, 'error' => $error, 'where' => $where];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $links = $this->unmappedLinks;
        uasort($links, fn (array $a, array $b) => $b['count'] <=> $a['count']);

        return [
            'counts' => $this->counts,
            'notes' => $this->notes,
            'unmapped_links' => $links,
            'failed_files' => $this->failedFiles,
        ];
    }
}
