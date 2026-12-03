<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Une session ouverte dans une organisation n'est jamais valable dans une autre. */
final class SessionIsolationTest extends TenancyTestCase
{
    public function test_session_of_tenant_a_is_useless_on_tenant_b(): void
    {
        $alpha = $this->organisation('alpha', 'alpha.example.test');
        $beta = $this->organisation('beta', 'beta.example.test');

        // Même identifiant (1) dans les deux bases : sans isolation, la session
        // d'alpha ouvrirait le compte d'un autre dans beta.
        $alpha->run(fn () => User::factory()->create(['email' => 'a@example.test']));
        $beta->run(fn () => User::factory()->create(['email' => 'b@example.test']));

        Route::middleware('web')->get('/_connexion-test', function () {
            Auth::login(User::query()->findOrFail(1));

            return 'ok';
        });
        Route::middleware('web')->get('/_qui', fn () => (string) Auth::id());

        $reponse = $this->get('http://alpha.example.test/_connexion-test')->assertOk();
        $cookies = array_values(array_filter(
            $reponse->headers->getCookies(),
            fn ($cookie) => str_starts_with($cookie->getName(), (string) config('session.cookie')),
        ));
        $this->assertCount(1, $cookies);
        $nom = $cookies[0]->getName();
        $valeur = (string) $cookies[0]->getValue();

        // La session authentifiée est stockée dans la base d'alpha, jamais dans la base centrale ni dans beta.
        $this->assertFalse(Schema::hasTable('sessions'), 'La base centrale ne doit pas avoir de table sessions.');
        $alpha->run(fn () => $this->assertSame(1, DB::table('sessions')->whereNotNull('user_id')->count()));
        $beta->run(fn () => $this->assertSame(0, DB::table('sessions')->count()));

        // Le cookie ouvre bien la session dans alpha.
        $this->call('GET', 'http://alpha.example.test/_qui', [], [$nom => $valeur])->assertSee('1');

        // Le même cookie présenté à beta, sous son nom d'origine ou renommé : invité.
        $nomBeta = $nom;
        $this->call('GET', 'http://beta.example.test/_qui', [], [$nomBeta => $valeur])->assertContent('');

        $renomme = str_replace((string) $alpha->getTenantKey(), (string) $beta->getTenantKey(), $nom);
        $this->assertNotSame($nom, $renomme, 'Le nom du cookie doit dépendre de l\'organisation.');
        $this->call('GET', 'http://beta.example.test/_qui', [], [$renomme => $valeur])->assertContent('');
    }
}
