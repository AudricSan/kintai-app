<?php

declare(strict_types=1);

namespace App\Demandes\Events;

use Kintai\Contract\Demandes\Statut;

/**
 * Une demande vient de changer de statut (ou d'être créée : `$ancien` nul). Envoyé APRÈS validation de la
 * transaction : les notifications ne partent jamais pour une décision annulée, et leur échec ne défait rien.
 */
final class DemandeChangee
{
    public function __construct(
        public readonly int $demandeId,
        public readonly ?Statut $ancien,
        public readonly Statut $nouveau,
        public readonly ?int $acteurId,
    ) {}
}
