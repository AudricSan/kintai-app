<?php

declare(strict_types=1);

namespace Kintai\Contract\Pointage;

use Carbon\CarbonInterface;

/**
 * Source de pointages lue par le noyau (révision 3). Seuls les fournisseurs des bundles actifs sur l'organisation
 * courante sont interrogés ; un fournisseur qui échoue est journalisé et ignoré.
 */
interface FournisseurPointages
{
    /**
     * Pointages du magasin qui commencent dans la fenêtre [`$du`, `$au`].
     *
     * @return list<Pointage>
     */
    public function pointagesDu(int $magasinId, CarbonInterface $du, CarbonInterface $au): array;
}
