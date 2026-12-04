<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Auth\DroitsMagasinNoyau;
use App\Demandes\ClotureDemandesNoyau;
use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use Kintai\Contract\ContractVersion;
use Kintai\Contract\Demandes\ClotureDemandes;
use Kintai\Contract\Droits\DroitsMagasin;
use Symfony\Component\Finder\Finder;
use Tests\Concerns\ChargeBundles;
use Tests\TestCase;

/** Révision 6 du contrat : ajouts compatibles (échange de shifts, droits par magasin, clôture de demandes). */
final class Revision6Test extends TestCase
{
    use ChargeBundles;

    public function test_la_revision_courante_est_au_moins_la_6(): void
    {
        $this->assertGreaterThanOrEqual(6, ContractVersion::REVISION);
        $this->assertSame(1, ContractVersion::COURANTE);
    }

    public function test_un_bundle_exigeant_la_revision_6_est_charge_et_la_7_refusee(): void
    {
        $this->autoriser('six');
        $this->autoriser('futur');
        $loader = $this->app->make(BundleLoader::class);

        $this->assertSame(Etat::Charge, $loader->chargerUn($this->creerBundle('six', ['contrat_revision' => 6]))->etat);

        $refuse = $loader->chargerUn($this->creerBundle('futur', ['contrat_revision' => 8]));
        $this->assertSame(Etat::Invalide, $refuse->etat);
        $this->assertStringContainsString('maximum : 7', (string) $refuse->raison);
    }

    public function test_les_services_sont_lies_dans_le_conteneur(): void
    {
        $this->assertInstanceOf(DroitsMagasinNoyau::class, $this->app->make(DroitsMagasin::class));
        $this->assertInstanceOf(ClotureDemandesNoyau::class, $this->app->make(ClotureDemandes::class));
    }

    public function test_les_ajouts_de_la_revision_6_ne_referencent_jamais_de_classe_de_l_application(): void
    {
        foreach (Finder::create()->files()->name(['EcritureShifts.php', 'DroitsMagasin.php', 'ClotureDemandes.php', 'ClotureRefusee.php', 'ContractVersion.php'])->in(base_path('src/Contract')) as $fichier) {
            $this->assertDoesNotMatchRegularExpression('/(?<![A-Za-z0-9_])(App|Illuminate)\\\\/', $fichier->getContents(), $fichier->getPathname());
        }
    }
}
