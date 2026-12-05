<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\RegistreActionsBundles;
use App\Http\Middleware\ResolveOrganization;
use App\Licence\Licence;
use App\Licence\ReglagesCentraux;
use App\Livewire\Admin\Bundles as Ecran;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Onboarding\EtatOnboarding;
use App\Plugins\BundleActivations;
use App\Plugins\BundleLoader;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Kintai\Contract\Administration\ActionAdmin;
use Kintai\Contract\Administration\ActionsAdminBundles;
use Livewire\Livewire;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Concerns\SigneLicences;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Écran des bundles du noyau : activation par organisation, avertissements, point d'extension du gestionnaire optionnel. */
final class BundlesScreenTest extends TenancyTestCase
{
    use ChargeBundles;
    use DonneRoles;
    use GereRoles;
    use SigneLicences;

    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
        $this->chargerExemple();
        tenancy()->initialize($this->alpha);
        // Ces écrans ne testent pas l’assistant : on évite sa redirection initiale.
        (new EtatOnboarding)->ignorer();
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    private function proprietaire(): User
    {
        return $this->donnerRole(User::factory()->create(), 'owner');
    }

    /** @return list<string> activations de l'organisation courante */
    private function actifsCourants(): array
    {
        $this->app->make(BundleActivations::class)->flush();

        return $this->app->make(BundleActivations::class)->actifs();
    }

    /** @return list<string> */
    private function actifs(Organization $organisation): array
    {
        return $organisation->run(function (): array {
            $this->app->make(BundleActivations::class)->flush();

            return $this->app->make(BundleActivations::class)->actifs();
        });
    }

    public function test_le_proprietaire_active_puis_desactive_un_bundle_pour_son_organisation_seulement(): void
    {
        $this->actingAs($this->proprietaire());

        Livewire::test(Ecran::class)
            ->assertSee('Exemple')
            ->assertSee(__('bundles.inactive'))
            ->call('activer', 'exemple')
            ->assertSee(__('bundles.message_activated', ['bundle' => 'exemple']))
            ->assertSee(__('bundles.active'));

        $this->assertSame(['exemple'], $this->actifsCourants());

        Livewire::test(Ecran::class)
            ->call('desactiver', 'exemple')
            ->assertSee(__('bundles.message_deactivated', ['bundle' => 'exemple']));

        $this->assertSame([], $this->actifsCourants());
        // Désactiver ne supprime rien : la ligne reste (données conservées).
        $this->assertSame(1, DB::table('bundle_activations')->where('slug', 'exemple')->count());

        // Jamais d'effet sur une autre organisation (lu à la fin : changer d'organisation en cours de test perturbe Livewire).
        Livewire::test(Ecran::class)->call('activer', 'exemple');
        $this->assertSame([], $this->actifs($this->beta));
    }

    public function test_la_page_repond_au_proprietaire_et_pas_aux_autres(): void
    {
        $this->get(route('admin.bundles'))->assertRedirect(route('login'));

        $this->actingAs($this->donnerRole(User::factory()->create(), 'employee'));
        $this->get(route('admin.bundles'))->assertForbidden();

        $this->actingAs($this->donnerRole(User::factory()->create(), 'manager'));
        $this->get(route('admin.bundles'))->assertForbidden();

        // La permission limitée à un magasin ne suffit pas : l'activation concerne toute l'organisation.
        $this->actingAs($this->avecDroits(User::factory()->create(), ['admin.bundles'], Store::factory()->create()));
        $this->get(route('admin.bundles'))->assertForbidden();
        Livewire::test(Ecran::class)->assertForbidden();

        $this->actingAs($this->proprietaire());
        $this->get(route('admin.bundles'))->assertOk()->assertSee(__('bundles.title'));
    }

    public function test_les_actions_sont_refusees_a_qui_n_a_plus_le_role_apres_le_montage(): void
    {
        $intrus = $this->donnerRole(User::factory()->create(), 'employee');

        foreach (['activer', 'desactiver'] as $action) {
            $this->actingAs($this->proprietaire());
            $composant = Livewire::test(Ecran::class);
            $this->actingAs($intrus);

            $composant->call($action, 'exemple')->assertForbidden();
        }

        $this->assertSame([], $this->actifs($this->alpha));
    }

    public function test_un_slug_forge_ou_inconnu_ne_fait_rien(): void
    {
        $this->actingAs($this->proprietaire());

        foreach (['../exemple', 'Exemple', 'a b', "exemple'; DROP TABLE users;--", ''] as $slug) {
            Livewire::test(Ecran::class)->call('activer', $slug)->assertNotFound();
        }

        // Slug bien formé mais absent du serveur : refus propre, rien en base.
        Livewire::test(Ecran::class)->call('activer', 'fantome')->assertSet('erreur', true)->assertSee('fantome');
        $this->assertSame(0, DB::table('bundle_activations')->count());

        // Désactiver ce qui n'est pas actif : message d'erreur, aucune ligne créée.
        Livewire::test(Ecran::class)->call('desactiver', 'exemple')->assertSet('erreur', true);
        $this->assertFalse(DB::table('bundle_activations')->exists());
    }

