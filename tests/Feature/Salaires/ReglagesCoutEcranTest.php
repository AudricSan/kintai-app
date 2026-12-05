<?php

declare(strict_types=1);

namespace Tests\Feature\Salaires;

use App\Activite\Actions;
use App\Auth\Permissions;
use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Admin\ReglagesCout as Ecran;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Store;
use App\Models\User;
use App\Onboarding\EtatOnboarding;
use App\Services\Shifts\Majorations;
use App\Services\Shifts\ReglagesCout;
use Livewire\Livewire;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Écran des réglages de majorations : accès, préremplissage, validation, enregistrement et journal. */
final class ReglagesCoutEcranTest extends TenancyTestCase
{
    use GereRoles;

    private Organization $alpha;

    private Store $a;

    private User $proprio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create(['nom' => 'Magasin A']);
        $this->proprio = $this->donnerRole(User::factory()->create(), 'owner');
        $this->actingAs($this->proprio);
    }

    private function gestionnaireDe(Store $store): User
    {
        $role = Role::query()->create(['nom' => 'Compta '.$store->id, 'slug' => 'compta-'.$store->id]);
        $role->definirPermissions(['salaries.manage', 'salaries.view']);
        $user = User::factory()->create();
        RoleAssignment::query()->create(['user_id' => $user->id, 'role_id' => $role->id, 'store_id' => $store->id]);
        Permissions::flush();

        return $user;
    }

    private function url(): string
    {
        // Même neutralisation que ShiftTypeTest : ResolveOrganization oublie les gardes en fin de requête.
        $this->withoutMiddleware(ResolveOrganization::class);

        return 'http://alpha.example.test/administration/couts';
    }

    public function test_les_valeurs_par_defaut_sont_affichees(): void
    {
        Livewire::test(Ecran::class)
            ->assertSet('nuitDebut', '22:00')
            ->assertSet('nuitFin', '05:00')
            ->assertSet('nuitPourcent', '100')
            ->assertSet('feriePourcent', '100')
            ->assertSet('feries', []);
    }

    public function test_les_valeurs_enregistrees_sont_affichees(): void
    {
        app(ReglagesCout::class)->definir($this->proprio, new Majorations('21:30', '06:00', 130, 150, ['2027-07-01', '2027-01-01']));

        Livewire::test(Ecran::class)
            ->assertSet('nuitDebut', '21:30')
            ->assertSet('nuitFin', '06:00')
            ->assertSet('nuitPourcent', '130')
            ->assertSet('feriePourcent', '150')
            ->assertSet('feries', ['2027-01-01', '2027-07-01'])
            ->assertSee('2027-01-01');
    }

    public function test_un_enregistrement_valide_se_relit_et_est_journalise(): void
    {
        Livewire::test(Ecran::class)
            ->set('nuitDebut', '21:00')
            ->set('nuitFin', '06:30')
            ->set('nuitPourcent', '125')
            ->set('feriePourcent', '200')
            ->set('nouveauJour', '2027-07-01')
            ->call('ajouterFerie')
            ->set('nouveauJour', '2027-01-01')
            ->call('ajouterFerie')
            ->assertSet('feries', ['2027-01-01', '2027-07-01'])
            ->assertSet('nouveauJour', '')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSet('enregistre', true);

        $lu = app(ReglagesCout::class)->lire();

        $this->assertSame(['21:00', '06:30', 125, 200, ['2027-01-01', '2027-07-01']], [$lu->nuitDebut, $lu->nuitFin, $lu->nuitPourcent, $lu->feriePourcent, $lu->feries]);
        $this->assertSame(1, ActivityLog::query()->where('action', Actions::REGLAGES_MODIFIES)->count());
    }

    public function test_un_jour_ferie_se_retire(): void
    {
        app(ReglagesCout::class)->definir($this->proprio, new Majorations(feries: ['2027-01-01', '2027-07-01']));

        Livewire::test(Ecran::class)
            ->call('retirerFerie', '2027-01-01')
            ->assertSet('feries', ['2027-07-01'])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame(['2027-07-01'], app(ReglagesCout::class)->lire()->feries);
    }

    public function test_des_pourcentages_hors_bornes_sont_refuses_sans_ecriture(): void
    {
        foreach (['99', '501', '', 'abc', '125.5'] as $valeur) {
            Livewire::test(Ecran::class)
                ->set('nuitPourcent', $valeur)
                ->call('enregistrer')
                ->assertHasErrors(['nuitPourcent']);

            Livewire::test(Ecran::class)
                ->set('feriePourcent', $valeur)
                ->call('enregistrer')
                ->assertHasErrors(['feriePourcent']);
        }

        $this->assertSame(0, ActivityLog::query()->where('action', Actions::REGLAGES_MODIFIES)->count());
        $this->assertSame(100, app(ReglagesCout::class)->lire()->nuitPourcent);
    }

    public function test_les_bornes_100_et_500_sont_acceptees(): void
    {
        Livewire::test(Ecran::class)
            ->set('nuitPourcent', '100')
            ->set('feriePourcent', '500')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame(500, app(ReglagesCout::class)->lire()->feriePourcent);
    }

    public function test_une_heure_invalide_est_refusee(): void
    {
        foreach (['25:00', '12:60', 'minuit', '', '9:00'] as $valeur) {
            Livewire::test(Ecran::class)->set('nuitDebut', $valeur)->call('enregistrer')->assertHasErrors(['nuitDebut']);
            Livewire::test(Ecran::class)->set('nuitFin', $valeur)->call('enregistrer')->assertHasErrors(['nuitFin']);
        }

        $this->assertSame(0, ActivityLog::query()->where('action', Actions::REGLAGES_MODIFIES)->count());
    }

    public function test_un_jour_ferie_invalide_ou_en_double_est_refuse(): void
    {
        foreach (['2027-02-30', 'demain', '', '2027-7-1', '01/07/2027'] as $valeur) {
            Livewire::test(Ecran::class)
                ->set('nouveauJour', $valeur)
                ->call('ajouterFerie')
                ->assertHasErrors(['nouveauJour'])
                ->assertSet('feries', []);
        }

        Livewire::test(Ecran::class)
            ->set('nouveauJour', '2027-07-01')
            ->call('ajouterFerie')
            ->set('nouveauJour', '2027-07-01')
            ->call('ajouterFerie')
            ->assertHasErrors(['nouveauJour'])
            ->assertSet('feries', ['2027-07-01']);
    }

    public function test_une_liste_alteree_cote_client_ne_provoque_pas_d_erreur_500(): void
    {
        Livewire::test(Ecran::class)
            ->set('feries', ['2027-02-30'])
            ->call('enregistrer')
            ->assertHasErrors(['feries.0']);

        $this->assertSame([], app(ReglagesCout::class)->lire()->feries);
    }

    public function test_l_ecran_est_refuse_sans_salaries_manage(): void
    {
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->actingAs($manager);

        $this->get($this->url())->assertForbidden();
        Livewire::test(Ecran::class)->assertForbidden();
    }

    public function test_l_ecran_est_refuse_a_un_role_limite_a_un_magasin(): void
    {
        $this->actingAs($this->gestionnaireDe($this->a));

        // La route admet la permission dans un magasin, mais le réglage est d'organisation : le composant refuse.
        $this->get($this->url())->assertForbidden();
        Livewire::test(Ecran::class)->assertForbidden();
    }

    public function test_l_enregistrement_est_reautorise_a_chaque_action(): void
    {
        $composant = Livewire::test(Ecran::class)->set('nuitPourcent', '150');

        // Le droit est retiré entre l'affichage et l'action.
        $this->actingAs($this->gestionnaireDe($this->a));

        $composant->call('enregistrer')->assertForbidden();

        $this->assertSame(100, app(ReglagesCout::class)->lire()->nuitPourcent);
        $this->assertSame(0, ActivityLog::query()->where('action', Actions::REGLAGES_MODIFIES)->count());
    }

    public function test_le_proprietaire_accede_a_l_ecran_par_la_route(): void
    {
        // Sans cela, la première navigation de l'Owner est orientée vers l'assistant d'initialisation.
        (new EtatOnboarding)->ignorer();

        $this->get($this->url())->assertOk()->assertSee(__('cost_settings.title'));
    }

    public function test_les_traductions_existent_dans_les_trois_langues(): void
    {
        $cles = array_keys(array_filter(
            json_decode((string) file_get_contents(base_path('lang/fr.json')), true, flags: JSON_THROW_ON_ERROR),
            fn (string $cle): bool => str_starts_with($cle, 'cost_settings.') || in_array($cle, ['admin.entry_costs', 'admin.desc_costs'], true),
            ARRAY_FILTER_USE_KEY,
        ));

        $this->assertNotEmpty($cles);

        foreach (['en', 'ja'] as $langue) {
            $autre = json_decode((string) file_get_contents(base_path("lang/$langue.json")), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame([], array_values(array_diff($cles, array_keys($autre))), $langue);
        }
    }
}
