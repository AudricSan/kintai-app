<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Pwa\ServiceWorker;
use Illuminate\Support\Facades\File;
use Tests\Feature\Tenancy\TenancyTestCase;

/** PWA : manifeste, service worker servi par une route, version du cache automatique, page hors ligne publique. */
final class PwaTest extends TenancyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['kintai.mode' => 'selfhosted']);
        $this->organisation('alpha', 'alpha.example.test');
    }

    public function test_le_manifeste_porte_le_nom_de_l_organisation_et_des_icones_existantes(): void
    {
        $reponse = $this->get('/manifest.webmanifest')->assertOk();

        $this->assertStringContainsString('application/manifest+json', (string) $reponse->headers->get('Content-Type'));
        $reponse->assertJsonPath('name', 'Alpha')->assertJsonPath('display', 'standalone')->assertJsonPath('scope', '/');

        foreach ($reponse->json('icons') as $icone) {
            $this->assertFileExists(public_path(ltrim($icone['src'], '/')), $icone['src']);
        }
    }

    public function test_le_service_worker_est_servi_a_la_racine_sans_cache_navigateur(): void
    {
        $reponse = $this->get('/sw.js')->assertOk();

        $this->assertStringContainsString('javascript', (string) $reponse->headers->get('Content-Type'));
        $this->assertStringContainsString('no-cache', (string) $reponse->headers->get('Cache-Control'));
        $this->assertSame('/', $reponse->headers->get('Service-Worker-Allowed'));

        $code = $reponse->getContent();
        $this->assertStringContainsString("'".app(ServiceWorker::class)->version()."'", (string) $code);
        $this->assertStringContainsString("'/hors-ligne'", (string) $code);
        $this->assertStringNotContainsString('__CACHE__', (string) $code);
        $this->assertStringNotContainsString('__PRECACHE__', (string) $code);
    }

    public function test_le_nom_du_cache_change_avec_le_build_et_la_version(): void
    {
        $manifeste = sys_get_temp_dir().DIRECTORY_SEPARATOR.'vite-'.uniqid('', true).'.json';
        File::put($manifeste, '{"a":{"file":"assets/a-1.js"}}');
        $this->beforeApplicationDestroyed(fn () => File::delete($manifeste));

        $avant = (new ServiceWorker($manifeste))->version();
        $this->assertSame($avant, (new ServiceWorker($manifeste))->version());

        File::put($manifeste, '{"a":{"file":"assets/a-2.js"}}');
        $apresBuild = (new ServiceWorker($manifeste))->version();
        $this->assertNotSame($avant, $apresBuild);

        config(['kintai.version' => '9.9.9']);
        $this->assertNotSame($apresBuild, (new ServiceWorker($manifeste))->version());
    }

    public function test_seuls_les_assets_de_build_sont_pre_caches(): void
    {
        $manifeste = sys_get_temp_dir().DIRECTORY_SEPARATOR.'vite-'.uniqid('', true).'.json';
        File::put($manifeste, (string) json_encode([
            'x' => ['file' => 'assets/x.js', 'css' => ['assets/x.css']],
            'piege' => ['file' => '../.env'],
            'autre' => ['file' => 'assets/mauvais nom.js'],
        ]));
        $this->beforeApplicationDestroyed(fn () => File::delete($manifeste));

        $this->assertSame(['/build/assets/x.js', '/build/assets/x.css'], (new ServiceWorker($manifeste))->assets());
    }

    public function test_le_worker_ne_met_jamais_de_html_ni_d_api_en_cache(): void
    {
        $modele = (string) file_get_contents(resource_path('pwa/sw.js'));

        // Navigation : réseau seulement (secours : la page hors ligne) ; aucune écriture de réponse de navigation.
        $this->assertStringContainsString("requete.mode === 'navigate'", $modele);
        $this->assertStringNotContainsString('cache.put', $modele);
        $this->assertStringNotContainsString('/api', $modele);
    }

    public function test_la_page_hors_ligne_est_publique_et_sans_donnee_d_utilisateur(): void
    {
        $this->get('/hors-ligne')->assertOk()->assertSee(__('pwa.offline_title'))->assertDontSee('<nav');
    }

    public function test_le_layout_annonce_le_manifeste_et_le_worker_sans_script_inline(): void
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('rel="manifest" href="/manifest.webmanifest"', $html);
        $this->assertStringContainsString('name="kintai-sw" content="/sw.js"', $html);
        $this->assertStringNotContainsString('serviceWorker', $html);
    }
}
