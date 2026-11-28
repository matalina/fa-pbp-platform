<?php

namespace App\Support;

/**
 * WCAG 2.2 contrast checks, used for speech colours so text in a
 * character's colour stays readable on the theme's backgrounds.
 */
class Contrast
{
    /** Backgrounds text can sit on in each mode: page ground and surface. */
    public const BACKGROUNDS = [
        'light' => ['#F4F2EE', '#FFFFFF'],
        'dark' => ['#141517', '#1D1F22'],
    ];

    /** WCAG AA for normal-size text. */
    public const MINIMUM = 4.5;

    public static function isHex(string $colour): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $colour);
    }

    public static function ratio(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /**
     * The lowest contrast of a colour against a mode's backgrounds.
     */
    public static function worstAgainst(string $colour, string $mode): float
    {
        $hex = CssColour::toHex($colour) ?? '#000000';

        return min(array_map(
            fn (string $background) => self::ratio($hex, $background),
            self::BACKGROUNDS[$mode],
        ));
    }

    /**
     * Meets WCAG AA in that mode. Speech colours only get a warning when
     * they don't; nothing is refused.
     */
    public static function readableIn(string $colour, string $mode): bool
    {
        return CssColour::toHex($colour) !== null && self::worstAgainst($colour, $mode) >= self::MINIMUM;
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $channels = array_map(
            function (string $pair): float {
                $c = hexdec($pair) / 255;

                return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            },
            str_split($hex, 2),
        );

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
