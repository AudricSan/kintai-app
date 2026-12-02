<?php

declare(strict_types=1);

namespace App\Install;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;

/**
 * Pages de l'installateur web (sans Laravel : il n'est pas encore configuré). Reçoit la requête sous forme de
 * tableaux et renvoie statut, en-têtes et corps : `public/install.php` n'est qu'une fine enveloppe, et tout reste testable.
 *
 * Sécurité : verrou (Verrou) avant tout ; jeton CSRF en double soumission (cookie HttpOnly SameSite=Strict + champ caché),
 * sans session ; CSP stricte (aucun script, aucun style inline, donc pas de nonce à gérer) ; aucun secret réaffiché
 * (mots de passe jamais renvoyés dans le HTML) ; sortie toujours échappée.
 */
final class Page
{
    private const COOKIE = 'kintai_install';

    /** @var callable(): Application */
    private $demarrer;

    /** @param  (callable(): Application)|null  $demarrer  démarrage de l'application après l'écriture du `.env` */
    public function __construct(private readonly string $base, ?callable $demarrer = null)
    {
        $this->demarrer = $demarrer ?? function () {
            $app = require $this->base.'/bootstrap/app.php';
            $app->make(Kernel::class)->bootstrap();

            return $app;
        };
    }

    /**
     * @param  array<array-key, mixed>  $get
     * @param  array<array-key, mixed>  $post
     * @param  array<array-key, mixed>  $cookies
     * @param  array<array-key, mixed>  $server
     * @return array{statut: int, entetes: array<string, string>, corps: string}
     */
    public function repondre(string $methode, array $get, array $post, array $cookies, array $server): array
    {
        $langue = $this->langue($get, $post, $server);
        $t = $this->traducteur($langue);
        $entetes = [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'X-Frame-Options' => 'DENY',
            // Aucun script ni style inline : rien à autoriser par nonce.
            'Content-Security-Policy' => "default-src 'none'; style-src 'self'; img-src 'self' data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
        ];

        // Le verrou passe avant tout le reste : une instance installée ne répond rien d'utile ici.
        if ((new Verrou($this->base, $server))->installe()) {
            return $this->rendre(403, $entetes, 'verrouille', $t, $langue, []);
        }

        $prerequis = new Prerequis($this->base);
        $jeton = $this->jeton($cookies);
        $https = ($server['HTTPS'] ?? '') !== '' && $server['HTTPS'] !== 'off';
        $entetes['Set-Cookie'] = self::COOKIE.'='.$jeton.'; Path=/; HttpOnly; SameSite=Strict'.($https ? '; Secure' : '');

        if ($methode !== 'POST') {
            return $this->rendre(200, $entetes, 'formulaire', $t, $langue, [
                'prerequis' => $prerequis->verifier(),
                'bloque' => $prerequis->bloquant(),
                'valeurs' => $this->valeursInitiales($langue, $server),
                'erreurs' => [],
                'jeton' => $jeton,
            ]);
        }

        // Double soumission : le champ caché doit égaler le cookie (qu'un site tiers ne peut ni lire ni imposer).
        $envoye = $post['_jeton'] ?? '';

        if (! is_string($envoye) || ! isset($cookies[self::COOKIE]) || ! is_string($cookies[self::COOKIE]) || ! hash_equals($cookies[self::COOKIE], $envoye)) {
            return $this->rendre(403, $entetes, 'csrf', $t, $langue, []);
        }

        if ($prerequis->bloquant()) {
            return $this->rendre(422, $entetes, 'formulaire', $t, $langue, [
                'prerequis' => $prerequis->verifier(),
                'bloque' => true,
                'valeurs' => $this->valeursInitiales($langue, $server),
                'erreurs' => [],
                'jeton' => $jeton,
            ]);
        }

        $resultat = Saisie::valider($post);
        $erreurs = $resultat['erreurs'];

        if ($erreurs === []) {
            try {
                $licence = (new Installateur($this->base, $server))->installer($resultat['valeurs'], $this->demarrer);

                return $this->rendre(200, $entetes, 'termine', $t, $langue, [
                    'licence' => $licence,
                    'connexion' => rtrim($resultat['valeurs']['app_url'], '/').'/connexion',
                ]);
            } catch (InstallationRefusee $e) {
                $erreurs['general'] = $e->cleTraduction;
            }
        }

        return $this->rendre(422, $entetes, 'formulaire', $t, $langue, [
            'prerequis' => $prerequis->verifier(),
            'bloque' => false,
            // Jamais de mot de passe dans la page renvoyée.
            'valeurs' => array_diff_key($resultat['valeurs'], array_flip(['mot_de_passe', 'mot_de_passe_confirmation', 'db_mot_de_passe'])),
            'erreurs' => $erreurs,
            'jeton' => $jeton,
        ]);
    }

