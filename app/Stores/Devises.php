<?php

declare(strict_types=1);

namespace App\Stores;

/** Devises proposées pour un magasin (codes ISO 4217 courants), partagées par l'écran Magasins et l'assistant. */
final class Devises
{
    /** @var list<string> */
    private const CODES = ['JPY', 'EUR', 'USD', 'GBP', 'CHF', 'CAD', 'AUD', 'NZD', 'CNY', 'HKD', 'TWD', 'KRW', 'SGD', 'THB', 'VND', 'IDR', 'INR', 'SEK', 'NOK', 'DKK', 'BRL', 'MXN'];

    /**
     * @param  string|null  $supplementaire  devise déjà enregistrée, conservée même hors liste pour que l'édition reste possible
     * @return list<string>
     */
    public static function codes(?string $supplementaire = null): array
    {
        $codes = self::CODES;

        if ($supplementaire !== null && $supplementaire !== '' && ! in_array($supplementaire, $codes, true)) {
            $codes[] = $supplementaire;
        }

        return $codes;
    }
}
