<?php

declare(strict_types=1);

namespace App\Apparence;

/** Couleurs hexadécimales et contraste WCAG 2.x (rapport de luminance relative). */
final class Contraste
{
    /** Seuil WCAG AA pour du texte courant. */
    public const MINIMUM = 4.5;

    /** Seule forme acceptée : `#rrggbb` (les noms, `rgb()`, `url()` et tout le reste sont refusés). */
    public static function estHex(string $valeur): bool
    {
        return preg_match('/\A#[0-9a-fA-F]{6}\z/', $valeur) === 1;
    }

    public static function normaliser(string $hex): string
    {
        return strtolower($hex);
    }

    public static function luminance(string $hex): float
    {
        $composantes = [];

        foreach ([1, 3, 5] as $debut) {
            $c = hexdec(substr($hex, $debut, 2)) / 255;
            $composantes[] = $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $composantes[0] + 0.7152 * $composantes[1] + 0.0722 * $composantes[2];
    }

    public static function rapport(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }
}
