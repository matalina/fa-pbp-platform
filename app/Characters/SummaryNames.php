<?php

namespace App\Characters;

use App\Models\Character;

/**
 * Matches the names a thread summary uses ("Jaxen", "Beto Trujillo, Esq.",
 * "Marcus DuBois") to characters. Summaries mostly use first names, so
 * each name is tried as a full name, then an alias, then as a first name
 * or surname that only one character has ("Brandon" for the Ascendancy,
 * whose alias is Nikolai Brandon). A leading "The" is ignored. A name
 * that could be several characters, or none, stays unmatched rather than
 * being guessed.
 */
class SummaryNames
{
    /** @var array<string, int> */
    private array $byName = [];

    /** @var array<string, list<int>> */
    private array $byAlias = [];

    /** @var array<string, list<int>> */
    private array $byFirst = [];

    /** @var array<string, list<int>> */
    private array $byLast = [];

    public function __construct()
    {
        foreach (Character::query()->get(['id', 'name_key', 'alias_key', 'first_name', 'last_name']) as $c) {
            $this->byName[$c->name_key] = $c->id;
            $this->byFirst[Character::keyFor($c->first_name)][] = $c->id;
            $surnames = [];

            if ($c->last_name) {
                $surnames[] = self::lastWord($c->last_name);
            }

            if ($c->alias_key) {
                $this->byAlias[$c->alias_key][] = $c->id;

                if (str_contains($c->alias_key, ' ')) {
                    $surnames[] = self::lastWord($c->alias_key);
                }
            }

            foreach (array_unique($surnames) as $last) {
                $this->byLast[$last][] = $c->id;
            }
        }
    }

    /**
     * The other names (the summary's own alias list and cast) only count
     * when they are a character's whole name or alias: a bare "John" or
     * "Perez" there is too loose to go on.
     *
     * @param  list<string>  $otherNames  other names the summary gives this person
     */
    public function match(string $name, array $otherNames = []): ?int
    {
        $own = self::keys($name);
        $all = [...$own, ...array_merge(...array_map(self::keys(...), $otherNames ?: ['']))];

        foreach ($all as $key) {
            if (isset($this->byName[$key])) {
                return $this->byName[$key];
            }
        }

        foreach ([$this->byAlias, $this->byFirst, $this->byLast] as $i => $index) {
            foreach ($i === 0 ? $all : $own as $key) {
                $ids = $index[$key] ?? [];

                if (count($ids) === 1) {
                    return $ids[0];
                }
            }
        }

        return null;
    }

    /**
     * "Beto Trujillo, Esq." and "The Ascendancy, Nikolai Brandon" give two
     * keys each; a leading "The" is dropped.
     *
     * @return list<string>
     */
    private static function keys(string $name): array
    {
        $keys = [];

        foreach (explode(',', $name) as $part) {
            $key = (string) preg_replace('/^the /', '', Character::keyFor($part));

            if ($key !== '') {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    private static function lastWord(string $name): string
    {
        $words = explode(' ', Character::keyFor($name));

        return (string) end($words);
    }
}
