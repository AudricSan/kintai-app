<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Livewire\Auth\Login;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Limiteurs de débit de la connexion, avec le cache `database` isolé par organisation. */
final class LoginThrottleTest extends TenancyTestCase
{
    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'database']);

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
    }

    private function echouer(string $identifiant, int $fois): void
    {
        for ($i = 0; $i < $fois; $i++) {
            Livewire::test(Login::class)
                ->set('identifiant', $identifiant)
                ->set('password', 'mauvais')
                ->call('login')
                ->assertHasErrors(['identifiant']);
        }
    }

    public function test_throttle_state_lives_in_the_cache_table_of_the_tenant_only(): void
    {
        $central = (string) config('tenancy.database.central_connection');
        $this->beta->run(fn () => User::factory()->create(['email' => 'jean@example.test', 'password' => 'secret-123']));

        tenancy()->initialize($this->alpha);
        $this->echouer('jean@example.test', Login::MAX_TENTATIVES);

        // Alpha bloquée sur cet identifiant, et l'état est dans la table cache d'alpha.
        $this->assertGreaterThan(0, DB::table('cache')->count());
        Livewire::test(Login::class)
            ->set('identifiant', 'jean@example.test')
            ->set('password', 'secret-123')
            ->call('login')
            ->assertHasErrors(['identifiant']);
        $this->assertGuest();
        tenancy()->end();

        // Absent de la base centrale.
        $this->assertSame(0, DB::connection($central)->table('cache')->count());

        // Beta : même identifiant, même IP, non bloquée, et son cache à elle est vide avant la tentative.
        tenancy()->initialize($this->beta);
        $this->assertSame(0, DB::table('cache')->count());
        Livewire::test(Login::class)
            ->set('identifiant', 'jean@example.test')
            ->set('password', 'secret-123')
            ->call('login')
            ->assertHasNoErrors();
        $this->assertAuthenticated();
    }
}
