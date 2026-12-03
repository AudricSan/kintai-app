<?php

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Auth\PermissionCatalog;
use App\Auth\Permissions;
use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Roles\Form as RolesForm;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Plugins\BundleActivator;
use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use App\Services\RoleAssigner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class BundlePermissionsTest extends TenancyTestCase
{
    use ChargeBundles;
    use GereRoles;

    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
        $this->chargerExemple();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');
    }

    private function dans(Organization $organisation): void
    {
        tenancy()->end();
        tenancy()->initialize($organisation);
    }

    public function test_les_cles_du_bundle_n_existent_que_dans_l_organisation_ou_il_est_actif(): void
    {
        $this->dans($this->alpha);
        $this->assertCount(count(PermissionCatalog::clesDuNoyau()) + 2, PermissionCatalog::all());
        $this->assertTrue(PermissionCatalog::exists('exemple.view'));

        $this->dans($this->beta);
        $this->assertCount(count(PermissionCatalog::clesDuNoyau()), PermissionCatalog::all());
        $this->assertFalse(PermissionCatalog::exists('exemple.view'));
        $this->assertCount(count(PermissionCatalog::clesDuNoyau()) + 2, PermissionCatalog::toutesConnues());
    }

    public function test_le_proprietaire_recoit_les_cles_a_l_activation_et_peut_les_utiliser(): void
    {
        $this->dans($this->alpha);
        $owner = $this->donnerRole(User::factory()->create(), 'owner');

        $this->assertContains('exemple.view', Role::owner()->permissions());
        $this->assertTrue(Permissions::allows($owner, 'exemple.manage'));
        $this->assertTrue(Gate::forUser($owner)->allows('exemple.view'));
    }

    public function test_un_role_sans_la_cle_est_refuse_sur_la_page_du_bundle(): void
    {
        $this->dans($this->alpha);
        $employe = $this->donnerRole(User::factory()->create(), 'employee');
        $this->withoutMiddleware(ResolveOrganization::class);

        $this->actingAs($employe)->get('http://alpha.example.test/extensions/exemple')->assertForbidden();
    }

    public function test_une_cle_de_bundle_inactif_ne_donne_aucun_droit(): void
    {
        // Le rôle « manager » de beta détient la clé en base (copiée d'une autre installation, par exemple).
        $this->dans($this->beta);
        DB::table('role_permissions')->insert(['role_id' => Role::query()->where('slug', 'manager')->firstOrFail()->id, 'cle' => 'exemple.view']);
        $manager = $this->donnerRole(User::factory()->create(), 'manager');

        $this->assertFalse(Permissions::allows($manager, 'exemple.view'));
        $this->assertFalse(Gate::forUser($manager)->allows('exemple.view'));
        $this->assertFalse(Permissions::allowsAnywhere($manager, 'exemple.view'));
    }

    public function test_le_formulaire_de_roles_propose_la_categorie_seulement_ou_le_bundle_est_actif(): void
    {
        $this->dans($this->alpha);
        $this->actingAs($this->donnerRole(User::factory()->create(), 'owner'));
        Livewire::test(RolesForm::class)->assertSee('Carnet de notes');

        $this->dans($this->beta);
        $this->actingAs($this->donnerRole(User::factory()->create(), 'owner'));
        Livewire::test(RolesForm::class)->assertDontSee('Carnet de notes');
    }

    public function test_une_cle_de_bundle_inactif_est_refusee_par_le_role_mais_conservee_en_base(): void
    {
        $this->dans($this->beta);
        $manager = Role::query()->where('slug', 'manager')->firstOrFail();
        DB::table('role_permissions')->insert(['role_id' => $manager->id, 'cle' => 'exemple.view']);

        try {
            $manager->definirPermissions(['shifts.view', 'exemple.manage']);
            $this->fail('Une clé de bundle inactif doit être refusée.');
        } catch (InvalidArgumentException) {
            // attendu
        }

        // Modifier le rôle ailleurs ne doit pas effacer la clé du bundle (réactivation plus tard).
        $manager->definirPermissions(['shifts.view']);
        $this->assertSame(1, DB::table('role_permissions')->where('role_id', $manager->id)->where('cle', 'exemple.view')->count());
        $this->assertNotContains('exemple.view', $manager->permissions());
    }

    public function test_apres_desactivation_le_proprietaire_peut_encore_attribuer_le_role_owner(): void
    {
        $this->app->make(BundleActivator::class)->desactiver($this->alpha, 'exemple');
        $this->dans($this->alpha);
        $acteur = $this->donnerRole(User::factory()->create(), 'owner');
        $cible = User::factory()->create();

        $this->app->make(RoleAssigner::class)->attribuer($acteur, $cible, Role::owner());

        $this->assertTrue(Permissions::allows($cible, 'roles.manage'));
    }

    public function test_une_categorie_du_noyau_ou_mal_prefixee_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('pirate', 'autre');

        $noyau = $this->creerBundle('pirate', corps: "public function permissions(): array { return ['stores' => ['hack']]; }");
        $prefixe = $this->creerBundle('autre', corps: "public function permissions(): array { return ['pirate' => ['view']]; }");

        $chargeur = $this->app->make(BundleLoader::class);
        $this->assertSame(Etat::EnErreur, $chargeur->chargerUn($noyau)->etat);
        $this->assertSame(Etat::EnErreur, $chargeur->chargerUn($prefixe)->etat);
        $this->assertCount(count(PermissionCatalog::clesDuNoyau()) + 2, PermissionCatalog::toutesConnues());
    }

    public function test_deux_bundles_ne_partagent_pas_une_categorie(): void
    {
        $this->autoriser('ab', 'ab-cd');
        $premier = $this->creerBundle('ab', corps: "public function permissions(): array { return ['ab_cd' => ['view']]; }");
        $second = $this->creerBundle('ab-cd', corps: "public function permissions(): array { return ['ab_cd' => ['view']]; }");

        $chargeur = $this->app->make(BundleLoader::class);
        $this->assertSame(Etat::Charge, $chargeur->chargerUn($premier)->etat);
        $this->assertSame(Etat::EnErreur, $chargeur->chargerUn($second)->etat);
    }
}
