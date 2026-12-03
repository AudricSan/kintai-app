<?php

declare(strict_types=1);

namespace Kintai\Contract\Profil;

/** Section ajoutée à la fiche d'un employé par un bundle actif (révision 3). */
interface SectionProfil
{
    /** Identifiant de la section, unique dans le bundle (minuscules, chiffres, `_` et `-`). */
    public function cle(): string;

    /** Vue du bundle (sans l'espace de noms) rendue dans la fiche. */
    public function vue(): string;

    /** Permission (du noyau ou du bundle) requise pour voir la section, null = tout utilisateur de la fiche. */
    public function permission(): ?string;
}
