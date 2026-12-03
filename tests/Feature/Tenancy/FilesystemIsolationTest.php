<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Storage;

/** Les disques local et public ont un dossier par organisation ; storage_path() (logs) reste partagé. */
final class FilesystemIsolationTest extends TenancyTestCase
{
    public function test_local_disk_of_a_is_not_readable_from_b(): void
    {
        $alpha = $this->organisation('alpha');
        $beta = $this->organisation('beta');

        $alpha->run(function (): void {
            Storage::disk('local')->put('note.txt', 'secret-alpha');
            $this->assertSame('secret-alpha', Storage::disk('local')->get('note.txt'));
        });

        $beta->run(function (): void {
            $this->assertFalse(Storage::disk('local')->exists('note.txt'));
            $this->assertNull(Storage::disk('local')->get('note.txt'));
        });

        // Hors tenant : le disque central ne voit pas non plus le fichier.
        $this->assertFalse(Storage::disk('local')->exists('note.txt'));

        $alpha->run(fn () => $this->assertSame('secret-alpha', Storage::disk('local')->get('note.txt')));
    }

    public function test_public_disk_is_per_organization_too(): void
    {
        $alpha = $this->organisation('alpha');
        $beta = $this->organisation('beta');

        $alpha->run(fn () => Storage::disk('public')->put('logo.txt', 'logo-alpha'));

        $beta->run(fn () => $this->assertFalse(Storage::disk('public')->exists('logo.txt')));
    }

    public function test_roots_are_restored_and_logs_path_is_untouched(): void
    {
        $racineLocal = (string) config('filesystems.disks.local.root');
        $chemin = storage_path();
        $alpha = $this->organisation('alpha');

        $alpha->run(function () use ($racineLocal, $chemin, $alpha): void {
            $this->assertNotSame($racineLocal, config('filesystems.disks.local.root'));
            $this->assertStringContainsString((string) $alpha->getTenantKey(), (string) config('filesystems.disks.local.root'));
            $this->assertSame($chemin, storage_path(), 'storage_path() ne doit pas être suffixé (logs).');
        });

        $this->assertSame($racineLocal, config('filesystems.disks.local.root'));
    }

    /** La route centrale storage/{path} (disque local) n'existe plus : elle ne verrait jamais les fichiers des tenants. */
    public function test_no_central_file_serving_route(): void
    {
        $uris = array_map(fn ($route) => $route->uri(), $this->app->make(Router::class)->getRoutes()->getRoutes());

        $this->assertNotContains('storage/{path}', $uris);
    }
}
