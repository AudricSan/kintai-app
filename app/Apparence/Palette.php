<?php

declare(strict_types=1);

namespace App\Apparence;

use Throwable;

/**
 * Palette de l'organisation : une couleur d'accent pour le thème clair et une pour le sombre. Les valeurs sont
 * des `#rrggbb` validés à l'écriture ET relus avec la même règle à l'affichage ; le CSS émis n'est que du texte
 * constant autour de ces valeurs, donc aucune injection n'est possible. Il est servi dans un `<style nonce>`.
 */
final class Palette
{
    public const CLE = 'appearance.palette';

    public const CLAIR_PAR_DEFAUT = '#1d4ed8';

    public const SOMBRE_PAR_DEFAUT = '#7da2ff';

    /** Fonds sur lesquels l'accent sert de texte ou de fond de bouton (tokens.css). */
    private const FONDS_CLAIRS = ['#ffffff', '#f6f7f9', '#eef0f4'];

    private const FONDS_SOMBRES = ['#0f1218', '#181c25', '#202531'];

    private const TEXTE_SUR_ACCENT_CLAIR = '#ffffff';

    private const TEXTE_SUR_ACCENT_SOMBRE = '#0f1218';

    public function __construct(private readonly ReglagesApparence $reglages) {}

    /**
     * Palette enregistrée, ou null (thème par défaut).
     *
     * @return array{clair: string, sombre: string}|null
     */
    public function enregistree(): ?array
    {
        try {
            $brut = $this->reglages->lire(self::CLE);
        } catch (Throwable) {
            // Pas d'organisation initialisée ou schéma en retard : thème par défaut, la page doit s'afficher.
            return null;
        }

        $donnees = $brut === null ? null : json_decode($brut, true);

        if (! is_array($donnees)) {
            return null;
        }

        $clair = $donnees['clair'] ?? null;
        $sombre = $donnees['sombre'] ?? null;

        if (! is_string($clair) || ! is_string($sombre) || $this->erreurs($clair, $sombre) !== []) {
            return null;
        }

        return ['clair' => Contraste::normaliser($clair), 'sombre' => Contraste::normaliser($sombre)];
    }

    /**
     * Erreurs de validation, sous forme de clés de traduction par champ (`clair`, `sombre`) avec leurs paramètres.
     *
     * @return array<string, array{cle: string, parametres: array<string, string>}>
     */
    public function erreurs(string $clair, string $sombre): array
    {
        $erreurs = [];

        foreach (['clair' => [$clair, self::FONDS_CLAIRS], 'sombre' => [$sombre, self::FONDS_SOMBRES]] as $champ => [$valeur, $fonds]) {
            if (! Contraste::estHex($valeur)) {
                $erreurs[$champ] = ['cle' => 'appearance.error_hex', 'parametres' => []];

                continue;
            }

            $pire = min(array_map(fn (string $fond): float => Contraste::rapport($valeur, $fond), $fonds));

            if ($pire < Contraste::MINIMUM) {
                $erreurs[$champ] = ['cle' => 'appearance.error_contrast', 'parametres' => [
                    'rapport' => number_format($pire, 2, '.', ''),
                    'minimum' => number_format(Contraste::MINIMUM, 1, '.', ''),
                ]];
            }
        }

        return $erreurs;
    }

    /** Enregistre une palette déjà validée (appeler {@see self::erreurs()} avant). */
    public function definir(string $clair, string $sombre): void
    {
        $this->reglages->definir(self::CLE, json_encode(
            ['clair' => Contraste::normaliser($clair), 'sombre' => Contraste::normaliser($sombre)],
            JSON_THROW_ON_ERROR,
        ));
    }

    public function reinitialiser(): void
    {
        $this->reglages->oublier(self::CLE);
    }

    /**
     * Feuille de style de la palette (null si thème par défaut). Un aperçu validé de la requête prime sur la
     * palette enregistrée.
     */
    public function css(): ?string
    {
        $apercu = app()->bound('request') ? request()->attributes->get('apparence.apercu') : null;
        $palette = is_array($apercu) ? $apercu : $this->enregistree();

        return $palette === null ? null : $this->feuille($palette['clair'], $palette['sombre']);
    }

    /** @param  array{clair: string, sombre: string}  $palette */
    public function memoriserApercu(array $palette): void
    {
        request()->attributes->set('apparence.apercu', $palette);
    }

    private function feuille(string $clair, string $sombre): string
    {
        $clair = $this->jetons($clair, self::TEXTE_SUR_ACCENT_CLAIR);
        $sombre = $this->jetons($sombre, self::TEXTE_SUR_ACCENT_SOMBRE);

        return ":root{{$clair}}"
            ."@media (prefers-color-scheme: dark){:root:not([data-theme='light']){{$sombre}}}"
            .":root[data-theme='dark']{{$sombre}}"
            .":root[data-theme='light']{{$clair}}"
            ."@media print{:root,:root[data-theme='dark'],:root:not([data-theme='light']){{$clair}}}";
    }

    private function jetons(string $accent, string $texte): string
    {
        return "--color-primary:{$accent};--color-focus:{$accent};--color-primary-contrast:{$texte};";
    }
}
