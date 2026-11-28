<?php

namespace App\Import\Profiles;

/**
 * What a profile import did. Holds character names (public anyway on the
 * profiles) but no emails or other personal data.
 */
class ProfileImportReport
{
    /** @var array<string, int> */
    public array $counts = [];

    /** @var list<string> Statistics rows no character matched */
    public array $unmatchedRows = [];

    /** @var array<string, true> Loyalties added to the staff list */
    public array $newLoyalties = [];

    /** @var list<string> */
    public array $notes = [];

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

    public function note(string $line): void
    {
        $this->notes[] = $line;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'counts' => $this->counts,
            'unmatched_statistics_rows' => $this->unmatchedRows,
            'loyalties_added' => array_keys($this->newLoyalties),
            'notes' => $this->notes,
        ];
    }
}
