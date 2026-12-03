<?php

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Http\Middleware\RequireBundle;
use App\Http\Middleware\ResolveOrganization;
use App\Models\Organization;
use App\Models\User;
use App\Plugins\BundleActivator;
use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Routing\Router;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Livrable du jalon : le bundle d'exemple répond sur l'organisation où il est actif, 404 ailleurs. */
final class BundleRoutesTest extends TenancyTestCase
{
    use ChargeBundles;
    use GereRoles;

    private Organization $alpha;

    private Organization $beta;

    private User $alice;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
        $this->alice = $this->alpha->run(fn () => $this->donnerRole(User::factory()->create(), 'owner'));
        $this->bob = $this->beta->run(fn () => $this->donnerRole(User::factory()->create(), 'owner'));

        // actingAs ne survit pas à ResolveOrganization (il oublie les gardes) : on initialise l'organisation soi-même.
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    /**
     * Requête GET dans une organisation, avec son utilisateur.
     *
     * @return TestResponse<Response>
     */
    private function getDans(Organization $organisation, User $user, string $chemin): TestResponse
    {
        tenancy()->end();
        tenancy()->initialize($organisation);

        return $this->actingAs($user)->get('http://'.$organisation->domaine.$chemin);
    }

    public function test_la_meme_url_repond_sur_alpha_et_pas_sur_beta(): void
    {
        $this->chargerExemple();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');

        $this->getDans($this->alpha, $this->alice, '/extensions/exemple')
            ->assertOk()
            ->assertSee('Carnet de notes');
        $this->getDans($this->beta, $this->bob, '/extensions/exemple')->assertNotFound();
    }

    public function test_apres_desactivation_la_route_repond_404(): void
    {
        $this->chargerExemple();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');
        $this->getDans($this->alpha, $this->alice, '/extensions/exemple')->assertOk();

        $this->app->make(BundleActivator::class)->desactiver($this->alpha, 'exemple');

        $this->getDans($this->alpha, $this->alice, '/extensions/exemple')->assertNotFound();
    }

    public function test_un_invite_est_renvoye_vers_la_connexion(): void
    {
        $this->chargerExemple();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');
        tenancy()->end();
        tenancy()->initialize($this->alpha);

        $this->get('http://alpha.example.test/extensions/exemple')->assertRedirect('/connexion');
    }

    public function test_les_traductions_du_bundle_existent_dans_les_trois_langues(): void
    {
        $this->chargerExemple();

        foreach (['fr' => 'Carnet de notes', 'en' => 'Notebook', 'ja' => 'ノート'] as $langue => $titre) {
            $this->assertSame($titre, __('exemple.title', [], $langue));
        }
    }

    public function test_les_routes_du_bundle_passent_par_la_resolution_d_organisation(): void
    {
        $this->chargerExemple();
        $router = $this->app->make(Router::class);
        $trouvees = 0;

        foreach ($router->getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'extensions/exemple')) {
                $trouvees++;
                $this->assertContains(
                    ResolveOrganization::class,
                    $router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware()),
                );
            }
        }

        $this->assertSame(1, $trouvees);
        $this->assertTrue($router->has('bundle.exemple.index'));
    }

    /** Les autres tests neutralisent ResolveOrganization : on vérifie ici l'ordre réel des middlewares en production. */
    public function test_l_organisation_est_resolue_avant_l_authentification_et_le_controle_du_bundle(): void
    {
        $this->chargerExemple();
        $router = $this->app->make(Router::class);
        $route = $router->getRoutes()->getByName('bundle.exemple.index');
        $this->assertNotNull($route);

        $middlewares = array_map(
            fn (mixed $m): string => is_string($m) ? $m : $m::class,
            $router->gatherRouteMiddleware($route),
        );
        $position = function (string $debut) use ($middlewares): int {
            foreach ($middlewares as $i => $m) {
                if (str_starts_with($m, $debut)) {
                    return $i;
                }
            }

            $this->fail("Middleware {$debut} absent : ".implode(', ', $middlewares));
        };

        $organisation = $position(ResolveOrganization::class);
        $this->assertLessThan($position(RequireBundle::class), $organisation);
        $this->assertLessThan($position(Authenticate::class), $organisation);
        $this->assertLessThan($position(RequireBundle::class), $position(Authenticate::class));
    }

    public function test_un_chemin_hors_du_bundle_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('evade');
        $dossier = $this->creerBundle('evade', corps: "public function routes(): ?string { return '../routes.php'; }");

        $resultat = $this->app->make(BundleLoader::class)->chargerUn($dossier);

        $this->assertSame(Etat::EnErreur, $resultat->etat);
        $this->assertNull($this->app->make(BundleLoader::class)->charge('evade'));
    }

    public function test_un_fichier_de_routes_qui_leve_une_exception_ne_fait_pas_tomber_l_application(): void
    {
        $this->autoriser('routes-cassees');
        $dossier = $this->creerBundle('routes-cassees', fichiers: null, corps: "public function routes(): ?string { return 'routes.php'; }");
        file_put_contents($dossier.'/routes.php', "<?php\nthrow new \\RuntimeException('boum');\n");

        $resultat = $this->app->make(BundleLoader::class)->chargerUn($dossier);

        $this->assertSame(Etat::EnErreur, $resultat->etat);
        $this->get('http://alpha.example.test/up')->assertOk();
    }

    public function test_un_dossier_declare_mais_absent_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('sans-vues');
        $dossier = $this->creerBundle('sans-vues', corps: "public function vues(): ?string { return 'resources/views'; }");

        $this->assertSame(Etat::EnErreur, $this->app->make(BundleLoader::class)->chargerUn($dossier)->etat);
    }
}
