<?php

declare(strict_types=1);

namespace App\Maj;

use App\Onboarding\ReglagesOperations;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Détecte la dernière version publiée : liste des releases GitHub (`GET /repos/{depot}/releases`), URL
 * configurable (`kintai.maj.url`, même forme de réponse). Ne lève jamais : sans réponse exploitable, `null`.
 *
 * Une release n'est retenue que si elle a un tag semver, n'est pas un brouillon (ni une préversion, sauf
 * réglage), et publie bien les deux assets conventionnels (archive et signature). Les adresses de
 * téléchargement doivent être en https : rien n'est téléchargé en clair.
 */
class SourceReleases
{
    /** Dernière release retenue (la plus haute en semver), même si elle n'est pas plus récente que la version installée. */
    public function derniere(): ?Release
    {
        // Canal (préversions) réglé dans l'assistant d'initialisation, y compris pour la commande planifiée.
        ReglagesOperations::appliquer();

        $url = $this->urlApi();

        if ($url === null) {
            return null;
        }

        try {
            $reponse = Http::withHeaders(['Accept' => 'application/vnd.github+json', 'User-Agent' => 'Kintai-Updater/1.0'])
                ->timeout(max(1, (int) config('kintai.maj.delai', 15)))
                ->get($url);
        } catch (Throwable) {
            return null;
        }

        $releases = $reponse->successful() ? $reponse->json() : null;

        if (! is_array($releases)) {
            return null;
        }

        $retenue = null;

        foreach ($releases as $brut) {
            $release = is_array($brut) ? $this->release($brut) : null;

            if ($release !== null && ($retenue === null || version_compare($release->version, $retenue->version, '>'))) {
                $retenue = $release;
            }
        }

        return $retenue;
    }

    /** Une version plus récente que celle installée est-elle disponible ? */
    public function disponible(): ?Release
    {
        $release = $this->derniere();

        return $release !== null && self::plusRecente($release->version) ? $release : null;
    }

    /** `$version` est-elle strictement supérieure à la version installée ? (jamais de régression, même signée) */
    public static function plusRecente(string $version): bool
    {
        return version_compare($version, (string) config('kintai.version'), '>');
    }

    /** Adresse de l'API des releases ; null si ni URL ni dépôt ne sont réglés (ou si elle n'est pas en https). */
    public function urlApi(): ?string
    {
        $url = trim((string) config('kintai.maj.url'));
        $depot = trim((string) config('kintai.maj.depot'));

        if ($url === '' && preg_match('#^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$#', $depot) === 1) {
            $url = "https://api.github.com/repos/{$depot}/releases";
        }

        return $this->estHttps($url) ? $url : null;
    }

    /** @param  array<string, mixed>  $brut */
    private function release(array $brut): ?Release
    {
        $tag = $brut['tag_name'] ?? null;

        if (! is_string($tag) || ($brut['draft'] ?? false) === true) {
            return null;
        }

        $version = ltrim($tag, 'vV');

        if (preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/', $version) !== 1) {
            return null;
        }

        $prerelease = ($brut['prerelease'] ?? false) === true || str_contains($version, '-');

        if ($prerelease && ! (bool) config('kintai.maj.prereleases', false)) {
            return null;
        }

        $archive = $signature = null;

        foreach ((array) ($brut['assets'] ?? []) as $asset) {
            if (! is_array($asset) || ! is_string($asset['name'] ?? null) || ! is_string($asset['browser_download_url'] ?? null)) {
                continue;
            }

            if ($asset['name'] === Release::nomArchive($version)) {
                $archive = $asset['browser_download_url'];
            } elseif ($asset['name'] === Release::nomSignature($version)) {
                $signature = $asset['browser_download_url'];
            }
        }

        if (! $this->estHttps((string) $archive) || ! $this->estHttps((string) $signature)) {
            return null;
        }

        return new Release(
            $version,
            $tag,
            is_string($brut['body'] ?? null) ? $brut['body'] : '',
            (string) $archive,
            (string) $signature,
            $prerelease,
            is_string($brut['published_at'] ?? null) ? $brut['published_at'] : null,
        );
    }

    private function estHttps(string $url): bool
    {
        return preg_match('#^https://[^\s]+$#i', $url) === 1;
    }
}
