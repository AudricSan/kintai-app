<?php

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Http\Middleware\ResolveOrganization;
use App\Models\Organization;
use App\Models\User;
use App\Onboarding\EtatOnboarding;
use App\Plugins\BundleActivator;
use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Menu et widgets : seulement pour les organisations et les utilisateurs concernés. */
final class BundleSurfaceTest extends TenancyTestCase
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
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    /** @return TestResponse<Response> */
    private function accueil(Organization $organisation, string $role): TestResponse
    {
        tenancy()->end();
        tenancy()->initialize($organisation);
        // Hors sujet ici : on évite la redirection initiale vers l’assistant.
        (new EtatOnboarding)->ignorer();
        $user = $this->donnerRole(User::factory()->create(), $role);

        return $this->actingAs($user)->get('http://'.$organisation->domaine.'/');
    }

    public function test_menu_et_widget_n_apparaissent_que_sur_l_organisation_ou_le_bundle_est_actif(): void
    {
        $this->chargerExemple();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');

        $this->accueil($this->alpha, 'owner')
            ->assertOk()
            ->assertSee('/extensions/exemple', false)
            ->assertSee('Carnet de notes')
            ->assertSee('Widget du bundle');

        $this->accueil($this->beta, 'owner')
            ->assertOk()
            ->assertDontSee('/extensions/exemple', false)
            ->assertDontSee('Widget du bundle');
    }

    public function test_sans_la_permission_ni_menu_ni_widget(): void
    {
        $this->chargerExemple();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');

        $this->accueil($this->alpha, 'employee')
            ->assertOk()
            ->assertDontSee('/extensions/exemple', false)
            ->assertDontSee('Widget du bundle');
    }

    public function test_apres_desactivation_le_menu_disparait(): void
    {
        $this->chargerExemple();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');
        $this->app->make(BundleActivator::class)->desactiver($this->alpha, 'exemple');

        $this->accueil($this->alpha, 'owner')->assertOk()->assertDontSee('/extensions/exemple', false);
    }

    public function test_une_permission_inconnue_dans_la_navigation_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('menu-mauvais');
        $dossier = $this->creerBundle('menu-mauvais', corps: "public function navigation(): array { return [new \\Kintai\\Contract\\Navigation('x', 'index', 'stores.fly')]; }");

        $this->assertSame(Etat::EnErreur, $this->app->make(BundleLoader::class)->chargerUn($dossier)->etat);
    }

    public function test_une_route_de_menu_introuvable_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('menu-vide');
        $dossier = $this->creerBundle('menu-vide', corps: "public function navigation(): array { return [new \\Kintai\\Contract\\Navigation('x', 'absente')]; }");

        $this->assertSame(Etat::EnErreur, $this->app->make(BundleLoader::class)->chargerUn($dossier)->etat);
    }

    public function test_une_vue_de_widget_introuvable_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('widget-vide');
        $dossier = $this->creerBundle('widget-vide', corps: "public function vues(): ?string { return 'views'; }\npublic function widgets(): array { return [new \\Kintai\\Contract\\Widget('w', 'absente')]; }");
        File::ensureDirectoryExists($dossier.'/views');

        $this->assertSame(Etat::EnErreur, $this->app->make(BundleLoader::class)->chargerUn($dossier)->etat);
    }

    public function test_un_widget_qui_leve_une_exception_ne_casse_pas_l_accueil(): void
    {
        $this->autoriser('widget-casse');
        $dossier = $this->creerBundle('widget-casse', corps: "public function vues(): ?string { return 'views'; }\npublic function widgets(): array { return [new \\Kintai\\Contract\\Widget('w', 'w', null, 1, fn () => throw new \\RuntimeException('boum'))]; }");
        File::ensureDirectoryExists($dossier.'/views');
        File::put($dossier.'/views/w.blade.php', '<p>jamais vu</p>');
        $this->assertSame(Etat::Charge, $this->app->make(BundleLoader::class)->chargerUn($dossier)->etat);
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'widget-casse');

        $this->accueil($this->alpha, 'owner')->assertOk()->assertDontSee('jamais vu');
    }

    public function test_les_vues_du_bundle_d_exemple_n_ont_ni_style_en_ligne_ni_gestionnaire_inline(): void
    {
        foreach (File::allFiles(base_path('bundles-exemple')) as $fichier) {
            if (! str_ends_with($fichier->getFilename(), '.blade.php')) {
                continue;
            }

            $contenu = $fichier->getContents();
            $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $contenu, $fichier->getPathname());
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $contenu, $fichier->getPathname());
            $this->assertDoesNotMatchRegularExpression('/javascript:/i', $contenu, $fichier->getPathname());
        }
    }

    public function test_les_langues_du_bundle_d_exemple_ont_les_memes_cles_et_parametres(): void
    {
        $lire = fn (string $langue): array => (array) json_decode((string) file_get_contents(base_path("bundles-exemple/exemple/lang/{$langue}.json")), true);
        $parametres = fn (string $texte): array => (preg_match_all('/:[a-z_]+/i', $texte, $m) ? $m[0] : []);
        $fr = $lire('fr');

        foreach (['en', 'ja'] as $langue) {
            $autre = $lire($langue);
            $this->assertSame(array_keys($fr), array_keys($autre), "Clés différentes en {$langue}");

            foreach ($fr as $cle => $texte) {
                $this->assertSame($parametres((string) $texte), $parametres((string) $autre[$cle]), "{$cle} ({$langue})");
            }
        }
    }
}
