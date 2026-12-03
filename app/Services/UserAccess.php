<?php

declare(strict_types=1);

namespace App\Services;

use App\Auth\Permissions;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Périmètre de gestion des utilisateurs : qui peut voir ou modifier qui. */
final class UserAccess
{
    /**
     * L'acteur peut agir sur la cible pour cette permission : permission globale, ou permission sur un magasin
     * dont la cible est membre. En plus, il doit détenir toutes les permissions de chaque rôle de la cible dans
     * le périmètre de ce rôle : un manager ne modifie donc ni un owner, ni un utilisateur à rôle global
     * (modifier l'e-mail d'un compte, c'est en prendre le contrôle).
     */
    public function peutGerer(User $acteur, User $cible, string $cle): bool
    {
        if ($acteur->is($cible)) {
            return Permissions::allowsAnywhere($acteur, $cle);
        }

        $perimetre = Permissions::storeIdsFor($acteur, $cle);

        if ($perimetre !== null && array_intersect($perimetre, $this->magasinsDe($cible)) === []) {
            return false;
        }

        foreach ($this->attributionsDe($cible) as $attribution) {
            if (! Permissions::allowsAll($acteur, $attribution['cles'], $attribution['store_id'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Voir l'avatar d'un utilisateur : le sien, celui d'un collègue d'un même magasin, ou celui d'un utilisateur
     * du périmètre de `users.view` de l'acteur (global ou magasins communs). Un employé sans magasin commun n'y a pas accès.
     */
    public function peutVoirAvatar(User $acteur, User $cible): bool
    {
        if ($acteur->is($cible)) {
            return true;
        }

        $magasinsCible = $this->magasinsDe($cible);

        if (array_intersect($this->magasinsDe($acteur), $magasinsCible) !== []) {
            return true;
        }

        $perimetre = Permissions::storeIdsFor($acteur, 'users.view');

        return $perimetre === null || array_intersect($perimetre, $magasinsCible) !== [];
    }

    /** @return list<int> */
    public function magasinsDe(User $user): array
    {
        /** @var list<int> */
        return DB::table('store_user')->where('user_id', $user->id)->pluck('store_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<array{store_id: int|null, cles: list<string>}> */
    private function attributionsDe(User $user): array
    {
        $resultat = [];

        $lignes = DB::table('role_assignments as ra')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ra.role_id')
            ->where('ra.user_id', $user->id)
            ->get(['ra.id', 'ra.store_id', 'rp.cle']);

        foreach ($lignes as $ligne) {
            $resultat[$ligne->id]['store_id'] = $ligne->store_id === null ? null : (int) $ligne->store_id;
            $resultat[$ligne->id]['cles'][] = (string) $ligne->cle;
        }

        return array_values($resultat);
    }
}
