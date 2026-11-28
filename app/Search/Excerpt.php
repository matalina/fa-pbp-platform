<?php

namespace App\Search;

/**
 * A short plain-text piece of a post or profile around the first word
 * searched for. BBCode and Markdown marks are taken out, and so is what
 * spoilers hide; @mentions show their name.
 */
class Excerpt
{
    public const LENGTH = 240;

    /**
     * @param  array<int, string>  $terms
     */
    public static function make(string $text, array $terms, int $length = self::LENGTH): string
    {
        $text = (string) preg_replace('#\[spoiler[^\]]*\].*?\[/spoiler\]#is', ' … ', $text);
        $text = (string) preg_replace('/@"([^"\n]{1,80})"#[ac]\d+/u', '@$1', $text);
        $text = (string) preg_replace('#\[/?[a-z*]+(?:=[^\]]*)?(?: [^\]]*)?\]#i', ' ', $text);
        $text = (string) preg_replace('/[*_`#>~]+/u', '', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (mb_strlen($text) <= $length) {
            return $text;
        }

        $lower = mb_strtolower($text);
        $at = null;

        foreach ($terms as $term) {
            $found = mb_strpos($lower, mb_strtolower($term));

            if ($found !== false && ($at === null || $found < $at)) {
                $at = $found;
            }
        }

        $start = max(0, ($at ?? 0) - intdiv($length, 3));
        $piece = mb_substr($text, $start, $length);

        return ($start > 0 ? '…' : '').trim($piece).($start + $length < mb_strlen($text) ? '…' : '');
    }
}
