<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Maj\ModeMaintenance;

/** Maintenance simulée : garde l'historique des bascules. */
final class MaintenanceFictive implements ModeMaintenance
{
    /** @var list<string> */
    public array $historique = [];

    public bool $active = false;

    public function activer(): void
    {
        $this->active = true;
        $this->historique[] = 'down';
    }

    public function desactiver(): void
    {
        $this->active = false;
        $this->historique[] = 'up';
    }
}
