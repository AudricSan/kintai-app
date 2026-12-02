<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Maj\VerificateurSignature;

/** Paire Ed25519 générée à la volée pour les tests : la vraie clé de release n'existe nulle part ici. */
trait SigneReleases
{
    private static ?string $paireRelease = null;

    private static function paireRelease(): string
    {
        return self::$paireRelease ??= sodium_crypto_sign_keypair();
    }

    protected function clePubliqueRelease(): string
    {
        return base64_encode(sodium_crypto_sign_publickey(self::paireRelease()));
    }

    /** Signature (base64) du message `kintai|version|sha256` avec la clé privée de test. */
    protected function signerRelease(string $version, string $sha256): string
    {
        return base64_encode(sodium_crypto_sign_detached(VerificateurSignature::message($version, $sha256), sodium_crypto_sign_secretkey(self::paireRelease())));
    }

    protected function verificateurDeTest(): VerificateurSignature
    {
        return new VerificateurSignature($this->clePubliqueRelease());
    }
}
