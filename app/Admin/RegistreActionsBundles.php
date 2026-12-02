<?php

declare(strict_types=1);

namespace App\Admin;

use Kintai\Contract\Administration\ActionAdmin;
use Kintai\Contract\Administration\ActionsAdminBundles;

/** Registre des actions ajoutées à l'écran des bundles (singleton : rempli au démarrage par les fournisseurs de services). */
final class RegistreActionsBundles implements ActionsAdminBundles
{
    /** @var list<ActionAdmin> */
    private array $actions = [];

    public function ajouter(ActionAdmin $action): void
    {
        $this->actions[] = $action;
    }

    public function toutes(): array
    {
        $indexees = [];

        foreach ($this->actions as $position => $action) {
            $indexees[] = [$action->ordre, $position, $action];
        }

        usort($indexees, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(fn (array $ligne): ActionAdmin => $ligne[2], $indexees);
    }
}
