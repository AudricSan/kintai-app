<?php

declare(strict_types=1);

namespace Tests\Feature\Maj;

use App\Maj\Archive;
use App\Maj\ClePublique;
use App\Maj\ConstructeurArchive;
use App\Maj\Release;
use App\Maj\Signataire;
use App\Maj\VerificateurSignature;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Tests\Concerns\FabriqueArchives;
use Tests\TestCase;
use ZipArchive;

/** Côté publication : l'archive construite est recevable par l'updater, la signature aussi, et le workflow est sûr. */
final class PublicationTest extends TestCase
{
    use FabriqueArchives;

    private function arbre(): string
    {
        $racine = $this->dossierTemporaire('arbre');
        $fichiers = $this->contenuRelease('2.0.0') + [
            'vendor/composer/installed.json' => '{}',
            'vendor/paquet/tests/base.sqlite' => 'donnees',
            'node_modules/x/index.js' => 'x',
            'storage/app/prive.txt' => 'prive',
            'storage/logs/laravel.log' => 'log',
            'bootstrap/app.php' => '<?php // bootstrap',
            'bootstrap/cache/packages.php' => 'cache',
            'public/hot' => 'http://localhost:5173',
            'public/storage/image.png' => 'png',
            'bundles/x/bundle.json' => '{}',
            '.env' => 'APP_KEY=secret',
            '.git/config' => 'x',
            'database/database.sqlite' => 'base',
            'tests/ExempleTest.php' => 'x',
            'README.md' => 'x',
        ];

        foreach ($fichiers as $chemin => $contenu) {
            File::ensureDirectoryExists(dirname($racine.'/'.$chemin));
            file_put_contents($racine.'/'.$chemin, $contenu);
        }

        return $racine;
    }

    public function test_l_archive_construite_est_recevable_par_l_updater_et_sans_donnees_locales(): void
    {
        $racine = $this->arbre();
        $sortie = $this->dossierTemporaire('dist').'/Kintai-2.0.0.zip';

        (new ConstructeurArchive)->construire($racine, $sortie);

        // Aucune exclusion à faire à l'extraction : l'archive ne contient que du code livrable.
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($sortie));
        $noms = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $noms[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();
        sort($noms);

        foreach (['.env', '.git/config', 'storage/app/prive.txt', 'bootstrap/cache/packages.php', 'public/hot', 'public/storage/image.png', 'bundles/x/bundle.json', 'database/database.sqlite', 'vendor/paquet/tests/base.sqlite', 'node_modules/x/index.js', 'tests/ExempleTest.php', 'README.md'] as $interdit) {
            $this->assertNotContains($interdit, $noms, $interdit);
        }
        $this->assertContains('artisan', $noms);
        $this->assertContains('vendor/composer/installed.json', $noms);
        $this->assertContains('public/build/manifest.json', $noms);
        $this->assertContains('bootstrap/app.php', $noms);

        $unites = (new Archive)->extraire($sortie, $this->dossierTemporaire('sortie'));
        $this->assertContains('app', $unites);
        $this->assertContains('bootstrap/app.php', $unites);
    }

    public function test_l_archive_est_deterministe_dans_ses_permissions(): void
    {
        $racine = $this->arbre();
        $sortie = $this->dossierTemporaire('dist').'/Kintai-2.0.0.zip';
        (new ConstructeurArchive)->construire($racine, $sortie);

        $zip = new ZipArchive;
        $zip->open($sortie);
        $systeme = 0;
        $attributs = 0;
        $zip->getExternalAttributesName('artisan', $systeme, $attributs);
        $this->assertSame(0100755, $attributs >> 16);
        $zip->getExternalAttributesName('app/Nouveau.php', $systeme, $attributs);
        $this->assertSame(0100644, $attributs >> 16);
        $zip->close();
    }

