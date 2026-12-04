<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Kintai\Contract\Droits\DetenteursMagasin;

/**
 * Service du contrat (révision 7) : détenteurs d'une clé sur un magasin, avec la même sémantique que {@see Permissions}
 * (rôle global ou propre au magasin, clé d'un bundle inactif écartée, comptes actifs seulement).
 */
final class DetenteursMagasinNoyau implements DetenteursMagasin
{
    public function detenteurs(string $cle, int $storeId): array
    {
        if (tenant() === null || ! PermissionCatalog::disponible($cle)) {
            return [];
        }

        $ids = DB::table('role_assignments as ra')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ra.role_id')
            ->where('rp.cle', $cle)
            ->where(fn (Builder $q) => $q->whereNull('ra.store_id')->orWhere('ra.store_id', $storeId))
            ->whereIn('ra.user_id', User::query()->actifs()->select('id'))
            ->distinct()->orderBy('ra.user_id')->pluck('ra.user_id');

        return array_values(array_map(intval(...), $ids->all()));
    }
}
