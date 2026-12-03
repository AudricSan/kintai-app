<?php

declare(strict_types=1);

namespace Tests\Feature\Maj;

use App\Licence\ReglagesCentraux;
use App\Maj\Archive;
use App\Maj\MajEchouee;
use App\Maj\MajRefusee;
use App\Maj\Release;
use App\Maj\ResultatCommande;
use App\Maj\SauvegardeBase;
use App\Maj\SauvegardeSqlite;
use App\Maj\StatutMaj;
use App\Maj\Updater;
use App\Maj\VerificateurSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Concerns\ExecuteurFictif;
use Tests\Concerns\FabriqueArchives;
use Tests\Concerns\MaintenanceFictive;
use Tests\Concerns\SigneReleases;
use Tests\TestCase;

/**
 * Pipeline complet de mise à jour sur une fausse application (dossier temporaire) : signature, extraction,
 * maintenance, sauvegarde, échange, migrations en sous-processus (simulé) et retour arrière.
 */
final class UpdaterTest extends TestCase
{
    use FabriqueArchives;
    use RefreshDatabase;
    use SigneReleases;

    private const ARCHIVE = 'https://github.com/acme/kintai/releases/download/v1.1.0/Kintai-1.1.0.zip';

    private const SIGNATURE = self::ARCHIVE.'.sig';

    private string $racine;

    private MaintenanceFictive $maintenance;

    protected function setUp(): void
    {
        parent::setUp();

        config(['kintai.mode' => 'selfhosted', 'kintai.version' => '1.0.0']);

        $this->racine = $this->dossierTemporaire('racine');
        $this->maintenance = new MaintenanceFictive;
        $this->fausseApplication();
    }

    /** Application installée en 1.0.0, avec ses données locales (à ne jamais toucher). */
    private function fausseApplication(): void
    {
        $fichiers = [
            'artisan' => '<?php // artisan 1.0.0',
            'composer.json' => '{"ancien":true}',
            'app/Ancien.php' => '<?php // ancien',
            'config/kintai.php' => "<?php\nreturn ['version' => '1.0.0'];\n",
            'vendor/autoload.php' => '<?php // vendor 1.0.0',
            'public/index.php' => '<?php // front 1.0.0',
            'public/build/manifest.json' => '{"ancien":1}',
            'public/storage/photo.jpg' => 'photo-locale',
            'database/migrations/2026_01_01_000000_ancienne.php' => '<?php // ancienne migration',
            'database/database.sqlite' => 'base-centrale-v1',
            'bootstrap/app.php' => '<?php // bootstrap 1.0.0',
            'bootstrap/cache/packages.php' => '<?php // cache périmé',
            '.env' => 'APP_KEY=secret-local',
            'storage/app/donnees.txt' => 'donnees-locales',
            'storage/bundles/exemple/bundle.json' => '{}',
        ];

        foreach ($fichiers as $chemin => $contenu) {
            File::ensureDirectoryExists(dirname($this->racine.'/'.$chemin));
            file_put_contents($this->racine.'/'.$chemin, $contenu);
        }
    }

    /** @return array<string, string> chemin relatif => empreinte, hors du dossier de mise à jour */
    private function empreintes(): array
    {
        $liste = [];

        foreach (File::allFiles($this->racine, true) as $fichier) {
            $relatif = str_replace('\\', '/', substr($fichier->getPathname(), strlen($this->racine) + 1));

            // Les caches de démarrage sont régénérés par Laravel : ils ne comptent pas dans la comparaison.
            if (! str_starts_with($relatif, 'storage/app/maj/') && ! str_starts_with($relatif, 'bootstrap/cache/')) {
                $liste[$relatif] = (string) sha1_file($fichier->getPathname());
            }
        }

        ksort($liste);

        return $liste;
    }

    /**
     * @param  array<string, string>|null  $contenu  contenu de l'archive (par défaut une release 1.1.0 valide)
     */
    private function servir(?array $contenu = null, ?string $cle = null, ?string $signatureForcee = null, string $version = '1.1.0'): Release
    {
        $zip = $this->creerZip($contenu ?? $this->contenuRelease($version));
        $octets = (string) file_get_contents($zip);
        $signature = $signatureForcee ?? $this->signerRelease($version, hash('sha256', $octets));

        Http::swap(new Factory);
        Http::fake([self::ARCHIVE => Http::response($octets, 200), self::SIGNATURE => Http::response($signature, 200)]);

        return new Release($version, 'v'.$version, '', self::ARCHIVE, self::SIGNATURE);
    }

