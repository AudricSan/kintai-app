<?php

declare(strict_types=1);

namespace Tests\Feature\Maj;

use App\Licence\ReglagesCentraux;
use App\Maj\DemandeMaj;
use App\Maj\MajEchouee;
use App\Maj\MajRefusee;
use App\Maj\Release;
use App\Maj\Updater;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use Tests\TestCase;

/** Détection quotidienne et application demandée : même chemin pour cron, terminal et écran. */
final class CommandesMajTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.github.com/repos/acme/kintai/releases';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'kintai.mode' => 'selfhosted', 'kintai.version' => '1.0.0',
            'kintai.maj.depot' => 'acme/kintai', 'kintai.maj.url' => '', 'kintai.maj.automatique' => false,
        ]);
    }

    /** @param  list<string>  $versions */
    private function publier(array $versions): void
    {
        $releases = array_map(fn (string $v): array => [
            'tag_name' => 'v'.$v, 'draft' => false, 'prerelease' => false, 'body' => "Notes {$v}",
            'assets' => [
                ['name' => Release::nomArchive($v), 'browser_download_url' => "https://github.com/acme/kintai/releases/download/v{$v}/".Release::nomArchive($v)],
                ['name' => Release::nomSignature($v), 'browser_download_url' => "https://github.com/acme/kintai/releases/download/v{$v}/".Release::nomSignature($v)],
            ],
        ], $versions);

        Http::swap(new Factory);
        Http::fake([self::API => Http::response($releases)]);
    }

    private function demande(): DemandeMaj
    {
        return new DemandeMaj(new ReglagesCentraux);
    }

    public function test_la_detection_memorise_la_version_disponible_puis_l_oublie_une_fois_installee(): void
    {
        $this->publier(['1.0.0', '1.1.0']);

        $this->artisan('kintai:maj:verifier')->expectsOutputToContain('1.1.0 disponible')->assertExitCode(0);
        $this->assertSame('1.1.0', $this->demande()->disponible()?->version);
        $this->assertNotNull($this->demande()->verifieeLe());
        // Détecter ne demande rien : seul l'administrateur (ou le mode automatique) le fait.
        $this->assertNull($this->demande()->demande());

        config(['kintai.version' => '1.1.0']);
        $this->publier(['1.1.0']);
        $this->artisan('kintai:maj:verifier')->expectsOutputToContain('Aucune version plus récente')->assertExitCode(0);
        $this->assertNull($this->demande()->disponible());
    }

    public function test_le_mode_automatique_transforme_la_detection_en_demande(): void
    {
        config(['kintai.maj.automatique' => true]);
        $this->publier(['1.1.0']);

        $this->artisan('kintai:maj:verifier')->assertExitCode(0);

        $demande = $this->demande()->demande();
        $this->assertNotNull($demande);
        $this->assertSame('1.1.0', $demande['version']);
        $this->assertNull($demande['par']);
    }

    public function test_detection_sans_source_ou_en_saas_ne_fait_aucun_appel(): void
    {
        config(['kintai.maj.depot' => '']);
        Http::fake();
        $this->artisan('kintai:maj:verifier')->expectsOutputToContain('Aucune source')->assertExitCode(0);

        config(['kintai.mode' => 'saas', 'kintai.maj.depot' => 'acme/kintai']);
        $this->artisan('kintai:maj:verifier')->expectsOutputToContain('auto-hébergé')->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_sans_demande_l_application_ne_fait_rien(): void
    {
        $this->mock(Updater::class, fn (MockInterface $m) => $m->shouldNotReceive('appliquer'));
        Http::fake();

        $this->artisan('kintai:maj:appliquer')->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_une_demande_est_appliquee_avec_la_release_relue_a_la_source_puis_effacee(): void
    {
        $this->publier(['1.1.0']);
        $this->demande()->demander(new Release('1.1.0', 'v1.1.0', '', 'https://x/y.zip', 'https://x/y.zip.sig'), 7);
        $this->mock(Updater::class, fn (MockInterface $m) => $m->shouldReceive('appliquer')
            ->once()
            ->withArgs(fn (Release $release, int $conserver): bool => $release->version === '1.1.0' && $release->urlArchive === 'https://github.com/acme/kintai/releases/download/v1.1.0/kintai-1.1.0.zip' && $conserver === 2));

        $this->artisan('kintai:maj:appliquer')->expectsOutputToContain('terminée')->assertExitCode(0);

        $this->assertNull($this->demande()->demande());
    }

    public function test_une_release_plus_recente_publiee_depuis_la_demande_annule_la_demande(): void
    {
        $this->publier(['1.1.0', '1.2.0']);
        $this->demande()->demander(new Release('1.1.0', 'v1.1.0', '', 'https://x/y.zip', 'https://x/y.zip.sig'), 7);
        $this->mock(Updater::class, fn (MockInterface $m) => $m->shouldNotReceive('appliquer'));

        $this->artisan('kintai:maj:appliquer')->assertExitCode(1);

        $this->assertNull($this->demande()->demande());
    }

    public function test_un_refus_ou_un_echec_effacent_la_demande_pour_ne_pas_boucler_chaque_minute(): void
    {
        foreach ([new MajRefusee('Signature invalide'), new MajEchouee('Migration en échec')] as $exception) {
            $this->publier(['1.1.0']);
            $this->demande()->demander(new Release('1.1.0', 'v1.1.0', '', 'https://x/y.zip', 'https://x/y.zip.sig'), 7);
            $this->mock(Updater::class, fn (MockInterface $m) => $m->shouldReceive('appliquer')->once()->andThrow($exception));

            $this->artisan('kintai:maj:appliquer')->assertExitCode(1);

            $this->assertNull($this->demande()->demande());
        }
    }

    public function test_maintenant_applique_sans_demande_et_la_source_muette_annule(): void
    {
        $this->publier(['1.1.0']);
        $this->mock(Updater::class, fn (MockInterface $m) => $m->shouldReceive('appliquer')->once());
        $this->artisan('kintai:maj:appliquer', ['--maintenant' => true])->assertExitCode(0);

        Http::swap(new Factory);
        Http::fake([self::API => Http::response('', 500)]);
        $this->mock(Updater::class, fn (MockInterface $m) => $m->shouldNotReceive('appliquer'));
        $this->artisan('kintai:maj:appliquer', ['--maintenant' => true])->assertExitCode(1);
    }

    public function test_l_application_est_refusee_en_saas(): void
    {
        config(['kintai.mode' => 'saas']);
        $this->mock(Updater::class, fn (MockInterface $m) => $m->shouldNotReceive('appliquer'));

        $this->artisan('kintai:maj:appliquer', ['--maintenant' => true])->assertExitCode(1);
    }

    public function test_la_commande_planifiee_est_silencieuse_hors_auto_heberge_et_sans_toucher_a_l_updater(): void
    {
        config(['kintai.mode' => 'saas']);
        $this->mock(Updater::class, fn (MockInterface $m) => $m->shouldNotReceive('appliquer'));
        Http::fake();

        // Sans l'option, aucun bruit chaque minute ; l'updater (donc la sauvegarde) n'est même pas construit.
        $this->artisan('kintai:maj:appliquer')->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_l_application_n_est_planifiee_qu_en_auto_heberge(): void
    {
        $evenement = collect($this->app->make(Schedule::class)->events())->first(fn ($e): bool => str_contains((string) $e->command, 'kintai:maj:appliquer'));
        $this->assertNotNull($evenement);

        config(['kintai.mode' => 'selfhosted']);
        $this->assertTrue($evenement->filtersPass($this->app));

        config(['kintai.mode' => 'saas']);
        $this->assertFalse($evenement->filtersPass($this->app));
    }

    public function test_la_detection_et_l_application_sont_planifiees(): void
    {
        $evenements = collect($this->app->make(Schedule::class)->events());
        $verifier = $evenements->first(fn ($e): bool => str_contains((string) $e->command, 'kintai:maj:verifier'));
        $appliquer = $evenements->first(fn ($e): bool => str_contains((string) $e->command, 'kintai:maj:appliquer'));

        $this->assertNotNull($verifier);
        $this->assertSame('0 0 * * *', $verifier->expression);
        $this->assertNotNull($appliquer);
        $this->assertSame('* * * * *', $appliquer->expression);
        $this->assertTrue($appliquer->withoutOverlapping);
    }
}
