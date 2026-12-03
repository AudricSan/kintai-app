<?php

declare(strict_types=1);

namespace Tests\Feature\Licence;

use App\Licence\ActionsLicence;
use App\Licence\Licence;
use App\Licence\LicenceEtat;
use App\Licence\ReglagesCentraux;
use App\Licence\ReponseLicence;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SigneLicences;
use Tests\TestCase;

/** Client HTTP (faké) et transitions d'état : activation, revalidation, panne, refus, oubli. */
final class ActionsLicenceTest extends TestCase
{
    use RefreshDatabase;
    use SigneLicences;

    private const URL = 'https://licences.test/api/v1';

    private ReglagesCentraux $reglages;

    private Licence $licence;

    private ActionsLicence $actions;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'kintai.mode' => 'selfhosted',
            'kintai.licence.url' => self::URL,
            'kintai.licence.cle_produit' => '1|lm_cle_produit_de_test',
            'kintai.licence.cle_publique_b64' => base64_encode($this->clePubliqueLicence()),
            'kintai.licence.emetteur' => 'https://licences.test',
        ]);

        $this->reglages = new ReglagesCentraux;
        $this->licence = new Licence($this->reglages);
        $this->actions = $this->app->make(ActionsLicence::class);
    }

    /**
     * Remplace les réponses simulées du serveur (un second `Http::fake` ne remplacerait pas le premier).
     *
     * @param  array<string, mixed>  $reponses
     */
    private function serveur(array $reponses): void
    {
        Http::swap(new Factory);
        Http::fake($reponses);
    }

    /**
     * @param  array<string, mixed>|null  $claims
     * @return array<string, mixed>
     */
    private function succes(?array $claims = null): array
    {
        return ['valid' => true, 'status' => 'active', 'license_token' => $this->jetonLicence($this->licence->instanceId(), $claims ?? [])];
    }

    public function test_activation_envoie_le_protocole_du_serveur_et_enregistre_le_jeton(): void
    {
        $this->serveur([self::URL.'/activate' => Http::response($this->succes())]);

        $reponse = $this->actions->activer('  MA-CLE  ');

        $this->assertTrue($reponse->estValide());
        Http::assertSent(function (Request $requete): bool {
            return $requete->url() === self::URL.'/activate'
                && $requete->method() === 'POST'
                && $requete->hasHeader('Authorization', 'Bearer 1|lm_cle_produit_de_test')
                && $requete['license_key'] === 'MA-CLE'
                && $requete['instance_id'] === $this->licence->instanceId();
        });
        $this->assertSame('MA-CLE', $this->licence->cle());
        $this->assertSame(LicenceEtat::ACTIVE, $this->licence->etat()->etat);
        $this->assertSame(5, $this->licence->limite('max_stores'));
        $this->assertNotNull($this->licence->etat()->valideLe);
    }

    public function test_activation_refusee_ne_touche_pas_a_la_licence_en_place(): void
    {
        $this->serveur([self::URL.'/activate' => Http::response($this->succes())]);
        $this->actions->activer('BONNE');

        $this->serveur([self::URL.'/activate' => Http::response(['valid' => false, 'error' => 'max_activations_reached', 'max_activations' => 1])]);
        $reponse = $this->actions->activer('AUTRE');

        $this->assertTrue($reponse->estRefusee());
        $this->assertSame('max_activations_reached', $reponse->erreur);
        $this->assertSame(1, $reponse->maxActivations);
        $this->assertSame('BONNE', $this->licence->cle());
        $this->assertSame(LicenceEtat::ACTIVE, $this->licence->etat()->etat);
    }

    public function test_premiere_activation_refusee_ne_garde_pas_la_cle(): void
    {
        $this->serveur([self::URL.'/activate' => Http::response(['valid' => false, 'error' => 'license_not_found'])]);

        $this->actions->activer('INCONNUE');

        $this->assertSame('', $this->licence->cle());
        $this->assertSame(LicenceEtat::GRATUITE, $this->licence->etat()->etat);
    }

    public function test_revalidation_refusee_retire_les_droits_immediatement(): void
    {
        $this->serveur([self::URL.'/activate' => Http::response($this->succes())]);
        $this->actions->activer('CLE');

        $this->serveur([self::URL.'/validate' => Http::response(['valid' => false, 'error' => 'license_suspended'])]);
        $this->actions->verifier();

        $etat = $this->licence->etat();
        $this->assertSame(LicenceEtat::SUSPENDUE, $etat->etat);
        $this->assertSame(1, $this->licence->limite('max_stores'));
        $this->assertSame('', $this->reglages->texte('licence.jeton'));
        // La clé reste : une réactivation côté serveur est reprise à la prochaine vérification.
        $this->assertSame('CLE', $this->licence->cle());
    }

    public function test_serveur_injoignable_passe_en_mode_degrade_sans_retirer_les_droits(): void
    {
        $this->serveur([self::URL.'/activate' => Http::response($this->succes())]);
        $this->actions->activer('CLE');

        foreach ([Http::response('panne', 503), Http::response('pas du json', 200), fn () => throw new ConnectionException('réseau coupé')] as $panne) {
            $this->serveur([self::URL.'/validate' => $panne]);

            $reponse = $this->actions->verifier();

            $this->assertSame(ReponseLicence::INJOIGNABLE, $reponse?->resultat);
            $this->assertSame(LicenceEtat::DEGRADEE, $this->licence->etat()->etat);
            $this->assertSame(5, $this->licence->limite('max_stores'));
        }
    }

    public function test_retour_du_serveur_sort_du_mode_degrade(): void
    {
        $this->serveur([self::URL.'/activate' => Http::response($this->succes())]);
        $this->actions->activer('CLE');
        $this->serveur([self::URL.'/validate' => Http::response('', 503)]);
        $this->actions->verifier();
        $this->assertSame(LicenceEtat::DEGRADEE, $this->licence->etat()->etat);

        $this->serveur([self::URL.'/validate' => Http::response($this->succes())]);
        $this->actions->verifier();

        $this->assertSame(LicenceEtat::ACTIVE, $this->licence->etat()->etat);
    }

    public function test_cle_produit_refusee_est_un_diagnostic_qui_garde_les_droits(): void
    {
        $this->serveur([self::URL.'/activate' => Http::response($this->succes())]);
        $this->actions->activer('CLE');

        $this->serveur([self::URL.'/validate' => Http::response(['error' => 'invalid_api_key'], 401)]);
        $reponse = $this->actions->verifier();

        $this->assertTrue($reponse?->cleProduitRefusee());
        $this->assertSame(LicenceEtat::DEGRADEE, $this->licence->etat()->etat);
        $this->assertSame(LicenceEtat::DIAGNOSTIC_CLE_PRODUIT_REFUSEE, $this->licence->etat()->diagnostic);
    }

    public function test_reponse_valide_sans_jeton_ou_avec_jeton_forge_n_accorde_rien(): void
    {
        $this->serveur([self::URL.'/activate' => Http::response(['valid' => true])]);
        $this->actions->activer('CLE');
        $this->assertSame('', $this->licence->cle());

        $this->serveur([self::URL.'/activate' => Http::response(['valid' => true, 'license_token' => $this->jetonLicence($this->licence->instanceId(), autreCle: true)])]);
        $reponse = $this->actions->activer('CLE');

        $this->assertFalse($reponse->estValide());
        $this->assertSame('', $this->licence->cle());
        $this->assertSame(LicenceEtat::GRATUITE, $this->licence->etat()->etat);
    }

    public function test_sans_cle_produit_aucun_appel_reseau(): void
    {
        config(['kintai.licence.cle_produit' => '']);
        $this->serveur([]);

        $reponse = $this->actions->activer('CLE');

        $this->assertSame(ReponseLicence::REJETEE, $reponse->resultat);
        Http::assertNothingSent();
    }

    public function test_oublier_libere_le_siege_et_efface_l_etat_local(): void
    {
        $this->serveur([self::URL.'/activate' => Http::response($this->succes()), self::URL.'/deactivate' => Http::response(['valid' => true, 'freed' => true])]);
        $this->actions->activer('CLE');

        $this->actions->oublier();

        Http::assertSent(fn (Request $requete): bool => $requete->url() === self::URL.'/deactivate');
        $this->assertSame('', $this->licence->cle());
        $this->assertSame(LicenceEtat::GRATUITE, $this->licence->etat()->etat);
        $this->assertSame('', $this->reglages->texte('licence.jeton'));
    }

    public function test_oublier_fonctionne_meme_si_le_serveur_est_injoignable(): void
    {
        $this->serveur([self::URL.'/activate' => Http::response($this->succes())]);
        $this->actions->activer('CLE');

        $this->serveur([self::URL.'/deactivate' => Http::response('', 500)]);
        $this->actions->oublier();

        $this->assertSame('', $this->licence->cle());
    }

    public function test_la_commande_planifiee_revalide_et_ne_plante_jamais_sur_une_panne(): void
    {
        $this->serveur([self::URL.'/activate' => Http::response($this->succes())]);
        $this->actions->activer('CLE');

        $this->serveur([self::URL.'/validate' => Http::response('', 503)]);
        $this->artisan('kintai:licence:verifier')->expectsOutputToContain('mode dégradé')->assertExitCode(0);

        $this->serveur([self::URL.'/validate' => Http::response($this->succes(['limits' => ['max_stores' => 9]]))]);
        $this->artisan('kintai:licence:verifier')->expectsOutputToContain('Licence valide')->assertExitCode(0);
        $this->assertSame(9, $this->licence->limite('max_stores'));
    }

    public function test_la_commande_est_sans_effet_en_saas_et_sans_cle(): void
    {
        $this->serveur([]);

        $this->artisan('kintai:licence:verifier')->expectsOutputToContain('Aucune clé')->assertExitCode(0);

        config(['kintai.mode' => 'saas']);
        $this->artisan('kintai:licence:verifier')->expectsOutputToContain('sans objet')->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_la_verification_est_planifiee_chaque_jour(): void
    {
        $evenements = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($evenement): bool => str_contains((string) $evenement->command, 'kintai:licence:verifier'));

        $this->assertCount(1, $evenements);
        $this->assertSame('0 0 * * *', $evenements->first()->expression);
    }
}
