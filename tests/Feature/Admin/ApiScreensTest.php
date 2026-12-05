<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Api\JetonsApi;
use App\Auth\Permissions;
use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Admin\JetonsApi as EcranJetons;
use App\Livewire\Admin\Webhooks as EcranWebhooks;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Onboarding\EtatOnboarding;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Écrans « Jetons d'API » et « Webhooks » : droits (rôle global), secret montré une fois, révocation limitée à l'organisation. */
final class ApiScreensTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        // Ces écrans ne testent pas l’assistant : on évite sa redirection initiale.
        (new EtatOnboarding)->ignorer();
        config(['kintai.mode' => 'selfhosted']);
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    private function proprietaire(): User
    {
        return $this->donnerRole(User::factory()->create(), 'owner');
    }

    public function test_acces_refuse_aux_invites_employes_et_managers_de_magasin(): void
    {
        foreach (['admin.api', 'admin.webhooks'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }

        $magasin = Store::factory()->create();
        foreach ([$this->donnerRole(User::factory()->create(), 'employee'), $this->donnerRole(User::factory()->create(), 'manager', $magasin)] as $utilisateur) {
            $this->actingAs($utilisateur);

            foreach (['admin.api', 'admin.webhooks'] as $route) {
                $this->get(route($route))->assertForbidden();
            }
        }

        $this->actingAs($this->avecDroits(User::factory()->create(), ['admin.api', 'admin.webhooks'], $magasin));
        $this->get(route('admin.api'))->assertForbidden();
        $this->get(route('admin.webhooks'))->assertForbidden();
    }

    public function test_le_proprietaire_voit_les_ecrans_et_le_menu_les_propose(): void
    {
        $this->actingAs($this->proprietaire());

        $this->get(route('admin.api'))->assertOk()->assertSee(__('api.title'));
        $this->get(route('admin.webhooks'))->assertOk()->assertSee(__('webhooks.title'));
        $this->get(route('admin.home'))->assertOk()->assertSee(route('admin.api'))->assertSee(route('admin.webhooks'));
    }

    public function test_le_jeton_cree_est_montre_une_fois_puis_efface(): void
    {
        $this->actingAs($this->proprietaire());

        $composant = Livewire::test(EcranJetons::class)
            ->set('nom', 'Intégration compta')
            ->set('lectureSeule', true)
            ->call('creer')
            ->assertHasNoErrors();

        $clair = $composant->get('jetonClair');
        $this->assertStringStartsWith(JetonsApi::PREFIXE, $clair);
        $this->assertNotNull(app(JetonsApi::class)->verifier($clair));
        $this->assertTrue(ApiToken::query()->firstOrFail()->lecture_seule);

        $composant->call('masquer')->assertSet('jetonClair', '');
        $composant->assertDontSee($clair);
    }

    public function test_la_creation_est_validee(): void
    {
        $this->actingAs($this->proprietaire());

        Livewire::test(EcranJetons::class)->set('nom', '')->call('creer')->assertHasErrors(['nom']);
        Livewire::test(EcranJetons::class)->set('nom', 'x')->set('expire', '2000-01-01')->call('creer')->assertHasErrors(['expire']);
        $this->assertSame(0, ApiToken::query()->count());
    }

    public function test_revoquer_supprime_le_jeton_et_un_identifiant_inconnu_est_introuvable(): void
    {
        $proprietaire = $this->proprietaire();
        $autre = User::factory()->create();
        $jeton = app(JetonsApi::class)->creer($autre, 'a révoquer', false)['jeton'];
        $this->actingAs($proprietaire);

        Livewire::test(EcranJetons::class)->call('revoquer', $jeton->id);
        $this->assertSame(0, ApiToken::query()->count());

        Livewire::test(EcranJetons::class)->call('revoquer', 9999)->assertNotFound();
    }

    public function test_les_actions_revérifient_le_droit_meme_si_le_composant_est_monte(): void
    {
        $proprietaire = $this->proprietaire();
        $this->actingAs($proprietaire);
        $composant = Livewire::test(EcranJetons::class);

        // Le propriétaire perd son rôle entre l'affichage et l'action.
        DB::table('role_assignments')->where('user_id', $proprietaire->id)->delete();
        Permissions::flush();

        $composant->call('creer')->assertForbidden();
        $this->assertSame(0, ApiToken::query()->count());
    }

    public function test_creation_d_un_webhook_et_secret_montre_une_fois(): void
    {
        $this->actingAs($this->proprietaire());

        $composant = Livewire::test(EcranWebhooks::class)
            ->set('nom', 'Compta')
            ->set('url', 'https://hooks.example.test/kintai')
            ->set('evenements', ['shift.created', 'demande.decided'])
            ->call('creer')
            ->assertHasNoErrors();

        $secret = $composant->get('secretClair');
        $this->assertStringStartsWith('whsec_', $secret);

        $point = WebhookEndpoint::query()->firstOrFail();
        $this->assertSame($secret, $point->secret);
        $this->assertSame(['shift.created', 'demande.decided'], $point->evenements);

        $composant->call('masquer')->assertSet('secretClair', '');
    }

    public function test_un_webhook_refuse_une_adresse_invalide_ou_un_evenement_inconnu(): void
    {
        $this->actingAs($this->proprietaire());

        Livewire::test(EcranWebhooks::class)->set('nom', 'x')->set('url', 'pas une url')->set('evenements', ['shift.created'])->call('creer')->assertHasErrors(['url']);
        Livewire::test(EcranWebhooks::class)->set('nom', 'x')->set('url', 'https://a.example.test/x')->set('evenements', ['inconnu.truc'])->call('creer')->assertHasErrors(['evenements']);
        Livewire::test(EcranWebhooks::class)->set('nom', 'x')->set('url', 'https://a.example.test/x')->set('evenements', [])->call('creer')->assertHasErrors(['evenements']);
        $this->assertSame(0, WebhookEndpoint::query()->count());
    }

    public function test_basculer_et_supprimer_un_webhook(): void
    {
        $this->actingAs($this->proprietaire());
        $point = WebhookEndpoint::query()->create(['nom' => 'N', 'url' => 'https://a.example.test/x', 'secret' => 's', 'evenements' => ['*'], 'actif' => true]);

        Livewire::test(EcranWebhooks::class)->call('basculer', $point->id);
        $this->assertFalse($point->fresh()?->actif);

        Livewire::test(EcranWebhooks::class)->call('supprimer', $point->id);
        $this->assertSame(0, WebhookEndpoint::query()->count());
    }

    public function test_les_composants_refusent_un_employe(): void
    {
        $this->actingAs($this->donnerRole(User::factory()->create(), 'employee'));

        Livewire::test(EcranWebhooks::class)->assertForbidden();
    }
}
