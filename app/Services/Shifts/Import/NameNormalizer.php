<?php

declare(strict_types=1);

namespace App\Services\Shifts\Import;

use Normalizer;

/** Forme de comparaison d'un nom : largeur NFKC, espaces (dont l'espace japonais) réduits, casse ignorée. */
final class NameNormalizer
{
    public static function normalize(string $name): string
    {
        if (class_exists(Normalizer::class)) {
            $name = Normalizer::normalize($name, Normalizer::FORM_KC) ?: $name;
        }

        return mb_strtolower(trim((string) preg_replace('/[\s\x{3000}]+/u', ' ', $name)));
    }
}
