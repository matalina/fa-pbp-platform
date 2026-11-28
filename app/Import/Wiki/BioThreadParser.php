<?php

namespace App\Import\Wiki;

use App\Enums\ChannelerLevel;
use App\Import\Profiles\ProfileImporter;

/**
 * Reads an old bio thread's first post (the application, typed as
 * "Age: 32", "[b]Origin:[/b] Moscow", "Psychological Description – …")
 * into profile fields, and leaves everything else as sections for the
 * bio page: the Biography itself, family, history and whatever a player
 * added that has no field.
 */
class BioThreadParser
{
    /** Label (lower case, loosely spelled) => profile field. */
    private const FIELDS = [
        'age' => 'age',
        'origin' => 'origin', 'origins' => 'origin', 'hometown' => 'origin',
        'occupation' => 'occupation', 'profession' => 'occupation',
        'physical description' => 'physical_description', 'physical' => 'physical_description',
        'appearance' => 'physical_description', 'description' => 'physical_description',
        'psychological description' => 'psychological_description', 'pyschological description' => 'psychological_description',
        'psychological profile' => 'psychological_description', 'psychological' => 'psychological_description',
        'personality' => 'psychological_description',
        'powers' => 'powers', 'power' => 'powers', 'supernatural powers' => 'powers', 'supernatural abilities' => 'powers',
        'powers and supernatural powers' => 'powers', 'powers and supernatural abilities' => 'powers',
        'current strength' => 'current_strength', 'current strength level' => 'current_strength', 'current' => 'current_strength',
        'potential strength' => 'potential_strength', 'potential strength level' => 'potential_strength', 'potential' => 'potential_strength',
        'experience level' => 'channeler_level', 'channeler experience level' => 'channeler_level', 'experience' => 'channeler_level',
        'reborn god' => 'gods', 'goddess' => 'gods', 'god' => 'gods',
    ];

    /** Short physical details folded into the physical description. */
    private const PHYSICAL_DETAILS = ['height', 'weight', 'build', 'hair', 'eyes', 'coloring', 'colouring'];

    /** Labels that only repeat the character's name. */
    private const NAME = ['name', 'character name', 'full name'];

