<?php

namespace App\Import\Profiles;

use App\Models\Character;
use App\Models\ImportMatch;
use Illuminate\Support\Collection;
use Normalizer;

/**
 * Finds the character a hand-typed name means. An exact name (ignoring
 * capitals) is an automatic match; a match only after ignoring accents,
 * quoted nicknames, punctuation or a middle name is a suggestion for staff
 * to confirm. Two characters fitting one loose name match neither.
 */
class NameMatcher
{
    /** @var array<string, int> */
    private array $exact = [];

    /** @var array<string, list<int>> */
    private array $loose = [];

    /** @var array<string, list<int>> */
    private array $firstLast = [];

    /** @var array<string, list<int>> exact other names, such as a bio thread's title */
    private array $aliases = [];

    /** @var array<string, list<int>> one-word character names */
    private array $single = [];

    /**
     * @param  Collection<int, Character>  $characters
     */
    public function __construct(Collection $characters)
    {
        foreach ($characters as $character) {
            $this->exact[Character::keyFor($character->name)] = $character->id;
            $this->loose[self::loose($character->name)][] = $character->id;
            $this->firstLast[self::firstLast($character->name)][] = $character->id;

            if (! str_contains(self::loose($character->name), ' ')) {
                $this->single[self::loose($character->name)][] = $character->id;
            }
        }
    }

    /**
     * Another name the character goes by: its bio thread's title, which
     * usually holds the full name ("The Ascendancy, Nikolai Brandon" gives
     * both parts; "(deceased)" and similar notes are dropped).
     */
    public function alias(int $characterId, string $name): void
    {
        $name = trim((string) preg_replace('/\([^)]*\)\s*$/u', '', $name));
        $parts = array_filter(array_map('trim', [$name, ...explode(',', $name)]));

        foreach (array_unique($parts) as $part) {
            $this->aliases[Character::keyFor($part)][] = $characterId;
            $this->loose[self::loose($part)][] = $characterId;
            $this->firstLast[self::firstLast($part)][] = $characterId;
        }
    }

    /**
     * @return array{0: int, 1: string}|null character id and auto or suggested
     */
    public function match(string $name): ?array
    {
        if (isset($this->exact[Character::keyFor($name)])) {
            return [$this->exact[Character::keyFor($name)], ImportMatch::AUTO];
        }

        // The bio thread's title, exactly: as good as the name itself.
        $ids = array_unique($this->aliases[Character::keyFor($name)] ?? []);

        if (count($ids) === 1) {
            return [reset($ids), ImportMatch::AUTO];
        }

        $first = explode(' ', self::loose($name))[0];

        foreach ([
            $this->loose[self::loose($name)] ?? [],
            $this->firstLast[self::firstLast($name)] ?? [],
            // "Aeva Morgan" and a character called just "Aeva".
            $this->single[$first] ?? [],
        ] as $ids) {
            $ids = array_unique($ids);

            if (count($ids) === 1) {
                return [reset($ids), ImportMatch::SUGGESTED];
            }
        }

        // "Deveny Sándor (Ezekiel)": the name without the bracket, or the bracket.
        if (preg_match('/^(.+?)\s*\(([^)]+)\)\s*$/u', $name, $m)) {
            foreach ([$m[1], $m[2]] as $part) {
                if (($found = $this->match($part)) !== null) {
                    return [$found[0], ImportMatch::SUGGESTED];
                }
            }
        }

        return $this->nearest($name);
    }

    /**
     * A spelling slip ("Peterson" for "Petersen"): the one name within two
     * letters of it, if exactly one is.
     *
     * @return array{0: int, 1: string}|null
     */
    private function nearest(string $name): ?array
    {
        $target = self::loose($name);

        if (mb_strlen($target) < 6) {
            return null;
        }

        $close = [];

        foreach ($this->loose as $key => $ids) {
            if (abs(strlen($key) - strlen($target)) <= 2 && levenshtein($key, $target) <= 2) {
                $close = [...$close, ...$ids];
            }
        }

        $close = array_unique($close);

        return count($close) === 1 ? [reset($close), ImportMatch::SUGGESTED] : null;
    }

    /**
     * Lower case, no accents, no quoted nicknames, letters and spaces only.
     */
    public static function loose(string $name): string
    {
        $name = (string) preg_replace('/["“”«»][^"“”«»]*["“”«»]/u', ' ', $name);
        $decomposed = class_exists(Normalizer::class) ? (string) Normalizer::normalize($name, Normalizer::FORM_D) : $name;
        $name = (string) preg_replace('/\p{Mn}+/u', '', $decomposed);
        $name = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($name));

        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /**
     * The first and last words of the loose name: "John Hood White" and
     * "John White" meet here.
     */
    public static function firstLast(string $name): string
    {
        $words = explode(' ', self::loose($name));

        return count($words) > 1 ? $words[0].' '.end($words) : $words[0];
    }
}
