<?php

declare(strict_types=1);

namespace Tests\Feature\ShiftTypes;

use App\Http\Middleware\ResolveOrganization;
use App\Livewire\ShiftTypes\Form;
use App\Livewire\ShiftTypes\Index;
use App\Models\Organization;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class ShiftTypeTest extends TenancyTestCase
{
    use GereRoles;

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create(['nom' => 'Magasin A']);
        $this->b = Store::factory()->create(['nom' => 'Magasin B']);
        $this->manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->actingAs($this->manager);
    }

    /** @return Testable<Form> */
    private function remplir(string $code = 'MATIN', string $debut = '09:00', string $fin = '17:00', ?Store $store = null): Testable
    {
        $store ??= $this->a;

        return Livewire::test(Form::class)
            ->set('nom', 'Matin')
            ->set('code', $code)
            ->set('heure_debut', $debut)
            ->set('heure_fin', $fin)
            ->set('couleur', '#3366cc')
            ->set('magasins', [(string) $store->id]);
    }

    public function test_un_type_n_est_visible_que_dans_ses_magasins(): void
    {
        $type = ShiftType::factory()->create();
        $type->magasins()->attach($this->a->id);

        $this->assertSame([$type->id], ShiftType::query()->visiblesPour($this->a->id)->pluck('id')->all());
        $this->assertSame([], ShiftType::query()->visiblesPour($this->b->id)->pluck('id')->all());
    }

    public function test_un_type_sans_magasin_n_est_visible_nulle_part(): void
    {
        ShiftType::factory()->create();

        $this->assertSame(0, ShiftType::query()->visiblesPour($this->a->id)->count());
        $this->assertSame(0, ShiftType::query()->visiblesPour($this->b->id)->count());
    }

    public function test_un_type_inactif_n_est_visible_nulle_part(): void
    {
        $type = ShiftType::factory()->create(['actif' => false]);
        $type->magasins()->attach($this->a->id);

        $this->assertSame(0, ShiftType::query()->visiblesPour($this->a->id)->count());
    }

    public function test_un_type_se_cree_par_le_formulaire(): void
    {
        $this->remplir()->call('enregistrer')->assertHasNoErrors()->assertRedirect(route('shift-types.index'));

        $type = ShiftType::query()->firstOrFail();
        $this->assertSame('09:00', $type->heure_debut);
        $this->assertSame('#3366CC', $type->couleur);
        $this->assertSame([$this->a->id], $type->magasins()->pluck('stores.id')->all());
    }

    public function test_une_couleur_invalide_est_refusee(): void
    {
        foreach (['rouge', '#12345', '#GGGGGG', 'red;background:url(x)', '#3366cc00'] as $couleur) {
            $this->remplir()->set('couleur', $couleur)->call('enregistrer')->assertHasErrors(['couleur']);
        }

        $this->assertSame(0, ShiftType::query()->count());
    }

    public function test_heure_fin_avant_heure_debut_est_un_type_de_nuit_valide(): void
    {
        $this->remplir('NUIT', '22:00', '06:00')->call('enregistrer')->assertHasNoErrors();

        $this->assertSame('06:00', ShiftType::query()->where('code', 'NUIT')->firstOrFail()->heure_fin);
    }

    public function test_heure_fin_egale_heure_debut_est_refusee(): void
    {
        $this->remplir('ZERO', '08:00', '08:00')->call('enregistrer')->assertHasErrors(['heure_fin']);
    }

    public function test_une_heure_mal_formee_est_refusee(): void
    {
        $this->remplir('X', '25:00', '17:00')->call('enregistrer')->assertHasErrors(['heure_debut']);
        $this->remplir('X', '09:00', '9h')->call('enregistrer')->assertHasErrors(['heure_fin']);
    }

    public function test_le_code_est_unique_dans_l_organisation(): void
    {
        ShiftType::factory()->create(['code' => 'MATIN']);

        $this->remplir('MATIN')->call('enregistrer')->assertHasErrors(['code']);
    }

    public function test_un_manager_ne_lie_pas_un_type_a_un_magasin_hors_de_son_perimetre(): void
    {
        $this->remplir('HORS', store: $this->b)->call('enregistrer')->assertHasErrors(['magasins.0']);

        $this->assertSame(0, ShiftType::query()->count());
    }

    public function test_un_manager_limite_doit_lier_le_type_a_au_moins_un_magasin(): void
    {
        $this->remplir()->set('magasins', [])->call('enregistrer')->assertHasErrors(['magasins']);
    }

    public function test_un_manager_ne_modifie_pas_un_type_d_un_autre_magasin(): void
    {
        $type = ShiftType::factory()->create(['nom' => 'Type B']);
        $type->magasins()->attach($this->b->id);

        Livewire::test(Form::class, ['shiftType' => $type])->assertForbidden();
        Livewire::test(Index::class)->assertDontSee('Type B');
    }

    public function test_un_manager_ne_modifie_pas_un_type_partage_avec_un_magasin_hors_perimetre(): void
    {
        $type = ShiftType::factory()->create();
        $type->magasins()->attach([$this->a->id, $this->b->id]);

        Livewire::test(Form::class, ['shiftType' => $type])->assertForbidden();
    }

    public function test_l_identifiant_du_type_edite_ne_peut_pas_etre_change_cote_client(): void
    {
        $type = ShiftType::factory()->create(['nom' => 'Intact']);
        $type->magasins()->attach($this->b->id);
        $propre = ShiftType::factory()->create();
        $propre->magasins()->attach($this->a->id);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(Form::class, ['shiftType' => $propre])->set('shiftTypeId', $type->id);
    }

    public function test_enregistrer_reautorise_sur_le_type_recharge_en_base(): void
    {
        $type = ShiftType::factory()->create(['nom' => 'Intact']);
        $type->magasins()->attach($this->a->id);

        $composant = Livewire::test(Form::class, ['shiftType' => $type])->set('nom', 'Piraté');

        // Entre l'affichage et l'envoi, le type est partagé avec un magasin hors périmètre.
        $type->magasins()->attach($this->b->id);

        $composant->call('enregistrer')->assertForbidden();
        $this->assertSame('Intact', $type->fresh()?->nom);
    }

    public function test_un_manager_modifie_un_type_de_son_perimetre_sans_vider_ses_magasins(): void
    {
        $type = ShiftType::factory()->create();
        $type->magasins()->attach($this->a->id);

        Livewire::test(Form::class, ['shiftType' => $type])->set('magasins', [])->call('enregistrer')->assertHasErrors(['magasins']);
        Livewire::test(Form::class, ['shiftType' => $type])->set('nom', 'Renommé')->call('enregistrer')->assertHasNoErrors();

        $this->assertSame('Renommé', $type->fresh()?->nom);
        $this->assertSame([$this->a->id], $type->magasins()->pluck('stores.id')->all());
    }

    public function test_un_employe_voit_la_liste_mais_ne_peut_ni_creer_ni_modifier(): void
    {
        $employe = $this->donnerRole(User::factory()->create(), 'employee', $this->a);
        $type = ShiftType::factory()->create(['nom' => 'Visible']);
        $type->magasins()->attach($this->a->id);
        $this->actingAs($employe);

        Livewire::test(Index::class)->assertSee('Visible')->assertDontSee(route('shift-types.create'));
        Livewire::test(Form::class)->assertForbidden();
        Livewire::test(Form::class, ['shiftType' => $type])->assertForbidden();
    }

    public function test_les_routes_exigent_une_session_et_la_permission(): void
    {
        $url = 'http://alpha.example.test/types-de-shift';

        // Même neutralisation que PermissionsTest : ResolveOrganization oublie les gardes en fin de requête.
        $this->withoutMiddleware(ResolveOrganization::class);
        $sansRole = User::factory()->create();
        $employe = $this->donnerRole(User::factory()->create(), 'employee', $this->a);

        $this->app['auth']->forgetGuards();
        $this->get($url)->assertRedirect('/connexion');
        $this->actingAs($sansRole)->get($url)->assertForbidden();
        $this->actingAs($employe)->get($url)->assertOk();
        $this->actingAs($employe)->get($url.'/creer')->assertForbidden();
        $this->actingAs($this->manager)->get($url.'/creer')->assertOk();
    }
}
