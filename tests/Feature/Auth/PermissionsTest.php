<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Auth\PermissionCatalog;
use App\Auth\Permissions;
use App\Exceptions\ActionRefusee;
use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Roles\Form as RolesForm;
use App\Livewire\Roles\Index as RolesIndex;
use App\Livewire\Stores\Form as StoresForm;
use App\Livewire\Stores\Index as StoresIndex;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Store;
use App\Models\User;
use App\Services\RoleAssigner;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class PermissionsTest extends TenancyTestCase
{
    use GereRoles;

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
    }

    public function test_owner_a_toutes_les_permissions(): void
    {
        $owner = $this->donnerRole(User::factory()->create(), 'owner');
        $store = Store::factory()->create();

        foreach (PermissionCatalog::all() as $cle) {
            $this->assertTrue(Permissions::allows($owner, $cle), $cle);
            $this->assertTrue(Permissions::allows($owner, $cle, $store->id), $cle);
            $this->assertTrue($owner->can($cle), $cle);
        }
    }

    public function test_un_manager_du_magasin_a_n_a_aucun_droit_sur_le_magasin_b(): void
    {
        $a = Store::factory()->create();
        $b = Store::factory()->create();
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $a);

        $this->assertTrue($manager->can('shifts.create', $a));
        $this->assertFalse($manager->can('shifts.create', $b));
        // Sans magasin : seul un rôle global compte.
        $this->assertFalse($manager->can('shifts.create'));
        // Mais l'accès à un écran de liste reste possible pour son périmètre.
        $this->assertTrue(Permissions::allowsAnywhere($manager, 'shifts.create'));
        $this->assertSame([$a->id], Permissions::storeIdsFor($manager, 'shifts.create'));
    }

    public function test_un_role_global_vaut_pour_tous_les_magasins(): void
    {
        $a = Store::factory()->create();
        $b = Store::factory()->create();
        $manager = $this->donnerRole(User::factory()->create(), 'manager');

        $this->assertTrue($manager->can('shifts.create', $a));
        $this->assertTrue($manager->can('shifts.create', $b));
        $this->assertTrue($manager->can('shifts.create'));
        $this->assertNull(Permissions::storeIdsFor($manager, 'shifts.create'));
    }

    public function test_le_manager_n_a_ni_roles_ni_creation_de_magasin(): void
    {
        $manager = $this->donnerRole(User::factory()->create(), 'manager');

        $this->assertFalse($manager->can('roles.manage'));
        $this->assertFalse($manager->can('stores.create'));
        $this->assertFalse($manager->can('stores.delete'));
        $this->assertTrue($manager->can('stores.update'));
    }

    public function test_un_invite_n_a_aucun_droit(): void
    {
        $this->assertFalse(Gate::allows('stores.view'));
    }

    public function test_les_roles_sont_isoles_par_organisation(): void
    {
        $role = new Role(['nom' => 'Caissier', 'slug' => 'caissier']);
        $role->save();
        $role->definirPermissions(['shifts.view']);
        $utilisateurAlpha = $this->donnerRole(User::factory()->create(), 'caissier');
        $this->assertTrue(Permissions::allows($utilisateurAlpha, 'shifts.view'));

        $beta = $this->organisation('beta', 'beta.example.test');
        tenancy()->initialize($beta);

        $this->assertNull(Role::query()->where('slug', 'caissier')->first());
        $this->assertSame(['employee', 'manager', 'owner'], Role::query()->orderBy('slug')->pluck('slug')->all());

        // Même identifiant d'utilisateur que dans alpha : aucun droit n'est hérité.
        $utilisateurBeta = User::factory()->create();
        $this->assertSame($utilisateurAlpha->id, $utilisateurBeta->id);
        $this->assertFalse(Permissions::allows($utilisateurBeta, 'shifts.view'));
    }

    public function test_impossible_de_retirer_le_role_owner_au_dernier_proprietaire(): void
    {
        $owner = $this->donnerRole(User::factory()->create(), 'owner');

        try {
            app(RoleAssigner::class)->retirer($owner, $owner, Role::owner());
            $this->fail('Le retrait du dernier owner aurait dû être refusé.');
        } catch (ActionRefusee) {
            $this->assertTrue(Permissions::allows($owner, 'roles.manage'));
        }

        // Avec un second propriétaire, le retrait devient possible.
        $second = $this->donnerRole(User::factory()->create(), 'owner');
        app(RoleAssigner::class)->retirer($owner, $second, Role::owner());
        $this->assertFalse(Permissions::allows($second, 'roles.manage'));
    }

    public function test_un_owner_limite_a_un_magasin_ne_compte_pas_comme_proprietaire(): void
    {
        $owner = $this->donnerRole(User::factory()->create(), 'owner');
        $this->donnerRole(User::factory()->create(), 'owner', Store::factory()->create());

        $this->expectException(ActionRefusee::class);
        app(RoleAssigner::class)->retirer($owner, $owner, Role::owner());
    }

    public function test_un_manager_ne_peut_pas_attribuer_un_role_qui_depasse_ses_droits(): void
    {
        $a = Store::factory()->create();
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $a);
        $employe = User::factory()->create();
        $assigner = app(RoleAssigner::class);

        // Rôle inférieur, dans son magasin : autorisé.
        $assigner->attribuer($manager, $employe, Role::query()->where('slug', 'employee')->firstOrFail(), $a->id);
        $this->assertTrue(Permissions::allows($employe, 'shifts.view', $a->id));

        // Owner, ou rôle sur un autre magasin, ou rôle global : refusé.
        foreach ([[Role::owner(), $a->id], [Role::query()->where('slug', 'employee')->firstOrFail(), $a->id + 1], [Role::query()->where('slug', 'employee')->firstOrFail(), null]] as [$role, $store]) {
            try {
                $assigner->attribuer($manager, $employe, $role, $store);
                $this->fail('Escalade acceptée.');
            } catch (ActionRefusee) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_une_cle_inconnue_est_refusee_a_l_enregistrement_d_un_role(): void
    {
        $this->actingAs($this->donnerRole(User::factory()->create(), 'owner'));

        Livewire::test(RolesForm::class)
            ->set('nom', 'Pirate')
            ->set('slug', 'pirate')
            ->set('permissions', ['shifts.view', 'shifts.explode'])
            ->call('enregistrer')
            ->assertHasErrors(['permissions.1']);

        $this->assertNull(Role::query()->where('slug', 'pirate')->first());

        $role = Role::query()->where('slug', 'employee')->firstOrFail();
        $this->expectException(InvalidArgumentException::class);
        $role->definirPermissions(['stores.fly']);
    }

    public function test_un_role_se_cree_par_le_formulaire(): void
    {
        $this->actingAs($this->donnerRole(User::factory()->create(), 'owner'));

        Livewire::test(RolesForm::class)
            ->set('nom', 'Caissier')
            ->set('slug', 'caissier')
            ->set('permissions', ['shifts.view', 'stores.view'])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame(['shifts.view', 'stores.view'], Role::query()->where('slug', 'caissier')->firstOrFail()->permissions());
    }

    public function test_un_role_systeme_ne_peut_pas_etre_supprime_ni_modifie(): void
    {
        $this->actingAs($this->donnerRole(User::factory()->create(), 'owner'));
        $owner = Role::owner();

        Livewire::test(RolesIndex::class)->call('supprimer', $owner->id)->assertHasErrors(['suppression']);
        $this->assertNotNull(Role::query()->find($owner->id));

        Livewire::test(RolesForm::class, ['role' => $owner])
            ->set('permissions', [])
            ->call('enregistrer')
            ->assertHasErrors(['nom']);
        $this->assertCount(count(PermissionCatalog::clesDuNoyau()), $owner->permissions());
    }

    public function test_les_composants_roles_exigent_roles_manage(): void
    {
        $this->actingAs($this->donnerRole(User::factory()->create(), 'manager'));

        Livewire::test(RolesIndex::class)->assertForbidden();
    }

    public function test_les_routes_magasins_exigent_stores_view(): void
    {
        $url = 'http://alpha.example.test/magasins';

        // ResolveOrganization oublie les gardes en fin de requête (actingAs serait perdu) : l'organisation
        // est déjà initialisée dans setUp, on neutralise ce middleware pour ce test (comme LocaleTest).
        $this->withoutMiddleware(ResolveOrganization::class);
        $sansRole = User::factory()->create();
        $employe = $this->donnerRole(User::factory()->create(), 'employee');
        $manager = $this->donnerRole(User::factory()->create(), 'manager');

        $this->get($url)->assertRedirect('/connexion');
        $this->actingAs($sansRole)->get($url)->assertForbidden();
        $this->actingAs($employe)->get($url)->assertForbidden();
        $this->actingAs($manager)->get($url)->assertOk();
        // Création : réservée à ceux qui ont stores.create (le manager ne l'a pas).
        $this->actingAs($manager)->get('http://alpha.example.test/magasins/creer')->assertForbidden();
    }

    public function test_un_manager_d_un_magasin_ne_voit_ni_ne_modifie_l_autre(): void
    {
        $a = Store::factory()->create(['nom' => 'Magasin A']);
        $b = Store::factory()->create(['nom' => 'Magasin B']);
        $this->actingAs($this->donnerRole(User::factory()->create(), 'manager', $a));

        Livewire::test(StoresIndex::class)->assertSee('Magasin A')->assertDontSee('Magasin B');

        // Identifiant forgé : lecture, modification et suppression refusées.
        Livewire::test(StoresForm::class, ['store' => $b])->assertForbidden();
        Livewire::test(StoresIndex::class)->call('supprimer', $b->id)->assertForbidden();
        $this->assertNotSoftDeleted($b);
    }

    public function test_une_attribution_directe_en_base_est_visible_apres_flush(): void
    {
        $user = User::factory()->create();
        $this->assertFalse(Permissions::allows($user, 'shifts.view'));

        RoleAssignment::grantOwner($user);

        $this->assertTrue(Permissions::allows($user, 'shifts.view'));
    }
}
