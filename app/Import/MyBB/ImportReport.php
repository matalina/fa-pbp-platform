<?php

namespace App\Import\MyBB;

/**
 * What an import run did: counts, suggested folds, group members and
 * anything left for staff to sort out. Never holds emails or passwords.
 */
class ImportReport
{
    /** @var array<string, int> */
    public array $counts = [];

    /** @var list<string> */
    public array $unmatched = [];

    /** @var list<array<string, mixed>> */
    public array $folds = [];

    /** @var array<string, array<int, string>> */
    public array $groupMembers = [];

    /** @var list<int> MyBB uids of logins matched to WordPress authors */
    public array $wordpressEditors = [];

    public function count(string $key, int $by = 1): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + $by;
    }

    public function unmatched(string $line): void
    {
        $this->unmatched[] = $line;
    }

    public function get(string $key): int
    {
        return $this->counts[$key] ?? 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'counts' => $this->counts,
            'folds' => array_map(fn (array $fold) => [
                'id_hash' => substr($fold['email_hash'], 0, 10),
                'status' => $fold['status'],
                'login' => $fold['login'],
                'groups' => $fold['names'],
            ], $this->folds),
            'group_members' => $this->groupMembers,
            'unmatched' => $this->unmatched,
        ];
    }
}
