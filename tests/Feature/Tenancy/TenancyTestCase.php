<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Concerns\NecessiteSqlite;
use Tests\TestCase;

/**
 * Base des tests de tenancy : base centrale SQLite en mémoire, bases des
 * organisations en fichiers dans un dossier temporaire supprimé après chaque test.
 */
abstract class TenancyTestCase extends TestCase
{
    use NecessiteSqlite;
    use RefreshDatabase;

    protected string $dossierTenants;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dossierTenants = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kintai-tenants-'.uniqid('', true);
        config([
            'tenancy.database.sqlite_directory' => $this->dossierTenants,
            'kintai.mode' => 'saas',
            // Fichiers des organisations dans le même dossier temporaire (nettoyé au tearDown).
            'tenancy.filesystem.root_override.local' => $this->dossierTenants.'/fichiers/%tenant%/private',
            'tenancy.filesystem.root_override.public' => $this->dossierTenants.'/fichiers/%tenant%/public',
        ]);
    }

    protected function tearDown(): void
    {
        // Fermer la connexion du tenant avant de supprimer son fichier (verrou Windows).
        tenancy()->end();

        // Supprimer les organisations supprime aussi leur base (événement TenantDeleted).
        foreach (Organization::query()->get() as $organization) {
            $organization->delete();
        }

        File::deleteDirectory($this->dossierTenants);

        parent::tearDown();
    }

    protected function organisation(string $slug, ?string $domaine = null, string $statut = Organization::STATUT_ACTIVE): Organization
    {
        return Organization::create([
            'nom' => ucfirst($slug),
            'slug' => $slug,
            'domaine' => $domaine,
            'statut' => $statut,
        ]);
    }

    protected function cheminBase(Organization $organization): string
    {
        return $this->dossierTenants.DIRECTORY_SEPARATOR.$organization->database()->getName();
    }
}