    public function test_une_signature_produite_par_le_script_est_acceptee_par_l_updater(): void
    {
        $paire = sodium_crypto_sign_keypair();
        $secrete = base64_encode(sodium_crypto_sign_secretkey($paire));
        $publique = base64_encode(sodium_crypto_sign_publickey($paire));
        $archive = $this->creerZip($this->contenuRelease('2.0.0'));

        $signature = Signataire::signer($archive, '2.0.0', $secrete);

        $this->assertSame($publique, Signataire::clePublique($secrete));
        $this->assertTrue((new VerificateurSignature($publique))->verifier('2.0.0', (string) hash_file('sha256', $archive), $signature));
        $this->assertFalse((new VerificateurSignature($publique))->verifier('2.0.1', (string) hash_file('sha256', $archive), $signature));
    }

    public function test_cle_secrete_ou_archive_invalide_refusees(): void
    {
        $archive = $this->creerZip($this->contenuRelease('2.0.0'));

        foreach (['', 'pas-du-base64!', base64_encode('trop courte')] as $mauvaise) {
            try {
                Signataire::signer($archive, '2.0.0', $mauvaise);
                $this->fail('Clé invalide acceptée.');
            } catch (InvalidArgumentException) {
                // attendu
            }
        }

        $this->expectException(InvalidArgumentException::class);
        Signataire::signer('/absente.zip', '2.0.0', base64_encode(random_bytes(64)));
    }

    public function test_les_scripts_s_executent_de_bout_en_bout(): void
    {
        $racine = base_path();

        $generation = shell_exec('"'.PHP_BINARY.'" '.escapeshellarg($racine.'/scripts/generate-release-keys.php').' 2>&1');
        $this->assertIsString($generation);
        $lignes = array_values(array_filter(array_map('trim', explode("\n", $generation)), fn (string $l): bool => preg_match('#^[A-Za-z0-9+/=]{40,}$#', $l) === 1));
        $this->assertCount(2, $lignes);
        [$publique, $secrete] = $lignes;

        $archive = $this->creerZip($this->contenuRelease('2.0.0'));
        // La clé passe par l'environnement du processus (comme le secret du workflow), jamais par un argument.
        // La paire du test est aléatoire : le sous-processus voit une constante ClePublique vide (préchargée avant l'autoload),
        // sinon le garde-fou rejetterait une clé qui n'est pas celle embarquée dans le dépôt.
        $stub = tempnam(sys_get_temp_dir(), 'cle');
        file_put_contents($stub, '<?php namespace App\Maj; final class ClePublique { public const BASE64 = ""; }'."\n");
        putenv('KINTAI_RELEASE_SIGNING_KEY='.$secrete);
        $sortie = shell_exec('"'.PHP_BINARY.'" -d auto_prepend_file='.escapeshellarg($stub).' '.escapeshellarg($racine.'/scripts/sign-release.php').' '.escapeshellarg($archive).' 2.0.0 2>&1');
        putenv('KINTAI_RELEASE_SIGNING_KEY');
        @unlink($stub);

        $this->assertIsString($sortie);
        $this->assertStringContainsString('Signature écrite', $sortie);
        // La clé secrète n'est jamais affichée.
        $this->assertStringNotContainsString($secrete, $sortie);
        $this->assertTrue((new VerificateurSignature($publique))->verifier('2.0.0', (string) hash_file('sha256', $archive), (string) file_get_contents($archive.'.sig')));

        // Sans clé : refus, aucune signature.
        @unlink($archive.'.sig');
        putenv('KINTAI_RELEASE_SIGNING_KEY');
        $refus = shell_exec('"'.PHP_BINARY.'" '.escapeshellarg($racine.'/scripts/sign-release.php').' '.escapeshellarg($archive).' 2.0.0 2>&1');
        $this->assertStringContainsString('vide ou absente', (string) $refus);
        $this->assertFileDoesNotExist($archive.'.sig');
    }

