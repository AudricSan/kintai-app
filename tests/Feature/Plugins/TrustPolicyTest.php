<?php

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use App\Plugins\TrustPolicy;
use Kintai\Contract\Manifest;
use Kintai\Contract\PluginHost;
use Tests\Concerns\ChargeBundles;
use Tests\TestCase;

/** La confiance est décidée par le serveur, jamais par le manifeste. */
final class TrustPolicyTest extends TestCase
{
    use ChargeBundles;

    public function test_auto_heberge_charge_tout_bundle(): void
    {
        config(['kintai.mode' => 'selfhosted']);

        $resultat = $this->app->make(BundleLoader::class)->chargerUn($this->creerBundle('tiers-libre'));

        $this->assertSame(Etat::Charge, $resultat->etat);
        $this->assertSame('tiers', $resultat->niveau);
    }

    public function test_saas_refuse_un_bundle_non_autorise_sans_charger_son_code(): void
    {
        config(['kintai.mode' => 'saas']);
        $dossier = $this->creerBundle('intrus');
        $manifest = json_decode((string) file_get_contents($dossier.'/bundle.json'), true);
        $classe = $manifest['classe'];

        $resultat = $this->app->make(BundleLoader::class)->chargerUn($dossier);

        $this->assertSame(Etat::Refuse, $resultat->etat);
        $this->assertFalse(class_exists($classe, false), 'Le code du bundle refusé ne doit jamais être chargé.');
    }

    public function test_un_bundle_qui_se_declare_officiel_n_est_pas_cru(): void
    {
        config(['kintai.mode' => 'saas', 'kintai.plugins.officiels' => []]);

        $resultat = $this->app->make(BundleLoader::class)->chargerUn($this->creerBundle('menteur', ['confiance' => 'officiel']));

        $this->assertSame(Etat::Refuse, $resultat->etat);
        $this->assertSame('tiers', $resultat->niveau);
    }

    public function test_saas_charge_les_bundles_de_la_liste_blanche(): void
    {
        config(['kintai.mode' => 'saas', 'kintai.plugins.officiels' => ['off'], 'kintai.plugins.valides' => ['val']]);
        $chargeur = $this->app->make(BundleLoader::class);

        $off = $chargeur->chargerUn($this->creerBundle('off', ['confiance' => 'tiers']));
        $val = $chargeur->chargerUn($this->creerBundle('val'));

        $this->assertSame(Etat::Charge, $off->etat);
        $this->assertSame('officiel', $off->niveau);
        $this->assertSame(Etat::Charge, $val->etat);
        $this->assertSame('valide', $val->niveau);
    }

    public function test_l_hote_applique_compatibilite_et_confiance(): void
    {
        config(['kintai.mode' => 'saas']);
        $hote = $this->app->make(PluginHost::class);
        $base = [
            'slug' => 'x-y', 'nom' => 'X', 'version' => '1.0.0', 'noyau_min' => '0.3.0', 'auteur' => 'a',
            'confiance' => 'tiers', 'classe' => 'A\\B', 'autoload' => ['A\\' => 'src'], 'contrat' => 1,
        ];

        $this->assertSame('0.3.0', $hote->versionNoyau());
        $this->assertNotNull($hote->refus(Manifest::fromArray($base)));
        $this->assertNotNull($hote->refus(Manifest::fromArray(['noyau_min' => '9.0.0'] + $base)));

        config(['kintai.plugins.valides' => ['x-y']]);
        $this->assertNull($hote->refus(Manifest::fromArray($base)));
        $this->assertSame('valide', $this->app->make(TrustPolicy::class)->niveau(Manifest::fromArray($base)));
    }
}
