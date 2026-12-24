<?php

declare(strict_types=1);

namespace Tests\Feature\Onboarding;

use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Admin\Onboarding;
use App\Mail\EssaiMail;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Onboarding\Etapes;
use App\Onboarding\Etapes\EtapeMail;
use App\Onboarding\EtatOnboarding;
use App\Onboarding\ReglagesMail;
use App\Onboarding\ResolveurDns;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Étape Mail : réglages par organisation, secret du mot de passe, essai d'envoi, isolation et refus SaaS. */
final class EtapeMailTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;

    private const SECRET = 'S3cret-Pass!word';

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        (new EtatOnboarding)->ignorer();
        config(['kintai.mode' => 'selfhosted']);
        $this->withoutMiddleware(ResolveOrganization::class);
        Etapes::remplacer(null);
    }

    private function reglages(): ReglagesMail
    {
        return app(ReglagesMail::class);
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
    private function saisieSmtp(array $surcharge = []): array
    {
        return [...[
            'pilote' => 'smtp',
            'adresse' => 'no-reply@alpha.test',
            'nom' => 'Alpha KK',
            'hote' => 'smtp.alpha.test',
            'port' => '587',
            'utilisateur' => 'mailer',
            'mot_de_passe' => self::SECRET,
            'chiffrement' => 'smtp',
        ], ...$surcharge];
    }

    /**
     * Remplace la résolution DNS par une table fixe : aucun test n'interroge un vrai serveur DNS.
     *
     * @param  array<string, list<string>>  $table
     */
    private function fauxDns(array $table): void
    {
        $this->app->instance(ResolveurDns::class, new class($table) extends ResolveurDns
        {
            /** @param  array<string, list<string>>  $table */
            public function __construct(private readonly array $table) {}

            public function adresses(string $hote): array
            {
                return $this->table[$hote] ?? [];
            }
        });
    }

    private function autreOrganisation(): Organization
    {
        config(['kintai.mode' => 'saas']);
        $beta = $this->organisation('beta', 'beta.example.test');
        config(['kintai.mode' => 'selfhosted']);

        return $beta;
    }

    public function test_l_etape_vient_apres_magasin_et_est_passable_sans_saisie_avec_le_pilote_log(): void
    {
        $this->proprietaire();
        $ids = array_map(static fn ($e): string => $e->id(), Etapes::toutes());
        $this->assertSame($ids, array_values(array_unique($ids)));
        $this->assertSame(array_search('magasin', $ids, true) + 1, array_search('mail', $ids, true));

        $etape = app(EtapeMail::class);
        $this->assertTrue($etape->disponible());
        $this->assertNull($etape->resume());

        $this->assertSame([], $etape->enregistrer(['pilote' => 'log']));
        $this->assertSame('log', $etape->donnees()['pilote']);
        $this->assertSame(__('onboarding.mail_summary_log'), $etape->resume());
        $this->assertSame('log', config('mail.default'));
    }

    public function test_le_mot_de_passe_est_chiffre_en_base_et_absent_de_donnees(): void
    {
        $this->proprietaire();
        $etape = app(EtapeMail::class);

        $this->assertSame([], $etape->enregistrer($this->saisieSmtp()));

        $stocke = (string) Setting::query()->where('key', 'mail.mot_de_passe')->value('value');
        $this->assertNotSame('', $stocke);
        $this->assertStringNotContainsString(self::SECRET, $stocke);
        $this->assertSame(self::SECRET, Crypt::decryptString($stocke));

        $donnees = $etape->donnees();
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode($donnees));
        $this->assertSame('', $donnees['mot_de_passe']);
        $this->assertTrue($donnees['mot_de_passe_defini']);
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode($this->reglages()->lire()));
        $this->assertStringContainsString('smtp.alpha.test', (string) $etape->resume());
        $this->assertStringNotContainsString(self::SECRET, (string) $etape->resume());
    }

    public function test_un_mot_de_passe_vide_conserve_l_actuel_et_la_case_l_efface(): void
    {
        $this->proprietaire();
        $etape = app(EtapeMail::class);
        $etape->enregistrer($this->saisieSmtp());

        $this->assertSame([], $etape->enregistrer($this->saisieSmtp(['mot_de_passe' => '', 'hote' => 'smtp2.alpha.test'])));
        $this->assertSame(self::SECRET, config('mail.mailers.smtp.password'));
        $this->assertSame('smtp2.alpha.test', config('mail.mailers.smtp.host'));

        $this->assertSame([], $etape->enregistrer($this->saisieSmtp(['mot_de_passe' => '', 'effacer_mot_de_passe' => '1'])));
        $this->assertFalse($etape->donnees()['mot_de_passe_defini']);
        $this->assertNull(config('mail.mailers.smtp.password'));
    }

    public function test_le_mot_de_passe_ne_figure_ni_dans_la_vue_ni_dans_l_etat_du_composant_meme_apres_une_erreur(): void
    {
        $this->proprietaire();
        (new EtatOnboarding)->marquer('organisation', EtatOnboarding::PASSEE);
        (new EtatOnboarding)->marquer('magasin', EtatOnboarding::PASSEE);
        config(['kintai.mode' => 'saas']);

        $composant = Livewire::test(Onboarding::class)->assertSet('etape', 'mail');

        // Refus (hôte local en SaaS) : la saisie est conservée par le composant, mais pas le secret.
        $html = $composant
            ->set('saisie.pilote', 'smtp')
            ->set('saisie.adresse', 'no-reply@alpha.test')
            ->set('saisie.hote', 'localhost')
            ->set('saisie.port', '587')
            ->set('saisie.mot_de_passe', self::SECRET)
            ->call('enregistrer')
            ->assertSet('erreurs', ['hote' => 'onboarding.mail_error_host'])
            ->assertSet('saisie.mot_de_passe', '')
            ->html();
        $this->assertStringNotContainsString(self::SECRET, $html);
        $this->assertSame(1, substr_count($html, e(__('onboarding.mail_error_host'))));

        // Succès : enregistré chiffré, jamais rendu.
        $this->fauxDns(['smtp.alpha.test' => ['93.184.216.34']]);
        $html = $composant
            ->set('saisie.hote', 'smtp.alpha.test')
            ->set('saisie.mot_de_passe', self::SECRET)
            ->call('enregistrer')
            ->html();
        $this->assertStringNotContainsString(self::SECRET, $html);
        $this->assertTrue($this->reglages()->lire()['mot_de_passe_defini']);
        $this->assertSame(self::SECRET, config('mail.mailers.smtp.password'));
    }

    public function test_les_listes_de_choix_sont_des_select_et_la_saisie_smtp_n_apparait_qu_avec_le_pilote_smtp(): void
    {
        $this->proprietaire();
        (new EtatOnboarding)->marquer('organisation', EtatOnboarding::PASSEE);
        (new EtatOnboarding)->marquer('magasin', EtatOnboarding::PASSEE);

        $html = Livewire::test(Onboarding::class)->html();
        $this->assertStringContainsString('<select id="onb-mail-pilote"', $html);
        $this->assertStringNotContainsString('onb-mail-hote', $html);

        $html = Livewire::test(Onboarding::class)->set('saisie.pilote', 'smtp')->html();
        $this->assertStringContainsString('<select id="onb-mail-chiffrement"', $html);
        $this->assertStringContainsString('id="onb-mail-hote"', $html);
        $this->assertStringContainsString('type="password"', $html);
    }

    public function test_ni_les_journaux_ni_l_erreur_d_envoi_ne_contiennent_le_mot_de_passe(): void
    {
        $this->proprietaire();
        $journal = '';
        Log::listen(function (MessageLogged $e) use (&$journal): void {
            $journal .= $e->message.json_encode($e->context);
        });

        $etape = app(EtapeMail::class);
        $etape->enregistrer($this->saisieSmtp());
        $etape->enregistrer($this->saisieSmtp(['hote' => 'x y']));

        // L'envoi échoue avec un message d'erreur qui cite le secret, comme le ferait un serveur SMTP bavard.
        $etape->enregistrer(['pilote' => 'log']);
        Event::listen(MessageSending::class, static function (): never {
            throw new RuntimeException('AUTH échouée pour mailer / '.self::SECRET);
        });

        $resultat = $etape->essayer();

        $this->assertSame(['message' => 'onboarding.mail_test_failed', 'erreur' => true], $resultat);
        $this->assertStringContainsString(RuntimeException::class, $journal);
        $this->assertStringNotContainsString(self::SECRET, $journal);
    }

    public function test_l_essai_envoie_un_message_a_l_utilisateur_connecte_seulement(): void
    {
        $owner = $this->proprietaire();
        $etape = app(EtapeMail::class);
        $etape->enregistrer($this->saisieSmtp());
        Mail::fake();

        $this->assertSame(['message' => 'onboarding.mail_test_sent', 'erreur' => false], $etape->essayer());

        Mail::assertSent(EssaiMail::class, static fn (EssaiMail $m): bool => $m->hasTo($owner->email));
        Mail::assertSent(EssaiMail::class, 1);
        $this->assertFalse($this->reglages()->envoyerEssai('pas-une-adresse'));
    }

    public function test_le_composant_expose_l_essai(): void
    {
        $owner = $this->proprietaire();
        (new EtatOnboarding)->marquer('organisation', EtatOnboarding::PASSEE);
        (new EtatOnboarding)->marquer('magasin', EtatOnboarding::PASSEE);
        Mail::fake();

        Livewire::test(Onboarding::class)->assertSet('etape', 'mail')
            ->call('essayer')
            ->assertSet('retour', 'onboarding.mail_test_sent')
            ->assertSet('retourErreur', false);

        Mail::assertSent(EssaiMail::class, static fn (EssaiMail $m): bool => $m->hasTo($owner->email));
    }

    public function test_les_reglages_de_deux_organisations_sont_isoles_et_la_configuration_est_restauree(): void
    {
        $beta = $this->autreOrganisation();
        // La création d'une organisation peut changer de contexte : on revient dans alpha avant de s'authentifier.
        tenancy()->end();
        tenancy()->initialize($this->alpha);
        $this->proprietaire();
        $origine = config('mail.default');
        $hoteOrigine = config('mail.mailers.smtp.host');
        $expediteurOrigine = config('mail.from.address');

        $this->assertSame([], app(EtapeMail::class)->enregistrer($this->saisieSmtp()));
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.alpha.test', config('mail.mailers.smtp.host'));
        $this->assertSame(587, config('mail.mailers.smtp.port'));
        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
        $this->assertSame('no-reply@alpha.test', config('mail.from.address'));
        $this->assertSame('Alpha KK', config('mail.from.name'));

        // Fin de l'organisation : la configuration d'origine revient (processus long).
        tenancy()->end();
        $this->assertSame($origine, config('mail.default'));
        $this->assertSame($hoteOrigine, config('mail.mailers.smtp.host'));
        $this->assertSame($expediteurOrigine, config('mail.from.address'));

        // Beta n'a aucun réglage : ni ceux d'alpha, ni leurs valeurs en config.
        tenancy()->initialize($beta);
        $this->assertSame($origine, config('mail.default'));
        $this->assertSame($hoteOrigine, config('mail.mailers.smtp.host'));
        $this->assertSame('log', $this->reglages()->lire()['pilote']);
        $this->assertSame('', $this->reglages()->lire()['hote']);
        $this->assertFalse($this->reglages()->lire()['mot_de_passe_defini']);
        $this->assertFalse($this->reglages()->estEnregistre());

        $this->assertSame([], $this->reglages()->enregistrer($this->saisieSmtp(['hote' => 'smtp.beta.test', 'mot_de_passe' => 'autre'])));
        $this->assertSame('smtp.beta.test', config('mail.mailers.smtp.host'));
        $this->assertSame('autre', config('mail.mailers.smtp.password'));

        // Retour dans alpha directement (sans fin explicite) : les réglages de beta ne subsistent pas.
        tenancy()->initialize($this->alpha);
        $this->assertSame('smtp.alpha.test', config('mail.mailers.smtp.host'));
        $this->assertSame(self::SECRET, config('mail.mailers.smtp.password'));
        $this->assertSame('smtp.alpha.test', $this->reglages()->lire()['hote']);

        tenancy()->end();
        $this->assertSame($origine, config('mail.default'));
        $this->assertSame($hoteOrigine, config('mail.mailers.smtp.host'));
    }

    public function test_le_mailer_deja_resolu_est_purge_au_changement_de_reglages(): void
    {
        $this->proprietaire();
        $avant = app('mail.manager')->mailer('smtp');

        $this->reglages()->enregistrer($this->saisieSmtp());

        $this->assertNotSame($avant, app('mail.manager')->mailer('smtp'));
    }

    public function test_une_table_settings_absente_ne_bloque_pas_l_initialisation(): void
    {
        Schema::drop('settings');
        $origine = config('mail.default');

        tenancy()->end();
        tenancy()->initialize($this->alpha);

        $this->assertTrue(tenancy()->initialized);
        $this->assertSame($origine, config('mail.default'));
    }

    /** @return array<string, array{string}> */
    public static function hotesInternes(): array
    {
        return [
            'localhost' => ['localhost'],
            'sous-domaine localhost' => ['mail.localhost'],
            'loopback v4' => ['127.0.0.1'],
            'loopback abrégé' => ['127.1'],
            'loopback décimal' => ['2130706433'],
            'loopback hexadécimal' => ['0x7f.1'],
            'privée 10/8' => ['10.0.0.5'],
            'privée 172.16/12' => ['172.20.0.1'],
            'privée 192.168/16' => ['192.168.1.10'],
            'métadonnées cloud' => ['169.254.169.254'],
            'CGNAT' => ['100.64.0.1'],
            'non spécifiée' => ['0.0.0.0'],
            'loopback v6' => ['::1'],
            'loopback v6 entre crochets' => ['[::1]'],
            'v4 mappée en v6' => ['::ffff:127.0.0.1'],
            'v4 compatible en v6' => ['::127.0.0.1'],
            'locale v6' => ['fe80::1'],
            'privée v6' => ['fd00::1'],
            'nom sans point (service interne)' => ['db'],
            'suffixe interne' => ['smtp.internal'],
            'suffixe local' => ['imprimante.local'],
            'avec port ou chemin' => ['smtp.exemple.test:25'],
            'se résout vers une IP privée' => ['evil.test'],
            'se résout partiellement vers une IP privée' => ['mixte.test'],
            'se résout vers une IP v6 locale' => ['evil6.test'],
            'ne se résout pas' => ['inconnu.test'],
        ];
    }

    #[DataProvider('hotesInternes')]
    public function test_en_saas_un_hote_interne_ou_irresoluble_est_refuse_sans_rien_ecrire(string $hote): void
    {
        config(['kintai.mode' => 'saas']);
        $this->fauxDns([
            'evil.test' => ['10.0.0.5'],
            'mixte.test' => ['93.184.216.34', '10.0.0.1'],
            'evil6.test' => ['fe80::1'],
        ]);

        $erreurs = $this->reglages()->enregistrer($this->saisieSmtp(['hote' => $hote, 'port' => '587']));

        $this->assertSame(['hote' => 'onboarding.mail_error_host'], $erreurs, $hote);
        $this->assertSame(0, Setting::query()->where('key', 'like', 'mail.%')->count());
        $this->assertFalse($this->reglages()->estEnregistre());
    }

    public function test_en_saas_un_hote_public_est_accepte_et_les_ports_sont_limites(): void
    {
        config(['kintai.mode' => 'saas']);
        $this->fauxDns(['smtp.exemple.test' => ['93.184.216.34', '2606:2800:220:1::1']]);

        $this->assertSame([], $this->reglages()->enregistrer($this->saisieSmtp(['hote' => 'smtp.exemple.test', 'port' => '2525'])));
        $this->assertSame([], $this->reglages()->enregistrer($this->saisieSmtp(['hote' => '8.8.8.8', 'port' => '465'])));

        foreach (['22', '3306', '6379', '80', '0'] as $port) {
            $this->assertSame(
                ['port' => 'onboarding.mail_error_port'],
                $this->reglages()->enregistrer($this->saisieSmtp(['hote' => 'smtp.exemple.test', 'port' => $port])),
                $port,
            );
        }
    }

    public function test_un_hote_interne_enregistre_avant_n_est_jamais_applique_en_saas(): void
    {
        $this->reglages()->enregistrer($this->saisieSmtp(['hote' => '10.0.0.5']));
        $this->assertSame('smtp', config('mail.default'));

        config(['kintai.mode' => 'saas']);
        $this->reglages()->appliquer();

        $this->assertSame('log', config('mail.default'));
        $this->assertFalse($this->reglages()->envoyerEssai('a@b.test'));
    }

    public function test_en_auto_heberge_tout_hote_et_port_valides_sont_acceptes(): void
    {
        foreach (['localhost', '127.0.0.1', 'mailhog', '192.168.1.10'] as $hote) {
            $this->assertSame([], $this->reglages()->enregistrer($this->saisieSmtp(['hote' => $hote, 'port' => '1025'])), $hote);
        }
    }

    public function test_hote_port_et_champs_invalides_donnent_des_cles_de_traduction(): void
    {
        $this->assertSame(['hote' => 'onboarding.mail_error_host'], $this->reglages()->enregistrer($this->saisieSmtp(['hote' => 'smtp alpha/test'])));
        $this->assertSame(['hote' => 'onboarding.error_required'], $this->reglages()->enregistrer($this->saisieSmtp(['hote' => ''])));
        $this->assertSame(['port' => 'onboarding.error_invalid'], $this->reglages()->enregistrer($this->saisieSmtp(['port' => 'abc'])));
        $this->assertSame(['port' => 'onboarding.mail_error_port'], $this->reglages()->enregistrer($this->saisieSmtp(['port' => '70000'])));
        $this->assertSame(['port' => 'onboarding.mail_error_port'], $this->reglages()->enregistrer($this->saisieSmtp(['port' => '0'])));
        $this->assertSame(['adresse' => 'onboarding.error_email'], $this->reglages()->enregistrer($this->saisieSmtp(['adresse' => 'pas-un-email'])));
        $this->assertSame(['adresse' => 'onboarding.error_required'], $this->reglages()->enregistrer($this->saisieSmtp(['adresse' => ''])));
        $this->assertSame(['chiffrement' => 'onboarding.error_invalid'], $this->reglages()->enregistrer($this->saisieSmtp(['chiffrement' => 'ssl3'])));
        $this->assertSame(['pilote' => 'onboarding.error_invalid'], $this->reglages()->enregistrer(['pilote' => 'sendmail']));
        $this->assertSame(['mot_de_passe' => 'onboarding.error_too_long'], $this->reglages()->enregistrer($this->saisieSmtp(['mot_de_passe' => str_repeat('a', 256)])));
        $this->assertSame(0, Setting::query()->where('key', 'like', 'mail.%')->count());
    }

    public function test_seul_un_owner_peut_enregistrer_l_etape(): void
    {
        $manager = $this->donnerRole(User::factory()->create(), 'manager');
        $this->actingAs($manager);

        $this->expectException(HttpException::class);

        app(EtapeMail::class)->enregistrer($this->saisieSmtp());
    }
}
