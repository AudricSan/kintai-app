<?php

declare(strict_types=1);

namespace Tests\Feature\Install;

use App\Auth\Permissions;
use App\Install\Installateur;
use App\Install\InstallationRefusee;
use App\Install\Page;
use App\Install\Prerequis;
use App\Install\Verrou;
use App\Models\Organization;
use App\Models\User;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\Concerns\CreeBaseInstallation;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Installateur : verrou, prérequis, écriture du .env, première organisation et propriétaire, reprise, page web. */
final class InstallationTest extends TenancyTestCase
{
    use CreeBaseInstallation;

    protected function setUp(): void
    {
        parent::setUp();

        config(['kintai.mode' => 'selfhosted']);
        $this->creerBaseInstallation();
    }

    private function installateur(): Installateur
    {
        return new Installateur($this->baseInstallation);
    }

    public function test_le_verrou_couvre_les_installations_existantes_et_la_reprise(): void
    {
        $verrou = new Verrou($this->baseInstallation);
        $this->assertFalse($verrou->installe(), 'base vierge');

        File::put($this->baseInstallation.'/.env', "APP_NAME=Kintai\nAPP_KEY=\n");
        $this->assertFalse($verrou->installe(), '.env sans clé : copie de .env.example, pas installé');

        File::put($this->baseInstallation.'/.env', "APP_KEY=base64:abcdef\n");
        $this->assertTrue($verrou->installe(), 'instance existante (mise à jour livrant install.php) : verrouillée sans fichier de verrou');

        // Installation interrompue : le drapeau rend la reprise possible malgré la clé déjà écrite.
        $verrou->demarrer();
        $this->assertFalse($verrou->installe());

        $verrou->terminer();
        $this->assertTrue($verrou->installe());
        $this->assertFileDoesNotExist($verrou->fichierEnCours());

        // Le fichier de verrou suffit même sans .env.
        File::delete($this->baseInstallation.'/.env');
        $this->assertTrue($verrou->installe());
    }

    public function test_prerequis_une_base_complete_passe_une_base_incomplete_bloque(): void
    {
        $this->assertFalse((new Prerequis($this->baseInstallation))->bloquant());

        File::deleteDirectory($this->baseInstallation.'/vendor');
        File::delete($this->baseInstallation.'/public/build/manifest.json');
        $lignes = (new Prerequis($this->baseInstallation))->verifier();

        $this->assertTrue((new Prerequis($this->baseInstallation))->bloquant());
        $echecs = array_column(array_filter($lignes, fn (array $l): bool => ! $l['ok'] && $l['critique']), 'cle');
        $this->assertEqualsCanonicalizing(['vendor', 'assets'], $echecs);
        $this->assertTrue((new Prerequis($this->baseInstallation.'/inexistant'))->bloquant());
    }

    public function test_installation_sqlite_cree_env_organisation_proprietaire_et_verrou(): void
    {
        $licence = $this->installateur()->installer($this->saisieValide(), fn () => $this->app);

        $this->assertSame(Installateur::LICENCE_IGNOREE, $licence);

        $env = (string) file_get_contents($this->baseInstallation.'/.env');
        $this->assertMatchesRegularExpression('/^APP_KEY=base64:[A-Za-z0-9+\/=]{44}$/m', $env);
        foreach (['APP_ENV=production', 'APP_DEBUG=false', 'KINTAI_MODE=selfhosted', 'DB_CONNECTION=sqlite', 'APP_URL=https://kintai.example.test', 'QUEUE_CONNECTION=sync'] as $ligne) {
            $this->assertStringContainsString($ligne, $env);
        }
        // Aucun mot de passe nulle part dans le .env, et le modèle reste le point de départ.
        $this->assertStringNotContainsString('Motdepasse', $env);
        $this->assertStringContainsString('SESSION_DRIVER=database', $env);

        $this->assertFileExists($this->baseInstallation.'/database/database.sqlite');
        $this->assertFileExists($this->baseInstallation.'/storage/installed.lock');
        $this->assertFileDoesNotExist($this->baseInstallation.'/storage/install.pending');

        $organisation = Organization::query()->firstOrFail();
        $this->assertSame('Café du Port', $organisation->nom);
        $this->assertSame('cafe-du-port', $organisation->slug);

        $organisation->run(function (): void {
            $proprietaire = User::query()->firstOrFail();
            $this->assertSame('alice@example.test', $proprietaire->email);
            $this->assertSame('fr', $proprietaire->locale);
            $this->assertTrue(Hash::check('Motdepasse-Solide1', $proprietaire->password));
            $this->assertTrue(Permissions::allows($proprietaire, 'admin.api'));
            $this->assertTrue(Permissions::allows($proprietaire, 'roles.manage'));
        });
    }

