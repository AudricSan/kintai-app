<?php

declare(strict_types=1);

namespace App\Maj;

/**
 * Vérifie la signature Ed25519 d'une archive de release. La clé publique est **embarquée dans le code**
 * ({@see ClePublique}), pas dans l'environnement : qui peut modifier la configuration ne doit pas pouvoir
 * faire accepter sa propre archive. Le message signé lie la version et l'empreinte du fichier
 * (`kintai|{version}|{sha256}`) : une ancienne archive signée ne peut pas être rejouée sous un autre numéro.
 *
 * Tant qu'aucune clé n'est embarquée, {@see self::disponible()} est faux et rien ne peut être installé.
 */
class VerificateurSignature
{
    private readonly string $cle;

    /** @param  string|null  $cleBase64  clé publique (32 octets en base64) ; null = celle embarquée (tests : surcharge) */
    public function __construct(?string $cleBase64 = null)
    {
        $decodee = base64_decode(trim($cleBase64 ?? ClePublique::BASE64), true);

        $this->cle = $decodee !== false && strlen($decodee) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ? $decodee : '';
    }

    public function disponible(): bool
    {
        return $this->cle !== '';
    }

    /** Message effectivement signé. */
    public static function message(string $version, string $sha256): string
    {
        return "kintai|{$version}|".strtolower($sha256);
    }

    /** @param  string  $signatureBase64  contenu du fichier `.sig` (signature détachée de 64 octets en base64) */
    public function verifier(string $version, string $sha256, string $signatureBase64): bool
    {
        if (! $this->disponible()) {
            return false;
        }

        $signature = base64_decode(trim($signatureBase64), true);

        if ($signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached($signature, self::message($version, $sha256), $this->cle);
        } catch (\SodiumException) {
            // Signature mal formée (la bibliothèque de repli lève au lieu de renvoyer faux).
            return false;
        }
    }
}
