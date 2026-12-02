<?php

declare(strict_types=1);

namespace Tests\Feature\Demandes;

use App\Demandes\MoteurDemandes;
use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Demandes\Form;
use App\Livewire\Demandes\Show;
use App\Models\Demande;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Plugins\BundleActivator;
use Illuminate\Validation\ValidationException;
use Kintai\Contract\Demandes\Statut;
use Livewire\Livewire;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/**
 * Parcours de bout en bout du moteur de demandes avec un bundle de congés : demande, notification, approbation,
 * absence visible dans la grille, shift bloqué, annulation, et isolation d'une organisation où le bundle n'est pas
 * activé. Les classes concrètes fournissent le bundle (un bundle de test toujours présent, et le vrai dépôt « timeoff »).
 */
abstract class ParcoursDemandesTestCase extends TenancyTestCase
{
    use ChargeBundles;
    use DonneRoles;
    use GereRoles;

    protected Organization $alpha;

    protected Organization $beta;

    protected Store $a;

    protected User $employe;

    protected User $manager;

    /** Charge le bundle de congés (le marque comme ignoré si ses sources sont absentes). */
    abstract protected function chargerBundle(): void;

    abstract protected function slug(): string;

    abstract protected function typeId(): string;

    abstract protected function cleDemander(): string;

    abstract protected function cleApprouver(): string;

