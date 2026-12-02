<?php

declare(strict_types=1);

namespace App\Maj;

/** Mode maintenance de l'application pendant la mise à jour (réponses 503 « Retry-After »). */
interface ModeMaintenance
{
    public function activer(): void;

    public function desactiver(): void;
}
