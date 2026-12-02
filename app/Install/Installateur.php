<?php

declare(strict_types=1);

namespace App\Install;

use App\Licence\ActionsLicence;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use PDO;
use PDOException;
use Throwable;

/**
 * Installation de l'instance auto-hébergée : contrôle de la base, écriture du `.env`, migrations, première organisation
 * et son propriétaire, licence (facultative), verrou. Aucun secret n'est écrit ailleurs que dans le `.env` (créé en 0600) ;
 * aucun secret n'est renvoyé à l'appelant (les messages sont des clés de traduction).
 *
 * Reprenable : une installation interrompue après l'écriture du `.env` se relance (migrations, organisation et
 * propriétaire sont idempotents). `$demarrer` démarre l'application Laravel APRÈS l'écriture du `.env` (injecté pour les tests).
 */
final class Installateur
{
    public const LICENCE_IGNOREE = 'ignoree';

    public const LICENCE_ACTIVEE = 'activee';

    public const LICENCE_ECHEC = 'echec';

    public const LICENCE_SANS_SERVEUR = 'sans_serveur';

    /** @param  array<array-key, mixed>  $env  variables d'environnement du processus (voir Verrou) */
    public function __construct(private readonly string $base, private readonly array $env = []) {}

    /**
     * @param  array<string, string>  $s  saisie validée (voir Saisie::valider)
     * @param  callable(): Application  $demarrer
     * @return string résultat de l'étape licence (constantes LICENCE_*)
     *
     * @throws InstallationRefusee
     */
    public function installer(array $s, callable $demarrer): string
    {
        $verrou = new Verrou($this->base, $this->env);

        if ($verrou->installe()) {
            throw new InstallationRefusee('install.err_locked');
        }

        $this->preparerBase($s);
        $env = $this->contenuEnv($s);

        // Une reprise (drapeau déjà posé par une installation interrompue) est la seule situation où une organisation peut déjà exister.
        $reprise = is_file($verrou->fichierEnCours());

        // Le drapeau d'abord : si l'écriture échoue à mi-chemin, l'installation reste reprenable.
        $verrou->demarrer();
        $this->ecrireEnv($env);
        @unlink($this->base.'/bootstrap/cache/config.php');

        try {
            $app = $demarrer();
            $this->refuserInstanceExistante($reprise, $s['proprietaire_email']);
            $app->make(Kernel::class)->call('migrate', ['--force' => true]);
            $organisation = $this->organisation($s);
            $this->proprietaire($organisation, $s);
            $licence = $this->licence($app, $s['licence_cle']);
        } catch (InstallationRefusee $e) {
            // Refus : on retire ce que cette requête a écrit (le .env n'a de sens que pour une installation qui aboutit).
            @unlink($this->base.'/.env');

            if (! $reprise) {
                @unlink($verrou->fichierEnCours());
            }

            throw $e;
        } catch (Throwable $e) {
            // Le détail technique va dans le journal du serveur, jamais dans la page (il peut citer un identifiant).
            error_log('Installation Kintai interrompue : '.$e::class);

            throw new InstallationRefusee('install.err_failed');
        }

        $verrou->terminer();

        return $licence;
    }

