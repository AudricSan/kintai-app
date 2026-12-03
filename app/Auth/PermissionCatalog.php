<?php

declare(strict_types=1);

namespace App\Auth;

/**
 * Catalogue des permissions : seule source des clés (categorie.action).
 * Un bundle (jalon 3) ajoutera ses catégories par un point d'extension défini à ce moment-là.
 */
final class PermissionCatalog
{
    /** @var array<string, list<string>> */
    public const CATEGORIES = [
        'stores' => ['view', 'create', 'update', 'delete'],
        'users' => ['view', 'create', 'update', 'delete'],
        'shifts' => ['view', 'create', 'update', 'delete'],
        'shift_types' => ['view', 'manage'],
        'roles' => ['manage'],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        $cles = [];

        foreach (self::CATEGORIES as $categorie => $actions) {
            foreach ($actions as $action) {
                $cles[] = $categorie.'.'.$action;
            }
        }

        return $cles;
    }

    public static function exists(string $cle): bool
    {
        return in_array($cle, self::all(), true);
    }
}
