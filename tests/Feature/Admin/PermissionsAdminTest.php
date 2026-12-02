<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Auth\PermissionCatalog;
use App\Auth\Permissions;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Catégorie `admin` : réservée au rôle propriétaire par défaut, exige un rôle global. */
final class PermissionsAdminTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;

    private const CLES = ['admin.bundles', 'admin.license', 'admin.updates'];

    protected function setUp(): void
    {
        parent::setUp();

        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));
    }

    public function test_le_catalogue_connait_les_cles_d_administration(): void
    {
        foreach (self::CLES as $cle) {
            $this->assertTrue(PermissionCatalog::exists($cle), $cle);
        }
    }

    public function test_seul_le_proprietaire_les_detient_par_defaut(): void
    {
        $proprietaire = $this->donnerRole(User::factory()->create(), 'owner');
        $manager = $this->donnerRole(User::factory()->create(), 'manager');
        $employe = $this->donnerRole(User::factory()->create(), 'employee');

        foreach (self::CLES as $cle) {
            $this->assertTrue(Permissions::allows($proprietaire, $cle), $cle);
            $this->assertFalse(Permissions::allows($manager, $cle), $cle);
            $this->assertFalse(Permissions::allows($employe, $cle), $cle);
        }
    }

    public function test_une_permission_d_administration_limitee_a_un_magasin_ne_donne_pas_le_droit_global(): void
    {
        $magasin = Store::factory()->create();
        $gerant = $this->avecDroits(User::factory()->create(), self::CLES, $magasin);

        foreach (self::CLES as $cle) {
            $this->assertFalse(Permissions::allows($gerant, $cle), $cle);
        }
    }

    public function test_la_migration_accorde_les_cles_au_proprietaire_d_une_organisation_existante_et_est_idempotente(): void
    {
        $ownerId = Role::owner()->id;
        DB::table('role_permissions')->whereIn('cle', self::CLES)->delete();

        $migration = require database_path('migrations/tenant/2026_12_06_000100_grant_admin_permissions_to_owner.php');
        $migration->up();
        $migration->up();

        $this->assertSame(3, DB::table('role_permissions')->where('role_id', $ownerId)->whereIn('cle', self::CLES)->count());
    }
}
