<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Feature\Tenancy\Fixtures\RecordTenantJob;

/** Les jobs vivent dans la base centrale, portent leur organisation et s'exécutent dans son contexte. */
final class QueueTenancyTest extends TenancyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database', 'cache.default' => 'database']);
        RecordTenantJob::$executions = [];
    }

    public function test_job_is_stored_centrally_and_runs_in_its_tenant(): void
    {
        $alpha = $this->organisation('alpha');
        $beta = $this->organisation('beta');
        $central = (string) config('tenancy.database.central_connection');

        $alpha->run(function (): void {
            RecordTenantJob::dispatch();
        });

        // Le job est dans la base centrale, avec l'organisation dans sa charge utile ; pas dans celle du tenant.
        $this->assertSame(1, DB::connection($central)->table('jobs')->count());
        $payload = json_decode((string) DB::connection($central)->table('jobs')->value('payload'), true);
        $this->assertSame($alpha->getTenantKey(), $payload['tenant_id']);
        $alpha->run(fn () => $this->assertFalse(Schema::hasTable('jobs')));

        // Le worker tourne hors tenant, comme en production. Sa limite mémoire porte sur tout le processus
        // PHPUnit : celle par défaut (128 Mo) l'arrête (code 12) quand la suite complète a déjà beaucoup chargé.
        $this->assertFalse(tenancy()->initialized);
        $code = Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--tries' => 1, '--memory' => 1024]);

        $this->assertSame(0, $code);
        $this->assertSame(0, DB::connection($central)->table('jobs')->count());
        $this->assertSame(0, DB::connection($central)->table('failed_jobs')->count());

        // Exécuté une fois, avec alpha initialisé et sa base comme connexion par défaut.
        $this->assertSame([['tenant' => $alpha->getTenantKey(), 'connexion' => 'tenant']], RecordTenantJob::$executions);

        // Retour au contexte central, sans tenant résiduel ni retour par erreur sur la base centrale.
        $this->assertFalse(tenancy()->initialized);
        $this->assertSame($central, DB::getDefaultConnection());

        // Écritures chez alpha uniquement.
        $alpha->run(function (): void {
            $this->assertSame(1, DB::table('settings')->where('key', 'job')->count());
            $this->assertSame('valeur-job', Cache::get('cle-job'));
        });
        $beta->run(function (): void {
            $this->assertSame(0, DB::table('settings')->count());
            $this->assertNull(Cache::get('cle-job'));
        });
        $this->assertNull(Cache::get('cle-job'));
        $this->assertFalse(Schema::hasTable('settings'));
    }

    /** Un job qui exige une organisation ne part pas sans tenant (il s'exécuterait sur la base centrale). */
    public function test_tenant_job_dispatched_without_tenant_is_refused(): void
    {
        $central = (string) config('tenancy.database.central_connection');

        try {
            RecordTenantJob::dispatch();
            $this->fail('Le dispatch hors tenant aurait dû échouer.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('exige une organisation', $e->getMessage());
        }

        $this->assertSame(0, DB::connection($central)->table('jobs')->count());
    }

    /** Le piège : la closure de run() renvoie le dispatch, qui part à sa destruction, après la fin du tenant. */
    public function test_returning_the_dispatch_from_run_is_caught(): void
    {
        $alpha = $this->organisation('alpha');
        $central = (string) config('tenancy.database.central_connection');

        try {
            $alpha->run(fn () => RecordTenantJob::dispatch());
            // Le destructeur du dispatch renvoyé s'exécute ici, tenant terminé.
            $this->fail('Le dispatch renvoyé par run() aurait dû échouer.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('exige une organisation', $e->getMessage());
        }

        $this->assertSame(0, DB::connection($central)->table('jobs')->count());
    }

    public function test_jobs_of_two_tenants_each_run_in_their_own_context(): void
    {
        $alpha = $this->organisation('alpha');
        $beta = $this->organisation('beta');

        $alpha->run(function (): void {
            RecordTenantJob::dispatch();
        });
        $beta->run(function (): void {
            RecordTenantJob::dispatch();
        });

        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--tries' => 1, '--memory' => 1024]);

        $tenants = array_column(RecordTenantJob::$executions, 'tenant');
        sort($tenants);
        $attendus = [$alpha->getTenantKey(), $beta->getTenantKey()];
        sort($attendus);
        $this->assertSame($attendus, $tenants);

        foreach ([$alpha, $beta] as $organisation) {
            $organisation->run(fn () => $this->assertSame(1, DB::table('settings')->where('key', 'job')->count()));
        }
    }
}
