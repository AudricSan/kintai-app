<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Notifications\Index;
use App\Livewire\Notifications\Preferences as PreferencesEcran;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\NotificationKintai;
use App\Notifications\Preferences;
use App\Notifications\TypeNotification;
use Livewire\Livewire;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Boîte et préférences de notification : chacun ne voit et ne touche que les siennes, rendu dans sa langue. */
final class NotificationsScreensTest extends TenancyTestCase
{
    private Organization $alpha;

    private User $alice;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        $this->withoutMiddleware(ResolveOrganization::class);

        $this->alice = User::factory()->create(['nom' => 'Alice']);
        $this->bob = User::factory()->create(['nom' => 'Bob', 'locale' => 'ja']);
    }

    private function notifier(User $user, string $titre = 'notifications.msg.cancelled_by_requester'): string
    {
        $user->notifyNow(new NotificationKintai(TypeNotification::DemandeAnnulee, $titre, ['demandeur' => 'Zoé', 'type_cle' => 'requests.type', 'demande' => 0], '/demandes/1'));

        return (string) $user->notifications()->latest()->value('id');
    }

    public function test_chacun_ne_voit_que_ses_notifications(): void
    {
        $this->notifier($this->alice);
        $this->notifier($this->bob);

        $this->actingAs($this->alice);
        Livewire::test(Index::class)->assertSee('Zoé a annulé sa demande')->assertSee('/demandes/1');

        $this->assertSame(1, $this->alice->notifications()->count());
    }

    public function test_le_message_est_rendu_dans_la_langue_du_lecteur(): void
    {
        $this->notifier($this->alice);

        $this->actingAs($this->alice);
        $this->app->setLocale('ja');
        Livewire::test(Index::class)->assertSee('取り消しました');

        $this->app->setLocale('fr');
        Livewire::test(Index::class)->assertSee('a annulé sa demande');
    }

    public function test_marquer_lue_ne_touche_que_les_siennes(): void
    {
        $idAlice = $this->notifier($this->alice);
        $idBob = $this->notifier($this->bob);

        $this->actingAs($this->alice);
        Livewire::test(Index::class)->call('marquerLue', $idBob);
        $this->assertNull($this->bob->notifications()->firstOrFail()->read_at, 'la notification d\'un autre reste non lue');

        Livewire::test(Index::class)->call('marquerLue', $idAlice);
        $this->assertNotNull($this->alice->notifications()->firstOrFail()->read_at);
    }

    public function test_tout_marquer_lu_ne_touche_que_les_siennes(): void
    {
        $this->notifier($this->alice);
        $this->notifier($this->alice);
        $this->notifier($this->bob);

        $this->actingAs($this->alice);
        Livewire::test(Index::class)->call('toutMarquerLu');

        $this->assertSame(0, $this->alice->unreadNotifications()->count());
        $this->assertSame(1, $this->bob->unreadNotifications()->count());
    }

    public function test_le_menu_affiche_le_nombre_de_non_lues(): void
    {
        $this->notifier($this->alice);
        $this->notifier($this->alice);

        $this->actingAs($this->alice)->get('http://alpha.example.test/')
            ->assertOk()
            ->assertSee(route('notifications.index'), false)
            ->assertSee('Notifications (2)');
    }

    public function test_les_preferences_sont_enregistrees_pour_l_utilisateur_de_la_session(): void
    {
        $this->actingAs($this->alice);

        Livewire::test(PreferencesEcran::class)
            ->assertSet('prefs.demande_a_traiter.in_app', true)
            ->set('prefs.demande_a_traiter.in_app', false)
            ->set('prefs.demande_decidee.email', false)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $service = $this->app->make(Preferences::class);
        $this->assertSame(['in_app' => false, 'email' => true], $service->pour($this->alice, TypeNotification::DemandeATraiter));
        $this->assertSame(['in_app' => true, 'email' => false], $service->pour($this->alice, TypeNotification::DemandeDecidee));
        $this->assertSame(['in_app' => true, 'email' => true], $service->pour($this->bob, TypeNotification::DemandeATraiter), 'les préférences d\'un autre ne bougent pas');
    }

    public function test_des_valeurs_forgees_sont_refusees(): void
    {
        $this->actingAs($this->alice);

        Livewire::test(PreferencesEcran::class)
            ->set('prefs.demande_a_traiter.in_app', 'oui peut-être')
            ->call('enregistrer')
            ->assertHasErrors(['prefs.demande_a_traiter.in_app']);
    }

    public function test_les_pages_sont_reservees_aux_utilisateurs_connectes_et_sans_style_inline(): void
    {
        $this->get('http://alpha.example.test/notifications')->assertRedirect();

        foreach (['/notifications', '/notifications/preferences'] as $chemin) {
            $reponse = $this->actingAs($this->alice)->get('http://alpha.example.test'.$chemin)->assertOk();
            $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=|\sonclick\s*=/i', $reponse->getContent());
        }
    }
}
