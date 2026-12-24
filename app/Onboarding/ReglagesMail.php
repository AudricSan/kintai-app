<?php

declare(strict_types=1);

namespace App\Onboarding;

use App\Mail\EssaiMail;
use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Réglages d'envoi des e-mails de l'organisation courante (table tenant `settings`, clés `mail.*`).
 *
 * Les e-mails partent par des notifications Laravel qui lisent `config('mail.*')` : {@see self::appliquer()}
 * y recopie les réglages de l'organisation dès que son contexte est initialisé (aussi dans un worker de file),
 * et {@see self::restaurer()} remet la configuration d'origine à la fin, pour qu'une organisation ne
 * hérite jamais de celle traitée avant elle dans un processus long.
 *
 * Le mot de passe SMTP est stocké chiffré, jamais renvoyé par {@see self::lire()}, jamais journalisé : en cas
 * d'échec on ne journalise que la classe de l'exception (son message peut citer l'hôte ou l'utilisateur).
 *
 * En mode SaaS, l'hôte est saisi par un Owner d'organisation : il ne doit pas permettre d'atteindre le réseau
 * interne du serveur (SSRF). Hôtes locaux, adresses privées ou réservées et noms qui y mènent sont refusés,
 * et les ports sont limités. Limite connue : le DNS est vérifié à l'enregistrement et à l'essai, pas à chaque
 * envoi (une réponse DNS modifiée ensuite échapperait au contrôle).
 *
 * Enregistré en singleton : l'instantané de configuration d'origine vit avec l'application, pas dans un état statique.
 */
final class ReglagesMail
{
    public const PILOTE_LOG = 'log';

    public const PILOTE_SMTP = 'smtp';

    /** Chiffrement => schéma Symfony Mailer : TLS implicite (smtps) ou STARTTLS opportuniste (smtp). */
    public const CHIFFREMENTS = ['smtps', 'smtp'];

    /** Ports SMTP admis en mode SaaS. */
    public const PORTS_SAAS = [25, 465, 587, 2525];

    private const PREFIXE = 'mail.';

    /** Suffixes de noms réservés à un usage interne : jamais joignables comme serveur d'envoi en SaaS. */
    private const SUFFIXES_INTERDITS = ['localhost', 'local', 'internal', 'localdomain', 'lan', 'intranet', 'home.arpa'];

    /** @var array<string, mixed>|null configuration d'origine, tant que celle d'une organisation est appliquée */
    private ?array $origine = null;

    /**
     * Réglages à afficher, sans mot de passe : seul un booléen indique s'il est défini.
     *
     * @return array{pilote: string, adresse: string, nom: string, hote: string, port: string, utilisateur: string, chiffrement: string, mot_de_passe_defini: bool}
     */
    public function lire(): array
    {
        $r = $this->charger();
        $chiffrement = (string) ($r['mail.chiffrement'] ?? '');

        return [
            'pilote' => ($r['mail.pilote'] ?? null) === self::PILOTE_SMTP ? self::PILOTE_SMTP : self::PILOTE_LOG,
            'adresse' => (string) ($r['mail.expediteur_adresse'] ?? ''),
            'nom' => (string) ($r['mail.expediteur_nom'] ?? ''),
            'hote' => (string) ($r['mail.hote'] ?? ''),
            'port' => (string) ($r['mail.port'] ?? '465'),
            'utilisateur' => (string) ($r['mail.utilisateur'] ?? ''),
            'chiffrement' => in_array($chiffrement, self::CHIFFREMENTS, true) ? $chiffrement : 'smtps',
            'mot_de_passe_defini' => ($r['mail.mot_de_passe'] ?? '') !== '',
        ];
    }

    /** Vrai si des réglages mail ont déjà été enregistrés pour l'organisation. */
    public function estEnregistre(): bool
    {
        return isset($this->charger()['mail.pilote']);
    }

