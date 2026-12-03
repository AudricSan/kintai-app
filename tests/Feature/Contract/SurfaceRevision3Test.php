<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Plugins\BundleActivator;
use App\Plugins\BundleSurface;
use Tests\Concerns\ChargeBundleR3;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Sections de profil et fonctions de magasin : filtrées par activation et par permission. */
final class SurfaceRevision3Test extends TenancyTestCase
{
    use ChargeBundleR3;
    use ChargeBundles;
    use GereRoles;

    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundleR3();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'r3-test');
    }

    private function surface(): BundleSurface
    {
        return $this->app->make(BundleSurface::class);
    }

    public function test_un_proprietaire_voit_la_section_et_la_fonction(): void
    {
        tenancy()->initialize($this->alpha);
        $proprietaire = $this->donnerRole(User::factory()->create(), 'owner');

        $this->assertSame([['cle' => 'carte', 'bundle' => 'r3-test', 'vue' => 'r3-test::section']], $this->surface()->sectionsProfilPour($proprietaire));
        $this->assertSame([['cle' => 'photos', 'bundle' => 'r3-test', 'libelle' => 'Photos du magasin']], $this->surface()->fonctionsMagasinPour($proprietaire));
    }

    public function test_sans_la_permission_rien_n_est_expose(): void
    {
        tenancy()->initialize($this->alpha);
        $employe = $this->donnerRole(User::factory()->create(), 'employee', Store::factory()->create());

        $this->assertSame([], $this->surface()->sectionsProfilPour($employe));
        $this->assertSame([], $this->surface()->fonctionsMagasinPour($employe));
    }

    public function test_dans_une_organisation_sans_le_bundle_rien_n_est_expose(): void
    {
        tenancy()->initialize($this->beta);
        $proprietaire = $this->donnerRole(User::factory()->create(), 'owner');

        $this->assertSame([], $this->surface()->sectionsProfilPour($proprietaire));
        $this->assertSame([], $this->surface()->fonctionsMagasinPour($proprietaire));
    }
}
