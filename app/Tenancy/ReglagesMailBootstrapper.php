<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Reglages\ConfigMail;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;

/**
 * Expéditeur et SMTP propres à l'organisation : appliqués à l'entrée dans un tenant (requête, job, commande),
 * retirés à la sortie pour que la configuration d'une organisation ne fuite pas sur la suivante (worker long).
 */
final class ReglagesMailBootstrapper implements TenancyBootstrapper
{
    public function __construct(private readonly ConfigMail $mail) {}

    public function bootstrap(Tenant $tenant): void
    {
        $this->mail->appliquer();
    }

    public function revert(): void
    {
        $this->mail->restaurer();
    }
}
