<?php

declare(strict_types=1);

namespace Tests\Feature\Onboarding;

use App\Http\Middleware\ResolveOrganization;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Onboarding\EtatOnboarding;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Redirection initiale vers l'assistant (une fois par session) et bannière « Terminer la configuration ». */
final class OrientationTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        config(['kintai.mode' => 'selfhosted']);
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    private function proprietaire(): User
    {
        return $this->donnerRole(User::factory()->create(), 'owner');
    }

    public function test_le_proprietaire_est_redirige_une_seule_fois_par_session(): void
    {
        $this->actingAs($this->proprietaire());

        $this->get('/')->assertRedirect(route('admin.onboarding'));
        $this->get('/')->assertOk();
        $this->get(route('stores.index'))->assertOk();
    }

    public function test_la_banniere_s_affiche_tant_que_l_assistant_n_est_ni_termine_ni_ignore(): void
    {
        $this->actingAs($this->proprietaire());
        $this->get('/')->assertRedirect(route('admin.onboarding'));

        $this->get('/')->assertOk()
            ->assertSee(__('onboarding.banner_action'))
            ->assertSee(route('admin.onboarding'));
    }

    public function test_la_banniere_est_un_vrai_lien_hors_de_toute_barre_d_outils(): void
    {
        $this->actingAs($this->proprietaire());
        $this->get('/')->assertRedirect(route('admin.onboarding'));

        $this->get('/')->assertOk()
            ->assertSee('class="onboarding-banner" role="status"', false)
            ->assertSee('<a class="button onboarding-banner__action" href="'.route('admin.onboarding').'">', false)
            ->assertDontSee('class="toolbar" role="status"', false);
    }

    public function test_assistant_termine_ou_ignore_ni_redirection_ni_banniere(): void
    {
        foreach (['terminer', 'ignorer'] as $action) {
            (new EtatOnboarding)->{$action}();
            $this->actingAs($this->proprietaire());

            $this->get('/')->assertOk()->assertDontSee(__('onboarding.banner_action'));
            $this->get(route('stores.index'))->assertOk()->assertDontSee(__('onboarding.banner_action'));

            $this->flushSession();
            DB::table('settings')->where('key', 'like', 'onboarding.%')->delete();
        }
    }

    public function test_un_non_proprietaire_n_est_jamais_redirige(): void
    {
        $magasin = Store::factory()->create();

        foreach ([$this->donnerRole(User::factory()->create(), 'employee'), $this->donnerRole(User::factory()->create(), 'manager', $magasin)] as $utilisateur) {
            $this->actingAs($utilisateur);

            $this->get('/')->assertOk()->assertDontSee(__('onboarding.banner_action'));
        }
    }

    public function test_l_etat_de_l_organisation_a_est_sans_effet_sur_b(): void
    {
        config(['kintai.mode' => 'saas']);
        $beta = $this->organisation('beta', 'beta.example.test');

        // A termine son assistant ; B non : le propriétaire de B est orienté.
        (new EtatOnboarding)->terminer();
        $this->get('/')->assertOk();

        tenancy()->end();
        tenancy()->initialize($beta);
        $this->actingAs($this->proprietaire());

        $this->get('/')->assertRedirect(route('admin.onboarding'));

        tenancy()->end();
        tenancy()->initialize($this->alpha);
        $this->assertTrue((new EtatOnboarding)->termine());
    }

    public function test_aucune_redirection_pour_l_assistant_les_requetes_non_get_ou_json(): void
    {
        $this->actingAs($this->proprietaire());

        $this->get(route('admin.onboarding'))->assertOk();
        $this->getJson('/')->assertOk();
        $this->get(route('pwa.manifest'))->assertOk();
        // Aucun drapeau n'a été posé : la première navigation est encore orientée.
        $this->get('/')->assertRedirect(route('admin.onboarding'));
    }
}
