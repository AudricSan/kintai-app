<?php

declare(strict_types=1);

namespace App\Maj;

use Illuminate\Contracts\Foundation\MaintenanceMode;

/**
 * Maintenance de l'application courante. Le pilote est résolu dès la construction : après l'échange du
 * code, aucune classe nouvelle ne doit être chargée depuis le `vendor` fraîchement remplacé.
 */
final class ModeMaintenanceApplication implements ModeMaintenance
{
    private readonly MaintenanceMode $pilote;

    public function __construct()
    {
        $this->pilote = app()->maintenanceMode();
    }

    public function activer(): void
    {
        $this->pilote->activate(['except' => [], 'redirect' => null, 'retry' => 60, 'refresh' => null, 'secret' => null, 'status' => 503, 'template' => null]);
    }

    public function desactiver(): void
    {
        if ($this->pilote->active()) {
            $this->pilote->deactivate();
        }
    }
}
