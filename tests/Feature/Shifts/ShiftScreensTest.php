<?php

declare(strict_types=1);

namespace Tests\Feature\Shifts;

use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Shifts\Form;
use App\Livewire\Shifts\Index;
use App\Models\Availability;
use App\Models\Organization;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class ShiftScreensTest extends TenancyTestCase
{
    use GereRoles;

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $manager;

    private User $employe;

    private User $employeB;

    private ShiftType $nuit;

    private ShiftType $typeB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Europe/Paris']);
        $this->b = Store::factory()->create(['nom' => 'Magasin B', 'fuseau' => 'Europe/Paris']);
        $this->manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->employe = User::factory()->create(['nom' => 'Employé A']);
        $this->employe->stores()->attach($this->a->id);
        $this->employeB = User::factory()->create(['nom' => 'Employé B']);
        $this->employeB->stores()->attach($this->b->id);

        $this->nuit = ShiftType::factory()->create(['nom' => 'Nuit A', 'heure_debut' => '22:00', 'heure_fin' => '06:00']);
        $this->nuit->magasins()->attach($this->a->id);
        $this->typeB = ShiftType::factory()->create(['nom' => 'Type B']);
        $this->typeB->magasins()->attach($this->b->id);

        $this->actingAs($this->manager);
    }

    /** @return Testable<Form> */
    private function remplir(): Testable
    {
        return Livewire::test(Form::class)
            ->set('store_id', (string) $this->a->id)
            ->set('user_id', (string) $this->employe->id)
            ->set('date', '2027-03-27')
            ->set('heure_debut', '22:00')
            ->set('heure_fin', '06:00');
    }

    public function test_le_manager_cree_un_shift_par_le_formulaire(): void
    {
        $this->remplir()->call('enregistrer')->assertHasNoErrors()->assertRedirect(route('shifts.index'));

        $shift = Shift::query()->firstOrFail();
        $this->assertSame($this->a->id, $shift->store_id);
        $this->assertSame('2027-03-27', $shift->date_locale);
        // Nuit du passage à l'heure d'été : 7 h réelles.
        $this->assertSame(420, $shift->duree_minutes);

        Livewire::test(Index::class)->set('semaine', '2027-03-27')->assertSee('Employé A');
    }

    public function test_le_formulaire_n_affiche_que_les_types_et_employes_du_magasin_choisi(): void
    {
        $this->employe->stores()->attach($this->b->id);
        $this->manager = $this->donnerRole($this->manager, 'manager', $this->b);
        $this->actingAs($this->manager);

        Livewire::test(Form::class)
            ->set('store_id', (string) $this->a->id)
            ->assertSee('Nuit A')
            ->assertSee('Employé A')
            ->assertDontSee('Type B')
            ->assertDontSee('Employé B')
            ->set('store_id', (string) $this->b->id)
            ->assertSee('Type B')
            ->assertSee('Employé B')
            ->assertDontSee('Nuit A');
    }

    public function test_changer_de_magasin_vide_l_employe_et_le_type_choisis(): void
    {
        $this->manager = $this->donnerRole($this->manager, 'manager', $this->b);
        $this->actingAs($this->manager);

        Livewire::test(Form::class)
            ->set('store_id', (string) $this->a->id)
            ->set('user_id', (string) $this->employe->id)
            ->set('shift_type_id', (string) $this->nuit->id)
            ->set('store_id', (string) $this->b->id)
            ->assertSet('user_id', '')
            ->assertSet('shift_type_id', '');
    }

    public function test_un_conflit_affiche_une_erreur_sur_le_formulaire_et_ne_cree_rien(): void
    {
        $this->remplir()->call('enregistrer')->assertHasNoErrors();

        $this->remplir()->call('enregistrer')->assertHasErrors(['chevauchement']);

        $this->assertSame(1, Shift::query()->count());
    }

    public function test_un_double_clic_sur_enregistrer_ne_cree_qu_un_shift(): void
    {
        $composant = $this->remplir();
        $composant->call('enregistrer');
        $composant->call('enregistrer')->assertHasErrors(['chevauchement']);

        $this->assertSame(1, Shift::query()->count());
    }

    public function test_un_avertissement_de_disponibilite_demande_une_confirmation_avant_d_enregistrer(): void
    {
        // 2027-03-27 est un samedi (6).
        Availability::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->a->id, 'jour_semaine' => 6, 'disponible' => false]);

        $composant = $this->remplir()->call('enregistrer')
            ->assertSet('confirmationRequise', true)
            ->assertSee(__('shifts.warning_unavailable'));
        $this->assertSame(0, Shift::query()->count());

        $composant->call('confirmer')->assertRedirect(route('shifts.index'));
        $this->assertSame(1, Shift::query()->count());
    }

    public function test_modifier_un_champ_annule_la_confirmation_en_attente(): void
    {
        Availability::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->a->id, 'jour_semaine' => 6, 'disponible' => false]);

        $this->remplir()->call('enregistrer')->assertSet('confirmationRequise', true)
            ->set('heure_fin', '07:00')
            ->assertSet('confirmationRequise', false);
    }

    public function test_confirmer_sans_demande_prealable_ne_cree_rien(): void
    {
        $this->remplir()->call('confirmer');

        $this->assertSame(0, Shift::query()->count());
    }

    public function test_modifier_un_shift_d_un_autre_magasin_avec_un_identifiant_forge_est_refuse(): void
    {
        $shiftB = Shift::factory()->create(['store_id' => $this->b->id, 'user_id' => $this->employeB->id, 'notes' => 'intact']);

        Livewire::test(Form::class, ['shift' => $shiftB])->assertForbidden();

        // Création forgée : le formulaire de A envoie le magasin B.
        $this->remplir()->set('store_id', (string) $this->b->id)->set('user_id', (string) $this->employeB->id)->call('enregistrer')->assertForbidden();

        // Suppression forgée depuis la liste.
        Livewire::test(Index::class)->call('supprimer', $shiftB->id)->assertForbidden();

        $this->assertNull($shiftB->fresh()?->deleted_at);
        $this->assertSame('intact', $shiftB->fresh()?->notes);
        $this->assertSame(1, Shift::query()->count());
    }

    public function test_enregistrer_reautorise_sur_le_shift_recharge(): void
    {
        $shift = Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $this->employe->id, 'notes' => 'avant']);
        $composant = Livewire::test(Form::class, ['shift' => $shift])->set('notes', 'après');

        // Entre l'affichage et l'envoi, le shift change de magasin.
        $shift->forceFill(['store_id' => $this->b->id])->save();

        $composant->call('enregistrer')->assertForbidden();
        $this->assertSame('avant', $shift->fresh()?->notes);
    }

    public function test_un_manager_modifie_et_supprime_un_shift_de_son_magasin(): void
    {
        $shift = Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $this->employe->id]);

        Livewire::test(Form::class, ['shift' => $shift])->assertSet('heure_debut', '09:00')->set('notes', 'noté')->call('enregistrer')->assertHasNoErrors();
        $this->assertSame('noté', $shift->fresh()?->notes);

        Livewire::test(Index::class)->set('semaine', '2027-06-14')->call('supprimer', $shift->id)->assertHasNoErrors();
        $this->assertSoftDeleted($shift);
    }

    public function test_un_employe_sans_permission_ne_voit_pas_le_bouton_creer(): void
    {
        $this->actingAs($this->donnerRole(User::factory()->create(), 'employee', $this->a));

        Livewire::test(Index::class)->assertOk()->assertDontSee(route('shifts.create'));
        Livewire::test(Form::class)->assertForbidden();
    }

    public function test_le_manager_voit_le_bouton_creer(): void
    {
        Livewire::test(Index::class)->assertSee(route('shifts.create'));
    }

    public function test_la_liste_se_filtre_sans_bouton_filtrer(): void
    {
        $autre = User::factory()->create(['nom' => 'Autre Employée']);
        $autre->stores()->attach($this->a->id);
        Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $this->employe->id, 'date_locale' => '2027-06-14']);
        Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $autre->id, 'date_locale' => '2027-06-15']);
        Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $autre->id, 'date_locale' => '2027-06-22']);

        // Les noms figurent aussi dans la liste déroulante des employés : on lit les shifts affichés.
        $liste = Livewire::test(Index::class)->set('magasin', (string) $this->a->id)->set('semaine', '2027-06-16');
        $this->assertEqualsCanonicalizing([$this->employe->id, $autre->id], $liste->viewData('shifts')->pluck('user_id')->all());

        // Semaine suivante : seul le shift du 22 reste.
        $liste->set('semaine', '2027-06-22');
        $this->assertSame([$autre->id], $liste->viewData('shifts')->pluck('user_id')->all());

        // Filtre employé.
        $liste->set('semaine', '2027-06-16')->set('employe', (string) $this->employe->id);
        $this->assertSame([$this->employe->id], $liste->viewData('shifts')->pluck('user_id')->all());

        $this->assertStringNotContainsString('type="submit"', Livewire::test(Index::class)->html());
    }

    public function test_la_liste_ignore_un_magasin_forge_hors_perimetre(): void
    {
        Shift::factory()->create(['store_id' => $this->b->id, 'user_id' => $this->employeB->id, 'date_locale' => '2027-06-14', 'notes' => 'secret-b']);

        Livewire::test(Index::class)->set('magasin', (string) $this->b->id)->set('semaine', '2027-06-14')->assertDontSee('Employé B');
    }

    public function test_la_semaine_suit_le_premier_jour_du_magasin(): void
    {
        // Semaine commençant le dimanche (7) : dimanche 13 juin et lundi 14 sont dans la même semaine.
        $this->a->forceFill(['semaine_debut' => 7])->save();
        Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $this->employe->id, 'date_locale' => '2027-06-13']);

        $liste = Livewire::test(Index::class)->set('magasin', (string) $this->a->id)->set('semaine', '2027-06-16');
        $this->assertCount(1, $liste->viewData('shifts'));
        $liste->set('semaine', '2027-06-12');
        $this->assertCount(0, $liste->viewData('shifts'));
    }

    public function test_les_heures_affichees_sont_celles_du_magasin(): void
    {
        Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $this->employe->id, 'debut_utc' => '2027-06-14 07:00:00', 'fin_utc' => '2027-06-14 15:00:00', 'date_locale' => '2027-06-14']);

        Livewire::test(Index::class)->set('semaine', '2027-06-14')->assertSee('09:00')->assertSee('17:00');
    }

    public function test_le_menu_depend_des_permissions_du_perimetre(): void
    {
        $this->withoutMiddleware(ResolveOrganization::class);
        $base = 'http://alpha.example.test';
        $url = $base.'/shifts';

        // Manager d'un seul magasin : voit l'usage quotidien et l'accueil de l'administration (Utilisateurs, Magasins... y sont
        // regroupés par tâche), mais pas Rôles.
        $page = $this->actingAs($this->manager)->get($url)->assertOk();
        $page->assertSee('href="'.$base.'/administration"', false)->assertSee('href="'.$base.'/disponibilites"', false);
        $page->assertDontSee('href="'.$base.'/utilisateurs"', false)->assertDontSee('href="'.$base.'/magasins"', false)->assertDontSee('/roles', false);
        $this->actingAs($this->manager)->get($base.'/administration')->assertOk()
            ->assertSee('href="'.$base.'/utilisateurs"', false)->assertSee('href="'.$base.'/magasins"', false)->assertDontSee('/roles', false);

        $employe = $this->donnerRole(User::factory()->create(), 'employee', $this->a);
        $page = $this->actingAs($employe)->get($url)->assertOk();
        $page->assertSee('href="'.$base.'/shifts"', false)->assertSee('href="'.$base.'/disponibilites"', false);
        $page->assertDontSee('/administration', false)->assertDontSee('/utilisateurs', false)->assertDontSee('/magasins', false)->assertDontSee('/roles', false);
    }

    public function test_la_liste_se_filtre_instantanement_par_type_puis_se_reinitialise_au_changement_de_magasin(): void
    {
        $matin = ShiftType::factory()->create(['nom' => 'Matin A']);
        $matin->magasins()->attach($this->a->id);
        $autre = User::factory()->create(['nom' => 'Employé A2']);
        $autre->stores()->attach($this->a->id);
        Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $this->employe->id, 'shift_type_id' => $matin->id, 'date_locale' => '2027-06-14']);
        Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $autre->id, 'shift_type_id' => $this->nuit->id, 'date_locale' => '2027-06-15', 'debut_utc' => '2027-06-15 07:00:00', 'fin_utc' => '2027-06-15 15:00:00']);

        $liste = Livewire::test(Index::class)->set('magasin', (string) $this->a->id)->set('semaine', '2027-06-14');
        $this->assertCount(2, $liste->viewData('shifts'));

        $liste->set('type', (string) $matin->id);
        $this->assertSame([$this->employe->id], $liste->viewData('shifts')->pluck('user_id')->all());

        $liste->set('magasin', (string) $this->b->id)->assertSet('type', '')->assertSet('employe', '');
    }

    public function test_la_liste_propose_les_onglets_du_planning(): void
    {
        Livewire::test(Index::class)->assertSee(route('planning.index'), false)->assertSee(route('planning.month'), false);
    }
}
