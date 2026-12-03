<?php

declare(strict_types=1);

namespace App\Maj;

use InvalidArgumentException;

/**
 * Signature d'une archive de release (côté publication : script lancé par le workflow GitHub, qui lit la
 * clé privée dans un secret). Même message que {@see VerificateurSignature::message()} : une seule définition
 * du format. La clé privée n'est jamais écrite dans un fichier ni affichée.
 */
final class Signataire
{
    /**
     * @param  string  $cleSecreteBase64  clé secrète Ed25519 (64 octets, base64), issue de `scripts/generate-release-keys.php`
     * @return string signature détachée en base64 (contenu du fichier `.sig`)
     */
    public static function signer(string $archive, string $version, string $cleSecreteBase64): string
    {
        $secrete = base64_decode(trim($cleSecreteBase64), true);

        if ($secrete === false || strlen($secrete) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new InvalidArgumentException('Clé secrète de signature invalide (64 octets en base64 attendus).');
        }

        $empreinte = is_file($archive) ? hash_file('sha256', $archive) : false;

        if ($empreinte === false) {
            throw new InvalidArgumentException("Archive illisible : {$archive}");
        }

        return base64_encode(sodium_crypto_sign_detached(VerificateurSignature::message($version, $empreinte), $secrete));
    }

    /** Clé publique (base64) correspondant à une clé secrète : sert à contrôler qu'elle est bien celle embarquée. */
    public static function clePublique(string $cleSecreteBase64): string
    {
        $secrete = base64_decode(trim($cleSecreteBase64), true);

        if ($secrete === false || strlen($secrete) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new InvalidArgumentException('Clé secrète de signature invalide (64 octets en base64 attendus).');
        }

        return base64_encode(sodium_crypto_sign_publickey_from_secretkey($secrete));
    }
}
