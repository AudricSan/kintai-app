<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Models\Organization;
use App\Models\User;
use App\Notifications\NotificationKintai;
use App\Notifications\NotificationKintaiMail;
use App\Notifications\Preferences;
use App\Notifications\TypeNotification;
use App\Notifications\TypesNotification;
use App\Plugins\BundleActivations;
use App\Plugins\BundleActivator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Kintai\Contract\Notifications\Notificateur;
use Livewire\Livewire;
use LogicException;
use Tests\Concerns\ChargeBundleR4;
use Tests\Concerns\ChargeBundles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Types de notification déclarés par un bundle et façade `Notificateur` du contrat. */
final class NotificationsBundleTest extends TenancyTestCase
{
    use ChargeBundleR4;
    use ChargeBundles;

    private const TYPE = 'r4-test:avis';

    private Organization $alpha;

    private User $alice;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundleR4();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'r4-test');
        tenancy()->initialize($this->alpha);
        $this->alice = User::factory()->create(['nom' => 'Alice']);
        $this->bob = User::factory()->create(['nom' => 'Bob']);
    }

    private function notifier(User ...$utilisateurs): int
    {
        return $this->app->make(Notificateur::class)->envoyer(array_map(fn (User $u): int => $u->id, $utilisateurs), self::TYPE, 'notifications.mark_read', ['x' => 'y'], '/notifications');
    }

    public function test_la_facade_notifie_les_destinataires_dans_l_application(): void
    {
        $this->assertSame(2, $this->notifier($this->alice, $this->bob));

        $recue = $this->alice->notifications()->firstOrFail();
        $this->assertSame(self::TYPE, $recue->data['type']);
        $this->assertSame('/notifications', $recue->data['chemin']);
        $this->assertSame(1, $this->bob->notifications()->count());
    }

    public function test_la_facade_respecte_les_preferences_et_les_canaux(): void
    {
        $this->app->make(Preferences::class)->enregistrer($this->alice, [self::TYPE => ['in_app' => false, 'email' => true]]);
        Notification::fake();

        $this->notifier($this->alice, $this->bob);

        Notification::assertNotSentTo($this->alice, NotificationKintai::class);
        Notification::assertSentTo($this->alice, NotificationKintaiMail::class);
        Notification::assertSentTo($this->bob, NotificationKintai::class);
    }

    public function test_un_compte_desactive_ou_inconnu_n_est_pas_notifie(): void
    {
        $this->bob->forceFill(['actif' => false])->save();

        $this->assertSame(1, $this->app->make(Notificateur::class)->envoyer([$this->alice->id, $this->bob->id, 987654], self::TYPE, 'notifications.mark_read', [], '/notifications'));
        $this->assertSame(0, $this->bob->notifications()->count());
    }

    public function test_un_utilisateur_d_une_autre_organisation_est_ignore(): void
    {
        $beta = $this->organisation('beta', 'beta.example.test');
        tenancy()->end();
        tenancy()->initialize($beta);
        $etranger = User::factory()->create(['nom' => 'Zoé']);
        tenancy()->end();
        tenancy()->initialize($this->alpha);

        // L'identifiant existe peut-être chez alpha (autre utilisateur) : l'important est que Zoé ne reçoive rien chez beta.
        $this->app->make(Notificateur::class)->envoyer([$etranger->id], self::TYPE, 'notifications.mark_read', [], '/notifications');

        tenancy()->end();
        tenancy()->initialize($beta);
        $this->assertSame(0, $etranger->notifications()->count());
    }

    public function test_un_type_inconnu_ou_d_un_bundle_inactif_est_refuse(): void
    {
        $service = $this->app->make(Notificateur::class);

        try {
            $service->envoyer([$this->alice->id], 'r4-test:inconnu', 'x', [], '/notifications');
            $this->fail('Type inconnu accepté.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        DB::table('bundle_activations')->update(['actif' => false]);
        $this->app->make(BundleActivations::class)->flush();

        $this->expectException(InvalidArgumentException::class);
        $service->envoyer([$this->alice->id], self::TYPE, 'x', [], '/notifications');
    }

    public function test_un_type_du_noyau_n_est_pas_utilisable_par_un_bundle(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->app->make(Notificateur::class)->envoyer([$this->alice->id], 'demande_decidee', 'x', [], '/notifications');
    }

    public function test_un_chemin_externe_est_refuse(): void
    {
        foreach (['https://evil.test/', '//evil.test', 'notifications', '/\\evil.test', '/a b'] as $chemin) {
            try {
                $this->app->make(Notificateur::class)->envoyer([$this->alice->id], self::TYPE, 'x', [], $chemin);
                $this->fail("Chemin accepté : {$chemin}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_un_ancien_objet_serialise_avec_l_enum_reste_lisible(): void
    {
        // Forme d'avant : la propriété contient l'énumération (un e-mail déjà en file d'attente).
        $ancienne = new NotificationKintaiMail(TypeNotification::DemandeATraiter, 'notifications.msg.to_handle', [], '/demandes/1');
        $this->assertInstanceOf(TypeNotification::class, $ancienne->type);

        $relue = unserialize(serialize($ancienne));

        $this->assertInstanceOf(NotificationKintaiMail::class, $relue);
        $this->assertSame('demande_a_traiter', $relue->toDatabase($this->alice)['type']);
        $this->assertSame('demande_a_traiter', $relue->cle());
        $this->assertStringContainsString('Demande à traiter', (string) $relue->toMail($this->alice)->subject);
    }

    public function test_le_libelle_d_un_type_desactive_est_lisible(): void
    {
        $types = $this->app->make(TypesNotification::class);
        $this->assertSame('Avis de test', $types->libelle(self::TYPE));

        DB::table('bundle_activations')->update(['actif' => false]);
        $this->app->make(BundleActivations::class)->flush();

        $this->assertSame('notifications.type.inconnu', $types->libelle(self::TYPE));
        $this->assertStringNotContainsString('r4-test', __($types->libelle(self::TYPE)));
    }

    public function test_hors_organisation_la_facade_refuse(): void
    {
        $service = $this->app->make(Notificateur::class);
        tenancy()->end();

        $this->expectException(LogicException::class);
        $service->envoyer([$this->alice->id], self::TYPE, 'x', [], '/notifications');
    }

    public function test_le_type_du_bundle_apparait_dans_les_preferences_puis_disparait_a_la_desactivation(): void
    {
        $this->actingAs($this->alice);
        $service = $this->app->make(Preferences::class);

        $this->assertArrayHasKey(self::TYPE, $service->toutes($this->alice));
        Livewire::test(\App\Livewire\Notifications\Preferences::class)->assertSee('Avis de test');

        $service->enregistrer($this->alice, [self::TYPE => ['in_app' => false, 'email' => false]]);
        $this->assertSame(['in_app' => false, 'email' => false], $service->pour($this->alice, self::TYPE));

        DB::table('bundle_activations')->update(['actif' => false]);
        $this->app->make(BundleActivations::class)->flush();
        $this->assertArrayNotHasKey(self::TYPE, $service->toutes($this->alice));
    }
}
