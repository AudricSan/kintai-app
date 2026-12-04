<?php

declare(strict_types=1);

namespace Kintai\Bundles\R3Test;

use Kintai\Contract\Cron\TacheCron;
use Kintai\Contract\Cron\TenantContext;
use RuntimeException;

final class TacheTest implements TacheCron
{
    public function cle(): string
    {
        return 'test';
    }

    public function frequence(): string
    {
        return Etat::$frequence;
    }

    public function executer(TenantContext $tenant): void
    {
        if (in_array($tenant->slug, Etat::$cronEchoue, true)) {
            throw new RuntimeException('échec cron');
        }

        Etat::$cron[] = $tenant->slug;
    }
}