    public function test_une_seconde_installation_est_refusee_et_ne_touche_a_rien(): void
    {
        $this->installateur()->installer($this->saisieValide(), fn () => $this->app);
        $env = (string) file_get_contents($this->baseInstallation.'/.env');

        try {
            $this->installateur()->installer($this->saisieValide(), fn () => $this->app);
            $this->fail('Une seconde installation a été acceptée.');
        } catch (InstallationRefusee $e) {
            $this->assertSame('install.err_locked', $e->cleTraduction);
        }

        $this->assertSame($env, (string) file_get_contents($this->baseInstallation.'/.env'));
        $this->assertSame(1, Organization::query()->count());
    }

    public function test_une_installation_interrompue_se_reprend_sans_doublon(): void
    {
        try {
            $this->installateur()->installer($this->saisieValide(), fn () => throw new RuntimeException('panne simulée'));
            $this->fail('La panne aurait dû interrompre.');
        } catch (InstallationRefusee $e) {
            // Le message montré ne contient aucun détail technique.
            $this->assertSame('install.err_failed', $e->cleTraduction);
        }

        $verrou = new Verrou($this->baseInstallation);
        $this->assertFileExists($this->baseInstallation.'/.env');
        $this->assertFileExists($verrou->fichierEnCours());
        $this->assertFalse($verrou->installe(), 'la reprise doit rester possible');

        $this->installateur()->installer($this->saisieValide(), fn () => $this->app);
        // Et une reprise après un succès partiel (organisation déjà créée) ne duplique rien.
        File::delete($verrou->fichierVerrou());
        $verrou->demarrer();
        $this->installateur()->installer($this->saisieValide(), fn () => $this->app);

        $this->assertSame(1, Organization::query()->count());
        $this->assertSame(1, Organization::query()->firstOrFail()->run(fn (): int => User::query()->count()));
    }

    public function test_mysql_injoignable_est_refuse_avant_toute_ecriture(): void
    {
        if (! extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('pdo_mysql absent.');
        }

        $saisie = ['base' => 'mysql', 'db_hote' => '127.0.0.1', 'db_port' => '1', 'db_nom' => 'kintai', 'db_utilisateur' => 'secret-user', 'db_mot_de_passe' => 'secret-pass'] + $this->saisieValide();

        try {
            $this->installateur()->installer($saisie, fn () => $this->app);
            $this->fail('Une base injoignable a été acceptée.');
        } catch (InstallationRefusee $e) {
            $this->assertSame('install.err_db_connect', $e->cleTraduction);
            $this->assertStringNotContainsString('secret', $e->getMessage());
        }

        $this->assertFileDoesNotExist($this->baseInstallation.'/.env');
        $this->assertFileDoesNotExist($this->baseInstallation.'/storage/install.pending');
    }

    public function test_les_valeurs_mysql_sont_ecrites_sans_injection(): void
    {
        $env = (new \ReflectionMethod(Installateur::class, 'contenuEnv'));
        $saisie = ['base' => 'mysql', 'db_hote' => 'db.exemple', 'db_port' => '3306', 'db_nom' => 'kintai', 'db_utilisateur' => 'u', 'db_mot_de_passe' => 'p"a\\ss$X#'] + $this->saisieValide();

        $contenu = (string) $env->invoke($this->installateur(), $saisie);
        $lu = Dotenv::parse($contenu);

        $this->assertSame('p"a\\ss$X#', $lu['DB_PASSWORD']);
        $this->assertSame('mysql', $lu['DB_CONNECTION']);
        $this->assertSame('selfhosted', $lu['KINTAI_MODE']);
    }

    public function test_la_licence_n_est_activee_que_si_un_serveur_est_configure(): void
    {
        $saisie = ['licence_cle' => 'CLE-DE-TEST'] + $this->saisieValide();

        $this->assertSame(Installateur::LICENCE_SANS_SERVEUR, $this->installateur()->installer($saisie, fn () => $this->app));
    }

