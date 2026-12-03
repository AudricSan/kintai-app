<?php

declare(strict_types=1);

namespace Kintai\Contract\Magasins;

/** Fonction qu'un bundle actif ajoute aux magasins, affichée dans leur configuration (révision 3). */
interface FonctionMagasin
{
    /** Identifiant de la fonction, unique dans le bundle (minuscules, chiffres, `_` et `-`). */
    public function cle(): string;

    /** Clé de traduction (ou texte) du libellé affiché. */
    public function libelle(): string;

    /** Permission (du noyau ou du bundle) requise pour voir la fonction, null = tout utilisateur. */
    public function permission(): ?string;
}
