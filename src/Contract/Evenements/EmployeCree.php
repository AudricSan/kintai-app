<?php

declare(strict_types=1);

namespace Kintai\Contract\Evenements;

/**
 * Événement du noyau (révision 3) : un employé vient d'être créé dans l'organisation courante. Un bundle l'écoute via
 * `Bundle::ecouteurs()` ; l'écouteur ne tourne que là où le bundle est actif et ses erreurs n'interrompent pas la création.
 */
final class EmployeCree
{
    public function __construct(public readonly int $utilisateurId) {}
}
