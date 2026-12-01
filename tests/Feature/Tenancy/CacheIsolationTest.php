<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Le cache `database` est dans la base de chaque organisation : une clé de l'une est introuvable chez l'autre. */
final class CacheIsolationTest extends TenancyTestCase
{
    public function test_cache_key_written_in_a_is_not_readable_in_b_or_central(): void
    {
        config(['cache.default' => 'database']);

        $alpha = $this->organisation('alpha');
        $beta = $this->organisation('beta');

        // Magasin résolu avant toute bascule : il ne doit pas rester collé au contexte central.
        Cache::store();

        $alpha->run(function (): void {
            Cache::put('cle', 'valeur-alpha', 60);
            $this->assertSame('valeur-alpha', Cache::get('cle'));
            $this->assertSame(1, DB::table('cache')->count());
        });

        $beta->run(function (): void {
            $this->assertNull(Cache::get('cle'));
            $this->assertSame(0, DB::table('cache')->count());
            Cache::put('cle', 'valeur-beta', 60);
        });

        $this->assertNull(Cache::get('cle'));
        $alpha->run(fn () => $this->assertSame('valeur-alpha', Cache::get('cle')));
        $beta->run(fn () => $this->assertSame('valeur-beta', Cache::get('cle')));
    }

    public function test_locks_are_per_organization(): void
    {
        config(['cache.default' => 'database']);

        $alpha = $this->organisation('alpha');
        $beta = $this->organisation('beta');

        $alpha->run(fn () => $this->assertTrue(Cache::lock('verrou', 30)->get()));

        // Même nom de verrou chez beta : libre, alors qu'il est pris chez alpha.
        $beta->run(fn () => $this->assertTrue(Cache::lock('verrou', 30)->get()));

        // Chez alpha il reste pris (chaque objet verrou est recréé dans le contexte courant).
        $alpha->run(fn () => $this->assertFalse(Cache::lock('verrou', 30)->get()));
    }
}
