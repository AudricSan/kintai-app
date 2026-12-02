<?php

declare(strict_types=1);

namespace Kintai\Contract;

/**
 * Contenu validé d'un `bundle.json`. Le champ `confiance` est informatif : le niveau de confiance
 * réel est décidé par le serveur (configuration), jamais par le bundle lui-même.
 */
final class Manifest
{
    public const SLUG = '/^[a-z][a-z0-9-]{1,39}$/';

    private const SEMVER = '/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/';

    private const CONFIANCES = ['officiel', 'valide', 'tiers'];

    /**
     * @param  array<string, string>  $autoload  espace de noms (terminé par `\`) => dossier relatif
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $nom,
        public readonly string $version,
        public readonly string $noyauMin,
        public readonly string $auteur,
        public readonly string $confiance,
        public readonly string $classe,
        public readonly array $autoload,
        public readonly int $contrat,
        public readonly int $contratRevision = 0,
    ) {}

    /** @throws ManifestInvalide */
    public static function fromFile(string $chemin): self
    {
        if (! is_file($chemin)) {
            throw new ManifestInvalide("Fichier introuvable : {$chemin}");
        }

        $json = json_decode((string) file_get_contents($chemin), true);

        if (! is_array($json)) {
            throw new ManifestInvalide("bundle.json n'est pas un JSON valide.");
        }

        return self::fromArray($json);
    }

    /**
     * @param  array<mixed>  $d
     *
     * @throws ManifestInvalide
     */
    public static function fromArray(array $d): self
    {
        foreach (['slug', 'nom', 'version', 'noyau_min', 'auteur', 'confiance', 'classe'] as $champ) {
            if (! isset($d[$champ]) || ! is_string($d[$champ]) || trim($d[$champ]) === '') {
                throw new ManifestInvalide("Champ « {$champ} » manquant ou invalide.");
            }
        }

        if (preg_match(self::SLUG, $d['slug']) !== 1) {
            throw new ManifestInvalide("Slug invalide : {$d['slug']}");
        }

        foreach (['version', 'noyau_min'] as $champ) {
            if (preg_match(self::SEMVER, $d[$champ]) !== 1) {
                throw new ManifestInvalide("Champ « {$champ} » : version sémantique attendue.");
            }
        }

        if (! in_array($d['confiance'], self::CONFIANCES, true)) {
            throw new ManifestInvalide('Champ « confiance » : officiel, valide ou tiers.');
        }

        if (preg_match('/^\\\\?[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $d['classe']) !== 1) {
            throw new ManifestInvalide('Champ « classe » : nom de classe invalide.');
        }

        if (! isset($d['contrat']) || ! is_int($d['contrat'])) {
            throw new ManifestInvalide('Champ « contrat » : entier attendu.');
        }

        if ($d['contrat'] !== ContractVersion::COURANTE) {
            throw new ManifestInvalide("Contrat {$d['contrat']} non pris en charge (attendu : ".ContractVersion::COURANTE.').');
        }

        // Facultatif : révision additive du contrat dont le bundle a besoin (absent = 0, aucune exigence).
        $revision = $d['contrat_revision'] ?? 0;

        if (! is_int($revision) || $revision < 0) {
            throw new ManifestInvalide('Champ « contrat_revision » : entier positif attendu.');
        }

        if ($revision > ContractVersion::REVISION) {
            throw new ManifestInvalide("Révision {$revision} du contrat non prise en charge (maximum : ".ContractVersion::REVISION.').');
        }

        $autoload = $d['autoload'] ?? null;

        if (! is_array($autoload) || $autoload === []) {
            throw new ManifestInvalide('Champ « autoload » : au moins un espace de noms attendu.');
        }

        $propre = [];

        foreach ($autoload as $espace => $dossier) {
            if (! is_string($espace) || ! is_string($dossier) || ! str_ends_with($espace, '\\') || ! self::cheminRelatifSur($dossier)) {
                throw new ManifestInvalide('Champ « autoload » : espace de noms terminé par \\ et dossier relatif sans « .. ».');
            }

            $propre[ltrim($espace, '\\')] = trim($dossier, '/\\');
        }

        return new self(
            $d['slug'], $d['nom'], $d['version'], $d['noyau_min'], $d['auteur'], $d['confiance'],
            ltrim($d['classe'], '\\'), $propre, $d['contrat'], $revision,
        );
    }

    /** Raison de l'incompatibilité avec cette version du noyau, ou null si le bundle est compatible. */
    public function compatibleAvec(string $versionNoyau): ?string
    {
        if (version_compare($versionNoyau, $this->noyauMin, '<')) {
            return "Exige le noyau {$this->noyauMin} au minimum (installé : {$versionNoyau}).";
        }

        return null;
    }

    /** Un chemin déclaré par un bundle reste dans son dossier : relatif, sans « .. » ni lecteur. */
    public static function cheminRelatifSur(string $chemin): bool
    {
        if ($chemin === '' || str_starts_with($chemin, '/') || str_starts_with($chemin, '\\') || preg_match('/^[A-Za-z]:/', $chemin) === 1) {
            return false;
        }

        foreach (preg_split('#[/\\\\]#', $chemin) ?: [] as $segment) {
            if ($segment === '..') {
                return false;
            }
        }

        return true;
    }
}
