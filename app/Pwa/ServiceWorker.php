<?php

declare(strict_types=1);

namespace App\Pwa;

use RuntimeException;

/**
 * Contenu du service worker, calculé à chaque requête (jamais un fichier statique) : le modèle `resources/pwa/sw.js`
 * reçoit le nom du cache, la liste des assets de build à pré-cacher et l'adresse de la page hors ligne.
 *
 * Le nom du cache est dérivé de la version du noyau et de l'empreinte du manifeste Vite : tout nouveau build ou toute
 * nouvelle version change le nom, le navigateur installe le nouveau worker et l'ancien cache est purgé. Rien à
 * incrémenter à la main.
 */
final class ServiceWorker
{
    public function __construct(private readonly ?string $manifesteVite = null, private readonly ?string $modele = null) {}

    public function version(): string
    {
        $chemin = $this->cheminManifeste();
        $empreinte = is_file($chemin) ? (string) hash_file('sha256', $chemin) : '';

        return 'kintai-'.substr(hash('sha256', config('kintai.version').'|'.$empreinte), 0, 12);
    }

    /**
     * Chemins (sans domaine) des assets de build : CSS et JS à empreinte, publics.
     *
     * @return list<string>
     */
    public function assets(): array
    {
        $chemin = $this->cheminManifeste();

        if (! is_file($chemin)) {
            return [];
        }

        $manifeste = json_decode((string) file_get_contents($chemin), true);
        $fichiers = [];

        if (! is_array($manifeste)) {
            return [];
        }

        foreach ($manifeste as $entree) {
            if (! is_array($entree)) {
                continue;
            }

            foreach ([$entree['file'] ?? null, ...(array) ($entree['css'] ?? [])] as $fichier) {
                if (is_string($fichier) && preg_match('#^[A-Za-z0-9_./-]+$#', $fichier) === 1 && ! str_contains($fichier, '..')) {
                    $fichiers['/build/'.$fichier] = true;
                }
            }
        }

        return array_keys($fichiers);
    }

    public function contenu(string $pageHorsLigne): string
    {
        $modele = $this->modele ?? resource_path('pwa/sw.js');
        $source = is_file($modele) ? (string) file_get_contents($modele) : throw new RuntimeException('Modèle de service worker introuvable.');

        return strtr($source, [
            '__CACHE__' => $this->version(),
            '__PRECACHE__' => json_encode($this->assets(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            '__OFFLINE__' => $pageHorsLigne,
        ]);
    }

    private function cheminManifeste(): string
    {
        return $this->manifesteVite ?? public_path('build/manifest.json');
    }
}