    /**
     * @return array{fields: array<string, mixed>, sections: list<array{label: string|null, text: string}>, found: int}
     */
    public static function parse(string $bbcode): array
    {
        $labels = implode('|', array_map(fn (string $l) => str_replace(' ', '\s+', preg_quote($l, '/')), [
            ...array_keys(self::FIELDS), ...self::PHYSICAL_DETAILS, ...self::NAME,
        ]));
        // A line that starts with a label (maybe in [b], [u] or [size]), then ":" "-" "–" or the end of the line.
        $any = '[A-Za-z][A-Za-z &\/\'’-]{1,40}?';
        $line = '/^[ \t]*((?:\[[a-z*]+(?:=[^\]]*)?\][ \t]*)*)('.$any.')[ \t]*((?:\[\/[a-z*]+\][ \t]*)*)(:|[ \t]+[-–—][ \t]|[ \t]*$)[ \t]*((?:\[\/[a-z*]+\][ \t]*)*)/miu';
        $text = str_replace(["\r\n", "\r"], "\n", $bbcode);
        // "Age 21" with no colon.
        $text = (string) preg_replace('/^([ \t]*(?:\[[a-z]+\])*)Age((?:\[\/[a-z]+\])*)[ \t]+(\d)/mi', '$1Age:$2 $3', $text);

        preg_match_all($line, $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        // Keep only real labels: known ones, bold/underlined headings (the
        // Biography and its parts), and before the story starts, any short
        // "Label: value" line (Birthday:, Mother:…).
        $cuts = [];
        $inStory = false;

        foreach ($m as $hit) {
            // "Powers & Supernatural Powers" is "powers and supernatural powers".
            $label = strtolower((string) preg_replace(['/\s*&\s*/', '/\s+/'], [' and ', ' '], trim($hit[2][0])));
            $tagged = trim($hit[1][0]) !== '' || trim($hit[3][0]) !== '';
            $known = preg_match('/^(?:'.$labels.')$/i', $label) === 1;
            $heading = in_array($label, ['biography', 'history', 'bio', 'background', 'early life', 'the story goes'], true);
            $colonLine = $hit[4][0] === ':' && mb_strlen($label) <= 25 && ! $inStory;
            $inStory = $inStory || $heading;

            if ($known || $heading || $colonLine || ($tagged && mb_strlen($label) <= 30)) {
                $cuts[] = ['at' => $hit[0][1], 'end' => $hit[0][1] + strlen($hit[0][0]), 'label' => $label, 'shown' => trim($hit[2][0])];
            }
        }

        $sections = [];
        $preamble = trim(substr($text, 0, $cuts[0]['at'] ?? strlen($text)));

        if ($preamble !== '' && ! self::isJustAName($preamble)) {
            $sections[] = ['label' => null, 'text' => $preamble];
        }

        $fields = [];
        $physical = [];
        $found = 0;

        foreach ($cuts as $i => $cut) {
            $value = trim(substr($text, $cut['end'], ($cuts[$i + 1]['at'] ?? strlen($text)) - $cut['end']));
            $plain = self::plain($value);
            $field = self::FIELDS[$cut['label']] ?? null;

            if (in_array($cut['label'], self::NAME, true)) {
                continue;
            }

            if (in_array($cut['label'], self::PHYSICAL_DETAILS, true) && $plain !== '' && mb_strlen($plain) <= 120) {
                $physical[] = ucfirst($cut['label']).': '.$plain;
                $found++;

                continue;
            }

            $parsed = $field !== null ? self::value($field, $plain) : null;

            if ($parsed !== null && ! isset($fields[$field])) {
                $fields[$field] = $parsed;
                $found++;

                continue;
            }

            if ($value !== '') {
                $sections[] = ['label' => $cut['shown'], 'text' => $value];
            }
        }

        if ($physical !== []) {
            $fields['physical_description'] = trim(implode("\n", $physical)."\n\n".($fields['physical_description'] ?? ''));
        }

        if (isset($fields['current_strength']) || isset($fields['potential_strength']) || isset($fields['channeler_level'])) {
            $fields['is_channeler'] = true;
        }

        if (isset($fields['gods'])) {
            $fields['is_reborn'] = true;
        }

        return ['fields' => $fields, 'sections' => $sections, 'found' => $found];
    }

    /**
     * A field's value from its text, or null if it doesn't fit (then the
     * text stays on the bio page).
     */
    private static function value(string $field, string $plain): mixed
    {
        if ($plain === '' || in_array(mb_strtolower($plain), ['n/a', 'none', '-', 'tba', 'tbd', 'unknown'], true) && $field !== 'powers') {
            return null;
        }

        return match ($field) {
            // As long as the profile's own fields allow; a sentence stays on the bio page.
            'age' => mb_strlen($plain) <= 60 && ! str_contains($plain, "\n") ? $plain : null,
            'origin', 'occupation' => mb_strlen($plain) <= 120 && ! str_contains($plain, "\n") ? $plain : null,
            'current_strength', 'potential_strength' => preg_match('/^\D{0,20}(\d{1,3})\b/', $plain, $m) && (int) $m[1] <= 100 ? (int) $m[1] : null,
            'channeler_level' => self::level($plain),
            'gods' => mb_strlen($plain) <= 120 && ! preg_match('/^(no|none|n\/a)\b/i', $plain) ? ProfileImporter::mybbGods($plain) : null,
            default => $plain,
        };
    }

    private static function level(string $plain): ?ChannelerLevel
    {
        foreach (ChannelerLevel::cases() as $level) {
            if (preg_match('/\b'.preg_quote($level->value, '/').'\b/i', $plain)) {
                return $level;
            }
        }

        return null;
    }

    /**
     * Profile fields are plain text: the BBCode tags go, line breaks stay.
     */
    public static function plain(string $bbcode): string
    {
        $text = (string) preg_replace('/\[\/?[a-z*]+(?:=[^\]]*)?\]/i', '', $bbcode);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    private static function isJustAName(string $text): bool
    {
        $plain = self::plain($text);

        return $plain === '' || (mb_strlen($plain) <= 60 && ! str_contains($plain, "\n") && ! preg_match('/[.!?]$/', $plain));
    }
}