    /**
     * Valide et enregistre. Un mot de passe vide conserve l'actuel ; `effacer_mot_de_passe` le supprime.
     * En pilote « log », seuls pilote et expéditeur sont pris en compte (les réglages SMTP existants restent).
     *
     * @param  array<string, mixed>  $v
     * @return array<string, string> clé de traduction par champ, vide si tout va bien
     */
    public function enregistrer(array $v): array
    {
        $d = [];
        foreach (['pilote', 'adresse', 'nom', 'hote', 'port', 'utilisateur', 'chiffrement'] as $champ) {
            $valeur = $v[$champ] ?? null;
            $d[$champ] = is_string($valeur) ? trim($valeur) : (is_int($valeur) ? (string) $valeur : '');
        }
        $motDePasse = is_string($v['mot_de_passe'] ?? null) ? $v['mot_de_passe'] : '';
        $effacer = filter_var($v['effacer_mot_de_passe'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $erreurs = ErreursSaisie::valider($d, [
            'adresse' => ['nullable', 'string', 'max:255', 'email'],
            'nom' => ['nullable', 'string', 'max:100'],
        ]);

        if (! in_array($d['pilote'], [self::PILOTE_LOG, self::PILOTE_SMTP], true)) {
            $erreurs['pilote'] = 'onboarding.error_invalid';
        }

        if ($d['pilote'] === self::PILOTE_SMTP) {
            $erreurs += $this->erreursSmtp($d, $motDePasse);
        }

        if ($erreurs !== []) {
            return $erreurs;
        }

        DB::transaction(function () use ($d, $motDePasse, $effacer): void {
            $this->ecrire('pilote', $d['pilote']);
            $this->ecrire('expediteur_adresse', $d['adresse']);
            $this->ecrire('expediteur_nom', $d['nom']);

            if ($d['pilote'] === self::PILOTE_SMTP) {
                $this->ecrire('hote', strtolower($d['hote']));
                $this->ecrire('port', $d['port']);
                $this->ecrire('utilisateur', $d['utilisateur']);
                $this->ecrire('chiffrement', $d['chiffrement']);

                if ($effacer) {
                    $this->ecrire('mot_de_passe', null);
                } elseif ($motDePasse !== '') {
                    $this->ecrire('mot_de_passe', Crypt::encryptString($motDePasse));
                }
            }
        });

        // Les envois suivants de cette même requête ou de ce même worker utilisent déjà les nouveaux réglages.
        $this->appliquer();

        return [];
    }

    /**
     * Recopie les réglages de l'organisation dans `config('mail.*')`. Ne lève jamais : un échec (table
     * absente, mot de passe indéchiffrable...) laisse la configuration d'origine, jamais une requête en erreur.
     */
    public function appliquer(): void
    {
        try {
            // Une seule lecture ; l'éventuelle configuration d'une autre organisation est d'abord retirée.
            $r = $this->charger();
            $this->retablir();

            if ($r === []) {
                return;
            }

            $this->origine = [
                'mail.default' => config('mail.default'),
                'mail.mailers.smtp' => config('mail.mailers.smtp'),
                'mail.from' => config('mail.from'),
            ];

            $pilote = $r['mail.pilote'] ?? null;

            if ($pilote === self::PILOTE_SMTP) {
                $hote = (string) ($r['mail.hote'] ?? '');

                // Sans nouvelle résolution DNS ici (coût à chaque requête) : on refuse au moins les formes littérales.
                if ($hote !== '' && $this->hoteAutorise($hote, false)) {
                    $chiffrement = (string) ($r['mail.chiffrement'] ?? '');
                    config([
                        'mail.default' => 'smtp',
                        'mail.mailers.smtp.url' => null,
                        'mail.mailers.smtp.host' => $hote,
                        'mail.mailers.smtp.port' => (int) ($r['mail.port'] ?? 465),
                        'mail.mailers.smtp.scheme' => in_array($chiffrement, self::CHIFFREMENTS, true) ? $chiffrement : 'smtps',
                        'mail.mailers.smtp.username' => ($r['mail.utilisateur'] ?? '') !== '' ? $r['mail.utilisateur'] : null,
                        'mail.mailers.smtp.password' => $this->motDePasse($r),
                        'mail.mailers.smtp.timeout' => 10,
                    ]);
                } else {
                    // Réglage refusé : rien ne doit partir vers un hôte douteux.
                    config(['mail.default' => 'log']);
                }
            } elseif ($pilote === self::PILOTE_LOG) {
                config(['mail.default' => 'log']);
            }

            if (($r['mail.expediteur_adresse'] ?? '') !== '') {
                config(['mail.from.address' => $r['mail.expediteur_adresse']]);
            }
            if (($r['mail.expediteur_nom'] ?? '') !== '') {
                config(['mail.from.name' => $r['mail.expediteur_nom']]);
            }

            $this->purger();
        } catch (Throwable $e) {
            $this->journaliser('Réglages mail non appliqués', $e);
        }
    }

    /** Remet la configuration d'origine (fin du contexte de l'organisation). */
    public function restaurer(): void
    {
        try {
            $this->retablir();
        } catch (Throwable $e) {
            $this->journaliser('Réglages mail non restaurés', $e);
        }
    }

    /**
     * Envoie un message d'essai avec les réglages enregistrés. Renvoie faux en cas d'échec,
     * sans détail (le message d'erreur d'un serveur SMTP peut contenir des identifiants).
     */
    public function envoyerEssai(string $a): bool
    {
        if (filter_var($a, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        try {
            $this->appliquer();

            $r = $this->charger();
            if (($r['mail.pilote'] ?? null) === self::PILOTE_SMTP && ! $this->hoteAutorise((string) ($r['mail.hote'] ?? ''), true)) {
                return false;
            }

            Mail::to($a)->send(new EssaiMail);

            return true;
        } catch (Throwable $e) {
            $this->journaliser('Essai d\'envoi mail en échec', $e);

            return false;
        }
    }

    /**
     * Hôte SMTP acceptable ? Hors SaaS, toute forme d'hôte syntaxiquement correcte. En SaaS : nom public
     * (au moins un point, extension alphabétique, pas de suffixe interne) ou adresse IP globale, et,
     * avec `$dns`, toutes les adresses auxquelles il se résout doivent être publiques.
     */
    public function hoteAutorise(string $hote, bool $dns = true): bool
    {
        $h = strtolower(rtrim(trim($hote), '.'));

        if ($h === '' || strlen($h) > 253) {
            return false;
        }

        if (! $this->saas()) {
            return preg_match('/^[a-z0-9_.\-:\[\]]+$/', $h) === 1;
        }

        // Adresse littérale (IPv6 éventuellement entre crochets).
        $ip = trim($h, '[]');
        if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return $this->ipPublique($ip);
        }

        // Un nom doit avoir au moins un point et une extension alphabétique : « 127.1 », « 0x7f.1 » ou « db » sont refusés.
        if (preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])?$/', $h) !== 1) {
            return false;
        }

        foreach (self::SUFFIXES_INTERDITS as $suffixe) {
            if ($h === $suffixe || str_ends_with($h, '.'.$suffixe)) {
                return false;
            }
        }

        if (! $dns) {
            return true;
        }

        $adresses = app(ResolveurDns::class)->adresses($h);

        if ($adresses === []) {
            return false;
        }

        foreach ($adresses as $adresse) {
            if (! $this->ipPublique($adresse)) {
                return false;
            }
        }

        return true;
    }

    public function portAutorise(int $port): bool
    {
        return $this->saas() ? in_array($port, self::PORTS_SAAS, true) : ($port >= 1 && $port <= 65535);
    }

    /**
     * @param  array<string, string>  $d
     * @return array<string, string>
     */
    private function erreursSmtp(array $d, string $motDePasse): array
    {
        $erreurs = ErreursSaisie::valider($d + ['mdp' => $motDePasse], [
            'hote' => ['required', 'string', 'max:255'],
            'port' => ['required', 'integer'],
            'utilisateur' => ['nullable', 'string', 'max:255'],
            'adresse' => ['required'],
            'mdp' => ['nullable', 'string', 'max:255'],
        ]);

        if (isset($erreurs['mdp'])) {
            $erreurs['mot_de_passe'] = $erreurs['mdp'];
            unset($erreurs['mdp']);
        }

        if (! in_array($d['chiffrement'], self::CHIFFREMENTS, true)) {
            $erreurs['chiffrement'] = 'onboarding.error_invalid';
        }

        if (! isset($erreurs['port']) && ! $this->portAutorise((int) $d['port'])) {
            $erreurs['port'] = 'onboarding.mail_error_port';
        }

        if (! isset($erreurs['hote']) && ! $this->hoteAutorise($d['hote'])) {
            $erreurs['hote'] = 'onboarding.mail_error_host';
        }

        return $erreurs;
    }

    private function saas(): bool
    {
        return config('kintai.mode') === 'saas';
    }

    /** Adresse IP routable publiquement : ni privée, ni réservée, ni locale, ni CGNAT, y compris derrière IPv4-mappée/NAT64. */
    private function ipPublique(string $ip): bool
    {
        $ip = trim($ip, '[]');
        $binaire = filter_var($ip, FILTER_VALIDATE_IP) !== false ? inet_pton($ip) : false;

        if ($binaire === false) {
            return false;
        }

        // IPv6 qui embarque une IPv4 (::ffff:a.b.c.d, ::a.b.c.d, 64:ff9b::a.b.c.d) : on juge l'IPv4 contenue.
        if (strlen($binaire) === 16) {
            $debut = substr($binaire, 0, 12);
            if ($debut === str_repeat("\0", 10)."\xff\xff" || $debut === str_repeat("\0", 12) || $debut === "\x00\x64\xff\x9b".str_repeat("\0", 8)) {
                $ip = (string) inet_ntop(substr($binaire, 12));
            }
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }

    /** @return array<string, string> réglages `mail.*` de l'organisation courante */
    private function charger(): array
    {
        /** @var array<string, string> $r */
        $r = Setting::query()->where('key', 'like', self::PREFIXE.'%')->pluck('value', 'key')->map(static fn ($v): string => (string) $v)->all();

        return $r;
    }

    /** @param  array<string, string>  $r */
    private function motDePasse(array $r): ?string
    {
        $chiffre = $r['mail.mot_de_passe'] ?? '';

        if ($chiffre === '') {
            return null;
        }

        try {
            return Crypt::decryptString($chiffre);
        } catch (DecryptException) {
            // Clé d'application changée : comme si aucun mot de passe n'était défini.
            return null;
        }
    }

    private function ecrire(string $cle, ?string $valeur): void
    {
        if ($valeur === null || $valeur === '') {
            Setting::query()->where('key', self::PREFIXE.$cle)->delete();

            return;
        }

        Setting::query()->updateOrCreate(['key' => self::PREFIXE.$cle], ['value' => $valeur]);
    }

    private function retablir(): void
    {
        if ($this->origine === null) {
            return;
        }

        config($this->origine);
        $this->origine = null;
        $this->purger();
    }

    /** Oublie les mailers déjà construits : sans cela ils garderaient l'ancienne configuration. */
    private function purger(): void
    {
        // Typé large : Larastan voit toujours un MailManager, mais Mail::fake() lie un MailFake à sa place.
        /** @var object $gestionnaire */
        $gestionnaire = app('mail.manager');

        // Mail::fake() remplace le gestionnaire par un faux sans purge : rien à faire alors.
        if ($gestionnaire instanceof MailManager) {
            foreach (array_keys((array) config('mail.mailers')) as $nom) {
                $gestionnaire->purge((string) $nom);
            }
        }

        app()->forgetInstance('mailer');
    }

    private function journaliser(string $message, Throwable $e): void
    {
        Log::warning($message, ['erreur' => $e::class]);
    }
}
