<?php

declare(strict_types=1);

namespace Kintai\Contract\Ventes;

use Carbon\CarbonInterface;

/**
 * Source de ventes lue par le noyau (révision 3). Seuls les fournisseurs des bundles actifs sur l'organisation
 * courante sont interrogés ; un fournisseur qui échoue est journalisé et ignoré.
 */
interface FournisseurVentes
{
    /**
     * Ventes du magasin pour ce jour local.
     *
     * @return list<Vente>
     */
    public function ventesDu(int $magasinId, CarbonInterface $jour): array;
}