    /**
     * Contrôle la base choisie AVANT toute écriture : connexion, et droit de créer des bases (une par organisation).
     *
     * @param  array<string, string>  $s
     */
    private function preparerBase(array $s): void
    {
        if ($s['base'] === 'sqlite') {
            $fichier = $this->base.'/database/database.sqlite';

            if (! is_file($fichier) && @file_put_contents($fichier, '') === false) {
                throw new InstallationRefusee('install.err_db_sqlite');
            }

            return;
        }

        try {
            $pdo = new PDO(
                'mysql:host='.$s['db_hote'].';port='.$s['db_port'].';dbname='.$s['db_nom'],
                $s['db_utilisateur'],
                $s['db_mot_de_passe'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
            );
        } catch (PDOException) {
            throw new InstallationRefusee('install.err_db_connect');
        }

        // Une base par organisation : l'utilisateur doit pouvoir en créer (essai sur une base jetable).
        $essai = 'kintai_essai_'.bin2hex(random_bytes(4));

        try {
            $pdo->exec("CREATE DATABASE `{$essai}`");
            $pdo->exec("DROP DATABASE `{$essai}`");
        } catch (PDOException) {
            throw new InstallationRefusee('install.err_db_create');
        }
    }

    /**
     * @param  array<string, string>  $s
     */
    private function contenuEnv(array $s): string
    {
        $modele = is_file($this->base.'/.env.example') ? (string) file_get_contents($this->base.'/.env.example') : '';

        $valeurs = [
            'APP_NAME' => 'Kintai',
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_DEBUG' => 'false',
            'APP_URL' => $s['app_url'],
            'APP_LOCALE' => $s['langue'],
            'LOG_LEVEL' => 'warning',
            'KINTAI_MODE' => 'selfhosted',
            'DB_CONNECTION' => $s['base'],
            // Sans processus de file d'attente (hébergement mutualisé), les envois partent dans la requête ; à passer en `database` avec un worker.
            'QUEUE_CONNECTION' => 'sync',
        ];

        if ($s['base'] === 'mysql') {
            $valeurs += [
                'DB_HOST' => $s['db_hote'],
                'DB_PORT' => $s['db_port'],
                'DB_DATABASE' => $s['db_nom'],
                'DB_USERNAME' => $s['db_utilisateur'],
                'DB_PASSWORD' => $s['db_mot_de_passe'],
            ];
        }

        return FichierEnv::appliquer($modele, $valeurs);
    }

    private function ecrireEnv(string $contenu): void
    {
        $chemin = $this->base.'/.env';
        $provisoire = $chemin.'.tmp';

        if (@file_put_contents($provisoire, $contenu) === false) {
            throw new InstallationRefusee('install.err_env_write');
        }

        // Lisible par le seul propriétaire (sans effet sous Windows, sans conséquence).
        @chmod($provisoire, 0600);

        if (! @rename($provisoire, $chemin)) {
            @unlink($provisoire);

            throw new InstallationRefusee('install.err_env_write');
        }
    }

    /**
     * Garde finale, une fois l'application démarrée (c'est seulement là qu'on voit la VRAIE base : un `.env` de l'environnement
     * du processus l'emporte sur celui qu'on vient d'écrire). L'installateur ne crée qu'une instance auto-hébergée VIERGE :
     *  - mode SaaS (même fixé par l'environnement) : refus ;
     *  - une organisation existe et ce n'est pas une reprise : refus (sinon : prise de contrôle du propriétaire) ;
     *  - reprise, organisation déjà dotée d'un propriétaire qui n'a pas cette adresse : refus.
     *
     * @throws InstallationRefusee
     */
    private function refuserInstanceExistante(bool $reprise, string $email): void
    {
        if (config('kintai.mode') !== 'selfhosted') {
            throw new InstallationRefusee('install.err_locked');
        }

        $existante = Organization::query()->first();

        if (! $existante instanceof Organization) {
            return;
        }

        if (! $reprise) {
            throw new InstallationRefusee('install.err_locked');
        }

        $proprietaires = $existante->run(fn (): array => RoleAssignment::query()
            ->where('role_id', Role::owner()->id)->whereNull('store_id')->pluck('user_id')->map(
                fn ($id): string => (string) User::query()->whereKey($id)->value('email'),
            )->all());

        if ($proprietaires !== [] && ! in_array(mb_strtolower($email), $proprietaires, true)) {
            throw new InstallationRefusee('install.err_locked');
        }
    }

    /** @param  array<string, string>  $s */
    private function organisation(array $s): Organization
    {
        $existante = Organization::query()->first();

        if ($existante instanceof Organization) {
            return $existante;
        }

        $creee = Organization::create(['nom' => $s['organisation_nom'], 'slug' => self::slug($s['organisation_nom'])]);

        return $creee;
    }

    /** @param  array<string, string>  $s */
    private function proprietaire(Organization $organisation, array $s): void
    {
        $organisation->run(function () use ($s): void {
            $email = mb_strtolower($s['proprietaire_email']);
            $utilisateur = User::query()->where('email', $email)->first()
                ?? User::query()->create([
                    'nom' => $s['proprietaire_nom'],
                    'email' => $email,
                    'password' => $s['mot_de_passe'],
                    'locale' => $s['langue'],
                ]);

            RoleAssignment::grantOwner($utilisateur);
        });
    }

    /** Étape facultative et jamais bloquante : une licence qui échoue n'empêche pas d'utiliser Kintai (palier gratuit). */
    private function licence(Application $app, string $cle): string
    {
        if ($cle === '') {
            return self::LICENCE_IGNOREE;
        }

        if ((string) config('kintai.licence.url') === '') {
            return self::LICENCE_SANS_SERVEUR;
        }

        try {
            return $app->make(ActionsLicence::class)->activer($cle)->estValide() ? self::LICENCE_ACTIVEE : self::LICENCE_ECHEC;
        } catch (Throwable) {
            return self::LICENCE_ECHEC;
        }
    }

    /** Identifiant d'organisation lisible (ASCII), sans dépendre du framework. */
    public static function slug(string $nom): string
    {
        // Accents retirés par décomposition Unicode (indépendant de la locale du système, contrairement à iconv).
        $decompose = class_exists(\Normalizer::class) ? (string) \Normalizer::normalize($nom, \Normalizer::FORM_D) : $nom;
        $ascii = strtr(
            (string) preg_replace('/\p{Mn}+/u', '', $decompose),
            ['œ' => 'oe', 'æ' => 'ae', 'ß' => 'ss', 'ø' => 'o', 'ł' => 'l', 'đ' => 'd', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n'],
        );
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');

        return $slug === '' ? 'organisation' : substr($slug, 0, 60);
    }
}
