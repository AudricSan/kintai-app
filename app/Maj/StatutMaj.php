<?php

declare(strict_types=1);

namespace App\Maj;

use App\Licence\ReglagesCentraux;

/**
 * État de la dernière mise à jour, gardé dans les réglages centraux (lisible par l'écran d'administration).
 * Les étapes sont tenues en mémoire et écrites au début et à la fin seulement : pendant le remplacement du
 * code, on évite de charger de nouvelles classes depuis un `vendor` en cours d'échange.
 */
final class StatutMaj
{
    public const EN_COURS = 'en_cours';

    public const REUSSIE = 'reussie';

    public const ECHOUEE = 'echouee';

    public const REFUSEE = 'refusee';

    private const CLE = 'maj.statut';

    /** @var list<string> */
    private array $journal = [];

    private string $version = '';

    private string $debut = '';

    public function __construct(private readonly ReglagesCentraux $reglages) {}

    public function debuter(string $version): void
    {
        $this->journal = [];
        $this->version = $version;
        $this->debut = now()->toIso8601String();
        $this->etape("Début de la mise à jour vers {$version}");
        $this->ecrire(self::EN_COURS, null, true);
    }

    public function etape(string $libelle): void
    {
        $this->journal[] = now()->format('H:i:s').' '.$libelle;
    }

    public function terminer(string $etat, ?string $erreur = null, bool $retourArriereComplet = true): void
    {
        if ($erreur !== null) {
            $this->etape('Erreur : '.$erreur);
        }

        $this->ecrire($etat, $erreur, $retourArriereComplet);
    }

    /** @return array{etat: string, version: string, debut: string, fin: ?string, erreur: ?string, retour_arriere_complet: bool, journal: list<string>}|null */
    public function lire(): ?array
    {
        $brut = json_decode($this->reglages->texte(self::CLE), true);

        if (! is_array($brut) || ! is_string($brut['etat'] ?? null)) {
            return null;
        }

        return [
            'etat' => $brut['etat'],
            'version' => is_string($brut['version'] ?? null) ? $brut['version'] : '',
            'debut' => is_string($brut['debut'] ?? null) ? $brut['debut'] : '',
            'fin' => is_string($brut['fin'] ?? null) ? $brut['fin'] : null,
            'erreur' => is_string($brut['erreur'] ?? null) ? $brut['erreur'] : null,
            'retour_arriere_complet' => ($brut['retour_arriere_complet'] ?? true) !== false,
            'journal' => array_values(array_filter((array) ($brut['journal'] ?? []), 'is_string')),
        ];
    }

    private function ecrire(string $etat, ?string $erreur, bool $retourArriereComplet): void
    {
        $this->reglages->definir(self::CLE, (string) json_encode([
            'etat' => $etat,
            'version' => $this->version,
            'debut' => $this->debut,
            'fin' => $etat === self::EN_COURS ? null : now()->toIso8601String(),
            'erreur' => $erreur,
            'retour_arriere_complet' => $retourArriereComplet,
            'journal' => $this->journal,
        ], JSON_UNESCAPED_UNICODE));
    }
}
