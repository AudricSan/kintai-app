<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Le cookie « se souvenir de moi » d'une organisation est inutilisable dans une autre. */
final class RememberCookieIsolationTest extends TenancyTestCase
{
    public function test_remember_cookie_of_a_is_useless_on_b(): void
    {
        $alpha = $this->organisation('alpha', 'alpha.example.test');
        $beta = $this->organisation('beta', 'beta.example.test');

        // Même identifiant, même mot de passe, même jeton : seul le nom du cookie protège.
        $alpha->run(fn () => User::factory()->create(['email' => 'a@example.test', 'remember_token' => 'jeton-commun']));
        $beta->run(fn () => User::factory()->create(['email' => 'a@example.test', 'remember_token' => 'jeton-commun']));
        $motDePasse = $alpha->run(fn () => User::query()->findOrFail(1)->password);
        $beta->run(fn () => User::query()->whereKey(1)->update(['password' => $motDePasse]));

        Route::middleware('web')->get('/_connexion-test', function () {
            Auth::login(User::query()->findOrFail(1), true);

            return 'ok';
        });
        Route::middleware('web')->get('/_qui', fn () => (string) Auth::id());

        $reponse = $this->get('http://alpha.example.test/_connexion-test')->assertOk();
        $recallers = array_values(array_filter(
            $reponse->headers->getCookies(),
            fn ($cookie) => str_starts_with($cookie->getName(), 'remember_'),
        ));
        $this->assertCount(1, $recallers);
        $nom = $recallers[0]->getName();
        $valeur = (string) $recallers[0]->getValue();
        $this->assertStringEndsWith((string) $alpha->getTenantKey(), $nom);

        // Seul le cookie remember (pas de session) rouvre le compte dans alpha.
        $this->call('GET', 'http://alpha.example.test/_qui', [], [$nom => $valeur])->assertContent('1');

        // Chez beta : nom d'origine, ou renommé avec l'organisation de beta : invité.
        $this->call('GET', 'http://beta.example.test/_qui', [], [$nom => $valeur])->assertContent('');

        $renomme = str_replace((string) $alpha->getTenantKey(), (string) $beta->getTenantKey(), $nom);
        $this->assertNotSame($nom, $renomme);
        $this->call('GET', 'http://beta.example.test/_qui', [], [$renomme => $valeur])->assertContent('');
    }
}
