<?php

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use App\Plugins\LoadedBundle;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Kintai\Contract\Bundle;
use Tests\Concerns\ChargeBundles;
use Tests\TestCase;

/** Chargement au démarrage : tout échec est isolé, journalisé, et n'empêche pas l'application de répondre. */
final class BundleLoaderTest extends TestCase
{
    use ChargeBundles;

    private function charger(string $dossier): LoadedBundle
    {
        return $this->app->make(BundleLoader::class)->chargerUn($dossier);
    }

    public function test_le_bundle_d_exemple_se_charge(): void
    {
        $resultat = $this->chargerExemple();

        $this->assertSame(Etat::Charge, $resultat->etat);
        $this->assertInstanceOf(Bundle::class, $resultat->bundle);
        $this->assertSame($resultat, $this->app->make(BundleLoader::class)->charge('exemple'));
    }

    public function test_sans_bundle_l_application_demarre(): void
    {
        $this->assertSame([], $this->app->make(BundleLoader::class)->tous());
        $this->get('/up')->assertOk();
    }

    public function test_le_vrai_chemin_de_demarrage_lit_le_dossier_configure(): void
    {
        $dossier = dirname($this->creerBundle('lu-au-demarrage'));
        putenv('KINTAI_BUNDLES_PATH='.$dossier);
        $_ENV['KINTAI_BUNDLES_PATH'] = $dossier;

        try {
            $this->refreshApplication();
            $charge = $this->app->make(BundleLoader::class)->charge('lu-au-demarrage');
            $this->assertNotNull($charge);
            $this->assertSame(Etat::Charge, $charge->etat);
        } finally {
            putenv('KINTAI_BUNDLES_PATH=');
            $_ENV['KINTAI_BUNDLES_PATH'] = '';
        }
    }

    public function test_un_json_invalide_desactive_le_bundle_avec_un_avertissement(): void
    {
        $journal = Log::spy();
        $dossier = $this->creerBundle('casse');
        File::put($dossier.'/bundle.json', '{pas du json');

        $resultat = $this->charger($dossier);

        $this->assertSame(Etat::Invalide, $resultat->etat);
        $journal->shouldHaveReceived('warning')->once();
    }

    public function test_un_noyau_trop_ancien_rend_le_bundle_incompatible(): void
    {
        $resultat = $this->charger($this->creerBundle('futur', ['noyau_min' => '99.0.0']));

        $this->assertSame(Etat::Incompatible, $resultat->etat);
        $this->assertNull($resultat->bundle);
    }

    public function test_une_classe_absente_met_le_bundle_en_erreur(): void
    {
        $resultat = $this->charger($this->creerBundle('sans-classe', fichiers: []));

        $this->assertSame(Etat::EnErreur, $resultat->etat);
        $this->assertStringContainsString('introuvable', (string) $resultat->raison);
    }

    public function test_une_classe_qui_n_etend_pas_bundle_met_le_bundle_en_erreur(): void
    {
        $dossier = $this->creerBundle('mauvaise-classe', fichiers: []);
        $manifest = json_decode((string) file_get_contents($dossier.'/bundle.json'), true);
        $espace = rtrim((string) array_key_first($manifest['autoload']), '\\');
        File::ensureDirectoryExists($dossier.'/src');
        File::put($dossier.'/src/TestBundle.php', "<?php\n\nnamespace {$espace};\n\nfinal class TestBundle {}\n");

        $resultat = $this->charger($dossier);

        $this->assertSame(Etat::EnErreur, $resultat->etat);
    }

    public function test_une_erreur_de_syntaxe_met_le_bundle_en_erreur_sans_planter(): void
    {
        $dossier = $this->creerBundle('syntaxe', fichiers: ['src/TestBundle.php' => "<?php\n\nthis is not php {{{\n"]);

        $resultat = $this->charger($dossier);

        $this->assertSame(Etat::EnErreur, $resultat->etat);
        $this->get('/up')->assertOk();
    }

    public function test_un_slug_en_double_est_refuse(): void
    {
        $premier = $this->charger($this->creerBundle('doublon'));
        $second = $this->charger($this->creerBundle('doublon'));

        $this->assertSame(Etat::Charge, $premier->etat);
        $this->assertSame(Etat::Invalide, $second->etat);
    }

    public function test_la_decouverte_parcourt_un_dossier_et_ignore_les_sous_dossiers_sans_manifeste(): void
    {
        $a = dirname($this->creerBundle('alpha-b'));
        File::ensureDirectoryExists($a.'/sans-manifeste');

        $this->app->make(BundleLoader::class)->charger([$a, $a.'/inexistant']);

        $this->assertCount(1, $this->app->make(BundleLoader::class)->tous());
    }
}