    /**
     * @param  array<string, string>  $entetes
     * @param  array<string, mixed>  $donnees
     * @param  callable(string, array<string, string>=): string  $t
     * @return array{statut: int, entetes: array<string, string>, corps: string}
     */
    private function rendre(int $statut, array $entetes, string $vue, callable $t, string $langue, array $donnees): array
    {
        $css = $this->feuilleDeStyle();
        $e = fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        ob_start();
        (function () use ($vue, $t, $e, $langue, $css, $donnees): void {
            extract($donnees, EXTR_SKIP);

            require $this->base.'/resources/install/page.php';
        })();

        return ['statut' => $statut, 'entetes' => $entetes, 'corps' => (string) ob_get_clean()];
    }

    /** Feuille de style compilée (relative : l'installateur peut vivre dans un sous-dossier). */
    private function feuilleDeStyle(): string
    {
        $manifeste = json_decode((string) @file_get_contents($this->base.'/public/build/manifest.json'), true);
        $fichier = is_array($manifeste) ? ($manifeste['resources/css/app.css']['file'] ?? null) : null;

        return is_string($fichier) && preg_match('#^[A-Za-z0-9_./-]+$#', $fichier) === 1 ? 'build/'.$fichier : '';
    }

    /**
     * @param  array<array-key, mixed>  $get
     * @param  array<array-key, mixed>  $post
     * @param  array<array-key, mixed>  $server
     */
    private function langue(array $get, array $post, array $server): string
    {
        foreach ([$post['langue'] ?? null, $get['lang'] ?? null] as $choix) {
            if (is_string($choix) && in_array($choix, Saisie::LANGUES, true)) {
                return $choix;
            }
        }

        $accepte = is_string($server['HTTP_ACCEPT_LANGUAGE'] ?? null) ? strtolower($server['HTTP_ACCEPT_LANGUAGE']) : '';

        // Dans l'ordre de préférence du navigateur (la première étiquette reconnue l'emporte).
        foreach (explode(',', $accepte) as $etiquette) {
            $code = substr(trim($etiquette), 0, 2);

            if (in_array($code, Saisie::LANGUES, true)) {
                return $code;
            }
        }

        return 'fr';
    }

    /** @return callable(string, array<string, string>=): string */
    private function traducteur(string $langue): callable
    {
        $charger = function (string $code): array {
            $json = json_decode((string) @file_get_contents($this->base.'/lang/'.$code.'.json'), true);

            return is_array($json) ? $json : [];
        };
        $textes = $charger($langue) + $charger('fr');

        return function (string $cle, array $parametres = []) use ($textes): string {
            $texte = $textes[$cle] ?? $cle;
            $texte = is_string($texte) ? $texte : $cle;

            foreach ($parametres as $nom => $valeur) {
                $texte = str_replace(':'.$nom, $valeur, $texte);
            }

            return $texte;
        };
    }

    /** @param  array<array-key, mixed>  $cookies */
    private function jeton(array $cookies): string
    {
        $existant = $cookies[self::COOKIE] ?? null;

        return is_string($existant) && preg_match('/^[a-f0-9]{64}$/', $existant) === 1 ? $existant : bin2hex(random_bytes(32));
    }

    /**
     * @param  array<array-key, mixed>  $server
     * @return array<string, string>
     */
    private function valeursInitiales(string $langue, array $server): array
    {
        $hote = is_string($server['HTTP_HOST'] ?? null) && preg_match('/^[A-Za-z0-9.-]+(:\d{1,5})?$/', $server['HTTP_HOST']) === 1 ? $server['HTTP_HOST'] : 'localhost';
        $https = ($server['HTTPS'] ?? '') !== '' && $server['HTTPS'] !== 'off';

        return [
            'langue' => $langue,
            'base' => extension_loaded('pdo_sqlite') ? 'sqlite' : 'mysql',
            'db_hote' => '127.0.0.1',
            'db_port' => '3306',
            'db_nom' => '',
            'db_utilisateur' => '',
            'app_url' => ($https ? 'https://' : 'http://').$hote,
            'organisation_nom' => '',
            'proprietaire_nom' => '',
            'proprietaire_email' => '',
            'licence_cle' => '',
        ];
    }
}