    public function test_le_slug_est_ascii(): void
    {
        $this->assertSame('cafe-du-port', Installateur::slug('Café du Port'));
        $this->assertSame('organisation', Installateur::slug('日本語'));
        $this->assertLessThanOrEqual(60, strlen(Installateur::slug(str_repeat('abc ', 40))));
    }

    public function test_la_page_est_un_simple_appel_sans_etat(): void
    {
        $page = new Page($this->baseInstallation, fn () => $this->app);

        $this->assertSame(200, $page->repondre('GET', [], [], [], [])['statut']);
    }

    public function test_une_instance_configuree_par_l_environnement_reste_verrouillee(): void
    {
        // Ni .env ni verrou (Docker, php-fpm) : l'APP_KEY du processus suffit.
        $page = new Page($this->baseInstallation, fn () => $this->app);

        $this->assertSame(403, $page->repondre('GET', [], [], [], ['APP_KEY' => 'base64:abcdef'])['statut']);
        $this->assertSame(200, $page->repondre('GET', [], [], [], ['APP_KEY' => ''])['statut']);
        $this->assertTrue((new Verrou($this->baseInstallation, ['APP_KEY' => 'base64:abcdef']))->installe());

        $this->expectException(InstallationRefusee::class);
        (new Installateur($this->baseInstallation, ['APP_KEY' => 'base64:abcdef']))->installer($this->saisieValide(), fn () => $this->app);
    }

    public function test_une_base_qui_contient_deja_une_organisation_n_est_jamais_reprise_en_main(): void
    {
        // Sans .env ni verrou, mais la VRAIE base (variables d'environnement) porte déjà une organisation et ses clients.
        $existante = $this->organisation('cliente', 'cliente.example.test');
        $existante->run(fn () => User::factory()->create(['email' => 'patron@cliente.test']));

        try {
            $this->installateur()->installer($this->saisieValide(), fn () => $this->app);
            $this->fail("L'installateur a repris une instance existante.");
        } catch (InstallationRefusee $e) {
            $this->assertSame('install.err_locked', $e->cleTraduction);
        }

        $this->assertSame(1, $existante->run(fn (): int => User::query()->count()), 'aucun utilisateur ajouté');
        $this->assertSame(1, Organization::query()->count());
        // Ce que la requête avait écrit est retiré : pas de .env orphelin, pas de drapeau.
        $this->assertFileDoesNotExist($this->baseInstallation.'/.env');
        $this->assertFileDoesNotExist($this->baseInstallation.'/storage/install.pending');
        $this->assertFileDoesNotExist($this->baseInstallation.'/storage/installed.lock');
    }

    public function test_une_reprise_avec_une_autre_adresse_que_le_proprietaire_existant_est_refusee(): void
    {
        $this->installateur()->installer($this->saisieValide(), fn () => $this->app);
        $verrou = new Verrou($this->baseInstallation);
        File::delete($verrou->fichierVerrou());
        $verrou->demarrer();

        try {
            $this->installateur()->installer(['proprietaire_email' => 'pirate@example.test'] + $this->saisieValide(), fn () => $this->app);
            $this->fail('Une reprise avec un autre propriétaire a été acceptée.');
        } catch (InstallationRefusee $e) {
            $this->assertSame('install.err_locked', $e->cleTraduction);
        }

        $emails = Organization::query()->firstOrFail()->run(fn (): array => User::query()->pluck('email')->all());
        $this->assertSame(['alice@example.test'], $emails);
        // La reprise légitime (même adresse) reste possible : le drapeau n'a pas été retiré.
        $this->assertFileExists($verrou->fichierEnCours());
        $this->installateur()->installer($this->saisieValide(), fn () => $this->app);
        $this->assertSame(1, Organization::query()->firstOrFail()->run(fn (): int => User::query()->count()));
    }

    public function test_le_mode_saas_impose_par_l_environnement_est_refuse(): void
    {
        // Le `.env` écrit dit « selfhosted », mais l'environnement du processus l'emporte : la garde relit la configuration réelle.
        config(['kintai.mode' => 'saas']);

        try {
            $this->installateur()->installer($this->saisieValide(), fn () => $this->app);
            $this->fail("L'installation a été acceptée en mode SaaS.");
        } catch (InstallationRefusee $e) {
            $this->assertSame('install.err_locked', $e->cleTraduction);
        }

        $this->assertSame(0, Organization::query()->count());
        $this->assertFileDoesNotExist($this->baseInstallation.'/.env');
    }
}
