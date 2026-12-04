<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Plugins\BundleLoader;
use App\Plugins\LoadedBundle;
use Kintai\Bundles\R4Test\Etat;

/** Charge le bundle de test de la révision 4 (type de notification, type de demande à collègue, écouteur). */
trait ChargeBundleR4
{
    protected function chargerBundleR4(): LoadedBundle
    {
        $this->autoriser('r4-test');

        $charge = $this->app->make(BundleLoader::class)->chargerUn(base_path('tests/fixtures/bundles/r4-test'));
        $this->assertTrue($charge->estCharge(), (string) $charge->raison);
        Etat::reset();

        return $charge;
    }
}
