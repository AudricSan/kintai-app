<?php

declare(strict_types=1);

namespace App\Onboarding;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Facades\Validator as ValidatorFacade;

/**
 * Valide la saisie d'une étape et renvoie, par champ, une clé de traduction (jamais un message déjà rendu),
 * telle que l'attend {@see EtapeOnboarding::enregistrer()}.
 */
final class ErreursSaisie
{
    /** Règle de validation (nom court) => clé de traduction. */
    private const CLES = [
        'Required' => 'onboarding.error_required',
        'Max' => 'onboarding.error_too_long',
        'Email' => 'onboarding.error_email',
        'Url' => 'onboarding.error_url',
        'Unique' => 'onboarding.error_code_taken',
        'In' => 'onboarding.error_currency',
        'FuseauHoraire' => 'stores.error_timezone',
    ];

    /**
     * @param  array<string, mixed>  $saisie
     * @param  array<string, list<mixed>>  $regles
     * @return array<string, string> erreurs, vide si la saisie est valide
     */
    public static function valider(array $saisie, array $regles): array
    {
        return self::cles(ValidatorFacade::make($saisie, $regles));
    }

    /** @return array<string, string> */
    public static function cles(Validator $validateur): array
    {
        $erreurs = [];

        if (! $validateur->fails()) {
            return [];
        }

        foreach ($validateur->failed() as $champ => $echecs) {
            $regle = class_basename((string) array_key_first($echecs));
            $erreurs[$champ] = self::CLES[$regle] ?? 'onboarding.error_invalid';
        }

        return $erreurs;
    }
}
