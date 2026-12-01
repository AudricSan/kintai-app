<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Auth\SessionGuard;

/**
 * Garde de session dont le cookie « se souvenir de moi » est suffixé par l'organisation,
 * comme le cookie de session : le cookie d'une organisation n'est jamais lu par une autre,
 * même si un utilisateur y a le même identifiant et le même jeton.
 */
final class TenantSessionGuard extends SessionGuard
{
    public function getRecallerName(): string
    {
        $organisation = tenant()?->getTenantKey();

        return $organisation === null
            ? parent::getRecallerName()
            : parent::getRecallerName().'_'.$organisation;
    }
}