    private function updater(?ExecuteurFictif $executeur = null, ?SauvegardeBase $sauvegarde = null, ?VerificateurSignature $verificateur = null): Updater
    {
        return new Updater(
            $this->racine,
            $verificateur ?? $this->verificateurDeTest(),
            new Archive,
            $sauvegarde ?? new SauvegardeSqlite([$this->racine.'/database/database.sqlite']),
            $executeur ?? new ExecuteurFictif,
            $this->maintenance,
            new StatutMaj(new ReglagesCentraux),
        );
    }

    /** @return array<string, mixed>|null */
    private function statut(): ?array
    {
        return (new StatutMaj(new ReglagesCentraux))->lire();
    }

    public function test_une_mise_a_jour_valide_remplace_le_code_et_preserve_les_donnees_locales(): void
    {
        $release = $this->servir();
        $executeur = new ExecuteurFictif;

        $this->updater($executeur)->appliquer($release);

        // Code remplacé.
        $this->assertFileExists($this->racine.'/app/Nouveau.php');
        $this->assertFileDoesNotExist($this->racine.'/app/Ancien.php');
        $this->assertStringContainsString("'1.1.0'", (string) file_get_contents($this->racine.'/config/kintai.php'));
        $this->assertSame("<?php // front 1.1.0\n", file_get_contents($this->racine.'/public/index.php'));
        // Données locales intactes.
        $this->assertSame('APP_KEY=secret-local', file_get_contents($this->racine.'/.env'));
        $this->assertSame('donnees-locales', file_get_contents($this->racine.'/storage/app/donnees.txt'));
        $this->assertSame('{}', file_get_contents($this->racine.'/storage/bundles/exemple/bundle.json'));
        $this->assertSame('photo-locale', file_get_contents($this->racine.'/public/storage/photo.jpg'));
        $this->assertSame('base-centrale-v1', file_get_contents($this->racine.'/database/database.sqlite'));
        $this->assertSame('<?php // bootstrap 1.0.0', file_get_contents($this->racine.'/bootstrap/app.php'));
        // Cache de démarrage périmé supprimé.
        $this->assertFileDoesNotExist($this->racine.'/bootstrap/cache/packages.php');
        // Maintenance puis levée ; migrations dans l'ordre, dans la racine.
        $this->assertSame(['down', 'up'], $this->maintenance->historique);
        $this->assertSame(['-v'], array_map(fn (array $a): string => implode(' ', array_slice($a['commande'], 1)), array_slice($executeur->appels, 0, 1)));
        $this->assertSame(['migrate --force --no-interaction', 'kintai:tenants:migrate', 'queue:restart'], $executeur->commandesArtisan());
        foreach ($executeur->appels as $appel) {
            $this->assertSame($this->racine, $appel['dossier']);
        }
        // L'ancienne version et les bases sont gardées pour une restauration manuelle.
        $sauvegardes = glob($this->racine.'/storage/app/maj/[0-9]*-1.1.0');
        $this->assertCount(1, $sauvegardes ?: []);
        $this->assertFileExists(($sauvegardes ?: [''])[0].'/ancien/app/Ancien.php');
        $this->assertFileExists(($sauvegardes ?: [''])[0].'/bases/manifeste.json');
        $this->assertFileDoesNotExist(($sauvegardes ?: [''])[0].'/archive.zip');
        // État lisible.
        $statut = $this->statut();
        $this->assertSame(StatutMaj::REUSSIE, $statut['etat'] ?? null);
        $this->assertSame('1.1.0', $statut['version'] ?? null);
    }