    public function test_un_bundle_que_la_licence_n_accorde_pas_est_signale_et_non_activable(): void
    {
        $this->actingAs($this->proprietaire());
        config([
            'kintai.mode' => 'selfhosted',
            'kintai.licence.url' => 'https://licences.test/api/v1',
            'kintai.licence.cle_publique_b64' => base64_encode($this->clePubliqueLicence()),
            'kintai.licence.gratuit.bundles' => ['autre'],
        ]);

        Livewire::test(Ecran::class)
            ->assertSee(__('bundles.warning_license'))
            ->assertDontSee('wire:click="activer')
            // Même en appelant l'action directement, la licence refuse.
            ->call('activer', 'exemple')
            ->assertSet('erreur', true)
            ->assertSee(__('licence.quota_bundle', ['bundle' => 'exemple']));

        $this->assertSame([], $this->actifs($this->alpha));

        // Avec une licence qui l'accorde : activable.
        (new ReglagesCentraux)->definirPlusieurs([
            'licence.cle' => 'CLE',
            'licence.jeton' => $this->jetonLicence((new Licence(new ReglagesCentraux))->instanceId(), ['limits' => ['bundles' => ['exemple']]]),
        ]);
        Livewire::test(Ecran::class)->call('activer', 'exemple')->assertSet('erreur', false);
        $this->assertSame(['exemple'], $this->actifs($this->alpha));
    }

    public function test_les_bundles_en_erreur_tiers_et_orphelins_sont_signales(): void
    {
        $this->actingAs($this->proprietaire());
        config(['kintai.mode' => 'selfhosted']);
        $this->autoriser('futur');
        $this->app->make(BundleLoader::class)->chargerUn($this->creerBundle('futur', ['noyau_min' => '99.0.0']));
        $this->app->make(BundleLoader::class)->chargerUn($this->creerBundle('tiers-ok'));
        DB::table('bundle_activations')->insert(['slug' => 'disparu', 'actif' => true, 'version' => '1.0.0', 'created_at' => now(), 'updated_at' => now()]);

        Livewire::test(Ecran::class)
            ->assertSee('99.0.0')
            ->assertSee(__('bundles.warning_third_party'))
            ->assertSee(__('bundles.warning_orphan'))
            ->assertSee('disparu')
            // Un orphelin peut être désactivé pour nettoyer.
            ->call('desactiver', 'disparu')
            ->assertSee(__('bundles.message_deactivated', ['bundle' => 'disparu']));

        $this->assertSame(0, DB::table('bundle_activations')->where('actif', true)->count());
    }

    public function test_le_point_d_extension_ajoute_les_boutons_d_un_gestionnaire_optionnel(): void
    {
        // Ce que ferait le fournisseur de services d'un gestionnaire de bundles installé en option.
        $registre = $this->app->make(ActionsAdminBundles::class);
        $this->assertSame($registre, $this->app->make(ActionsAdminBundles::class));
        $registre->ajouter(new ActionAdmin('Parcourir le marché', '/administration/marche', 'admin.bundles', 20));
        $registre->ajouter(new ActionAdmin('Installer une archive', 'https://exemple.test/installer', null, 10));
        $registre->ajouter(new ActionAdmin('Réservé aux managers', '/administration/secret', 'users.create', 30));

        $this->actingAs($this->proprietaire());

        $html = Livewire::test(Ecran::class)->html();
        $this->assertStringContainsString('href="/administration/marche"', $html);
        $this->assertStringContainsString('href="https://exemple.test/installer"', $html);
        // Triés par ordre.
        $this->assertLessThan(strpos($html, 'Parcourir le marché'), strpos($html, 'Installer une archive'));
        // Un bouton exige la permission qu'il déclare.
        // Un compte qui n'a que `admin.bundles` ne voit pas le bouton réservé à `users.create`.
        $this->actingAs($this->avecDroits(User::factory()->create(), ['admin.bundles'], null));
        $this->assertStringNotContainsString('Réservé aux managers', Livewire::test(Ecran::class)->html());
    }

    public function test_sans_gestionnaire_aucune_action_supplementaire(): void
    {
        $this->actingAs($this->proprietaire());

        $this->assertSame([], $this->app->make(ActionsAdminBundles::class)->toutes());
        $this->assertInstanceOf(RegistreActionsBundles::class, $this->app->make(ActionsAdminBundles::class));
    }

    public function test_une_action_ne_peut_pas_pointer_vers_un_schema_dangereux(): void
    {
        foreach (['javascript:alert(1)', '//pirate.test/x', 'http://exemple.test', 'data:text/html,x', '/ok\\non'] as $url) {
            try {
                new ActionAdmin('Piège', $url);
                $this->fail("Adresse acceptée à tort : {$url}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        new ActionAdmin('  ', '/ok');
    }
}
