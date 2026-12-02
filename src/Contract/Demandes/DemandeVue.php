<?php

declare(strict_types=1);

namespace Kintai\Contract\Demandes;

/** Instantané immuable d'une demande, tel que le noyau le montre à un type de demande (jamais un modèle). */
final class DemandeVue
{
    /** @param  array<string, mixed>  $donnees */
    public function __construct(
        public readonly int $id,
        public readonly string $type,
        public readonly int $demandeurId,
        public readonly int $storeId,
        public readonly Statut $statut,
        public readonly array $donnees,
    ) {}
}
