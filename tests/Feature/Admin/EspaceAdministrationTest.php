<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\MenuAdministration;
use App\Http\Middleware\ResolveOrganization;
use App\Models\Store;
use App\Models\User;
use App\Onboarding\EtatOnboarding;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Espace d'administration regroupé par tâche : chaque entrée suit les droits, rien n'est montré à qui ne peut rien faire. */
final class EspaceAdministrationTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;

    protected function setUp(): void
    {
        parent::setUp();

        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));

        // Ces écrans ne testent pas l’assistant : on évite sa redirection initiale.

        (new EtatOnboarding)->ignorer();
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    /** @return list<string> clés des entrées visibles */
    private function entrees(User $utilisateur): array
    {
        $cles = [];

        foreach ($this->app->make(MenuAdministration::class)->groupes($utilisateur) as $groupe) {
            foreach ($groupe['entrees'] as $entree) {
                $cles[] = $entree['cle'];
            }
        }

        return $cles;
    }

    public function test_le_proprietaire_voit_toutes_les_taches_regroupees(): void
    {
        config(['kintai.mode' => 'selfhosted', 'kintai.licence.url' => 'https://licences.test/api/v1']);
        $proprietaire = $this->donnerRole(User::factory()->create(), 'owner');
        $this->actingAs($proprietaire);

        $groupes = $this->app->make(MenuAdministration::class)->groupes($proprietaire);

        $this->assertSame(['team', 'organization', 'extensions', 'system'], array_column($groupes, 'cle'));
        $this->assertSame(['users', 'roles', 'stores', 'shift_types', 'costs', 'appearance', 'onboarding', 'bundles', 'api', 'webhooks', 'license', 'updates', 'backups', 'activity'], $this->entrees($proprietaire));

        $this->get(route('admin.home'))
            ->assertOk()
            ->assertSee(__('admin.group_team'))
            ->assertSee(__('admin.entry_bundles'))
            ->assertSee(route('admin.license'), false)
            ->assertSee(route('admin.updates'), false);
    }

    public function test_un_manager_ne_voit_que_les_taches_de_son_perimetre(): void
    {
        $manager = $this->donnerRole(User::factory()->create(), 'manager');
        $this->actingAs($manager);

        // Le rôle Manager n'a ni rôles, ni bundles, ni licence, ni mises à jour.
        $this->assertSame(['users', 'stores', 'shift_types'], $this->entrees($manager));

        $this->get(route('admin.home'))->assertOk()->assertDontSee(route('roles.index'), false)->assertDontSee(route('admin.bundles'), false);
    }

    public function test_un_employe_n_a_pas_d_espace_d_administration(): void
    {
        $this->get(route('admin.home'))->assertRedirect(route('login'));

        $employe = $this->donnerRole(User::factory()->create(), 'employee');
        $this->actingAs($employe);

        $this->assertSame([], $this->entrees($employe));
        $this->get(route('admin.home'))->assertForbidden();
    }

    public function test_les_permissions_d_un_seul_magasin_ne_donnent_pas_les_taches_de_l_installation(): void
    {
        $gerant = $this->avecDroits(User::factory()->create(), ['admin.bundles', 'admin.license', 'admin.updates', 'stores.view'], Store::factory()->create());
        $this->actingAs($gerant);

        // `stores.view` vaut dans un périmètre ; les clés admin.* exigent un rôle global.
        $this->assertSame(['stores'], $this->entrees($gerant));
    }

    public function test_en_saas_ni_licence_ni_mises_a_jour(): void
    {
        config(['kintai.mode' => 'saas']);
        $proprietaire = $this->donnerRole(User::factory()->create(), 'owner');

        $this->assertSame(['users', 'roles', 'stores', 'shift_types', 'costs', 'appearance', 'onboarding', 'bundles', 'api', 'webhooks', 'activity'], $this->entrees($proprietaire));
    }

    public function test_sans_serveur_de_licences_pas_d_entree_licence(): void
    {
        config(['kintai.mode' => 'selfhosted', 'kintai.licence.url' => '']);
        $proprietaire = $this->donnerRole(User::factory()->create(), 'owner');

        $this->assertSame(['users', 'roles', 'stores', 'shift_types', 'costs', 'appearance', 'onboarding', 'bundles', 'api', 'webhooks', 'updates', 'backups', 'activity'], $this->entrees($proprietaire));
    }

    public function test_le_menu_principal_se_reduit_a_l_usage_quotidien_et_un_lien_administration(): void
    {
        $proprietaire = $this->donnerRole(User::factory()->create(), 'owner');
        $this->actingAs($proprietaire);

        $html = (string) $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('href="'.route('admin.home').'"', $html);
        // Les pages d'administration ne sont plus dans le menu principal : on y accède par l'espace regroupé.
        $nav = (string) preg_replace('/^.*<nav class="site-nav".*?>(.*?)<\/nav>.*$/s', '$1', $html);
        foreach (['stores.index', 'users.index', 'shift-types.index', 'roles.index'] as $route) {
            $this->assertStringNotContainsString('href="'.route($route).'"', $nav, $route);
        }
        $this->assertStringContainsString('href="'.route('planning.index').'"', $nav);

        $employe = $this->donnerRole(User::factory()->create(), 'employee');
        $this->actingAs($employe);
        $htmlEmploye = (string) $this->get(route('home'))->assertOk()->getContent();
        $this->assertStringNotContainsString('href="'.route('admin.home').'"', $htmlEmploye);
    }
}
