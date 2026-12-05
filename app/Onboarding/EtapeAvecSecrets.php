<?php

declare(strict_types=1);

namespace App\Onboarding;

/**
 * Étape dont certains champs de saisie sont secrets (mot de passe). Après chaque enregistrement,
 * réussi ou non, l'assistant les vide : ils ne restent pas dans l'état du composant renvoyé au navigateur.
 */
interface EtapeAvecSecrets extends EtapeOnboarding
{
    /** @return list<string> noms des champs de saisie à vider */
    public function champsSecrets(): array;
}
