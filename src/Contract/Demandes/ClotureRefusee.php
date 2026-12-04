<?php

declare(strict_types=1);

namespace Kintai\Contract\Demandes;

use RuntimeException;

/** Clôture de demandes refusée par le noyau : acteur inconnu ou sans droit de refus (`$nonAutorise`), type indisponible ou valeur invalide. */
final class ClotureRefusee extends RuntimeException
{
    public function __construct(string $message, public readonly bool $nonAutorise = false)
    {
        parent::__construct($message);
    }
}
