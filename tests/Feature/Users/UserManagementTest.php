<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Auth\Permissions;
use App\Exceptions\ActionRefusee;
use App\Livewire\Auth\Login;
use App\Livewire\Users\Form;
use App\Livewire\Users\Index;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Store;
use App\Models\User;
use App\Services\UserDeactivator;
use App\Services\UserHasUpcomingShifts;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class UserManagementTest extends TenancyTestCase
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
        $this->manager = $this->donnerRole(User::factory()->create(['nom' => 'Manager A']), 'manager', $this->a);
        $this->actingAs($this->manager);
    }

    private function roleId(string $slug): string
    {
        return (string) Role::query()->where('slug', $slug)->firstOrFail()->id;
    }

    /** @return Testable<Form> */
    private function remplir(string $email = 'nouveau@example.test', ?Store $store = null, string $role = 'employee'): Testable
    {
        $store ??= $this->a;

        return Livewire::test(Form::class)
            ->set('nom', 'Nouvel employé')
            ->set('email', $email)
            ->set('magasins', [(string) $store->id])
            ->set('roles_magasin', [$store->id => $this->roleId($role)]);
    }

    public function test_un_manager_cree_un_employe_et_l_affecte_a_ses_magasins_seulement(): void
    {
        Notification::fake();

        $this->remplir()->call('enregistrer')->assertHasNoErrors()->assertRedirect(route('users.index'));

        $user = User::query()->where('email', 'nouveau@example.test')->firstOrFail();
        $this->assertSame([$this->a->id], $user->stores()->pluck('stores.id')->all());
        $this->assertTrue(Permissions::allows($user, 'shifts.view', $this->a->id));
        $this->assertFalse(Permissions::allows($user, 'shifts.view', $this->b->id));
        $this->assertTrue($user->actif);
        // Le mot de passe n'est pas saisi : un lien de réinitialisation est envoyé.
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_un_manager_ne_peut_pas_affecter_un_magasin_hors_de_son_perimetre(): void
    {
        Notification::fake();

        $this->remplir('hors@example.test', $this->b)->call('enregistrer')->assertHasErrors(['magasins.0']);

        Livewire::test(Form::class)
            ->set('nom', 'X')
            ->set('email', 'mixte@example.test')
            ->set('magasins', [(string) $this->a->id, (string) $this->b->id])
            ->call('enregistrer')
            ->assertHasErrors(['magasins.1']);

        $this->assertNull(User::query()->where('email', 'hors@example.test')->first());
        $this->assertNull(User::query()->where('email', 'mixte@example.test')->first());

        // Un manager limité à ses magasins doit en choisir au moins un.
        Livewire::test(Form::class)->set('nom', 'X')->set('email', 'sans@example.test')->call('enregistrer')->assertHasErrors(['magasins']);
        $this->assertNull(User::query()->where('email', 'sans@example.test')->first());
    }

    public function test_un_role_pour_un_magasin_non_choisi_est_ignore(): void
    {
        Notification::fake();

        $this->remplir()
            ->set('roles_magasin', [$this->a->id => $this->roleId('employee'), $this->b->id => $this->roleId('employee')])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $user = User::query()->where('email', 'nouveau@example.test')->firstOrFail();
        $this->assertSame(1, RoleAssignment::query()->where('user_id', $user->id)->count());
        $this->assertFalse(Permissions::allows($user, 'shifts.view', $this->b->id));
    }

    public function test_un_manager_ne_voit_ni_n_edite_un_utilisateur_d_un_autre_magasin(): void
    {
        $chezB = User::factory()->create(['nom' => 'Employé B']);
        $chezB->stores()->attach($this->b->id);
        $chezA = User::factory()->create(['nom' => 'Employé A']);
        $chezA->stores()->attach($this->a->id);

        Livewire::test(Index::class)->assertSee('Employé A')->assertDontSee('Employé B');
        // Filtre sur un magasin hors périmètre (identifiant forgé) : rien n'est élargi.
        Livewire::test(Index::class)->set('magasin', (string) $this->b->id)->assertSee('Employé A')->assertDontSee('Employé B');
        Livewire::test(Form::class, ['user' => $chezB])->assertForbidden();
        Livewire::test(Form::class, ['user' => $chezA])->assertOk();
    }

    public function test_un_manager_ne_peut_pas_modifier_un_proprietaire(): void
    {
        $owner = $this->donnerRole(User::factory()->create(), 'owner');
        $owner->stores()->attach($this->a->id);
        $managerGlobal = $this->donnerRole(User::factory()->create(), 'manager');
        $managerGlobal->stores()->attach($this->a->id);

        // Même membre du magasin A, un owner reste hors de portée d'un manager (prise de contrôle par l'e-mail).
        Livewire::test(Form::class, ['user' => $owner])->assertForbidden();

        $this->actingAs($managerGlobal);
        Livewire::test(Form::class, ['user' => $owner])->assertForbidden();
    }

    public function test_un_utilisateur_inactif_ne_se_connecte_pas(): void
    {
        $user = User::factory()->create(['email' => 'inactif@example.test', 'password' => 'secret-12345', 'actif' => false]);
        $this->app['auth']->forgetGuards();

        Livewire::test(Login::class)
            ->set('identifiant', 'inactif@example.test')
            ->set('password', 'secret-12345')
            ->call('login')
            ->assertHasErrors(['identifiant']);

        $this->assertGuest();

        $user->forceFill(['actif' => true])->save();
        Livewire::test(Login::class)
            ->set('identifiant', 'inactif@example.test')
            ->set('password', 'secret-12345')
            ->call('login')
            ->assertHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_le_dernier_owner_ne_peut_pas_etre_desactive(): void
    {
        $premier = $this->donnerRole(User::factory()->create(), 'owner');
        $deactivator = app(UserDeactivator::class);

        try {
            $deactivator->deactivate($premier);
            $this->fail('La désactivation du dernier owner aurait dû être refusée.');
        } catch (ActionRefusee) {
            $this->assertTrue($premier->fresh()?->actif);
        }

        $second = $this->donnerRole(User::factory()->create(), 'owner');
        $deactivator->deactivate($premier);
        $this->assertFalse($premier->fresh()?->actif);

        // Le premier est inactif : le second redevient le dernier propriétaire actif.
        $this->expectException(ActionRefusee::class);
        $deactivator->deactivate($second);
    }

    public function test_le_dernier_owner_ne_se_desactive_pas_par_le_formulaire(): void
    {
        $owner = $this->donnerRole(User::factory()->create(), 'owner');
        $this->actingAs($owner);

        Livewire::test(Form::class, ['user' => $owner])
            ->set('role_global', $this->roleId('owner'))
            ->set('actif', false)
            ->call('enregistrer')
            ->assertHasErrors(['enregistrement']);

        $this->assertTrue($owner->fresh()?->actif);
    }

    public function test_le_formulaire_ne_retire_pas_le_role_owner_au_dernier_proprietaire(): void
    {
        $owner = $this->donnerRole(User::factory()->create(), 'owner');
        $this->actingAs($owner);

        Livewire::test(Form::class, ['user' => $owner])
            ->set('role_global', '')
            ->call('enregistrer')
            ->assertHasErrors(['enregistrement']);

        $this->assertTrue(Permissions::allows($owner, 'roles.manage'));
    }

    public function test_une_desactivation_ferme_les_sessions_et_est_refusee_avec_des_shifts_a_venir(): void
    {
        $this->donnerRole(User::factory()->create(), 'owner');
        $employe = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $employe->id, 'payload' => '', 'last_activity' => time()]);

        app(UserDeactivator::class)->deactivate($employe);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $employe->id)->count());
        $this->assertFalse($employe->fresh()?->actif);

        // Avec des shifts à venir (implémentation simulée), la désactivation est refusée.
        $this->app->bind(UserHasUpcomingShifts::class, fn () => new class implements UserHasUpcomingShifts
        {
            public function __invoke(User $user): bool
            {
                return true;
            }
        });
        $autre = User::factory()->create();

        try {
            app(UserDeactivator::class)->deactivate($autre);
            $this->fail('Désactivation acceptée malgré des shifts à venir.');
        } catch (ActionRefusee) {
            $this->assertTrue($autre->fresh()?->actif);
        }
    }

    public function test_la_desactivation_par_le_formulaire_est_refusee_avec_des_shifts_a_venir(): void
    {
        $this->app->bind(UserHasUpcomingShifts::class, fn () => new class implements UserHasUpcomingShifts
        {
            public function __invoke(User $user): bool
            {
                return true;
            }
        });
        $employe = User::factory()->create();
        $employe->stores()->attach($this->a->id);

        Livewire::test(Form::class, ['user' => $employe])
            ->set('actif', false)
            ->call('enregistrer')
            ->assertHasErrors(['enregistrement']);

        $this->assertTrue($employe->fresh()?->actif);
    }

    public function test_un_compte_desactive_peut_etre_reactive(): void
    {
        $employe = User::factory()->create(['actif' => false]);
        $employe->stores()->attach($this->a->id);

        Livewire::test(Form::class, ['user' => $employe])->set('actif', true)->call('enregistrer')->assertHasNoErrors();

        $this->assertTrue($employe->fresh()?->actif);
    }

    public function test_le_code_employe_reste_unique_dans_l_organisation(): void
    {
        Notification::fake();
        User::factory()->create(['code_employe' => 'E001']);

        $this->remplir('un@example.test')->set('code_employe', 'E001')->call('enregistrer')->assertHasErrors(['code_employe']);
        $this->assertNull(User::query()->where('email', 'un@example.test')->first());

        // Sans code : plusieurs comptes peuvent coexister (valeur nulle, pas une chaîne vide).
        $this->remplir('deux@example.test')->call('enregistrer')->assertHasNoErrors();
        $this->remplir('trois@example.test')->call('enregistrer')->assertHasNoErrors();
        $this->assertSame(2, User::query()->whereNull('code_employe')->whereIn('email', ['deux@example.test', 'trois@example.test'])->count());
    }

    public function test_un_manager_ne_peut_pas_s_attribuer_le_role_owner(): void
    {
        Livewire::test(Form::class, ['user' => $this->manager])
            ->set('magasins', [(string) $this->a->id])
            ->set('roles_magasin', [$this->a->id => $this->roleId('owner')])
            ->call('enregistrer')
            ->assertHasErrors(['enregistrement']);

        $this->assertFalse(Permissions::allows($this->manager, 'roles.manage'));
        $this->assertSame(0, RoleAssignment::query()->where('role_id', Role::owner()->id)->count());
        // Et l'attribution partielle est annulée : le rôle manager d'origine est intact.
        $this->assertTrue(Permissions::allows($this->manager, 'shifts.create', $this->a->id));
    }

    public function test_un_manager_global_ne_peut_pas_donner_owner_sur_toute_l_organisation(): void
    {
        $global = $this->donnerRole(User::factory()->create(), 'manager');
        $this->actingAs($global);
        $employe = User::factory()->create();
        $employe->stores()->attach($this->a->id);

        Livewire::test(Form::class, ['user' => $employe])
            ->set('role_global', $this->roleId('owner'))
            ->call('enregistrer')
            ->assertHasErrors(['enregistrement']);

        $this->assertSame(0, RoleAssignment::query()->where('user_id', $employe->id)->count());
    }

    public function test_les_composants_exigent_les_permissions_utilisateurs(): void
    {
        $this->actingAs($this->donnerRole(User::factory()->create(), 'employee'));

        Livewire::test(Index::class)->assertForbidden();
        Livewire::test(Form::class)->assertForbidden();
    }

    public function test_la_liste_se_filtre_instantanement_par_nom_et_par_role(): void
    {
        $alice = User::factory()->create(['nom' => 'Alice Martin']);
        $alice->stores()->attach($this->a->id);
        $this->donnerRole($alice, 'employee', $this->a);
        $bob = User::factory()->create(['nom' => 'Bob Durand']);
        $bob->stores()->attach($this->a->id);

        Livewire::test(Index::class)
            ->set('recherche', 'alice')
            ->assertSee('Alice Martin')
            ->assertDontSee('Bob Durand')
            ->set('recherche', '')
            ->set('role', $this->roleId('employee'))
            ->assertSee('Alice Martin')
            ->assertDontSee('Bob Durand');
    }
}
