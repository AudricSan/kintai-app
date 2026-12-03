<?php

declare(strict_types=1);

namespace App\Tenancy;

/**
 * Marque un job qui travaille sur les données d'une organisation : il doit être envoyé
 * pendant qu'un tenant est initialisé, sinon l'envoi échoue (voir TenancyServiceProvider).
 * Évite le job sans `tenant_id` qui s'exécuterait ensuite sur la base centrale.
 */
interface RequiresTenant {}
