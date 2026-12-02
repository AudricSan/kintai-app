<?php

declare(strict_types=1);

namespace App\Api;

use App\Models\ApiToken;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Création et vérification des jetons de l'API. Format : `kt_<id>.<secret>` ; seul le sha256 du jeton entier est
 * stocké. Le jeton est cherché par son identifiant puis comparé en temps constant. Les droits ne sont jamais
 * figés sur le jeton : l'utilisateur est relu à chaque requête.
 */
final class JetonsApi
{
    public const PREFIXE = 'kt_';

    /** Attribut de requête portant le jeton authentifié. */
    public const ATTRIBUT = 'kintai.api_token';

    /** Le dernier usage n'est réécrit qu'au plus une fois par minute (pas d'écriture à chaque requête). */
    private const RAFRAICHISSEMENT_USAGE = 60;

    /**
     * @return array{jeton: ApiToken, clair: string} le clair n'existe qu'ici : à montrer une seule fois
     */
    public function creer(User $utilisateur, string $nom, bool $lectureSeule, ?CarbonInterface $expireLe = null): array
    {
        $jeton = ApiToken::query()->create([
            'user_id' => $utilisateur->id,
            'nom' => $nom,
            'token_hash' => bin2hex(random_bytes(32)), // provisoire : l'identifiant fait partie du jeton
            'lecture_seule' => $lectureSeule,
            'expire_le' => $expireLe,
        ]);

        $clair = self::PREFIXE.$jeton->id.'.'.Str::random(40);
        $jeton->forceFill(['token_hash' => hash('sha256', $clair)])->save();

        return ['jeton' => $jeton, 'clair' => $clair];
    }

    /** Le jeton valide (existant, non expiré, utilisateur actif) correspondant au texte, sinon null. */
    public function verifier(string $clair): ?ApiToken
    {
        if (preg_match('/^'.self::PREFIXE.'(\d{1,18})\.[A-Za-z0-9]{40}$/', $clair, $morceaux) !== 1) {
            return null;
        }

        $jeton = ApiToken::query()->with('utilisateur')->find((int) $morceaux[1]);

        if ($jeton === null || ! hash_equals($jeton->token_hash, hash('sha256', $clair)) || $jeton->estExpire()) {
            return null;
        }

        $utilisateur = $jeton->utilisateur;

        if ($utilisateur === null || ! $utilisateur->actif) {
            return null;
        }

        if ($jeton->dernier_usage_le === null || $jeton->dernier_usage_le->diffInSeconds(now(), true) >= self::RAFRAICHISSEMENT_USAGE) {
            $jeton->forceFill(['dernier_usage_le' => now()])->saveQuietly();
        }

        return $jeton;
    }

    /** Utilisateur du jeton porté par la requête (garde `api`) ; le jeton est mémorisé sur la requête. */
    public function utilisateurDe(Request $request): ?User
    {
        $clair = $request->bearerToken();

        if ($clair === null || $clair === '') {
            return null;
        }

        $jeton = $this->verifier($clair);

        if ($jeton === null) {
            return null;
        }

        $request->attributes->set(self::ATTRIBUT, $jeton);

        return $jeton->utilisateur;
    }
}
