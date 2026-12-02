<?php

declare(strict_types=1);

namespace App\Maj;

use App\Licence\ReglagesCentraux;

/**
 * Ce qui relie l'écran, la détection et l'application : la dernière release détectée (`maj.disponible`) et la
 * **demande** de mise à jour (`maj.demande`). L'écran ne fait que demander ; la commande planifiée applique.
 * Le code n'est jamais remplacé dans une requête web, et un seul chemin applique (cron, terminal, écran).
 */
class DemandeMaj
{
    private const DISPONIBLE = 'maj.disponible';

    private const DEMANDE = 'maj.demande';

    private const VERIFIEE_LE = 'maj.verifiee_le';

    public function __construct(private readonly ReglagesCentraux $reglages) {}

    /** Enregistre le résultat d'une détection (null : rien de plus récent). */
    public function enregistrerDetection(?Release $release): void
    {
        $this->reglages->definir(self::VERIFIEE_LE, now()->toIso8601String());

        if ($release === null) {
            $this->reglages->oublier(self::DISPONIBLE);

            return;
        }

        $this->reglages->definir(self::DISPONIBLE, (string) json_encode($release->versTableau(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function disponible(): ?Release
    {
        $release = $this->lire(self::DISPONIBLE);
        $release = $release === null ? null : Release::depuisTableau($release);

        // Une version déjà installée (mise à jour faite entre-temps) n'est plus « disponible ».
        return $release !== null && SourceReleases::plusRecente($release->version) ? $release : null;
    }

    public function verifieeLe(): ?string
    {
        $date = $this->reglages->texte(self::VERIFIEE_LE);

        return $date === '' ? null : $date;
    }

    /** @param  int|null  $utilisateur  identifiant de l'administrateur qui demande (null : automatique) */
    public function demander(Release $release, ?int $utilisateur): void
    {
        $this->reglages->definir(self::DEMANDE, (string) json_encode([
            'version' => $release->version,
            'par' => $utilisateur,
            'le' => now()->toIso8601String(),
        ]));
    }

    /** @return array{version: string, par: ?int, le: string}|null */
    public function demande(): ?array
    {
        $brut = $this->lire(self::DEMANDE);

        if ($brut === null || ! is_string($brut['version'] ?? null)) {
            return null;
        }

        return [
            'version' => $brut['version'],
            'par' => is_int($brut['par'] ?? null) ? $brut['par'] : null,
            'le' => is_string($brut['le'] ?? null) ? $brut['le'] : '',
        ];
    }

    public function annuler(): void
    {
        $this->reglages->oublier(self::DEMANDE);
    }

    /** @return array<string, mixed>|null */
    private function lire(string $cle): ?array
    {
        $brut = json_decode($this->reglages->texte($cle), true);

        return is_array($brut) ? $brut : null;
    }
}
