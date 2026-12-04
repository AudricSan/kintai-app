<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Models\Organization;
use App\Plugins\BundleActivator;
use App\Plugins\ExecuteurCron;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Kintai\Bundles\R3Test\Etat;
use Tests\Concerns\ChargeBundleR3;
use Tests\Concerns\ChargeBundles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Tâches cron des bundles : chaque organisation active x chaque bundle activé, isolation des échecs. */
final class ExecuteurCronTest extends TenancyTestCase
{
    use ChargeBundleR3;
    use ChargeBundles;

    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundleR3();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
        $this->organisation('gamma', 'gamma.example.test');
        $activateur = $this->app->make(BundleActivator::class);
        $activateur->activer($this->alpha, 'r3-test');
        $activateur->activer($this->beta, 'r3-test');
    }

    public function test_chaque_organisation_ou_le_bundle_est_actif_est_traitee(): void
    {
        $this->app->make(ExecuteurCron::class)->lancerTout();

        // gamma n'a pas activé le bundle : rien pour elle.
        $this->assertEqualsCanonicalizing(['alpha', 'beta'], Etat::$cron);
        $this->assertNull(tenant());
    }

    public function test_une_organisation_suspendue_est_ignoree(): void
    {
        $this->beta->update(['statut' => Organization::STATUT_SUSPENDED]);

        $this->app->make(ExecuteurCron::class)->lancerTout();

        $this->assertSame(['alpha'], Etat::$cron);
    }

    public function test_l_echec_d_une_organisation_n_arrete_pas_les_autres(): void
    {
        $journal = Log::spy();
        Etat::$cronEchoue = ['alpha'];

        $echecs = $this->app->make(ExecuteurCron::class)->lancerTout();

        $this->assertSame(['beta'], Etat::$cron);
        $this->assertSame(1, $echecs);
        $journal->shouldHaveReceived('error')->once();
    }

    public function test_la_frequence_est_respectee(): void
    {
        Etat::$frequence = '0 3 * * *';
        $executeur = $this->app->make(ExecuteurCron::class);

        $executeur->lancerTout(now()->setDate(2027, 3, 30)->setTime(10, 17));
        $this->assertSame([], Etat::$cron);

        $executeur->lancerTout(now()->setDate(2027, 3, 30)->setTime(3, 0));
        $this->assertCount(2, Etat::$cron);
    }

    public function test_la_commande_est_planifiee_chaque_minute(): void
    {
        $evenements = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($e): bool => str_contains((string) $e->command, 'kintai:bundles:cron'));

        $this->assertCount(1, $evenements);
        $this->assertSame('* * * * *', $evenements->first()->expression);
    }

    public function test_la_commande_s_execute_et_rend_un_code_d_echec(): void
    {
        $this->artisan('kintai:bundles:cron')->assertSuccessful();
        $this->assertCount(2, Etat::$cron);

        Etat::reset();
        Etat::$cronEchoue = ['beta'];
        $this->artisan('kintai:bundles:cron')->assertFailed();
        $this->assertSame(['alpha'], Etat::$cron);
    }
}
