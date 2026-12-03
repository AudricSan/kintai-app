<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy\Fixtures;

use App\Tenancy\RequiresTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Job de test : relève dans quel contexte il s'exécute et écrit dans la base et le cache courants. */
final class RecordTenantJob implements RequiresTenant, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** @var list<array{tenant: mixed, connexion: string}> */
    public static array $executions = [];

    public function handle(): void
    {
        self::$executions[] = [
            'tenant' => tenant()?->getTenantKey(),
            'connexion' => DB::getDefaultConnection(),
        ];

        DB::table('settings')->insert(['key' => 'job', 'value' => 'fait']);
        Cache::put('cle-job', 'valeur-job', 60);
    }
}
