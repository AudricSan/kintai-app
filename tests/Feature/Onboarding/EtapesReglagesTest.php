<?php

declare(strict_types=1);

namespace Tests\Feature\Onboarding;

use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Admin\Onboarding;
use App\Livewire\Admin\SauvegardesEcran;
use App\Maj\ExecuteurCommandes;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\NotificationKintai;
use App\Onboarding\EtapeOnboarding;
use App\Onboarding\Etapes;
use App\Onboarding\Etapes\EtapeNotifications;
use App\Onboarding\Etapes\EtapeOperations;
use App\Onboarding\ReglagesOperations;
use App\Sauvegardes\Sauvegardes;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Étapes Notifications (essai) et Opérations (auto-hébergé) de l'assistant : droits, bornes, effet réel des réglages. */
final class EtapesReglagesTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        config(['kintai.mode' => 'selfhosted', 'kintai.sauvegardes.conserver' => 7, 'kintai.maj.prereleases' => false]);
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    private function proprietaire(): User
    {
        $owner = $this->donnerRole(User::factory()->create(), 'owner');
        $this->actingAs($owner);

        return $owner;
    }

    /**
     * @param  array<string, string>  $surcharge
     * @return array<string, string>
     */
    private function saisie(array $surcharge = []): array
    {
        return [...['sauvegarde_auto' => '1', 'retention' => '30', 'canal' => 'stable'], ...$surcharge];
    }

    public function test_les_etapes_sont_dans_l_ordre_du_registre(): void
    {
        $ids = array_map(static fn (EtapeOnboarding $e): string => $e->id(), Etapes::toutes());

        $this->assertContains('notifications', $ids);
        $this->assertLessThan(array_search('operations', $ids, true), array_search('notifications', $ids, true));
    }

    public function test_notifications_se_valide_sans_saisie_et_decrit_les_canaux(): void
    {
        $etape = app(EtapeNotifications::class);

        $this->assertSame([], $etape->enregistrer([]));
        $this->assertSame('actif', $etape->canaux()['in_app']);
        $this->assertSame('indisponible', $etape->canaux()['web_push']);
        $this->assertSame('indisponible', $etape->canaux()['mobile']);
        config(['mail.default' => 'log']);
        $this->assertSame('inactif', $etape->canaux()['email']);
        config(['mail.default' => 'smtp']);
        $this->assertSame('actif', $etape->canaux()['email']);
    }

    public function test_l_essai_notifie_l_owner_connecte_seulement(): void
    {
        Notification::fake();
        $owner = $this->proprietaire();
        $autre = User::factory()->create();

        Livewire::test(Onboarding::class)
            ->set('etape', 'notifications')
            ->call('essayer')
            ->assertSet('retour', 'onboarding.notif_test_sent')
            ->assertSet('retourErreur', false);

        Notification::assertSentTo($owner, NotificationKintai::class);
        Notification::assertNotSentTo($autre, NotificationKintai::class);
        Notification::assertCount(2); // in-app + e-mail de l'Owner, préférences par défaut
    }

    public function test_l_essai_respecte_les_preferences(): void
    {
        Notification::fake();
        $owner = $this->proprietaire();
        DB::table('notification_preferences')->insert([
            'user_id' => $owner->id, 'cle' => EtapeNotifications::TYPE_ESSAI, 'in_app' => false, 'email' => false,
        ]);

        Livewire::test(Onboarding::class)
            ->set('etape', 'notifications')
            ->call('essayer')
            ->assertSet('retour', 'onboarding.notif_test_muted')
            ->assertSet('retourErreur', true);

        Notification::assertNothingSent();
    }

    public function test_un_non_owner_ne_peut_pas_lancer_l_essai(): void
    {
        Notification::fake();
        $this->actingAs(User::factory()->create());

        $this->expectException(HttpException::class);
        app(EtapeNotifications::class)->essayer();

        Notification::assertNothingSent();
    }

    public function test_operations_disponible_seulement_en_auto_heberge(): void
    {
        $etape = new EtapeOperations;

        config(['kintai.mode' => 'saas']);
        $this->assertFalse($etape->disponible());
        $this->assertNotContains('operations', array_map(static fn (EtapeOnboarding $e): string => $e->id(), Etapes::disponibles()));

        config(['kintai.mode' => 'selfhosted']);
        $this->assertTrue($etape->disponible());
    }

    public function test_operations_refuse_l_enregistrement_en_saas(): void
    {
        $this->proprietaire();
        config(['kintai.mode' => 'saas']);

        $this->expectException(HttpException::class);
        (new EtapeOperations)->enregistrer($this->saisie());
    }

    public function test_operations_refuse_les_valeurs_hors_bornes(): void
    {
        $this->proprietaire();
        $etape = new EtapeOperations;

        foreach (['0', '-1', '366', '1000', 'abc', '', '1.5'] as $retention) {
            $this->assertSame(['retention' => 'onboarding.ops_error_retention'], $etape->enregistrer($this->saisie(['retention' => $retention])), $retention);
        }

        $this->assertSame(
            ['sauvegarde_auto' => 'onboarding.error_invalid', 'canal' => 'onboarding.error_invalid'],
            $etape->enregistrer($this->saisie(['sauvegarde_auto' => '2', 'canal' => 'beta'])),
        );
        $this->assertSame(0, Setting::query()->where('key', 'like', 'operations.%')->count());
    }

    public function test_operations_accepte_les_bornes(): void
    {
        $this->proprietaire();
        $etape = new EtapeOperations;

        $this->assertSame([], $etape->enregistrer($this->saisie(['retention' => '1'])));
        $this->assertSame('1', $etape->donnees()['retention']);
        $this->assertSame([], $etape->enregistrer($this->saisie(['retention' => '365'])));
        $this->assertSame('365', $etape->donnees()['retention']);
    }

    public function test_operations_refuse_un_role_sans_droit_sauvegardes_et_mises_a_jour(): void
    {
        $this->actingAs($this->donnerRole(User::factory()->create(), 'manager'));

        $this->expectException(HttpException::class);
        (new EtapeOperations)->enregistrer($this->saisie());
    }

    public function test_les_reglages_sont_pris_en_compte_hors_organisation_comme_en_cron(): void
    {
        $this->proprietaire();
        $this->assertSame([], (new EtapeOperations)->enregistrer($this->saisie([
            'sauvegarde_auto' => '0', 'retention' => '2', 'canal' => 'preversions',
        ])));

        // Hors de toute organisation, comme `schedule:run` : les valeurs enregistrées s'appliquent quand même.
        tenancy()->end();
        config(['kintai.sauvegardes.conserver' => 7, 'kintai.maj.prereleases' => false]);

        $this->assertFalse(ReglagesOperations::sauvegardeAuto());
        $ev = collect(app(Schedule::class)->events())->first(fn (Event $e): bool => str_contains($e->command ?? '', 'kintai:backup'));
        $this->assertInstanceOf(Event::class, $ev);
        $this->assertFalse($ev->filtersPass($this->app));

        ReglagesOperations::appliquer();
        $this->assertSame(2, config('kintai.sauvegardes.conserver'));
        $this->assertTrue(config('kintai.maj.prereleases'));
    }

    public function test_la_retention_purge_reellement_les_archives(): void
    {
        $this->proprietaire();
        $dossier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kintai-ops-'.bin2hex(random_bytes(4));
        mkdir($dossier);
        config(['kintai.sauvegardes.dossier' => $dossier]);
        foreach (['20260101-010101', '20260102-010101', '20260103-010101', '20260104-010101'] as $date) {
            touch($dossier.DIRECTORY_SEPARATOR.'kintai-'.$date.'.zip');
        }

        (new EtapeOperations)->enregistrer($this->saisie(['retention' => '2']));
        tenancy()->end();
        config(['kintai.sauvegardes.conserver' => 7]);
        (new Sauvegardes(app(ExecuteurCommandes::class)))->purger();

        $this->assertSame(['kintai-20260104-010101.zip', 'kintai-20260103-010101.zip'], array_column((new Sauvegardes(app(ExecuteurCommandes::class)))->liste(), 'nom'));

        foreach (glob($dossier.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
            unlink($f);
        }
        rmdir($dossier);
    }

    public function test_l_ecran_sauvegardes_reflete_la_valeur_enregistree(): void
    {
        $this->proprietaire();
        (new EtapeOperations)->enregistrer($this->saisie(['retention' => '12']));
        config(['kintai.sauvegardes.conserver' => 7]);

        Livewire::test(SauvegardesEcran::class)->assertSee(__('backups.intro', ['nombre' => 12]));
    }

    public function test_sans_reglage_la_configuration_d_origine_est_conservee(): void
    {
        $this->assertTrue(ReglagesOperations::sauvegardeAuto());
        ReglagesOperations::appliquer();
        $this->assertSame(7, config('kintai.sauvegardes.conserver'));
        $this->assertFalse(config('kintai.maj.prereleases'));
        $this->assertSame(['auto' => true, 'retention' => 7, 'preversions' => false], ReglagesOperations::lire());
    }

    public function test_l_etape_operations_est_validee_depuis_l_ecran(): void
    {
        $this->proprietaire();

        Livewire::test(Onboarding::class)
            ->set('etape', 'operations')
            ->set('saisie', $this->saisie(['retention' => '999']))
            ->call('enregistrer')
            ->assertSet('erreurs', ['retention' => 'onboarding.ops_error_retention'])
            ->assertSee(__('onboarding.ops_error_retention'));
    }
}
