<?php

declare(strict_types=1);

namespace Tests\Unit\Maj;

use App\Maj\ClePublique;
use App\Maj\VerificateurSignature;
use Tests\Concerns\SigneReleases;
use Tests\TestCase;

final class VerificateurSignatureTest extends TestCase
{
    use SigneReleases;

    private const EMPREINTE = 'a3f1c2d4e5b6978877665544332211009988776655443322110099887766554a';

    public function test_une_signature_valide_est_acceptee(): void
    {
        $signature = $this->signerRelease('1.2.0', self::EMPREINTE);

        $this->assertTrue($this->verificateurDeTest()->verifier('1.2.0', self::EMPREINTE, $signature));
        // Le fichier .sig peut se terminer par un retour à la ligne.
        $this->assertTrue($this->verificateurDeTest()->verifier('1.2.0', strtoupper(self::EMPREINTE), $signature."\n"));
    }

    public function test_la_signature_lie_la_version_et_l_empreinte(): void
    {
        $signature = $this->signerRelease('1.2.0', self::EMPREINTE);

        // Rejeu d'une ancienne signature sous un autre numéro de version, ou archive modifiée.
        $this->assertFalse($this->verificateurDeTest()->verifier('9.9.9', self::EMPREINTE, $signature));
        $this->assertFalse($this->verificateurDeTest()->verifier('1.2.0', str_repeat('0', 64), $signature));
    }

    public function test_signatures_mal_formees_refusees(): void
    {
        $verificateur = $this->verificateurDeTest();

        $this->assertFalse($verificateur->verifier('1.2.0', self::EMPREINTE, ''));
        $this->assertFalse($verificateur->verifier('1.2.0', self::EMPREINTE, 'pas du base64 !!!'));
        $this->assertFalse($verificateur->verifier('1.2.0', self::EMPREINTE, base64_encode('trop court')));
        $this->assertFalse($verificateur->verifier('1.2.0', self::EMPREINTE, base64_encode(random_bytes(64))));
    }

    public function test_signature_d_une_autre_cle_refusee(): void
    {
        $autre = sodium_crypto_sign_keypair();
        $signature = base64_encode(sodium_crypto_sign_detached(VerificateurSignature::message('1.2.0', self::EMPREINTE), sodium_crypto_sign_secretkey($autre)));

        $this->assertFalse($this->verificateurDeTest()->verifier('1.2.0', self::EMPREINTE, $signature));
    }

    public function test_sans_cle_publique_embarquee_rien_n_est_installable(): void
    {
        // État livré : la clé du propriétaire n'est pas encore renseignée.
        $this->assertSame('', ClePublique::BASE64);

        $verificateur = new VerificateurSignature;

        $this->assertFalse($verificateur->disponible());
        $this->assertFalse($verificateur->verifier('1.2.0', self::EMPREINTE, $this->signerRelease('1.2.0', self::EMPREINTE)));
    }

    public function test_une_cle_de_mauvaise_taille_est_ignoree(): void
    {
        $this->assertFalse((new VerificateurSignature(base64_encode('trop courte')))->disponible());
        $this->assertFalse((new VerificateurSignature('%%%'))->disponible());
    }
}
