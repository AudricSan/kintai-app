<?php

declare(strict_types=1);

namespace Tests\Feature\Pointage;

use App\Models\Organization;
use App\Plugins\BundleActivator;
use App\Pointage\Pointages;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\ChargeBundleR3;
use Tests\Concerns\ChargeBundles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Agrégation des pointages fournis par les bundles actifs. */
final class PointagesTest extends TenancyTestCase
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
        $this->assertSame([], $this->app->make(Pointages::class)->pour(1, now()->startOfDay(), now()->endOfDay()));
    }

    public function test_un_fournisseur_en_panne_est_journalise_et_les_autres_repondent(): void
    {
        $journal = Log::spy();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'r3-test');

        $pointages = $this->app->make(Pointages::class)->pour(4, now()->startOfDay(), now()->endOfDay());

        $this->assertCount(1, $pointages);
        $this->assertSame(7, $pointages[0]->utilisateurId);
        $this->assertSame(4, $pointages[0]->magasinId);
        $journal->shouldHaveReceived('warning')->once();
    }

    public function test_bundle_desactive_aucun_pointage(): void
    {
        $activateur = $this->app->make(BundleActivator::class);
        $activateur->activer($this->alpha, 'r3-test');
        $activateur->desactiver($this->alpha, 'r3-test');

        $this->assertSame([], $this->app->make(Pointages::class)->pour(4, now()->startOfDay(), now()->endOfDay()));
    }
}
