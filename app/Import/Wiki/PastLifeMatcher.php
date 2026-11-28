<?php

namespace App\Import\Wiki;

use App\Import\Profiles\NameMatcher;
use App\Models\Character;
use App\Models\ImportMatch;
use App\Wiki\WikiHtml;
use Illuminate\Support\Collection;

/**
 * Which current character a past-life page names. Pages say it in a few
 * ways: "Current incarnation: Thalia Milton", "Currently reincarnated as
 * Michael Vellas", "In the First Age, … was reborn as Ayden Hayes",
 * "1st Age - [link]". An exact name after one of those is automatic;
 * a looser name, a single link to a character page, or a single full
 * name in the text is a suggestion.
 */
class PastLifeMatcher
{
    private const CUES = '(?i:current(?:ly)?\s+(?:incarnation|reincarnat\w*|life)(?:\s+as)?|reincarnat(?:ed|ion)(?:\s+as)?|reborn\s+as|incarnated\s+as|1st\s+age|first\s+age)';

    /**
     * @param  Collection<int, Character>  $characters
     * @param  array<string, int>  $slugToCharacter  merged character wiki pages
     * @return array{0: int|null, 1: string, 2: string|null} character id, status, why
     */
    public static function find(string $content, NameMatcher $matcher, Collection $characters, array $slugToCharacter): array
    {
        $text = WikiHtml::plainText((string) preg_replace('~<!--.*?-->~s', ' ', str_replace(['<br>', '<br/>', '<br />'], "\n", $content)));
        $playable = fn (?int $id) => $id !== null && $characters->has($id) && ! $characters[$id]->is_shared;

        // 1. A cue followed by a name.
        if (preg_match_all('/'.self::CUES.'\s*[:\-–—]?\s*((?:\p{Lu}[\p{L}\'’-]*\.?\s?){1,4})/u', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $words = preg_split('/\s+/u', trim($hit[1])) ?: [];

                for ($n = min(4, count($words)); $n >= 1; $n--) {
                    $name = implode(' ', array_slice($words, 0, $n));
                    $found = mb_strlen($name) >= 3 ? $matcher->match($name) : null;

                    if ($found !== null && $playable($found[0])) {
                        return [$found[0], $found[1] === ImportMatch::AUTO && $n >= 2 ? ImportMatch::AUTO : ImportMatch::SUGGESTED, "names “{$name}”"];
                    }
                }
            }
        }

        // 2. Links to one character's page.
        preg_match_all('~href="(?:https?://[^/"]+)?/(?:wiki/([^/"#?]+)|characters/(\d+))~i', $content, $links, PREG_SET_ORDER);
        $linked = [];

        foreach ($links as $link) {
            $id = ! empty($link[2]) ? (int) $link[2] : ($slugToCharacter[mb_strtolower(rawurldecode($link[1] ?? ''))] ?? null);

            if ($playable($id)) {
                $linked[$id] = true;
            }
        }

        if (count($linked) === 1) {
            $id = (int) array_key_first($linked);

            return [$id, ImportMatch::SUGGESTED, 'links to '.$characters[$id]->name];
        }

        // 3. One current character's full name in the text.
        $loose = ' '.NameMatcher::loose($text).' ';
        $named = [];

        foreach ($characters as $character) {
            $name = NameMatcher::loose($character->name);

            if ($playable($character->id) && str_contains($name, ' ') && str_contains($loose, " {$name} ")) {
                $named[$character->id] = true;
            }
        }

        if (count($named) === 1) {
            $id = (int) array_key_first($named);

            return [$id, ImportMatch::SUGGESTED, 'mentions '.$characters[$id]->name];
        }

        return [null, ImportMatch::UNMATCHED, count($named) > 1 ? 'mentions several characters' : null];
    }
}
