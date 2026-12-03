<?php

declare(strict_types=1);

namespace Tests\Feature\Ventes;

use App\Models\Organization;
use App\Plugins\BundleActivator;
use App\Ventes\Ventes;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\ChargeBundleR3;
use Tests\Concerns\ChargeBundles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Agrégation des ventes fournies par les bundles actifs. */
final class VentesTest extends TenancyTestCase
{
    use ChargeBundleR3;
    use ChargeBundles;

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundleR3();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
    }

    public function test_sans_fournisseur_la_liste_est_vide(): void
    {
        $this->assertSame([], $this->app->make(Ventes::class)->pour(1, now()));
    }

    public function test_un_fournisseur_en_panne_est_journalise_et_les_autres_repondent(): void
    {
        $journal = Log::spy();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'r3-test');

        $ventes = $this->app->make(Ventes::class)->pour(4, now());

        $this->assertCount(1, $ventes);
        $this->assertSame(12500, $ventes[0]->montantCentimes);
        $journal->shouldHaveReceived('warning')->once();
    }
}
