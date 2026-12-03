<?php

declare(strict_types=1);

namespace App\Models;

use App\Auth\PermissionCatalog;
use App\Auth\Permissions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Rôle d'une organisation : un nom et un ensemble de clés du catalogue.
 *
 * @property int $id
 * @property string $nom
 * @property string $slug
 * @property bool $systeme
 */
#[Fillable(['nom', 'slug'])]
class Role extends Model
{
    public const OWNER = 'owner';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['systeme' => 'boolean'];
    }

    public static function owner(): self
    {
        return self::query()->where('slug', self::OWNER)->firstOrFail();
    }

    /**
     * Clés du rôle disponibles pour l'organisation courante : celles d'un bundle inactif (ou plus installé)
     * restent en base mais n'existent pas ici (ni dans le formulaire, ni dans la règle anti-escalade).
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        /** @var list<string> $cles */
        $cles = DB::table('role_permissions')->where('role_id', $this->id)->orderBy('cle')->pluck('cle')->all();

        return array_values(array_filter($cles, PermissionCatalog::disponible(...)));
    }

    /**
     * Remplace les permissions du rôle. Toute clé hors catalogue est refusée.
     *
     * @param  list<string>  $cles
     */
    public function definirPermissions(array $cles): void
    {
        $cles = array_values(array_unique($cles));

        foreach ($cles as $cle) {
            if (! PermissionCatalog::exists($cle)) {
                throw new InvalidArgumentException("Clé de permission inconnue : {$cle}");
            }
        }

        DB::transaction(function () use ($cles): void {
            // Les clés des bundles inactifs ne sont pas visibles ici : on ne les efface pas (réactivation du bundle).
            DB::table('role_permissions')->where('role_id', $this->id)->whereIn('cle', PermissionCatalog::all())->delete();
            DB::table('role_permissions')->insert(array_map(fn (string $cle): array => ['role_id' => $this->id, 'cle' => $cle], $cles));
        });

        Permissions::flush();
    }
}
