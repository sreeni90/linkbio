<?php

namespace App\Support\LinkBio;

/** WCAG 2.x contrast ratio between two #rrggbb colours. */
class Contrast
{
    public const HEX = '/^#[0-9a-f]{6}$/';

    public static function ratio(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(fn ($pair) => hexdec($pair) / 255, str_split(substr($hex, 1), 2));
        [$r, $g, $b] = array_map(fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $channels);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
