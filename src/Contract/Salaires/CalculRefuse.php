<?php

declare(strict_types=1);

namespace Kintai\Contract\Salaires;

use RuntimeException;

/** Calcul de coût refusé par le noyau : droit `salaries.view` manquant (`$nonAutorise`), élément introuvable ou paramètre invalide. */
final class CalculRefuse extends RuntimeException
{
    public function __construct(string $message, public readonly bool $nonAutorise = false)
    {
        parent::__construct($message);
    }
}
