<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MigrateTenantsCommandTest extends TenancyTestCase
{
    /** Un tenant en échec n'empêche pas les autres d'être migrés (revue ciblée n°2). */
    public function test_migration_failure_on_one_tenant_does_not_block_others(): void
    {
        // Tri par slug : « alpha » (cassé) est traité avant « beta ».
        $a = $this->organisation('alpha', 'alpha.example.test');
        $b = $this->organisation('beta', 'beta.example.test');

        // Alpha : le fichier de base est remplacé par un dossier, SQLite ne peut pas l'ouvrir
        // (un fichier simplement absent serait recréé automatiquement par `migrate`).
        $chemin = $this->cheminBase($a);
        unlink($chemin);
        mkdir($chemin);

        // Beta : schéma remis à zéro, la migration a du travail à faire.
        $b->run(function (): void {
            Schema::dropIfExists('settings');
            Schema::dropIfExists('sessions');
            Schema::dropIfExists('cache');
            Schema::dropIfExists('cache_locks');
            Schema::dropIfExists('password_reset_tokens');
            Schema::dropIfExists('users');
            DB::table('migrations')->delete();
        });

        try {
            $this->artisan('kintai:tenants:migrate')
                ->expectsOutputToContain('ÉCHEC')
                ->expectsOutputToContain('2 organisation(s), 1 échec(s).')
                ->assertExitCode(1);
        } finally {
            // Remettre un fichier pour que le nettoyage puisse supprimer la base.
            rmdir($chemin);
            touch($chemin);
        }

        $this->assertNull(tenant());
        $this->assertFalse(tenancy()->initialized);
        $b->run(fn () => $this->assertTrue(Schema::hasTable('settings')));
    }

    /** Sans échec, le code retour est 0. */
    public function test_migrate_succeeds_when_all_tenants_are_fine(): void
    {
        $this->organisation('alpha', 'alpha.example.test');

        $this->artisan('kintai:tenants:migrate')
            ->expectsOutputToContain('1 organisation(s), 0 échec(s).')
            ->assertExitCode(0);
    }
}
