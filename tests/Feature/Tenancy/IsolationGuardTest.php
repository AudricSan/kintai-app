<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Tenancy\IsolationGuard;
use RuntimeException;
use Tests\TestCase;

/** Garde de démarrage : une configuration qui mélangerait les organisations est refusée. */
final class IsolationGuardTest extends TestCase
{
    public function test_saas_refuses_a_shared_cache_store(): void
    {
        config(['kintai.mode' => 'saas', 'cache.default' => 'array', 'session.driver' => 'database']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('CACHE_STORE');
        IsolationGuard::verifier();
    }

    public function test_saas_refuses_a_shared_session_driver(): void
    {
        config(['kintai.mode' => 'saas', 'cache.default' => 'database', 'session.driver' => 'file']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SESSION_DRIVER');
        IsolationGuard::verifier();
    }

    public function test_saas_accepts_database_drivers(): void
    {
        config(['kintai.mode' => 'saas', 'cache.default' => 'database', 'session.driver' => 'database']);

        IsolationGuard::verifier();
        $this->addToAssertionCount(1);
    }

    public function test_selfhosted_tolerates_file_and_array(): void
    {
        config(['kintai.mode' => 'selfhosted', 'cache.default' => 'file', 'session.driver' => 'file']);
        IsolationGuard::verifier();

        config(['cache.default' => 'array']);
        IsolationGuard::verifier();

        $this->addToAssertionCount(2);
    }

    public function test_database_queue_must_use_the_central_connection(): void
    {
        config(['queue.default' => 'database', 'queue.connections.database.connection' => 'tenant']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('connexion centrale');
        IsolationGuard::verifier();
    }

    /** La configuration livrée respecte la garde (file, lots et échecs sur la connexion centrale). */
    public function test_shipped_queue_config_matches_the_central_connection(): void
    {
        config(['queue.default' => 'database']);

        $this->assertSame(config('tenancy.database.central_connection'), config('queue.connections.database.connection'));
        $this->assertSame(config('tenancy.database.central_connection'), config('queue.batching.database'));
        $this->assertSame(config('tenancy.database.central_connection'), config('queue.failed.database'));
        IsolationGuard::verifier();
    }
}
