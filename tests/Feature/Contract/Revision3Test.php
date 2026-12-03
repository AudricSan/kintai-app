<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use Kintai\Contract\ContractVersion;
use Tests\Concerns\ChargeBundles;
use Tests\TestCase;

/** Révision 3 du contrat : ajouts optionnels, jamais d'effet sur un bundle qui ne les déclare pas. */
final class Revision3Test extends TestCase
{
    use ChargeBundles;

    public function test_la_revision_courante_est_la_3(): void
    {
        $this->assertSame(3, ContractVersion::REVISION);
        $this->assertSame(1, ContractVersion::COURANTE);
    }

    public function test_un_bundle_sans_declaration_r3_nest_pas_affecte(): void
    {
        $charge = $this->chargerExemple();
        $bundle = $charge->bundle;

        $this->assertSame(Etat::Charge, $charge->etat);
        $this->assertNotNull($bundle);
        $this->assertSame([], $bundle->fournisseursPointages());
        $this->assertSame([], $bundle->fournisseursVentes());
        $this->assertSame([], $bundle->tachesCron());
        $this->assertSame([], $bundle->sectionsProfil());
        $this->assertSame([], $bundle->fonctionsMagasin());

        foreach (['pointages', 'ventes', 'taches', 'profil', 'magasin'] as $cle) {
            $this->assertSame([], $charge->declarations[$cle]);
        }
    }

    public function test_un_bundle_exigeant_la_revision_4_est_refuse(): void
    {
        $this->autoriser('futur');
        $dossier = $this->creerBundle('futur', ['contrat_revision' => 4]);

        $resultat = $this->app->make(BundleLoader::class)->chargerUn($dossier);

        $this->assertSame(Etat::Invalide, $resultat->etat);
        $this->assertStringContainsString('Révision 4', (string) $resultat->raison);
        $this->assertStringContainsString('maximum : 3', (string) $resultat->raison);
    }

    public function test_une_declaration_r3_sans_contrat_revision_3_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('sans-rev');
        $dossier = $this->creerBundle('sans-rev', ['contrat_revision' => 2], corps: 'public function tachesCron(): array { return []; }'."\n".'public function fournisseursPointages(): array { return [new \\stdClass]; }');

        $resultat = $this->app->make(BundleLoader::class)->chargerUn($dossier);

        $this->assertSame(Etat::EnErreur, $resultat->etat);
    }

    public function test_une_declaration_r3_valide_sans_revision_declaree_est_refusee_avec_un_message_clair(): void
    {
        $this->autoriser('sans-rev2');
        $corps = 'public function fournisseursPointages(): array { return [new class implements \\Kintai\\Contract\\Pointage\\FournisseurPointages { public function pointagesDu(int $m, \\Carbon\\CarbonInterface $du, \\Carbon\\CarbonInterface $au): array { return []; } }]; }';
        $dossier = $this->creerBundle('sans-rev2', ['contrat_revision' => 2], corps: $corps);

        $resultat = $this->app->make(BundleLoader::class)->chargerUn($dossier);

        $this->assertSame(Etat::EnErreur, $resultat->etat);
        $this->assertStringContainsString('contrat_revision', (string) $resultat->raison);
    }

    public function test_un_element_invalide_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('r3-casse');
        $dossier = $this->creerBundle('r3-casse', ['contrat_revision' => 3], corps: 'public function tachesCron(): array { return [new \\stdClass]; }');

        $this->assertSame(Etat::EnErreur, $this->app->make(BundleLoader::class)->chargerUn($dossier)->etat);
    }
}
