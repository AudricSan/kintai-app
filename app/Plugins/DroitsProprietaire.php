<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Auth\PermissionCatalog;
use App\Auth\Permissions;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

/**
 * Le rôle système « propriétaire » détient toutes les clés des bundles actifs : sans elles il ne pourrait
 * ni les utiliser ni les déléguer (règle anti-escalade). Idempotent : appelé à l'activation et à chaque
 * migration d'une organisation (une mise à jour de bundle peut ajouter des clés). Les autres rôles se
 * règlent dans l'écran des rôles. À appeler dans le contexte de l'organisation.
 */
final class DroitsProprietaire
{
    public function accorderAuProprietaire(string $slug): void
    {
        $ownerId = Role::owner()->id;

        foreach (PermissionCatalog::clesDuBundle($slug) as $cle) {
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $ownerId, 'cle' => $cle]);
        }

        Permissions::flush();
    }
}
