<?php

declare(strict_types=1);

namespace Kintai\Contract\Absences;

/**
 * Source d'absences lue par le noyau (planning, création de shifts). Le noyau n'interroge que les
 * fournisseurs des bundles actifs sur l'organisation courante, et ignore (avec un avertissement) un fournisseur qui échoue.
 */
interface FournisseurAbsences
{
    /**
     * Absences qui touchent la fenêtre [`$du`, `$au`] (dates locales `Y-m-d`, bornes incluses) pour ces employés.
     * Peut renvoyer plus que demandé : le noyau filtre.
     *
     * @param  list<int>  $utilisateurs
     * @return list<Absence>
     */
    public function absences(array $utilisateurs, string $du, string $au): array;
}