    public function test_le_script_refuse_une_cle_secrete_qui_n_est_pas_celle_embarquee(): void
    {
        $this->assertNotSame('', ClePublique::BASE64, 'Ce garde-fou ne joue que si une clé publique est embarquée.');

        $archive = $this->creerZip($this->contenuRelease('2.0.0'));
        putenv('KINTAI_RELEASE_SIGNING_KEY='.base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())));
        $sortie = shell_exec('"'.PHP_BINARY.'" '.escapeshellarg(base_path('scripts/sign-release.php')).' '.escapeshellarg($archive).' 2.0.0 2>&1');
        putenv('KINTAI_RELEASE_SIGNING_KEY');

        $this->assertStringContainsString('ne correspond pas', (string) $sortie);
        $this->assertFileDoesNotExist($archive.'.sig');
    }

    public function test_le_script_de_version_lit_la_version_sans_charger_laravel(): void
    {
        // Le workflow l'exécute avant `composer install` : config/kintai.php appelle env(), donc ne peut pas être inclus.
        $sortie = shell_exec('"'.PHP_BINARY.'" '.escapeshellarg(base_path('scripts/release-version.php')).' 2>&1');

        $this->assertSame((string) config('kintai.version'), $sortie);

        $workflow = (string) file_get_contents(base_path('.github/workflows/release.yml'));
        $this->assertStringContainsString('scripts/release-version.php', $workflow);
        $this->assertStringNotContainsString("require 'config/kintai.php'", $workflow);
    }

    public function test_les_workflows_ne_coupent_pas_la_suite_de_tests_au_delai_par_defaut_de_composer(): void
    {
        foreach (['ci.yml', 'release.yml'] as $fichier) {
            $this->assertStringContainsString('COMPOSER_PROCESS_TIMEOUT: 0', (string) file_get_contents(base_path('.github/workflows/'.$fichier)), $fichier);
        }
    }

    public function test_le_workflow_de_release_publie_en_brouillon_et_ne_contient_aucun_secret(): void
    {
        $workflow = (string) file_get_contents(base_path('.github/workflows/release.yml'));

        $this->assertStringContainsString("tags: ['v*']", $workflow);
        $this->assertStringContainsString('workflow_dispatch', $workflow);
        $this->assertStringContainsString('contents: write', $workflow);
        $this->assertStringContainsString('--draft', $workflow);
        $this->assertStringContainsString('secrets.KINTAI_RELEASE_SIGNING_KEY', $workflow);
        $this->assertStringContainsString('composer install --no-dev', $workflow);
        $this->assertStringContainsString('npm run build', $workflow);
        $this->assertStringContainsString('scripts/sign-release.php', $workflow);
        // La clé ne passe que par une variable d'environnement d'étape, jamais interpolée dans une commande ni affichée.
        $this->assertSame(1, substr_count($workflow, 'secrets.'));
        $this->assertDoesNotMatchRegularExpression('/echo[^\n]*SIGNING_KEY/', $workflow);
        // Aucune valeur saisie ou issue de la référence n'est interpolée dans un `run:` (injection de commande).
        foreach (preg_split('/\n\s*-\s+/', $workflow) ?: [] as $etape) {
            if (str_contains($etape, 'run:')) {
                $commandes = (string) substr($etape, (int) strpos($etape, 'run:'));
                $this->assertStringNotContainsString('${{ inputs.', $commandes);
                $this->assertStringNotContainsString('${{ github.ref_name', $commandes);
            }
        }
        // Pas de valeur ressemblant à une clé en dur (base64 long).
        $this->assertDoesNotMatchRegularExpression('#[A-Za-z0-9+/]{60,}={0,2}#', $workflow);
    }

    public function test_les_noms_d_assets_du_workflow_sont_ceux_de_l_updater(): void
    {
        $workflow = (string) file_get_contents(base_path('.github/workflows/release.yml'));

        $this->assertStringContainsString('Kintai-${VERSION}.zip', $workflow);
        $this->assertSame('Kintai-1.2.3.zip', Release::nomArchive('1.2.3'));
        $this->assertSame('Kintai-1.2.3.zip.sig', Release::nomSignature('1.2.3'));
        $this->assertStringContainsString('Kintai-${VERSION}.zip.sig', $workflow);
    }
}
