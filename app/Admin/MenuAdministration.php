<?php

declare(strict_types=1);

namespace App\Admin;

use App\Auth\Permissions;
use App\Licence\Licence;
use App\Models\User;

/**
 * Espace d'administration de l'organisation, regroupé **par tâche** (équipe, organisation, extensions,
 * système) au lieu d'une longue liste de pages. Chaque entrée n'apparaît que si l'utilisateur détient la
 * permission requise : celles des écrans de liste valent dans au moins un périmètre (le détail par magasin est
 * revérifié par chaque écran), celles de l'installation (`admin.*`) exigent un rôle global.
 *
 * Distinct de l'espace du super-admin SaaS (voir `App\Http\Controllers\SuperAdmin`), qui vit hors des organisations.
 */
final class MenuAdministration
{
    public function __construct(private readonly Licence $licence) {}

    /**
     * @return list<array{cle: string, entrees: list<array{cle: string, route: string}>}>
     */
    public function groupes(User $utilisateur): array
    {
        $groupes = [
            ['cle' => 'team', 'entrees' => $this->retenues(
                $this->entree($utilisateur, 'users', 'users.index', 'users.view'),
                $this->entree($utilisateur, 'roles', 'roles.index', 'roles.manage'),
            )],
            ['cle' => 'organization', 'entrees' => $this->retenues(
                $this->entree($utilisateur, 'stores', 'stores.index', 'stores.view'),
                $this->entree($utilisateur, 'shift_types', 'shift-types.index', 'shift_types.manage'),
                $this->entree($utilisateur, 'costs', 'admin.costs', 'salaries.manage', global: true),
                $this->entree($utilisateur, 'appearance', 'admin.appearance', 'admin.appearance', global: true),
                $this->entree($utilisateur, 'onboarding', 'admin.onboarding', 'admin.onboarding', global: true),
            )],
            ['cle' => 'extensions', 'entrees' => $this->retenues(
                $this->entree($utilisateur, 'bundles', 'admin.bundles', 'admin.bundles', global: true),
                $this->entree($utilisateur, 'api', 'admin.api', 'admin.api', global: true),
                $this->entree($utilisateur, 'webhooks', 'admin.webhooks', 'admin.webhooks', global: true),
            )],
            ['cle' => 'system', 'entrees' => $this->retenues(
                $this->licence->active() ? $this->entree($utilisateur, 'license', 'admin.license', 'admin.license', global: true) : null,
                config('kintai.mode') === 'selfhosted' ? $this->entree($utilisateur, 'updates', 'admin.updates', 'admin.updates', global: true) : null,
                config('kintai.mode') === 'selfhosted' ? $this->entree($utilisateur, 'backups', 'admin.backups', 'admin.backups', global: true) : null,
                $this->entree($utilisateur, 'activity', 'admin.activity', 'admin.activity', global: true),
            )],
        ];

        return array_values(array_filter($groupes, fn (array $groupe): bool => $groupe['entrees'] !== []));
    }

    public function aDesEntrees(User $utilisateur): bool
    {
        return $this->groupes($utilisateur) !== [];
    }

    /**
     * @param  array{cle: string, route: string}|null  ...$entrees
     * @return list<array{cle: string, route: string}> les entrées autorisées
     */
    private function retenues(?array ...$entrees): array
    {
        return array_values(array_filter($entrees));
    }

    /** @return array{cle: string, route: string}|null */
    private function entree(User $utilisateur, string $cle, string $route, string $permission, bool $global = false): ?array
    {
        $autorise = $global ? Permissions::allows($utilisateur, $permission) : Permissions::allowsAnywhere($utilisateur, $permission);

        return $autorise ? ['cle' => $cle, 'route' => $route] : null;
    }
}
