<?php

declare(strict_types=1);

namespace Tests\Unit\Auth;

use App\Auth\PermissionCatalog;
use PHPUnit\Framework\TestCase;

final class PermissionCatalogTest extends TestCase
{
    public function test_les_cles_ont_la_forme_categorie_point_action_et_sont_uniques(): void
    {
        $cles = PermissionCatalog::all();

        $this->assertCount(count(PermissionCatalog::clesDuNoyau()), $cles);
        $this->assertSame($cles, array_values(array_unique($cles)));

        foreach ($cles as $cle) {
            $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_]+$/', $cle);
        }
    }

    public function test_exists_reconnait_les_cles_du_catalogue_seulement(): void
    {
        $this->assertTrue(PermissionCatalog::exists('shifts.create'));
        $this->assertTrue(PermissionCatalog::exists('roles.manage'));
        $this->assertFalse(PermissionCatalog::exists('shifts.explode'));
        $this->assertFalse(PermissionCatalog::exists('shifts'));
        $this->assertFalse(PermissionCatalog::exists(''));
    }
}
