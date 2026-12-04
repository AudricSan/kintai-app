<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use Kintai\Contract\ContractVersion;
use Tests\Concerns\ChargeBundles;
use Tests\TestCase;

/** Révision 5 du contrat : service de calcul du coût, ajout compatible sans effet sur un bundle qui ne l'utilise pas. */
final class Revision5Test extends TestCase
{
    use ChargeBundles;

    public function test_la_revision_courante_est_la_6(): void
    {
        $this->assertSame(6, ContractVersion::REVISION);
        $this->assertSame(1, ContractVersion::COURANTE);
    }

    public function test_un_bundle_exigeant_la_revision_5_est_charge(): void
    {
        $this->autoriser('cinq');
        $resultat = $this->app->make(BundleLoader::class)->chargerUn($this->creerBundle('cinq', ['contrat_revision' => 5]));

        $this->assertSame(Etat::Charge, $resultat->etat);
    }

    public function test_un_bundle_exigeant_la_revision_7_est_refuse(): void
    {
        $this->autoriser('futur');
        $resultat = $this->app->make(BundleLoader::class)->chargerUn($this->creerBundle('futur', ['contrat_revision' => 7]));

        $this->assertSame(Etat::Invalide, $resultat->etat);
        $this->assertStringContainsString('Révision 7', (string) $resultat->raison);
        $this->assertStringContainsString('maximum : 6', (string) $resultat->raison);
    }
}
