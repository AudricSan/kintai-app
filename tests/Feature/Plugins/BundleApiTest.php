<?php

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Models\User;
use App\Plugins\BundleActivator;
use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use App\Webhooks\Evenements;
use Illuminate\Support\Facades\File;
use Tests\Concerns\AppelleApi;
use Tests\Concerns\ChargeBundles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Révision 2 du contrat : routes API et événements de webhook déclarés par un bundle. */
final class BundleApiTest extends TenancyTestCase
{
    use AppelleApi;
    use ChargeBundles;

    private const CORPS = "public function routesApi(): ?string { return 'api.php'; }\n"
        ."public function evenementsWebhook(): array { return ['apiext.ping']; }";

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerApi();
    }

    /** @param  array<string, mixed>  $manifest */
    private function bundleApi(array $manifest = ['contrat_revision' => 2]): string
    {
        $dossier = $this->creerBundle('apiext', $manifest, corps: self::CORPS);
        File::put($dossier.'/api.php', "<?php\nuse Illuminate\\Support\\Facades\\Route;\nRoute::get('/ping', fn (\\Illuminate\\Http\\Request \$r) => ['user' => \$r->user()->id])->name('ping');\n");

        return $dossier;
    }

    public function test_la_route_api_d_un_bundle_exige_un_jeton_et_l_activation(): void
    {
        $charge = $this->app->make(BundleLoader::class)->chargerUn($this->bundleApi());
        $this->assertSame(Etat::Charge, $charge->etat, (string) $charge->raison);

        $user = $this->dans(fn () => User::factory()->create());
        $jeton = $this->jetonPour($user);

        $this->getJson('/api/v1/extensions/apiext/ping', $this->entete($jeton))->assertNotFound();

        $this->app->make(BundleActivator::class)->activer($this->alpha, 'apiext');

        $this->getJson('/api/v1/extensions/apiext/ping')->assertUnauthorized();
        $this->getJson('/api/v1/extensions/apiext/ping', $this->entete($jeton))->assertOk()->assertJsonPath('user', $user->id);

        $this->app->make(BundleActivator::class)->desactiver($this->alpha, 'apiext');
        $this->getJson('/api/v1/extensions/apiext/ping', $this->entete($jeton))->assertNotFound();
    }

    public function test_un_jeton_en_lecture_seule_ne_peut_pas_ecrire_sur_une_route_de_bundle(): void
    {
        $dossier = $this->bundleApi();
        File::append($dossier.'/api.php', "Route::post('/ecrire', fn () => ['ok' => true]);\n");
        $this->app->make(BundleLoader::class)->chargerUn($dossier);
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'apiext');
        $jeton = $this->jetonPour($this->dans(fn () => User::factory()->create()), lectureSeule: true);

        $this->postJson('/api/v1/extensions/apiext/ecrire', [], $this->entete($jeton))->assertForbidden();
    }

    public function test_les_evenements_webhook_du_bundle_rejoignent_le_catalogue_quand_il_est_actif(): void
    {
        $this->app->make(BundleLoader::class)->chargerUn($this->bundleApi());

        $this->assertFalse($this->dans(fn () => $this->app->make(Evenements::class)->existe('apiext.ping')));

        $this->app->make(BundleActivator::class)->activer($this->alpha, 'apiext');

        $this->assertTrue($this->dans(fn () => $this->app->make(Evenements::class)->existe('apiext.ping')));
        $this->assertTrue($this->dans(fn () => $this->app->make(Evenements::class)->existe('shift.created')));
    }

    public function test_sans_la_revision_2_le_bundle_est_en_erreur(): void
    {
        $charge = $this->app->make(BundleLoader::class)->chargerUn($this->bundleApi(['contrat_revision' => 1]));

        $this->assertSame(Etat::EnErreur, $charge->etat);
        $this->assertStringContainsString('contrat_revision', (string) $charge->raison);
    }
}
