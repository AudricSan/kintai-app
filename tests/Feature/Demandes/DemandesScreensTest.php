<?php

declare(strict_types=1);

namespace Tests\Feature\Demandes;

use App\Auth\Permissions;
use App\Demandes\MoteurDemandes;
use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Demandes\ATraiter;
use App\Livewire\Demandes\Form;
use App\Livewire\Demandes\Index;
use App\Livewire\Demandes\Show;
use App\Models\Demande;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Plugins\BundleActivator;
use Illuminate\Support\Facades\DB;
use Kintai\Contract\Demandes\Statut;
use Livewire\Livewire;
use Tests\Concerns\ChargeBundleDemandes;
use Tests\Concerns\ChargeBundles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Écrans « mes demandes » et « à traiter » : droits, 404, double décision, menu. */
final class DemandesScreensTest extends TenancyTestCase
{
    use ChargeBundleDemandes;
    use ChargeBundles;

    private const TYPE = 'demande-test.conge';

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $employe;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundleDemandes();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'demande-test');
        tenancy()->initialize($this->alpha);
        $this->withoutMiddleware(ResolveOrganization::class);

        $this->a = Store::factory()->create(['nom' => 'Magasin A']);
        $this->b = Store::factory()->create(['nom' => 'Magasin B']);
        $this->employe = $this->avecDroits(User::factory()->create(['nom' => 'Emma']), ['demande_test.request'], $this->a);
        $this->employe->stores()->attach($this->a->id);
        $this->manager = $this->avecDroits(User::factory()->create(['nom' => 'Marc']), ['demande_test.approve'], $this->a);
    }

    /** @param  list<string>  $cles */
    private function avecDroits(User $user, array $cles, ?Store $store): User
    {
        $role = Role::query()->create(['nom' => 'R'.uniqid(), 'slug' => 'r'.uniqid()]);

        foreach ($cles as $cle) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'cle' => $cle]);
        }

        DB::table('role_assignments')->insert(['user_id' => $user->id, 'role_id' => $role->id, 'store_id' => $store?->id]);
        Permissions::flush();

        return $user;
    }

    private function enAttente(): Demande
    {
        $moteur = $this->app->make(MoteurDemandes::class);
        $demande = $moteur->creer($this->employe, self::TYPE, $this->a->id, ['debut' => '2027-06-14', 'fin' => '2027-06-16', 'motif' => 'Vacances']);

        return $moteur->soumettre($this->employe, $demande->id);
    }

    public function test_l_employe_depose_puis_soumet_par_le_formulaire(): void
    {
        $this->actingAs($this->employe);

        $formulaire = Livewire::test(Form::class)
            ->assertSet('type', self::TYPE)
            ->assertSet('store_id', (string) $this->a->id)
            ->set('donnees.debut', '2027-06-14')
            ->set('donnees.fin', '2027-06-16')
            ->set('donnees.motif', 'Vacances')
            ->call('soumettre')
            ->assertHasNoErrors();

        $demande = Demande::query()->firstOrFail();
        $formulaire->assertRedirect(route('demandes.show', $demande->id));
        $this->assertSame(Statut::EnAttente, $demande->statut);
        $this->assertSame($this->employe->id, $demande->user_id);
    }

    public function test_les_erreurs_du_type_s_affichent_sur_le_champ(): void
    {
        $this->actingAs($this->employe);

        Livewire::test(Form::class)
            ->set('donnees.debut', '2027-06-16')
            ->set('donnees.fin', '2027-06-14')
            ->call('enregistrer')
            ->assertHasErrors(['donnees.fin']);

        $this->assertSame(0, Demande::query()->count());
    }

    public function test_enregistrer_laisse_un_brouillon_modifiable_puis_soumis(): void
    {
        $this->actingAs($this->employe);

        Livewire::test(Form::class)
            ->set('donnees.debut', '2027-06-14')
            ->set('donnees.fin', '2027-06-16')
            ->call('enregistrer');

        $brouillon = Demande::query()->firstOrFail();
        $this->assertSame(Statut::Brouillon, $brouillon->statut);

        Livewire::test(Form::class, ['id' => $brouillon->id])
            ->assertSet('donnees.debut', '2027-06-14')
            ->set('donnees.fin', '2027-06-20')
            ->call('soumettre')
            ->assertHasNoErrors();

        $this->assertSame('2027-06-20', $brouillon->fresh()->donnees['fin']);
        $this->assertSame(Statut::EnAttente, $brouillon->fresh()->statut);

        // Soumis : le formulaire d'édition se ferme.
        $this->get('http://alpha.example.test/demandes/'.$brouillon->id.'/modifier')->assertForbidden();
    }

    public function test_sans_la_permission_de_deposer_le_formulaire_est_ferme(): void
    {
        $this->actingAs($this->manager);

        $this->get('http://alpha.example.test/demandes/creer')->assertForbidden();
    }

    public function test_le_formulaire_ne_propose_que_les_magasins_ou_l_employe_est_affecte(): void
    {
        $this->actingAs($this->employe);

        $this->get('http://alpha.example.test/demandes/creer')
            ->assertOk()
            ->assertSee('Magasin A')
            ->assertDontSee('Magasin B');

        // Magasin forgé : refusé par le moteur (permission sur le magasin B absente).
        Livewire::test(Form::class)
            ->set('store_id', (string) $this->b->id)
            ->set('donnees.debut', '2027-06-14')
            ->set('donnees.fin', '2027-06-16')
            ->call('soumettre')
            ->assertForbidden();
    }

    public function test_un_approbateur_decide_depuis_la_page_de_la_demande(): void
    {
        $demande = $this->enAttente();
        $this->actingAs($this->manager);

        Livewire::test(Show::class, ['id' => $demande->id])
            ->assertSee('Emma')
            ->assertSee('Vacances')
            ->set('commentaire', 'Bon repos')
            ->call('approuver')
            ->assertHasNoErrors();

        $this->assertSame(Statut::Approuvee, $demande->fresh()->statut);
        $this->assertSame('Bon repos', $demande->fresh()->commentaire_decision);
    }

    public function test_la_double_decision_affiche_une_erreur_sans_rien_ecraser(): void
    {
        $demande = $this->enAttente();
        $autre = $this->avecDroits(User::factory()->create(), ['demande_test.approve'], null);

        $this->actingAs($this->manager);
        $page = Livewire::test(Show::class, ['id' => $demande->id]);

        // Un autre approbateur refuse entre-temps.
        $this->app->make(MoteurDemandes::class)->refuser($autre, $demande->id, 'Non');

        $page->call('approuver')->assertHasErrors(['action']);
        $this->assertSame(Statut::Refusee, $demande->fresh()->statut);
    }

    public function test_une_demande_invisible_repond_404(): void
    {
        $demande = $this->enAttente();
        $collegue = $this->avecDroits(User::factory()->create(), ['demande_test.request'], $this->a);
        $autreMagasin = $this->avecDroits(User::factory()->create(), ['demande_test.approve'], $this->b);

        foreach ([$collegue, $autreMagasin] as $intrus) {
            $this->actingAs($intrus)->get('http://alpha.example.test/demandes/'.$demande->id)->assertNotFound();
        }

        $this->actingAs($this->employe)->get('http://alpha.example.test/demandes/'.$demande->id)->assertOk();
        $this->actingAs($this->manager)->get('http://alpha.example.test/demandes/'.$demande->id)->assertOk();
        $this->actingAs($this->manager)->get('http://alpha.example.test/demandes/99999')->assertNotFound();
    }

    public function test_l_identifiant_du_composant_ne_peut_pas_etre_forge(): void
    {
        $demande = $this->enAttente();
        $this->actingAs($this->employe);

        $this->expectExceptionMessage('locked property');
        Livewire::test(Show::class, ['id' => $demande->id])->set('demandeId', $demande->id + 1);
    }

    public function test_un_employe_ne_voit_que_ses_demandes_et_pas_la_liste_a_traiter(): void
    {
        $this->enAttente();
        $collegue = $this->avecDroits(User::factory()->create(['nom' => 'Zoé']), ['demande_test.request'], $this->a);
        $collegue->stores()->attach($this->a->id);

        $this->actingAs($collegue);
        Livewire::test(Index::class)->assertSee(__('requests.my_empty'));

        $this->get('http://alpha.example.test/demandes/a-traiter')->assertForbidden();
    }

    public function test_la_liste_a_traiter_respecte_le_perimetre(): void
    {
        $this->enAttente();
        $autreMagasin = $this->avecDroits(User::factory()->create(), ['demande_test.approve'], $this->b);

        $this->actingAs($this->manager);
        Livewire::test(ATraiter::class)->assertSee('Emma')->assertSee('2027-06-14');

        $this->actingAs($autreMagasin);
        Livewire::test(ATraiter::class)->assertDontSee('Emma')->assertSee(__('requests.pending_empty'));
    }

    public function test_le_menu_depend_des_droits_et_du_bundle(): void
    {
        $this->enAttente();

        $this->actingAs($this->employe)->get('http://alpha.example.test/')
            ->assertSee(route('demandes.index'), false)
            ->assertDontSee(route('demandes.pending'), false);

        $this->actingAs($this->manager)->get('http://alpha.example.test/')
            ->assertSee(route('demandes.pending'), false)
            ->assertSee(__('requests.pending_title').' (1)');

        $this->app->make(BundleActivator::class)->desactiver($this->alpha, 'demande-test');

        $this->actingAs($this->employe)->get('http://alpha.example.test/')
            ->assertDontSee(route('demandes.index'), false);
    }

    public function test_les_ecrans_n_ont_ni_style_ni_gestionnaire_inline(): void
    {
        $demande = $this->enAttente();

        foreach (['', '/creer', '/a-traiter', '/'.$demande->id] as $chemin) {
            $reponse = $this->actingAs($this->manager)->get('http://alpha.example.test/demandes'.$chemin);

            if ($reponse->getStatusCode() !== 200) {
                continue;
            }

            $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=|\sonclick\s*=/i', $reponse->getContent());
        }
    }
}
