<?php

namespace App\Import\Profiles;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Reads the hand-kept Character Statistics wiki page: one table row per
 * character with Name, Power Potential, Reborn God, Other Lives, Talents
 * and Abilities, and Loyalty.
 */
class StatisticsTable
{
    /**
     * @return list<array{name: string, deceased: bool, wiki: string|null, potential: int|null, gods: list<array{god: string, pantheon: string|null}>, other_lives: list<array{name: string, age_label: string|null}>, talents: list<string>, loyalties: list<array{name: string, detail: string|null}>}>
     */
    public static function parse(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $doc = new DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>');
        libxml_clear_errors();

        $xpath = new DOMXPath($doc);
        $rows = [];

        foreach ($xpath->query('//table//tr') ?: [] as $tr) {
            if (! $tr instanceof DOMElement) {
                continue;
            }

            $cells = [];

            foreach ($tr->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array(strtolower($cell->nodeName), ['td', 'th'], true)) {
                    $cells[] = $cell;
                }
            }

            // The header row, and anything not shaped like a character row.
            if (count($cells) < 6 || strtolower($cells[0]->nodeName) === 'th') {
                continue;
            }

            $nameText = self::text($cells[0]);

            if ($nameText === '' || mb_strtolower($nameText) === 'name') {
                continue;
            }

            $deceased = (bool) preg_match('/\(\s*deceased\s*\)/iu', $nameText);
            $name = trim((string) preg_replace('/\(\s*deceased\s*\)/iu', '', $nameText));
            $links = $xpath->query('.//a[@href]', $cells[0]);
            $link = $links !== false ? $links->item(0) : null;
            $potential = self::text($cells[1]);

            $rows[] = [
                'name' => $name,
                'deceased' => $deceased,
                'wiki' => $link instanceof DOMElement ? $link->getAttribute('href') : null,
                'potential' => preg_match('/^\d{1,3}$/', $potential) ? (int) $potential : null,
                'gods' => array_map(
                    fn (array $p) => ['god' => $p['name'], 'pantheon' => $p['detail']],
                    self::items(self::text($cells[2])),
                ),
                'other_lives' => array_map(
                    fn (array $p) => ['name' => $p['name'], 'age_label' => $p['detail']],
                    self::items(self::text($cells[3])),
                ),
                'talents' => array_map(fn (array $p) => $p['detail'] ? "{$p['name']} ({$p['detail']})" : $p['name'], self::items(self::text($cells[4]))),
                'loyalties' => self::items(self::text($cells[5]), allowSlash: true),
            ];
        }

        return $rows;
    }

    /**
     * "Hades (Greek), Lethe (Greek)" → [[Hades, Greek], [Lethe, Greek]].
     * A dash or "none" means nothing.
     *
     * @return list<array{name: string, detail: string|null}>
     */
    public static function items(string $text, bool $allowSlash = false): array
    {
        $text = trim($text);

        if ($text === '' || preg_match('/^[-–—]+$|^none$|^n\/?a$/iu', $text)) {
            return [];
        }

        // Split on commas (and slashes for loyalties) outside brackets.
        $parts = [];
        $depth = 0;
        $current = '';

        foreach (mb_str_split($text) as $char) {
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth = max(0, $depth - 1);
            }

            if ($depth === 0 && ($char === ',' || $char === ';' || ($allowSlash && $char === '/'))) {
                $parts[] = $current;
                $current = '';

                continue;
            }

            $current .= $char;
        }

        $parts[] = $current;
        $items = [];

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part === '' || preg_match('/^[-–—]+$/u', $part)) {
                continue;
            }

            if (preg_match('/^(.*?)\s*\((.*)\)\s*$/u', $part, $m) && trim($m[1]) !== '') {
                $items[] = ['name' => trim($m[1]), 'detail' => trim($m[2]) ?: null];
            } else {
                $items[] = ['name' => $part, 'detail' => null];
            }
        }

        return $items;
    }

    private static function text(DOMElement $cell): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($cell->textContent, ENT_QUOTES | ENT_HTML5)));
    }
}
