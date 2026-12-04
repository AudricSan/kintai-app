<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Http\Middleware\ResolveOrganization;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Plugins\BundleActivator;
use App\Plugins\BundleSurface;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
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

    /** @return TestResponse<Response> */
    private function profil(Organization $organisation, string $role): TestResponse
    {
        tenancy()->end();
        tenancy()->initialize($organisation);
        $this->withoutMiddleware(ResolveOrganization::class);

        return $this->actingAs($this->donnerRole(User::factory()->create(), $role))->get('http://'.$organisation->domaine.'/profil');
    }

    public function test_la_section_du_bundle_apparait_dans_le_profil_de_l_organisation_active(): void
    {
        $reponse = $this->profil($this->alpha, 'owner')->assertOk();
        $reponse->assertSee('section r3 pour');
        // Variable `$user` fournie à la vue : l'utilisateur connecté.
        $reponse->assertSee(User::query()->latest('id')->firstOrFail()->nom);
    }

    public function test_la_section_n_apparait_pas_sans_permission_dans_une_autre_organisation_ou_bundle_desactive(): void
    {
        $this->profil($this->alpha, 'employee')->assertOk()->assertDontSee('section r3');
        $this->profil($this->beta, 'owner')->assertOk()->assertDontSee('section r3');

        $this->app->make(BundleActivator::class)->desactiver($this->alpha, 'r3-test');
        $this->profil($this->alpha, 'owner')->assertOk()->assertDontSee('section r3');
    }
}
