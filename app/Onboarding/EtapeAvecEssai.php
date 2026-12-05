<?php

declare(strict_types=1);

namespace App\Onboarding;

/** Étape qui propose, en plus de sa saisie, un essai réel (envoi d'une notification de test, par exemple). */
interface EtapeAvecEssai extends EtapeOnboarding
{
    /**
     * Lance l'essai pour l'utilisateur connecté.
     *
     * @return array{message: string, erreur: bool} clé de traduction du résultat, et s'il s'agit d'une erreur
     */
    public function essayer(): array;
}