    public function test_un_echec_du_redemarrage_des_workers_n_annule_pas_la_mise_a_jour(): void
    {
        $executeur = new ExecuteurFictif(fn (array $c): ?ResultatCommande => ($c[2] ?? '') === 'queue:restart' ? new ResultatCommande(1, 'cache indisponible') : null);

        $this->updater($executeur)->appliquer($this->servir());

        $this->assertFileExists($this->racine.'/app/Nouveau.php');
        $this->assertSame(StatutMaj::REUSSIE, $this->statut()['etat'] ?? null);
        $this->assertSame(['down', 'up'], $this->maintenance->historique);
    }

    public function test_une_signature_invalide_ne_touche_a_rien_et_n_extrait_rien(): void
    {
        $avant = $this->empreintes();
        $release = $this->servir(signatureForcee: base64_encode(random_bytes(64)));
        $executeur = new ExecuteurFictif;

        try {
            $this->updater($executeur)->appliquer($release);
            $this->fail('La signature invalide aurait dû refuser la mise à jour.');
        } catch (MajRefusee $e) {
            $this->assertStringContainsString('Signature', $e->getMessage());
        }

        $this->assertSame($avant, $this->empreintes());
        $this->assertSame([], $this->maintenance->historique);
        $this->assertSame([], $executeur->commandesArtisan());
        // Le dossier de travail (avec l'archive non signée) est supprimé : rien n'a été extrait.
        $this->assertSame([], glob($this->racine.'/storage/app/maj/[0-9]*') ?: []);
        $this->assertSame(StatutMaj::REFUSEE, $this->statut()['etat'] ?? null);
    }

    public function test_une_archive_modifiee_apres_signature_est_refusee(): void
    {
        $avant = $this->empreintes();
        $release = $this->servir();
        // Le serveur de téléchargement sert une autre archive que celle qui a été signée.
        $autre = $this->creerZip($this->contenuRelease('1.1.0') + ['app/Porte.php' => '<?php // porte dérobée']);
        Http::swap(new Factory);
        Http::fake([self::ARCHIVE => Http::response((string) file_get_contents($autre), 200), self::SIGNATURE => Http::response($this->signerRelease('1.1.0', hash('sha256', (string) file_get_contents($this->creerZip($this->contenuRelease('1.1.0'))))), 200)]);

        $this->expectException(MajRefusee::class);

        try {
            $this->updater()->appliquer($release);
        } finally {
            $this->assertSame($avant, $this->empreintes());
            $this->assertFileDoesNotExist($this->racine.'/app/Porte.php');
        }
    }

    public function test_une_signature_d_une_autre_cle_est_refusee(): void
    {
        $avant = $this->empreintes();
        $autre = sodium_crypto_sign_keypair();
        $zip = $this->creerZip($this->contenuRelease());
        $octets = (string) file_get_contents($zip);
        $signature = base64_encode(sodium_crypto_sign_detached(VerificateurSignature::message('1.1.0', hash('sha256', $octets)), sodium_crypto_sign_secretkey($autre)));
        $release = $this->servir(signatureForcee: $signature);

        $this->expectException(MajRefusee::class);

        try {
            $this->updater()->appliquer($release);
        } finally {
            $this->assertSame($avant, $this->empreintes());
        }
    }

    public function test_une_archive_signee_mais_piegee_est_refusee_sans_rien_ecrire_hors_du_dossier(): void
    {
        $avant = $this->empreintes();
        $release = $this->servir($this->contenuRelease() + ['app/../../evil.php' => '<?php // zip-slip']);

        try {
            $this->updater()->appliquer($release);
            $this->fail('Le zip-slip aurait dû être refusé, même signé.');
        } catch (MajRefusee) {
            // attendu
        }

        $this->assertSame($avant, $this->empreintes());
        $this->assertFileDoesNotExist(dirname($this->racine).'/evil.php');
        $this->assertSame([], $this->maintenance->historique);
    }

    public function test_une_archive_signee_avec_un_env_est_refusee(): void
    {
        $avant = $this->empreintes();
        $release = $this->servir($this->contenuRelease() + ['.env' => 'APP_KEY=pirate']);

        try {
            $this->updater()->appliquer($release);
            $this->fail('Un .env dans l\'archive aurait dû la faire refuser.');
        } catch (MajRefusee) {
            // attendu
        }

        $this->assertSame($avant, $this->empreintes());
    }

