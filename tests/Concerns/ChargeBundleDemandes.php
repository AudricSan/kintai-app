<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Plugins\BundleLoader;
use App\Plugins\LoadedBundle;
use Kintai\Bundles\DemandeTest\Etat;

/** Charge le bundle de test du moteur de demandes (type « congé » et fournisseur d'absences, état statique). */
trait ChargeBundleDemandes
{
    protected function chargerBundleDemandes(): LoadedBundle
    {
        $this->autoriser('demande-test');

        $charge = $this->app->make(BundleLoader::class)->chargerUn(base_path('tests/fixtures/bundles/demande-test'));
        Etat::reset();

        return $charge;
    }
}
