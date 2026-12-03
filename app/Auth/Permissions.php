<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Calcul des permissions d'un utilisateur. Un rôle attribué sans magasin vaut pour toute
 * l'organisation ; attribué sur un magasin, il ne vaut que pour lui.
 *
 * Le résultat est mémorisé par requête seulement (instance « scoped »), jamais dans le cache
 * applicatif ; toute écriture sur les rôles ou les attributions appelle flush().
 */
final class Permissions
{
    /** @var array<string, list<array{cle: string, store_id: int|null}>> */
    private array $cache = [];

    /** Vrai si un rôle de l'utilisateur, global ou sur ce magasin, porte la clé. Sans magasin : rôle global seulement. */
    public static function allows(User $user, string $cle, ?int $storeId = null): bool
    {
        foreach (app(self::class)->droitsDe($user) as $droit) {
            if ($droit['cle'] === $cle && ($droit['store_id'] === null || $droit['store_id'] === $storeId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Définit la capacité Gate d'une clé : sans magasin, rôle global seulement ; avec un Store, rôle global
     * ou propre à ce magasin. Un invité est refusé (le premier paramètre n'accepte pas null).
     */
    public static function definirGate(string $cle): void
    {
        Gate::define($cle, fn (User $user, ?Store $store = null): bool => self::allows($user, $cle, $store?->id));
    }

    /** Vrai si la clé est détenue dans au moins un périmètre (global ou un magasin) : accès à un écran de liste. */
    public static function allowsAnywhere(User $user, string $cle): bool
    {
        foreach (app(self::class)->droitsDe($user) as $droit) {
            if ($droit['cle'] === $cle) {
                return true;
            }
        }

        return false;
    }

    /**
     * Toutes les clés sont détenues dans ce périmètre (null = global) : base de la règle anti-escalade.
     *
     * @param  list<string>  $cles
     */
    public static function allowsAll(User $user, array $cles, ?int $storeId = null): bool
    {
        foreach ($cles as $cle) {
            if (! self::allows($user, $cle, $storeId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Périmètre d'une clé : null = toute l'organisation, sinon la liste des magasins concernés (éventuellement vide).
     *
     * @return list<int>|null
     */
    public static function storeIdsFor(User $user, string $cle): ?array
    {
        $ids = [];

        foreach (app(self::class)->droitsDe($user) as $droit) {
            if ($droit['cle'] !== $cle) {
                continue;
            }

            if ($droit['store_id'] === null) {
                return null;
            }

            $ids[$droit['store_id']] = $droit['store_id'];
        }

        return array_values($ids);
    }

    /** Oublie les droits mémorisés (après une écriture sur les rôles ou les attributions). */
    public static function flush(): void
    {
        app(self::class)->cache = [];
    }

    /** @return list<array{cle: string, store_id: int|null}> */
    private function droitsDe(User $user): array
    {
        $cle = (string) tenant()?->getTenantKey().'|'.$user->getKey();

        if (! isset($this->cache[$cle])) {
            /** @var list<array{cle: string, store_id: int|null}> $droits */
            $droits = DB::table('role_assignments as ra')
                ->join('role_permissions as rp', 'rp.role_id', '=', 'ra.role_id')
                ->where('ra.user_id', $user->getKey())
                ->select(['rp.cle', 'ra.store_id'])
                ->distinct()
                ->get()
                ->map(fn (object $ligne): array => [
                    'cle' => (string) $ligne->cle,
                    'store_id' => $ligne->store_id === null ? null : (int) $ligne->store_id,
                ])
                // Les clés d'un bundle inactif sur l'organisation (ou plus installé) ne donnent aucun droit.
                ->filter(fn (array $droit): bool => PermissionCatalog::disponible($droit['cle']))
                ->values()
                ->all();

            $this->cache[$cle] = $droits;
        }

        return $this->cache[$cle];
    }
}
