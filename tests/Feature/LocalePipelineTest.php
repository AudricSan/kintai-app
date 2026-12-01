<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\ResolveOrganization;
use App\Http\Middleware\SetLocale;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Testing\TestResponse;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Tenancy\TenancyTestCase;

/** La langue fonctionne avec la chaîne complète de middlewares (ResolveOrganization actif, aucun contournement). */
final class LocalePipelineTest extends TenancyTestCase
{
    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
    }

    /** L'ordre effectif sur une route web : organisation, puis session, puis langue (qui lit session et utilisateur). */
    public function test_middleware_order_on_a_web_route(): void
    {
        $router = $this->app->make(Router::class);
        $route = $router->getRoutes()->getByName('home');
        $this->assertNotNull($route);

        // resolveMiddleware applique déjà la priorité du noyau (ordre d'exécution réel).
        $trie = array_values($router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware()));

        $position = fn (string $classe): int|false => array_search($classe, $trie, true);

        $this->assertNotFalse($position(SetLocale::class));
        $this->assertNotFalse($position(StartSession::class));
        $this->assertLessThan($position(StartSession::class), $position(ResolveOrganization::class));
        $this->assertLessThan($position(SetLocale::class), $position(StartSession::class));
    }

    /**
     * @param  TestResponse<Response>  $reponse
     * @return array<string, string> cookies de la réponse (valeurs chiffrées, renvoyables telles quelles)
     */
    private function cookies(TestResponse $reponse): array
    {
        $cookies = [];
        foreach ($reponse->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $cookies;
    }

    /**
     * Connexion réelle par HTTP : GET de la page, puis requête Livewire (méthode login) avec les cookies reçus.
     *
     * @return array<string, string> cookies de la session connectée
     */
    private function connecter(string $hote, string $email, string $motDePasse): array
    {
        $page = $this->get("http://{$hote}/connexion")->assertOk();
        $cookies = $this->cookies($page);
        $html = (string) $page->getContent();

        preg_match('/wire:snapshot="([^"]+)"/', $html, $snapshot);
        // Jeton CSRF du formulaire de langue (les scripts Livewire ne sont rendus qu'une fois par processus de test).
        preg_match('/name="_token" value="([^"]+)"/', $html, $jeton);
        $this->assertNotEmpty($snapshot, 'snapshot Livewire introuvable');

        $reponse = $this->withUnencryptedCookies($cookies)->postJson(EndpointResolver::updatePath(), [
            '_token' => $jeton[1],
            'components' => [[
                'snapshot' => html_entity_decode($snapshot[1]),
                'updates' => ['identifiant' => $email, 'password' => $motDePasse],
                'calls' => [['path' => '', 'method' => 'login', 'params' => []]],
            ]],
        ], ['X-Livewire' => '1'])->assertOk();

        // La connexion régénère la session : le cookie à rejouer est celui de cette réponse.
        return $this->cookies($reponse) + $cookies;
    }

    public function test_user_locale_drives_pages_after_a_real_login_on_the_right_tenant(): void
    {
        $this->alpha->run(fn () => User::factory()->create([
            'nom' => 'Jean', 'email' => 'jean@example.test', 'password' => 'secret-123', 'locale' => 'ja',
        ]));
        $this->beta->run(fn () => User::factory()->create([
            'nom' => 'Paul', 'email' => 'paul@example.test', 'password' => 'secret-123', 'locale' => 'en',
        ]));

        $cookies = $this->connecter('alpha.example.test', 'jean@example.test', 'secret-123');

        // Page suivante sur le bon tenant : connecté, dans la langue de l'utilisateur.
        $this->withUnencryptedCookies($cookies)
            ->get('http://alpha.example.test/')
            ->assertOk()
            ->assertSee('こんにちは、Jeanさん')
            ->assertSee('<html lang="ja">', false);

        // Mêmes cookies sur l'autre organisation : session illisible, donc invité, langue par défaut.
        $this->withUnencryptedCookies($cookies)
            ->get('http://beta.example.test/')
            ->assertOk()
            ->assertDontSee('Paul')
            ->assertSee('<html lang="fr">', false);

        // L'utilisateur de beta a sa propre langue.
        $cookiesBeta = $this->connecter('beta.example.test', 'paul@example.test', 'secret-123');
        $this->withUnencryptedCookies($cookiesBeta)
            ->get('http://beta.example.test/')
            ->assertSee('Hello Paul');
    }

    public function test_cookie_locale_applies_through_the_full_middleware_stack(): void
    {
        $this->withCookie(SetLocale::COOKIE, 'ja')
            ->get('http://alpha.example.test/connexion')
            ->assertOk()
            ->assertSee('ログイン')
            ->assertSee('<html lang="ja">', false);
    }
}
