<?php

declare(strict_types=1);

namespace App\Licence;

/**
 * Vérifie un jeton de licence : JWT RS256 émis par le serveur de licences (voir son SDK). Aucune dépendance
 * (extension openssl). Le jeton est le « cache signé » de la licence : il est revérifié à chaque lecture,
 * rien de ce qui est stocké en base n'est cru sur parole.
 *
 * Contrôles : algorithme RS256 seulement (jamais `none`), signature, échéance `exp` (avec une marge d'horloge),
 * date d'émission pas dans le futur, produit, émetteur (si réglé) et liaison à cette instance (`instance_id`) :
 * un jeton copié d'une autre installation ne vaut rien ici.
 */
final class VerificateurJeton
{
    /** Décalage d'horloge toléré entre le serveur de licence et cette installation (secondes). */
    public const MARGE = 300;

    public function __construct(
        private readonly string $clePublique,
        private readonly string $produit,
        private readonly string $emetteur,
        private readonly string $instance,
    ) {}

    /**
     * @return array{claims: array<string, mixed>|null, raison: string} `raison` : `ok`, `absent`, `expire` ou `invalide`.
     */
    public function verifier(string $jeton): array
    {
        $jeton = trim($jeton);

        if ($jeton === '') {
            return ['claims' => null, 'raison' => 'absent'];
        }

        $morceaux = explode('.', $jeton);

        if (count($morceaux) !== 3 || $this->clePublique === '') {
            return ['claims' => null, 'raison' => 'invalide'];
        }

        $entete = json_decode((string) $this->base64Url($morceaux[0]), true);
        $claims = json_decode((string) $this->base64Url($morceaux[1]), true);
        $signature = $this->base64Url($morceaux[2]);

        if (! is_array($entete) || ! is_array($claims) || $signature === null || ($entete['alg'] ?? null) !== 'RS256') {
            return ['claims' => null, 'raison' => 'invalide'];
        }

        $cle = openssl_pkey_get_public($this->clePublique);

        if ($cle === false || openssl_verify($morceaux[0].'.'.$morceaux[1], $signature, $cle, OPENSSL_ALGO_SHA256) !== 1) {
            return ['claims' => null, 'raison' => 'invalide'];
        }

        $maintenant = now()->getTimestamp();
        $exp = $claims['exp'] ?? null;

        if (! is_int($exp)) {
            return ['claims' => null, 'raison' => 'invalide'];
        }

        if ($exp + self::MARGE < $maintenant) {
            return ['claims' => null, 'raison' => 'expire'];
        }

        $iat = $claims['iat'] ?? null;

        if (is_int($iat) && $iat > $maintenant + self::MARGE) {
            return ['claims' => null, 'raison' => 'invalide'];
        }

        if (($claims['product'] ?? null) !== $this->produit
            || ($this->emetteur !== '' && ($claims['iss'] ?? null) !== $this->emetteur)
            || ($claims['instance_id'] ?? null) !== $this->instance) {
            return ['claims' => null, 'raison' => 'invalide'];
        }

        return ['claims' => $claims, 'raison' => 'ok'];
    }

    private function base64Url(string $morceau): ?string
    {
        $decode = base64_decode(strtr($morceau, '-_', '+/'), true);

        return $decode === false ? null : $decode;
    }
}
