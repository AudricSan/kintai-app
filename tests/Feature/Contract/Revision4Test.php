<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use Kintai\Contract\ContractVersion;
use Tests\Concerns\ChargeBundleR4;
use Tests\Concerns\ChargeBundles;
use Tests\TestCase;

/** Révision 4 du contrat : ajouts optionnels, jamais d'effet sur un bundle qui ne les déclare pas. */
final class Revision4Test extends TestCase
{
    use ChargeBundleR4;
    use ChargeBundles;

    public function test_la_revision_courante_est_la_4(): void
    {
        $this->assertSame(4, ContractVersion::REVISION);
        $this->assertSame(1, ContractVersion::COURANTE);
    }

    public function test_un_bundle_sans_declaration_r4_n_est_pas_affecte(): void
    {
        $charge = $this->chargerExemple();

        $this->assertSame(Etat::Charge, $charge->etat);
        $this->assertNotNull($charge->bundle);
        $this->assertSame([], $charge->bundle->typesNotification());
        $this->assertSame([], $charge->declarations['notifications']);
    }

    public function test_un_bundle_exigeant_la_revision_5_est_refuse(): void
    {
        $this->autoriser('futur');
        $resultat = $this->app->make(BundleLoader::class)->chargerUn($this->creerBundle('futur', ['contrat_revision' => 5]));

        $this->assertSame(Etat::Invalide, $resultat->etat);
        $this->assertStringContainsString('Révision 5', (string) $resultat->raison);
        $this->assertStringContainsString('maximum : 4', (string) $resultat->raison);
    }

    public function test_le_bundle_de_la_revision_4_se_charge(): void
    {
        $charge = $this->chargerBundleR4();

        $this->assertSame(Etat::Charge, $charge->etat);
        $this->assertCount(1, $charge->declarations['notifications']);
    }

    public function test_un_type_de_notification_sans_contrat_revision_4_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('sans-rev4');
        $corps = 'public function typesNotification(): array { return [new class implements \\Kintai\\Contract\\Notifications\\TypeDeNotification { public function cle(): string { return "avis"; } public function libelle(): string { return "x"; } }]; }';
        $resultat = $this->app->make(BundleLoader::class)->chargerUn($this->creerBundle('sans-rev4', ['contrat_revision' => 3], corps: $corps));

        $this->assertSame(Etat::EnErreur, $resultat->etat);
        $this->assertStringContainsString('contrat_revision', (string) $resultat->raison);
    }

    public function test_un_type_de_notification_invalide_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('r4-casse');
        $dossier = $this->creerBundle('r4-casse', ['contrat_revision' => 4], corps: 'public function typesNotification(): array { return [new \\stdClass]; }');

        $this->assertSame(Etat::EnErreur, $this->app->make(BundleLoader::class)->chargerUn($dossier)->etat);
    }

    public function test_une_cle_de_type_de_notification_en_double_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('r4-double');
        $type = 'new class implements \\Kintai\\Contract\\Notifications\\TypeDeNotification { public function cle(): string { return "avis"; } public function libelle(): string { return "x"; } }';
        $dossier = $this->creerBundle('r4-double', ['contrat_revision' => 4], corps: "public function typesNotification(): array { return [{$type}, {$type}]; }");

        $this->assertSame(Etat::EnErreur, $this->app->make(BundleLoader::class)->chargerUn($dossier)->etat);
    }
}
