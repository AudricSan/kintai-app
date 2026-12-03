<?php

declare(strict_types=1);

namespace App\Maj;

use RuntimeException;

/** Échec en cours de mise à jour : un retour arrière (code et bases) a été tenté (voir `$retourArriereComplet`). */
final class MajEchouee extends RuntimeException
{
    public bool $retourArriereComplet = true;
}
