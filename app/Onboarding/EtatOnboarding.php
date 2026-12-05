<?php

declare(strict_types=1);

namespace App\Onboarding;

use App\Models\Setting;
use InvalidArgumentException;

/**
 * État de l'assistant d'initialisation de l'organisation courante.
 * Stocké dans la table tenant `settings` : chaque organisation a son propre état.
 */
final class EtatOnboarding
{
    public const A_FAIRE = 'afaire';

    public const FAITE = 'faite';

    public const PASSEE = 'passee';

    private const STATUTS = [self::A_FAIRE, self::FAITE, self::PASSEE];

    /** Statut d'une étape ; « afaire » tant qu'elle n'a pas été marquée. */
    public function statut(string $etape): string
    {
        $valeur = $this->lire('onboarding.etape.'.$etape);

        return in_array($valeur, self::STATUTS, true) ? $valeur : self::A_FAIRE;
    }

    public function marquer(string $etape, string $statut): void
    {
        if (! in_array($statut, self::STATUTS, true)) {
            throw new InvalidArgumentException("Statut d'étape inconnu : {$statut}");
        }

        $this->ecrire('onboarding.etape.'.$etape, $statut);
    }

    public function termine(): bool
    {
        return $this->lire('onboarding.termine') === '1';
    }

    public function ignore(): bool
    {
        return $this->lire('onboarding.ignore') === '1';
    }

    public function terminer(): void
    {
        $this->ecrire('onboarding.termine', '1');
    }

    public function ignorer(): void
    {
        $this->ecrire('onboarding.ignore', '1');
    }

    /**
     * Première étape encore à faire parmi les identifiants donnés (dans l'ordre),
     * ou une chaîne vide si toutes sont faites ou passées.
     *
     * @param  list<string>  $ids
     */
    public function etapeCourante(array $ids): string
    {
        foreach ($ids as $id) {
            if ($this->statut($id) === self::A_FAIRE) {
                return $id;
            }
        }

        return '';
    }

    private function lire(string $cle): ?string
    {
        return Setting::query()->where('key', $cle)->value('value');
    }

    private function ecrire(string $cle, string $valeur): void
    {
        Setting::query()->updateOrCreate(['key' => $cle], ['value' => $valeur]);
    }
}
