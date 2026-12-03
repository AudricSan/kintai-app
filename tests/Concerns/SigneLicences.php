<?php

declare(strict_types=1);

namespace Tests\Concerns;

use OpenSSLAsymmetricKey;

/**
 * Fabrique des jetons de licence signés RS256 avec une paire de clés générée à la volée : aucune clé réelle
 * (celle du serveur de licences est privée et n'est jamais lue par les tests).
 */
trait SigneLicences
{
    private static ?OpenSSLAsymmetricKey $cleLicence = null;

    private static ?OpenSSLAsymmetricKey $autreCleLicence = null;

    private static function paire(bool $autre = false): OpenSSLAsymmetricKey
    {
        $nouvelle = static function (): OpenSSLAsymmetricKey {
            $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];

            // Windows (XAMPP) n'a pas toujours de openssl.cnf par défaut : on essaie ceux de PHP.
            $configs = [null, dirname(PHP_BINARY).'/extras/ssl/openssl.cnf', dirname(PHP_BINARY, 2).'/apache/conf/openssl.cnf'];

            foreach ($configs as $config) {
                if ($config !== null && ! is_file($config)) {
                    continue;
                }

                $cle = openssl_pkey_new($config === null ? $options : $options + ['config' => $config]);

                if ($cle !== false) {
                    return $cle;
                }
            }

            throw new \RuntimeException('openssl_pkey_new a échoué : '.openssl_error_string());
        };

        return $autre ? (self::$autreCleLicence ??= $nouvelle()) : (self::$cleLicence ??= $nouvelle());
    }

    /** Clé publique PEM de la paire de test (celle que « le produit » embarque). */
    protected function clePubliqueLicence(bool $autre = false): string
    {
        $details = openssl_pkey_get_details(self::paire($autre));

        return (string) ($details['key'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $claims  surcharges des revendications par défaut
     * @param  string  $instance  instance_id lié au jeton
     */
    protected function jetonLicence(string $instance, array $claims = [], bool $autreCle = false, string $alg = 'RS256'): string
    {
        $maintenant = time();
        $corps = array_merge([
            'iss' => 'https://licences.test',
            'sub' => '12',
            'iat' => $maintenant,
            'exp' => $maintenant + 14 * 86400,
            'product' => 'kintai',
            'type' => 'yearly',
            'plan_tier' => 'pro',
            'instance_id' => $instance,
            'limits' => ['max_stores' => 5, 'max_employees' => 50, 'bundles' => ['timeoff']],
            'max_activations' => 1,
            'issued_at' => null,
            'expires_at' => null,
        ], $claims);

        $b64 = static fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $entete = $b64((string) json_encode(['typ' => 'JWT', 'alg' => $alg]));
        $charge = $b64((string) json_encode($corps));

        openssl_sign($entete.'.'.$charge, $signature, self::paire($autreCle), OPENSSL_ALGO_SHA256);

        return $entete.'.'.$charge.'.'.$b64($signature);
    }
}