    public function test_la_version_du_code_livre_doit_etre_celle_de_la_release(): void
    {
        $avant = $this->empreintes();
        // Archive signée pour « 1.1.0 » mais dont le code dit 9.9.9.
        $release = $this->servir($this->contenuRelease('9.9.9'));

        $this->expectException(MajRefusee::class);
        $this->expectExceptionMessage('version');

        try {
            $this->updater()->appliquer($release);
        } finally {
            $this->assertSame($avant, $this->empreintes());
        }
    }

    public function test_pas_de_retrogradation_meme_signee(): void
    {
        $release = $this->servir(version: '1.0.0');
        Http::swap(new Factory);
        Http::fake();

        try {
            $this->updater()->appliquer($release);
            $this->fail('Une version non plus récente aurait dû être refusée.');
        } catch (MajRefusee $e) {
            $this->assertStringContainsString('plus récente', $e->getMessage());
        }

        Http::assertNothingSent();
        $this->assertSame([], $this->maintenance->historique);
    }

    public function test_sans_cle_publique_embarquee_rien_ne_s_installe(): void
    {
        $release = $this->servir();
        Http::assertNothingSent();

        $this->expectException(MajRefusee::class);
        $this->expectExceptionMessage('clé publique');

        $this->updater(verificateur: new VerificateurSignature(''))->appliquer($release);
    }

    public function test_en_saas_la_mise_a_jour_par_l_application_est_refusee(): void
    {
        config(['kintai.mode' => 'saas']);

        $this->expectException(MajRefusee::class);
        $this->expectExceptionMessage('auto-hébergé');

        $this->updater()->appliquer($this->servir());
    }

    public function test_php_inexecutable_ou_sauvegarde_impossible_refuse_avant_toute_modification(): void
    {
        $avant = $this->empreintes();
        $release = $this->servir();

        try {
            $this->updater(new ExecuteurFictif(fn (array $c): ?ResultatCommande => $c[1] === '-v' ? new ResultatCommande(127, 'introuvable') : null))->appliquer($release);
            $this->fail('PHP inexécutable.');
        } catch (MajRefusee $e) {
            $this->assertStringContainsString('PHP', $e->getMessage());
        }

        $sansBase = new SauvegardeSqlite([$this->racine.'/database/absente.sqlite']);

        try {
            $this->updater(sauvegarde: $sansBase)->appliquer($release);
            $this->fail('Base illisible.');
        } catch (MajRefusee $e) {
            $this->assertStringContainsString('illisible', $e->getMessage());
        }

        $this->assertSame($avant, $this->empreintes());
        $this->assertSame([], $this->maintenance->historique);
    }

    public function test_un_echec_de_migration_restaure_le_code_et_les_bases_et_leve_la_maintenance(): void
    {
        $avant = $this->empreintes();
        $release = $this->servir();
        // La migration « modifie » la base puis échoue.
        $executeur = new ExecuteurFictif(function (array $c): ?ResultatCommande {
            if (($c[2] ?? '') === 'migrate') {
                file_put_contents($this->racine.'/database/database.sqlite', 'base-corrompue-par-la-migration');

                return new ResultatCommande(1, 'SQLSTATE[HY000]: erreur');
            }

            return null;
        });

        try {
            $this->updater($executeur)->appliquer($release);
            $this->fail('La migration en échec aurait dû faire échouer la mise à jour.');
        } catch (MajEchouee $e) {
            $this->assertTrue($e->retourArriereComplet);
            $this->assertStringContainsString('Retour arrière effectué', $e->getMessage());
        }

        // L'application est exactement revenue à son état d'avant (code, base, données locales).
        $this->assertSame($avant, $this->empreintes());
        $this->assertFileDoesNotExist($this->racine.'/app/Nouveau.php');
        $this->assertSame('base-centrale-v1', file_get_contents($this->racine.'/database/database.sqlite'));
        $this->assertSame(['down', 'up'], $this->maintenance->historique);
        $this->assertFalse($this->maintenance->active);

        $statut = $this->statut();
        $this->assertSame(StatutMaj::ECHOUEE, $statut['etat'] ?? null);
        $this->assertTrue($statut['retour_arriere_complet'] ?? false);
    }

