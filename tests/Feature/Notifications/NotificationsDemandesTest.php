<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Auth\Permissions;
use App\Demandes\MoteurDemandes;
use App\Models\Demande;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Notifications\NotificationKintaiMail;
use App\Notifications\Preferences;
use App\Notifications\TypeNotification;
use App\Plugins\BundleActivator;
use Illuminate\Mail\MailManager;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Tests\Concerns\ChargeBundleDemandes;
use Tests\Concerns\ChargeBundles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Notifications du moteur de demandes : destinataires, préférences, langue du destinataire, file d'attente par organisation. */
final class NotificationsDemandesTest extends TenancyTestCase
{
    use ChargeBundleDemandes;
    use ChargeBundles;

    private const TYPE = 'demande-test.conge';

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $employe;

    private User $manager;

    private User $autreMagasin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundleDemandes();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'demande-test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create();
        $this->b = Store::factory()->create();
        $this->employe = $this->avecDroits(User::factory()->create(['nom' => 'Emma']), ['demande_test.request'], $this->a);
        $this->employe->stores()->attach($this->a->id);
        $this->manager = $this->avecDroits(User::factory()->create(['nom' => 'Marc']), ['demande_test.approve'], $this->a);
        $this->autreMagasin = $this->avecDroits(User::factory()->create(['nom' => 'Olga']), ['demande_test.approve'], $this->b);
    }

    /** @param  list<string>  $cles */
    private function avecDroits(User $user, array $cles, ?Store $store): User
    {
        $role = Role::query()->create(['nom' => 'R'.uniqid(), 'slug' => 'r'.uniqid()]);

        foreach ($cles as $cle) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'cle' => $cle]);
        }

        DB::table('role_assignments')->insert(['user_id' => $user->id, 'role_id' => $role->id, 'store_id' => $store?->id]);
        Permissions::flush();

        return $user;
    }

    private function moteur(): MoteurDemandes
    {
        return $this->app->make(MoteurDemandes::class);
    }

    private function brouillon(): Demande
    {
        return $this->moteur()->creer($this->employe, self::TYPE, $this->a->id, ['debut' => '2027-06-14', 'fin' => '2027-06-16']);
    }

    private function soumise(): Demande
    {
        return $this->moteur()->soumettre($this->employe, $this->brouillon()->id);
    }

    /** @return list<Email> */
    private function courriels(): array
    {
        $transport = $this->app->make(MailManager::class)->mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        $courriels = [];

        foreach ($transport->messages() as $envoye) {
            $message = $envoye->getOriginalMessage();
            $this->assertInstanceOf(Email::class, $message);
            $courriels[] = $message;
        }

        return $courriels;
    }

    /** @return list<string> */
    private function destinataires(): array
    {
        return array_map(fn (Email $m): string => $m->getTo()[0]->getAddress(), $this->courriels());
    }

    private function nbNotifications(User $user): int
    {
        return $user->notifications()->count();
    }

    public function test_la_soumission_previent_les_approbateurs_du_magasin_seulement(): void
    {
        $this->brouillon();
        $this->assertSame(0, $this->nbNotifications($this->manager), 'un brouillon ne notifie personne');

        $demande = $this->soumise();

        $this->assertSame(1, $this->nbNotifications($this->manager));
        $this->assertSame(0, $this->nbNotifications($this->employe));
        $this->assertSame(0, $this->nbNotifications($this->autreMagasin));
        $this->assertSame([$this->manager->email], $this->destinataires());

        $donnees = $this->manager->notifications()->firstOrFail()->data;
        $this->assertSame('demande_a_traiter', $donnees['type']);
        $this->assertSame('/demandes/'.$demande->id, $donnees['chemin']);
        // Le message est une clé de langue, rendue à l'affichage : jamais du texte déjà traduit.
        $this->assertSame('notifications.msg.to_handle', $donnees['titre']);
    }

    public function test_la_decision_previent_le_demandeur(): void
    {
        $demande = $this->soumise();
        $this->moteur()->approuver($this->manager, $demande->id, 'Bon repos');

        $this->assertSame(1, $this->nbNotifications($this->employe));
        $this->assertSame('notifications.msg.approved', $this->employe->notifications()->firstOrFail()->data['titre']);
        $this->assertSame(1, $this->nbNotifications($this->manager), 'le décideur ne se notifie pas lui-même');

        $mail = collect($this->courriels())->last();
        $this->assertSame($this->employe->email, $mail->getTo()[0]->getAddress());
        $this->assertStringContainsString('Marc', (string) $mail->getHtmlBody());
        $this->assertStringContainsString('Bon repos', (string) $mail->getHtmlBody());

        $refus = $this->soumise();
        $this->moteur()->refuser($this->manager, $refus->id);
        $this->assertSame('notifications.msg.refused', $this->employe->notifications()->latest('created_at')->get()->first(fn ($n) => $n->data['params']['demande'] === $refus->id)->data['titre']);
    }

    public function test_l_annulation_previent_l_autre_partie(): void
    {
        $demande = $this->soumise();
        $this->moteur()->annuler($this->employe, $demande->id);
        // Un approbateur : soumission + annulation.
        $this->assertSame(['notifications.msg.cancelled_by_requester', 'notifications.msg.to_handle'], $this->manager->notifications()->get()->map(fn ($n) => $n->data['titre'])->sort()->values()->all());

        $autre = $this->soumise();
        $this->moteur()->approuver($this->manager, $autre->id);
        $this->moteur()->annuler($this->manager, $autre->id, 'Erreur');
        $this->assertContains('notifications.msg.cancelled_by_approver', $this->employe->notifications()->get()->map(fn ($n) => $n->data['titre'])->all());

        $brouillon = $this->brouillon();
        $avant = $this->nbNotifications($this->manager);
        $this->moteur()->annuler($this->employe, $brouillon->id);
        $this->assertSame($avant, $this->nbNotifications($this->manager), 'abandonner un brouillon ne notifie personne');
    }

    public function test_les_preferences_coupent_chaque_canal(): void
    {
        $service = $this->app->make(Preferences::class);
        $service->enregistrer($this->manager, [TypeNotification::DemandeATraiter->value => ['in_app' => false, 'email' => true]]);

        $this->soumise();
        $this->assertSame(0, $this->nbNotifications($this->manager));
        $this->assertSame([$this->manager->email], $this->destinataires());

        $service->enregistrer($this->manager, [TypeNotification::DemandeATraiter->value => ['in_app' => true, 'email' => false]]);
        $this->soumise();
        $this->assertSame(1, $this->nbNotifications($this->manager));
        $this->assertSame([$this->manager->email], $this->destinataires(), 'aucun nouvel e-mail');
    }

    public function test_un_utilisateur_desactive_ne_recoit_rien(): void
    {
        $this->manager->forceFill(['actif' => false])->save();

        $this->soumise();

        $this->assertSame(0, $this->nbNotifications($this->manager));
        $this->assertSame([], $this->destinataires());
    }

    public function test_l_e_mail_est_dans_la_langue_du_destinataire_et_non_de_l_auteur(): void
    {
        $this->employe->forceFill(['locale' => 'ja'])->save();
        $this->manager->forceFill(['locale' => 'en'])->save();
        app()->setLocale('fr');

        $demande = $this->soumise();
        $this->moteur()->approuver($this->manager, $demande->id);

        [$verManager, $verEmploye] = $this->courriels();
        $this->assertStringContainsString('submitted a request', (string) $verManager->getHtmlBody());
        $this->assertStringContainsString('承認しました', (string) $verEmploye->getHtmlBody());
        $this->assertSame('fr', app()->getLocale(), 'la langue de la requête est rétablie');
    }

    public function test_une_panne_d_envoi_n_annule_pas_la_decision_et_les_autres_destinataires_sont_servis(): void
    {
        $global = $this->avecDroits(User::factory()->create(), ['demande_test.approve'], null);
        $demande = $this->soumise();
        // La soumission est faite ; on casse maintenant le transport pour la décision.
        $this->app->make(MailManager::class)->extend('panne', fn (): TransportInterface => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new RuntimeException('SMTP en panne');
            }

            public function __toString(): string
            {
                return 'panne://';
            }
        });
        config(['mail.mailers.panne' => ['transport' => 'panne'], 'mail.default' => 'panne']);
        Mail::purge('panne');

        $decidee = $this->moteur()->approuver($this->manager, $demande->id);

        $this->assertSame('approuvee', $decidee->statut->value);
        $this->assertSame(1, $this->nbNotifications($this->employe), 'la notification in-app est écrite avant l\'envoi du courriel');
        $this->assertSame(2, $this->nbNotifications($global) + $this->nbNotifications($this->manager));
    }

    public function test_le_courriel_passe_par_la_file_de_l_organisation_et_est_rendu_dans_son_contexte(): void
    {
        config(['queue.default' => 'database', 'cache.default' => 'database']);
        $this->employe->forceFill(['locale' => 'ja'])->save();
        $demande = $this->soumise();
        $this->moteur()->approuver($this->manager, $demande->id);

        // In-app immédiat, e-mail seulement en file (base centrale), avec l'organisation dans la charge utile.
        $central = (string) config('tenancy.database.central_connection');
        $this->assertSame(1, $this->nbNotifications($this->employe));
        $this->assertSame([], $this->courriels());
        $this->assertSame(2, DB::connection($central)->table('jobs')->count());
        $this->assertSame($this->alpha->getTenantKey(), json_decode((string) DB::connection($central)->table('jobs')->value('payload'), true)['tenant_id']);

        // Le worker tourne hors organisation, comme en production.
        tenancy()->end();
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--tries' => 1, '--memory' => 1024]));

        $this->assertSame(0, DB::connection($central)->table('failed_jobs')->count());
        $this->assertFalse(tenancy()->initialized);
        $this->assertEqualsCanonicalizing([$this->manager->email, $this->employe->email], $this->destinataires());

        $mail = collect($this->courriels())->first(fn (Email $m): bool => $m->getTo()[0]->getAddress() === $this->employe->email);
        $this->assertStringContainsString('承認しました', (string) $mail->getHtmlBody());
        $this->assertStringContainsString('2027-06-14', (string) $mail->getHtmlBody());
        $this->assertStringContainsString('http://alpha.example.test/demandes/'.$demande->id, (string) $mail->getHtmlBody());
    }

    public function test_un_courriel_en_file_hors_organisation_est_refuse(): void
    {
        config(['queue.default' => 'database']);
        $destinataire = $this->employe;
        tenancy()->end();

        // Sans organisation initialisée, le job partirait sans tenant_id : la garde du fournisseur de tenancy l'arrête.
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('exige une organisation');

        $destinataire->notify(new NotificationKintaiMail(TypeNotification::DemandeATraiter, 'notifications.msg.to_handle', [], '/demandes/1'));
    }
}
