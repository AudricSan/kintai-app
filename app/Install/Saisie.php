<?php

declare(strict_types=1);

namespace App\Install;

/**
 * Validation de la saisie de l'installateur, SANS Laravel (il n'est pas encore configuré). Chaque erreur est une clé
 * de traduction (`install.err_*`) rattachée à son champ. Les règles du mot de passe du propriétaire reproduisent
 * `Password::defaults()` (12 caractères, casse mixte, chiffre) : un test garde les deux alignés.
 */
final class Saisie
{
    public const LANGUES = ['fr', 'en', 'ja'];

    public const CHAMPS = [
        'langue', 'base', 'db_hote', 'db_port', 'db_nom', 'db_utilisateur', 'db_mot_de_passe', 'app_url',
        'organisation_nom', 'proprietaire_nom', 'proprietaire_email', 'mot_de_passe', 'mot_de_passe_confirmation', 'licence_cle',
    ];

    /**
     * @param  array<array-key, mixed>  $brut  champs du formulaire
     * @return array{valeurs: array<string, string>, erreurs: array<string, string>}
     */
    public static function valider(array $brut): array
    {
        $valeurs = [];

        foreach (self::CHAMPS as $champ) {
            $valeur = $brut[$champ] ?? '';
            $valeurs[$champ] = is_string($valeur) ? $valeur : '';
        }

        // Les champs de texte libre sont rognés ; les mots de passe ne le sont jamais (un espace en fait partie).
        foreach (['langue', 'base', 'db_hote', 'db_port', 'db_nom', 'db_utilisateur', 'app_url', 'organisation_nom', 'proprietaire_nom', 'proprietaire_email', 'licence_cle'] as $champ) {
            $valeurs[$champ] = trim($valeurs[$champ]);
        }

        $erreurs = [];

        if (! in_array($valeurs['langue'], self::LANGUES, true)) {
            $valeurs['langue'] = 'fr';
        }

        if (! in_array($valeurs['base'], ['sqlite', 'mysql'], true)) {
            $erreurs['base'] = 'install.err_db_driver';
        } elseif (! extension_loaded('pdo_'.$valeurs['base'])) {
            $erreurs['base'] = 'install.err_db_extension';
        }

        if ($valeurs['base'] === 'mysql') {
            $valeurs['db_hote'] = $valeurs['db_hote'] === '' ? '127.0.0.1' : $valeurs['db_hote'];
            $valeurs['db_port'] = $valeurs['db_port'] === '' ? '3306' : $valeurs['db_port'];

            if (preg_match('/^[A-Za-z0-9._:-]{1,255}$/', $valeurs['db_hote']) !== 1) {
                $erreurs['db_hote'] = 'install.err_db_host';
            }

            if (preg_match('/^\d{1,5}$/', $valeurs['db_port']) !== 1 || (int) $valeurs['db_port'] < 1 || (int) $valeurs['db_port'] > 65535) {
                $erreurs['db_port'] = 'install.err_db_port';
            }

            if (preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $valeurs['db_nom']) !== 1) {
                $erreurs['db_nom'] = 'install.err_db_name';
            }

            if ($valeurs['db_utilisateur'] === '' || mb_strlen($valeurs['db_utilisateur']) > 80 || preg_match('/[\x00-\x1f]/', $valeurs['db_utilisateur']) === 1) {
                $erreurs['db_utilisateur'] = 'install.err_db_user';
            }

            if (mb_strlen($valeurs['db_mot_de_passe']) > 200 || preg_match('/[\r\n\0]/', $valeurs['db_mot_de_passe']) === 1) {
                $erreurs['db_mot_de_passe'] = 'install.err_db_password';
            }
        }

        if (preg_match('#^https?://[A-Za-z0-9.-]+(:\d{1,5})?$#', $valeurs['app_url']) !== 1 || strlen($valeurs['app_url']) > 200) {
            $erreurs['app_url'] = 'install.err_url';
        }

        foreach (['organisation_nom' => 'install.err_organisation', 'proprietaire_nom' => 'install.err_owner_name'] as $champ => $cle) {
            if ($valeurs[$champ] === '' || mb_strlen($valeurs[$champ]) > 100 || preg_match('/[\x00-\x1f]/', $valeurs[$champ]) === 1) {
                $erreurs[$champ] = $cle;
            }
        }

        if (filter_var($valeurs['proprietaire_email'], FILTER_VALIDATE_EMAIL) === false || strlen($valeurs['proprietaire_email']) > 190) {
            $erreurs['proprietaire_email'] = 'install.err_email';
        }

        if (! self::motDePasseValide($valeurs['mot_de_passe'])) {
            $erreurs['mot_de_passe'] = 'install.err_password_rules';
        } elseif ($valeurs['mot_de_passe'] !== $valeurs['mot_de_passe_confirmation']) {
            $erreurs['mot_de_passe_confirmation'] = 'install.err_password_confirm';
        }

        if ($valeurs['licence_cle'] !== '' && preg_match('/^[\x21-\x7e]{1,64}$/', $valeurs['licence_cle']) !== 1) {
            $erreurs['licence_cle'] = 'install.err_license_key';
        }

        return ['valeurs' => $valeurs, 'erreurs' => $erreurs];
    }

    /** Mêmes règles que `Password::min(12)->mixedCase()->numbers()` (le contrôle des fuites en ligne est réservé à l'application). */
    public static function motDePasseValide(string $motDePasse): bool
    {
        return mb_strlen($motDePasse) >= 12
            && preg_match('/\p{Ll}/u', $motDePasse) === 1
            && preg_match('/\p{Lu}/u', $motDePasse) === 1
            && preg_match('/\p{N}/u', $motDePasse) === 1;
    }
}
