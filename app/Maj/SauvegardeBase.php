<?php

declare(strict_types=1);

namespace App\Maj;

/** Sauvegarde et restauration des bases (centrale et une par organisation) autour d'une mise à jour. */
interface SauvegardeBase
{
    /** Vérifie que la sauvegarde est possible (binaire présent, base lisible...). Appelée avant toute modification. */
    public function verifier(): void;

    /** Copie toutes les bases dans `$dossier` (créé par l'appelant). */
    public function sauvegarder(string $dossier): void;

    /** Remet les bases dans l'état sauvegardé dans `$dossier`. */
    public function restaurer(string $dossier): void;
}
