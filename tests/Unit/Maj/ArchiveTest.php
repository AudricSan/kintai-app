<?php

declare(strict_types=1);

namespace Tests\Unit\Maj;

use App\Maj\Archive;
use App\Maj\ArchiveRefusee;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FabriqueArchives;
use Tests\TestCase;

/** Extraction sûre : tout est validé avant la moindre écriture, chaque entrée est copiée une à une. */
final class ArchiveTest extends TestCase
{
    use FabriqueArchives;

    private function destination(): string
    {
        return $this->dossierTemporaire('sortie');
    }

    /** @return list<string> */
    private function tousLesFichiers(string $dossier): array
    {
        $liste = [];

        foreach (File::allFiles($dossier, true) as $fichier) {
            $liste[] = str_replace('\\', '/', substr($fichier->getPathname(), strlen($dossier) + 1));
        }

        sort($liste);

        return $liste;
    }

    public function test_une_release_valide_est_extraite_et_les_unites_listees(): void
    {
        $zip = $this->creerZip($this->contenuRelease('1.1.0'));
        $sortie = $this->destination();

        $unites = (new Archive)->extraire($zip, $sortie);

        $this->assertSame(['app', 'config', 'database/migrations', 'public/build', 'public/index.php', 'vendor', 'artisan', 'composer.json'], $unites);
        $this->assertSame("<?php // app 1.1.0\n", file_get_contents($sortie.'/app/Nouveau.php'));
        $this->assertSame('1.1.0', (new Archive)->versionDuCode($sortie));
    }

    /** @return array<string, array{string}> */
    public static function nomsDangereux(): array
    {
        return [
            'remontée' => ['app/../../evil.php'],
            'remontée au début' => ['../evil.php'],
            'segment point' => ['app/./x.php'],
            'segment vide' => ['app//x.php'],
            'antislash' => ['app\\..\\evil.php'],
            'antislash simple' => ['app\\x.php'],
            'absolu' => ['/etc/cron.d/evil'],
            'lecteur Windows' => ['C:/Windows/evil.php'],
            'lecteur sans slash' => ['C:evil.php'],
        ];
    }

    #[DataProvider('nomsDangereux')]
    public function test_les_chemins_dangereux_sont_refuses_sans_rien_ecrire(string $nom): void
    {
        $zip = $this->creerZip($this->contenuRelease() + [$nom => 'x']);
        $sortie = $this->destination();

        try {
            (new Archive)->extraire($zip, $sortie);
            $this->fail("Le chemin « {$nom} » aurait dû être refusé.");
        } catch (ArchiveRefusee) {
            // attendu
        }

        // Rien n'a été extrait (validation complète avant écriture), et rien n'est sorti du dossier.
        $this->assertSame([], $this->tousLesFichiers($sortie));
        $this->assertFileDoesNotExist(dirname($sortie).'/evil.php');
        $this->assertFileDoesNotExist(dirname($sortie, 2).'/evil.php');
    }

    public function test_un_lien_symbolique_est_refuse(): void
    {
        $zip = $this->creerZip($this->contenuRelease() + ['app/lien' => '/etc/passwd'], ['app/lien' => 0120777]);

        $this->expectException(ArchiveRefusee::class);
        $this->expectExceptionMessage('Lien symbolique');

        (new Archive)->extraire($zip, $this->destination());
    }

    public function test_un_fichier_special_est_refuse(): void
    {
        $zip = $this->creerZip($this->contenuRelease() + ['app/tuyau' => ''], ['app/tuyau' => 0010644]);

        $this->expectException(ArchiveRefusee::class);

        (new Archive)->extraire($zip, $this->destination());
    }

    /** @return array<string, array{string}> */
    public static function fichiersSensibles(): array
    {
        return [
            'env' => ['.env'],
            'env production' => ['.env.production'],
            'git' => ['.git/config'],
            'base sqlite' => ['database/database.sqlite'],
            'sqlite ailleurs' => ['app/donnees.sqlite3'],
        ];
    }

