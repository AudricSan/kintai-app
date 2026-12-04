<?php

declare(strict_types=1);

namespace App\Services;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Auth\Permissions;
use App\Exceptions\ActionRefusee;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;

/**
 * Attribution et retrait de rôles. Deux règles s'appliquent partout :
 * - pas d'escalade : on ne donne ni ne retire un rôle dont on ne détient pas toutes les permissions
 *   dans le périmètre visé (un manager ne peut donc pas s'attribuer owner) ;
 * - le dernier propriétaire de l'organisation garde son rôle owner.
 * L'appelant vérifie en plus le droit de gérer l'utilisateur cible (users.create / users.update).
 */
final class RoleAssigner
{
    public function attribuer(User $acteur, User $cible, Role $role, ?int $storeId = null): void
    {
        $this->verifierPerimetre($acteur, $role, $storeId);

        $attribution = RoleAssignment::query()->firstOrCreate([
            'user_id' => $cible->id,
            'role_id' => $role->id,
            'store_id' => $storeId,
        ]);

        Permissions::flush();

        // Seulement un vrai changement : enregistrer un utilisateur réconcilie ses rôles à chaque fois.
        if ($attribution->wasRecentlyCreated) {
            app(Journal::class)->enregistrer(Actions::ROLE_ATTRIBUE, $acteur, $cible, $storeId, ['role' => $role->slug]);
        }
    }

    public function retirer(User $acteur, User $cible, Role $role, ?int $storeId = null): void
    {
        $this->verifierPerimetre($acteur, $role, $storeId);

        if ($role->slug === Role::OWNER && $storeId === null && RoleAssignment::autresProprietaires($cible) === 0) {
            throw new ActionRefusee(__('roles.error_last_owner'));
        }

        $retirees = RoleAssignment::query()
            ->where('user_id', $cible->id)
            ->where('role_id', $role->id)
            ->when($storeId === null, fn ($q) => $q->whereNull('store_id'), fn ($q) => $q->where('store_id', $storeId))
            ->delete();

        Permissions::flush();

        if ($retirees > 0) {
            app(Journal::class)->enregistrer(Actions::ROLE_RETIRE, $acteur, $cible, $storeId, ['role' => $role->slug]);
        }
    }

    private function verifierPerimetre(User $acteur, Role $role, ?int $storeId): void
    {
        if (! Permissions::allowsAll($acteur, $role->permissions(), $storeId)) {
            throw new ActionRefusee(__('roles.error_escalation'));
        }
    }
}
