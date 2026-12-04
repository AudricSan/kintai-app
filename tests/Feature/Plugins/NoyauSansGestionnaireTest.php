<?php

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Le gestionnaire de bundles est un paquet optionnel : le noyau ne le référence nulle part. */
final class NoyauSansGestionnaireTest extends TestCase
{
    public function test_aucun_code_du_noyau_ne_reference_le_gestionnaire(): void
    {
        $fichiers = Finder::create()->files()->name('*.php')->in([base_path('app'), base_path('src'), base_path('bootstrap'), base_path('config'), base_path('routes')]);

        foreach ($fichiers as $fichier) {
            $this->assertStringNotContainsString('BundleManager', $fichier->getContents(), $fichier->getPathname());
        }
    }

    public function test_le_contrat_du_noyau_ne_depend_que_de_php(): void
    {
        foreach (Finder::create()->files()->name('*.php')->in(base_path('src/Contract')) as $fichier) {
            $this->assertDoesNotMatchRegularExpression('/^use (App|Illuminate)\\\\/m', $fichier->getContents(), $fichier->getPathname());
        }
    }

    public function test_le_bundle_d_exemple_n_importe_rien_de_l_application(): void
    {
        foreach (Finder::create()->files()->name('*.php')->in(base_path('bundles-exemple')) as $fichier) {
            $this->assertDoesNotMatchRegularExpression('/^use App\\\\/m', $fichier->getContents(), $fichier->getPathname());
        }
    }

    public function test_les_bundles_d_exemple_et_de_test_r4_ne_referencent_jamais_l_application(): void
    {
        // Aucun `use App\`, ni nom complet `\App\...` ou `App\...` : ils passent par le contrat (révision 4 comprise).
        $dossiers = [base_path('bundles-exemple'), base_path('tests/fixtures/bundles/r4-test')];

        foreach (Finder::create()->files()->name('*.php')->in($dossiers) as $fichier) {
            $this->assertDoesNotMatchRegularExpression('/(?<![A-Za-z0-9_])App\\\\/', $fichier->getContents(), $fichier->getPathname());
        }
    }

    public function test_composer_json_ne_requiert_pas_le_gestionnaire_en_dur(): void
    {
        $composer = (array) json_decode((string) file_get_contents(base_path('composer.json')), true);

        $this->assertArrayNotHasKey('kintai/bundle-manager', (array) ($composer['require'] ?? []));
    }
}