    #[DataProvider('fichiersSensibles')]
    public function test_les_fichiers_sensibles_dans_l_archive_la_font_refuser(string $nom): void
    {
        $zip = $this->creerZip($this->contenuRelease() + [$nom => 'secret']);

        $this->expectException(ArchiveRefusee::class);
        $this->expectExceptionMessage('sensible');

        (new Archive)->extraire($zip, $this->destination());
    }

    public function test_les_chemins_proteges_et_les_elements_hors_code_sont_ignores(): void
    {
        $zip = $this->creerZip($this->contenuRelease() + [
            'storage/app/donnees.txt' => 'x',
            'bootstrap/cache/packages.php' => 'x',
            'bootstrap/app.php' => '<?php // bootstrap',
            'public/storage/lien.txt' => 'x',
            'public/hot' => 'http://localhost:5173',
            'bundles/pirate/bundle.json' => '{}',
            'README.md' => 'lisez-moi',
            'tests/ExempleTest.php' => 'x',
            'node_modules/x/index.js' => 'x',
        ]);
        $sortie = $this->destination();

        $unites = (new Archive)->extraire($zip, $sortie);

        $fichiers = $this->tousLesFichiers($sortie);
        $this->assertContains('bootstrap/app.php', $fichiers);
        foreach (['storage/app/donnees.txt', 'bootstrap/cache/packages.php', 'public/storage/lien.txt', 'public/hot', 'bundles/pirate/bundle.json', 'README.md', 'tests/ExempleTest.php', 'node_modules/x/index.js'] as $ignore) {
            $this->assertNotContains($ignore, $fichiers, $ignore);
        }
        // `bootstrap` et `public` sont échangés enfant par enfant : jamais leur dossier entier.
        $this->assertContains('bootstrap/app.php', $unites);
        $this->assertNotContains('bootstrap', $unites);
        $this->assertNotContains('public', $unites);
        $this->assertNotContains('database', $unites);
    }

    public function test_un_fichier_indispensable_absent_fait_refuser_l_archive(): void
    {
        $contenu = $this->contenuRelease();
        unset($contenu['vendor/autoload.php']);

        $this->expectException(ArchiveRefusee::class);
        $this->expectExceptionMessage('vendor/autoload.php');

        (new Archive)->extraire($this->creerZip($contenu), $this->destination());
    }

    public function test_les_plafonds_de_taille_et_de_nombre_d_entrees(): void
    {
        $zip = $this->creerZip($this->contenuRelease());

        try {
            (new Archive(entreesMax: 3))->extraire($zip, $this->destination());
            $this->fail('Trop d\'entrées.');
        } catch (ArchiveRefusee $e) {
            $this->assertStringContainsString('entrées', $e->getMessage());
        }

        $gros = $this->creerZip($this->contenuRelease() + ['app/gros.bin' => str_repeat('A', 5000)]);

        try {
            (new Archive(tailleEntreeMax: 4000))->extraire($gros, $this->destination());
            $this->fail('Entrée trop grosse.');
        } catch (ArchiveRefusee $e) {
            $this->assertStringContainsString('taille', $e->getMessage());
        }

        try {
            (new Archive(tailleTotaleMax: 4000))->extraire($gros, $this->destination());
            $this->fail('Total trop gros.');
        } catch (ArchiveRefusee $e) {
            $this->assertStringContainsString('taille', $e->getMessage());
        }
    }

    public function test_un_fichier_qui_n_est_pas_une_archive_est_refuse(): void
    {
        $faux = $this->dossierTemporaire().'/faux.zip';
        file_put_contents($faux, 'ceci n\'est pas un zip');

        $this->expectException(ArchiveRefusee::class);

        (new Archive)->extraire($faux, $this->destination());
    }

    public function test_la_version_du_code_est_lue_dans_la_configuration_livree(): void
    {
        $dossier = $this->destination();
        File::ensureDirectoryExists($dossier.'/config');
        file_put_contents($dossier.'/config/kintai.php', "<?php\nreturn ['version' => '3.4.5-beta.1'];");

        $this->assertSame('3.4.5-beta.1', (new Archive)->versionDuCode($dossier));
        $this->assertNull((new Archive)->versionDuCode($dossier.'/absent'));
    }
}