    public function test_un_echec_de_la_migration_des_organisations_restaure_aussi(): void
    {
        $avant = $this->empreintes();
        $executeur = new ExecuteurFictif(fn (array $c): ?ResultatCommande => ($c[2] ?? '') === 'kintai:tenants:migrate' ? new ResultatCommande(1, 'ÉCHEC alpha') : null);

        $this->expectException(MajEchouee::class);

        try {
            $this->updater($executeur)->appliquer($this->servir());
        } finally {
            $this->assertSame($avant, $this->empreintes());
            $this->assertFalse($this->maintenance->active);
        }
    }

    public function test_un_echec_de_sauvegarde_ne_remplace_rien(): void
    {
        $avant = $this->empreintes();
        $sauvegarde = new class implements SauvegardeBase
        {
            public bool $restauree = false;

            public function verifier(): void {}

            public function sauvegarder(string $dossier): void
            {
                throw new RuntimeException('disque plein');
            }

            public function restaurer(string $dossier): void
            {
                $this->restauree = true;
            }
        };

        try {
            $this->updater(sauvegarde: $sauvegarde)->appliquer($this->servir());
            $this->fail('La sauvegarde en échec aurait dû arrêter la mise à jour.');
        } catch (MajEchouee $e) {
            $this->assertStringContainsString('disque plein', $e->getMessage());
        }

        $this->assertSame($avant, $this->empreintes());
        // Les migrations n'ayant pas commencé, les bases n'ont pas à être restaurées.
        $this->assertFalse($sauvegarde->restauree);
        $this->assertFalse($this->maintenance->active);
    }

    public function test_un_retour_arriere_incomplet_garde_le_site_en_maintenance_et_le_dit(): void
    {
        $sauvegarde = new class implements SauvegardeBase
        {
            public function verifier(): void {}

            public function sauvegarder(string $dossier): void {}

            public function restaurer(string $dossier): void
            {
                throw new RuntimeException('restauration impossible');
            }
        };
        $executeur = new ExecuteurFictif(fn (array $c): ?ResultatCommande => ($c[2] ?? '') === 'migrate' ? new ResultatCommande(1, 'échec') : null);

        try {
            $this->updater($executeur, $sauvegarde)->appliquer($this->servir());
            $this->fail('Échec attendu.');
        } catch (MajEchouee $e) {
            $this->assertFalse($e->retourArriereComplet);
            $this->assertStringContainsString('INCOMPLET', $e->getMessage());
        }

        $this->assertTrue($this->maintenance->active);
        $this->assertSame(['down'], $this->maintenance->historique);
        $this->assertFalse($this->statut()['retour_arriere_complet'] ?? true);
    }

    public function test_deux_mises_a_jour_ne_se_chevauchent_pas(): void
    {
        File::ensureDirectoryExists($this->racine.'/storage/app/maj');
        $verrou = fopen($this->racine.'/storage/app/maj/verrou', 'c');
        $this->assertNotFalse($verrou);
        $this->assertTrue(flock($verrou, LOCK_EX | LOCK_NB));

        try {
            $this->updater()->appliquer($this->servir());
            $this->fail('Le verrou aurait dû refuser la seconde mise à jour.');
        } catch (MajRefusee $e) {
            $this->assertStringContainsString('déjà en cours', $e->getMessage());
        } finally {
            flock($verrou, LOCK_UN);
            fclose($verrou);
        }

        // Le verrou est bien relâché ensuite.
        $this->updater()->appliquer($this->servir());
        $this->assertFileExists($this->racine.'/app/Nouveau.php');
    }

    public function test_seules_les_dernieres_sauvegardes_sont_conservees(): void
    {
        foreach (['20260101000000-0.5.0', '20260201000000-0.6.0', '20260301000000-0.7.0'] as $ancienne) {
            File::ensureDirectoryExists($this->racine.'/storage/app/maj/'.$ancienne.'/ancien');
        }

        $this->updater()->appliquer($this->servir(), conserver: 2);

        $restantes = array_map('basename', glob($this->racine.'/storage/app/maj/[0-9]*-*') ?: []);
        sort($restantes);
        $this->assertCount(2, $restantes);
        $this->assertStringEndsWith('-1.1.0', $restantes[1]);
        $this->assertSame('20260301000000-0.7.0', $restantes[0]);
    }
}