    /** @return array<string, string> période du lundi 14 au mercredi 16 juin 2027 */
    protected function donneesDemande(): array
    {
        return ['debut' => '2027-06-14', 'fin' => '2027-06-16', 'motif' => 'Vacances'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundle();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
        $this->app->make(BundleActivator::class)->activer($this->alpha, $this->slug());
        $this->withoutMiddleware(ResolveOrganization::class);

        tenancy()->initialize($this->alpha);
        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Europe/Paris']);
        $this->employe = $this->avecDroits(User::factory()->create(['nom' => 'Emma']), [$this->cleDemander(), 'shifts.view'], $this->a);
        $this->employe->stores()->attach($this->a->id);
        $this->manager = $this->avecDroits($this->donnerRole(User::factory()->create(['nom' => 'Marc']), 'manager', $this->a), [$this->cleApprouver()], $this->a);
    }

    /** @return array<string, mixed> */
    private function shift(string $date): array
    {
        return ['store_id' => $this->a->id, 'user_id' => $this->employe->id, 'date' => $date, 'heure_debut' => '09:00', 'heure_fin' => '17:00'];
    }

    /** @return list<array{user_id: int, debut: string, fin: string, libelle: string, bloquante: bool}> */
    private function absencesDeLaGrille(): array
    {
        return (array) $this->actingAs($this->manager)
            ->getJson('http://alpha.example.test/planning/api/donnees?magasin='.$this->a->id.'&debut=2027-06-14&fin=2027-06-20')
            ->assertOk()
            ->json('absences');
    }

    public function test_parcours_complet_demande_notification_approbation_absence_dans_la_grille(): void
    {
        // 1. L'employée dépose et soumet sa demande par l'écran du moteur.
        $this->actingAs($this->employe);
        $formulaire = Livewire::test(Form::class)->assertSet('type', $this->typeId());

        foreach ($this->donneesDemande() as $champ => $valeur) {
            $formulaire->set('donnees.'.$champ, $valeur);
        }

        $formulaire->call('soumettre')->assertHasNoErrors();

        $demande = Demande::query()->firstOrFail();
        $this->assertSame(Statut::EnAttente, $demande->statut);
        $formulaire->assertRedirect(route('demandes.show', $demande->id));

        // 2. Le manager du magasin est notifié ; l'employée ne l'est pas.
        $this->assertSame(1, $this->manager->notifications()->count());
        $this->assertSame('notifications.msg.to_handle', $this->manager->notifications()->firstOrFail()->data['titre']);
        $this->assertSame(0, $this->employe->notifications()->count());

        // 3. Avant la décision : la demande est « à traiter » et aucune absence n'apparaît dans la grille.
        $this->actingAs($this->manager)->get('http://alpha.example.test/demandes/a-traiter')->assertOk()->assertSee('Emma');
        $this->assertSame([], $this->absencesDeLaGrille());

        // 4. Le manager approuve depuis la page de la demande.
        Livewire::test(Show::class, ['id' => $demande->id])->set('commentaire', 'Bon repos')->call('approuver')->assertHasNoErrors();
        $this->assertSame(Statut::Approuvee, $demande->fresh()->statut);
        $this->assertSame(1, $this->employe->notifications()->count());
        $this->assertSame('notifications.msg.approved', $this->employe->notifications()->firstOrFail()->data['titre']);

        // 5. Les jours apparaissent comme absence dans la grille...
        $absences = $this->absencesDeLaGrille();
        $this->assertCount(1, $absences);
        $this->assertSame($this->employe->id, $absences[0]['user_id']);
        $this->assertSame('2027-06-14', $absences[0]['debut']);
        $this->assertSame('2027-06-16', $absences[0]['fin']);
        $this->assertNotSame('', $absences[0]['libelle']);

        // ... et la création d'un shift ce jour-là est refusée, la veille et le lendemain restent possibles.
        $this->postJson('http://alpha.example.test/planning/api/shifts', $this->shift('2027-06-15'))->assertUnprocessable()->assertJsonValidationErrors(['absence']);
        $this->postJson('http://alpha.example.test/planning/api/shifts', $this->shift('2027-06-13'))->assertCreated();
        $this->postJson('http://alpha.example.test/planning/api/shifts', $this->shift('2027-06-17'))->assertCreated();
        $this->assertSame(2, Shift::query()->count());

        // 6. L'employée annule : l'absence disparaît, le jour se libère, le manager est prévenu.
        $this->actingAs($this->employe);
        Livewire::test(Show::class, ['id' => $demande->id])->call('annuler')->assertHasNoErrors();

        $this->assertSame(Statut::Annulee, $demande->fresh()->statut);
        $this->assertSame([], $this->absencesDeLaGrille());
        $this->postJson('http://alpha.example.test/planning/api/shifts', $this->shift('2027-06-15'))->assertCreated();
        $this->assertContains('notifications.msg.cancelled_by_requester', $this->manager->notifications()->get()->map(fn ($n) => $n->data['titre'])->all());
    }

    public function test_un_refus_ne_cree_aucune_absence(): void
    {
        $moteur = $this->app->make(MoteurDemandes::class);
        $demande = $moteur->creer($this->employe, $this->typeId(), $this->a->id, $this->donneesDemande());
        $moteur->soumettre($this->employe, $demande->id);
        $moteur->refuser($this->manager, $demande->id, 'Période chargée');

        $this->assertSame([], $this->absencesDeLaGrille());
        $this->postJson('http://alpha.example.test/planning/api/shifts', $this->shift('2027-06-15'))->assertCreated();
        $this->assertSame('notifications.msg.refused', $this->employe->notifications()->firstOrFail()->data['titre']);
    }

    public function test_l_organisation_sans_le_bundle_ne_voit_ni_demande_ni_absence(): void
    {
        // Même si l'organisation alpha a une absence approuvée, rien ne fuit vers beta.
        $moteur = $this->app->make(MoteurDemandes::class);
        $demande = $moteur->creer($this->employe, $this->typeId(), $this->a->id, $this->donneesDemande());
        $moteur->soumettre($this->employe, $demande->id);
        $moteur->approuver($this->manager, $demande->id);

        tenancy()->end();
        tenancy()->initialize($this->beta);
        $magasin = Store::factory()->create(['fuseau' => 'Europe/Paris']);
        $managerBeta = $this->donnerRole(User::factory()->create(), 'manager', $magasin);
        $employeBeta = $this->avecDroits(User::factory()->create(), [$this->cleDemander()], $magasin);
        $employeBeta->stores()->attach($magasin->id);

        // Pas de type de demande : formulaire fermé, menu absent, dépôt refusé.
        $this->actingAs($employeBeta);
        $this->get('http://beta.example.test/demandes/creer')->assertForbidden();
        $this->get('http://beta.example.test/')->assertDontSee(route('demandes.index'), false);

        try {
            $this->app->make(MoteurDemandes::class)->creer($employeBeta, $this->typeId(), $magasin->id, $this->donneesDemande());
            $this->fail('Dépôt accepté dans une organisation sans le bundle.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }

        // La grille de beta ne montre aucune absence et la planification reste libre.
        $this->actingAs($managerBeta);
        $this->getJson('http://beta.example.test/planning/api/donnees?magasin='.$magasin->id.'&debut=2027-06-14&fin=2027-06-20')
            ->assertOk()
            ->assertJsonCount(0, 'absences');
        $this->postJson('http://beta.example.test/planning/api/shifts', [
            'store_id' => $magasin->id, 'user_id' => $employeBeta->id, 'date' => '2027-06-15', 'heure_debut' => '09:00', 'heure_fin' => '17:00',
        ])->assertCreated();
        $this->assertSame(0, Demande::query()->count());
    }

    public function test_un_employe_d_un_autre_magasin_ne_voit_pas_la_demande(): void
    {
        $moteur = $this->app->make(MoteurDemandes::class);
        $demande = $moteur->creer($this->employe, $this->typeId(), $this->a->id, $this->donneesDemande());
        $moteur->soumettre($this->employe, $demande->id);

        $autreMagasin = Store::factory()->create();
        $voisin = $this->avecDroits(User::factory()->create(), [$this->cleDemander(), $this->cleApprouver()], $autreMagasin);

        $this->actingAs($voisin)->get('http://alpha.example.test/demandes/'.$demande->id)->assertNotFound();
        $this->assertSame([], $moteur->aTraiter($voisin)->pluck('id')->all());
    }
}
