<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Plugins\BundleLoader;
use App\Plugins\LoadedBundle;
use Kintai\Bundles\R3Test\Etat;

/** Charge le bundle de test de la révision 3 (un élément de chaque nouveau point d'extension, état statique). */
trait ChargeBundleR3
{
    protected function chargerBundleR3(): LoadedBundle
    {
        $this->autoriser('r3-test');

        $charge = $this->app->make(BundleLoader::class)->chargerUn(base_path('tests/fixtures/bundles/r3-test'));
        Etat::reset();

        return $charge;
    }
}
