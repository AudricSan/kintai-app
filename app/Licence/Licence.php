<?php

declare(strict_types=1);

namespace App\Licence;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Licence de l'installation (auto-hébergé). L'état se déduit d'un jeton RS256 revérifié à chaque lecture.
 * Rien n'est jamais bloqué ni supprimé : au dépassement d'un plafond, seules les nouvelles créations
 * sont refusées (voir {@see Quotas}).
 *
 * Sans licence valable, le palier gratuit (`kintai.licence.gratuit`) s'applique. Mode SaaS ou serveur de
 * licences non configuré : la licence est sans objet (aucun plafond).
 */
class Licence
{
    /** Refus explicites du serveur et état qu'ils donnent ; les autres codes donnent `refusee`. */
    private const ETATS_DE_REFUS = [
        'license_expired' => LicenceEtat::EXPIREE,
        'license_revoked' => LicenceEtat::REVOQUEE,
        'license_suspended' => LicenceEtat::SUSPENDUE,
    ];

    public function __construct(protected readonly ReglagesCentraux $reglages) {}

    /** La licence s'applique-t-elle ici ? Auto-hébergé avec un serveur de licences configuré. */
    public function active(): bool
    {
        return config('kintai.mode') === 'selfhosted' && $this->urlServeur() !== null;
    }

    public function etat(): LicenceEtat
    {
        if (! $this->active()) {
            return new LicenceEtat(LicenceEtat::INACTIVE);
        }

        $valideLe = $this->valideLe();

        if ($this->cle() === '') {
            return new LicenceEtat(LicenceEtat::GRATUITE, valideLe: $valideLe);
        }

        $refus = $this->reglages->texte('licence.refus');

        if ($refus !== '') {
            return new LicenceEtat(self::ETATS_DE_REFUS[$refus] ?? LicenceEtat::REFUSEE, [], $refus, $valideLe);
        }

        $decode = $this->verifierJeton($this->reglages->texte('licence.jeton'));
        $diagnostic = $this->reglages->texte('licence.derniere_erreur');

        if ($decode['claims'] !== null) {
            return new LicenceEtat($diagnostic !== '' ? LicenceEtat::DEGRADEE : LicenceEtat::ACTIVE, $decode['claims'], null, $valideLe, $diagnostic);
        }

        $etat = match (true) {
            $diagnostic !== '' => LicenceEtat::INJOIGNABLE,
            $decode['raison'] === 'expire' => LicenceEtat::EXPIREE,
            $decode['raison'] === 'invalide' => LicenceEtat::REFUSEE,
            default => LicenceEtat::GRATUITE,
        };

        return new LicenceEtat($etat, [], null, $valideLe, $diagnostic);
    }

    /**
     * Plafond d'une ressource (`max_stores`, `max_employees`, `max_organizations`) ; null = illimité.
     * Sans licence valable : palier gratuit. Licence sans objet : illimité.
     */
    public function limite(string $cle): ?int
    {
        if (! $this->active()) {
            return null;
        }

        $etat = $this->etat();
        $limites = $etat->accordeLesDroits() ? $etat->limites() : (array) config('kintai.licence.gratuit', []);
        $valeur = $limites[$cle] ?? null;

        return is_int($valeur) ? $valeur : null;
    }

    /**
     * Slugs de bundles accordés ; null = tous (licence sans objet, ou `*`). Un jeton sans revendication
     * `bundles` accorde tous les bundles ; une valeur illisible n'en accorde aucun. Palier gratuit : tous, sauf
     * liste blanche configurée (le nombre est borné par {@see self::limite()} `max_bundles`).
     *
     * @return list<string>|null
     */
    public function bundlesAccordes(): ?array
    {
        if (! $this->active()) {
            return null;
        }

        $etat = $this->etat();

        if ($etat->accordeLesDroits()) {
            $limites = $etat->claims['limits'] ?? null;

            return is_array($limites) && array_key_exists('bundles', $limites) ? $this->slugs($limites['bundles']) : null;
        }

        // Palier gratuit : liste blanche facultative ; vide = tous les slugs (le quota `max_bundles` borne le nombre).
        $blanche = $this->slugs(config('kintai.licence.gratuit.bundles', []));

        return $blanche === [] ? null : $blanche;
    }

    public function accordeLeBundle(string $slug): bool
    {
        $accordes = $this->bundlesAccordes();

        return $accordes === null || in_array($slug, $accordes, true);
    }

    public function cle(): string
    {
        return trim($this->reglages->texte('licence.cle'));
    }

    /** Identifiant stable de cette installation auprès du serveur : un UUID créé à la première utilisation. */
    public function instanceId(): string
    {
        $id = $this->reglages->texte('licence.instance_id');

        if ($id === '') {
            $id = (string) Str::uuid();
            $this->reglages->definir('licence.instance_id', $id);
        }

        return $id;
    }

    /** Adresse de base de l'API (https seulement : la clé produit y transite) ; null si absente ou invalide. */
    public function urlServeur(): ?string
    {
        $url = rtrim(trim((string) config('kintai.licence.url')), '/');

        return preg_match('#^https://[^\s]+$#i', $url) === 1 ? $url : null;
    }

    /**
     * Vérifie un jeton avec la clé publique du produit et l'identité de cette installation.
     *
     * @return array{claims: array<string, mixed>|null, raison: string}
     */
    public function verifierJeton(string $jeton): array
    {
        return $this->verificateur()->verifier($jeton);
    }

    protected function verificateur(): VerificateurJeton
    {
        $pem = base64_decode(trim((string) config('kintai.licence.cle_publique_b64')), true);

        return new VerificateurJeton(
            $pem === false ? '' : trim($pem),
            (string) config('kintai.licence.produit'),
            trim((string) config('kintai.licence.emetteur')),
            $this->instanceId(),
        );
    }

    /** @return list<string>|null null si tous les bundles sont accordés (`*`) */
    private function slugs(mixed $valeur): ?array
    {
        if (is_string($valeur)) {
            $valeur = explode(',', $valeur);
        }

        if (! is_array($valeur)) {
            return [];
        }

        $slugs = array_values(array_unique(array_filter(
            array_map(fn (mixed $slug): string => is_string($slug) ? trim($slug) : '', $valeur),
            fn (string $slug): bool => $slug !== '',
        )));

        return in_array('*', $slugs, true) ? null : $slugs;
    }

    private function valideLe(): ?CarbonImmutable
    {
        $valeur = $this->reglages->texte('licence.valide_le');

        try {
            return $valeur === '' ? null : CarbonImmutable::parse($valeur);
        } catch (Throwable) {
            return null;
        }
    }
}
