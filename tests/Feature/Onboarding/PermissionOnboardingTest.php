<?php

declare(strict_types=1);

namespace Tests\Feature\Onboarding;

use App\Auth\PermissionCatalog;
use App\Auth\Permissions;
use App\Models\User;
use App\Onboarding\Etapes;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Permission globale `admin.onboarding` et registre des étapes de l'assistant. */
final class PermissionOnboardingTest extends TenancyTestCase
{
    use GereRoles;

    protected function setUp(): void
    {
        parent::setUp();

        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));
    }

    public function test_le_proprietaire_detient_la_permission_apres_migration(): void
    {
        $owner = $this->donnerRole(User::factory()->create(), 'owner');

        $this->assertTrue(PermissionCatalog::exists('admin.onboarding'));
        $this->assertTrue(Permissions::allows($owner, 'admin.onboarding'));
    }

    public function test_un_manager_ne_la_detient_pas(): void
    {
        $manager = $this->donnerRole(User::factory()->create(), 'manager');

        $this->assertFalse(Permissions::allows($manager, 'admin.onboarding'));
    }

    public function test_le_registre_renvoie_des_listes_coherentes(): void
    {
        // L'étape Opérations n'existe qu'en auto-hébergé.
        config(['kintai.mode' => 'selfhosted']);
        $this->assertSame(['organisation', 'magasin', 'mail', 'notifications', 'operations'], array_map(static fn ($e): string => $e->id(), Etapes::toutes()));
        $this->assertEquals(Etapes::toutes(), Etapes::disponibles());
        $this->assertNull(Etapes::trouver('inexistante'));
        $this->assertLessThanOrEqual(count(Etapes::toutes()), count(Etapes::disponibles()));
    }
}
