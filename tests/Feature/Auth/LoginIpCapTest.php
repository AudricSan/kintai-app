<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Livewire\Auth\Login;
use App\Models\User;
use Livewire\Livewire;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Plafond de connexions échouées par organisation et par IP, tous identifiants confondus. */
final class LoginIpCapTest extends TenancyTestCase
{
    public function test_ip_cap_blocks_password_spraying_across_identifiers(): void
    {
        config(['cache.default' => 'database', 'kintai.auth.ip_max_echecs' => 3]);
        $alpha = $this->organisation('alpha', 'alpha.example.test');
        $beta = $this->organisation('beta', 'beta.example.test');
        $alpha->run(fn () => User::factory()->create(['email' => 'jean@example.test', 'password' => 'secret-123']));
        $beta->run(fn () => User::factory()->create(['email' => 'jean@example.test', 'password' => 'secret-123']));

        tenancy()->initialize($alpha);

        // Trois identifiants distincts : aucun n'atteint son plafond individuel (5).
        foreach (['a@example.test', 'b@example.test', 'c@example.test'] as $identifiant) {
            Livewire::test(Login::class)
                ->set('identifiant', $identifiant)
                ->set('password', 'mauvais')
                ->call('login')
                ->assertHasErrors(['identifiant']);
        }

        // Même le bon compte est refusé depuis cette IP.
        Livewire::test(Login::class)
            ->set('identifiant', 'jean@example.test')
            ->set('password', 'secret-123')
            ->call('login')
            ->assertHasErrors(['identifiant']);
        $this->assertGuest();
        tenancy()->end();

        // Une autre organisation, même IP : non concernée.
        tenancy()->initialize($beta);
        Livewire::test(Login::class)
            ->set('identifiant', 'jean@example.test')
            ->set('password', 'secret-123')
            ->call('login')
            ->assertHasNoErrors();
    }
}
