<?php

declare(strict_types=1);

namespace Kintai\Contract\Shifts;

use RuntimeException;

/** Écriture de shift refusée par le noyau : droit manquant (`$nonAutorise`) ou données invalides (`$erreurs`). */
final class EcritureRefusee extends RuntimeException
{
    /** @param  array<string, string>  $erreurs  champ => message (déjà traduit) */
    public function __construct(string $message, public readonly array $erreurs = [], public readonly bool $nonAutorise = false)
    {
        parent::__construct($message);
    }
}
