<?php

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Models\Organization;
use App\Plugins\BundleActivator;
use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Tests\Concerns\ChargeBundles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Un écouteur de bundle est global mais n'agit que sur les organisations où le bundle est actif. */
final class BundleListenersTest extends TenancyTestCase
{
    use ChargeBundles;

    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
    }

    /** Crée un bundle dont l'écouteur note l'organisation courante dans un tableau statique. */
    private function bundleEcouteur(string $slug): string
    {
        $this->autoriser($slug);
        $dossier = $this->creerBundle($slug, corps: "public function ecouteurs(): array { return ['kintai.test.evenement' => [Ecouteur::class], 'Inexistant\\\\Evenement' => [Ecouteur::class]]; }");
        $manifest = json_decode((string) file_get_contents($dossier.'/bundle.json'), true);
        $espace = rtrim((string) array_key_first($manifest['autoload']), '\\');

        File::put($dossier.'/src/Ecouteur.php', "<?php\n\nnamespace {$espace};\n\nfinal class Ecouteur\n{\n    /** @var list<string> */\n    public static array \$vus = [];\n\n    public function handle(string \$message): void\n    {\n        self::\$vus[] = (string) tenant()?->getTenantKey().':'.\$message;\n    }\n}\n");

        $this->assertSame(Etat::Charge, $this->app->make(BundleLoader::class)->chargerUn($dossier)->etat);

        return $espace.'\\Ecouteur';
    }

    public function test_l_ecouteur_n_agit_que_dans_l_organisation_ou_le_bundle_est_actif(): void
    {
        $classe = $this->bundleEcouteur('ecoute');
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'ecoute');

        $this->alpha->run(fn () => Event::dispatch('kintai.test.evenement', ['a']));
        $this->beta->run(fn () => Event::dispatch('kintai.test.evenement', ['b']));
        Event::dispatch('kintai.test.evenement', ['hors organisation']);

        $this->assertSame([$this->alpha->getTenantKey().':a'], $classe::$vus);
    }

    public function test_apres_desactivation_l_ecouteur_se_tait(): void
    {
        $classe = $this->bundleEcouteur('ecoute-fin');
        $activateur = $this->app->make(BundleActivator::class);
        $activateur->activer($this->alpha, 'ecoute-fin');
        $activateur->desactiver($this->alpha, 'ecoute-fin');

        $this->alpha->run(fn () => Event::dispatch('kintai.test.evenement', ['a']));

        $this->assertSame([], $classe::$vus);
    }

    public function test_un_ecouteur_sans_methode_handle_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('ecoute-nul');
        $dossier = $this->creerBundle('ecoute-nul', corps: "public function ecouteurs(): array { return ['x.y' => [\\stdClass::class]]; }");

        $this->assertSame(Etat::EnErreur, $this->app->make(BundleLoader::class)->chargerUn($dossier)->etat);
    }
}
