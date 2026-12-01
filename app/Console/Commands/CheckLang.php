<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Compare chaque langue à la référence (fr) : clés manquantes, clés orphelines
 * (absentes de fr) et paramètres (:nom, :seconds…) divergents. Échoue au moindre écart.
 */
class CheckLang extends Command
{
    protected $signature = 'lang:check';

    protected $description = 'Vérifie que les fichiers lang/*.json sont cohérents avec lang/fr.json';

    private const REFERENCE = 'fr';

    public function handle(): int
    {
        $reference = $this->charger(self::REFERENCE);

        if ($reference === null) {
            $this->error('lang/'.self::REFERENCE.'.json est introuvable ou invalide.');

            return self::FAILURE;
        }

        $erreurs = 0;

        foreach (array_keys((array) config('kintai.locales')) as $locale) {
            if ($locale === self::REFERENCE) {
                continue;
            }

            $textes = $this->charger((string) $locale);

            if ($textes === null) {
                $this->error("lang/{$locale}.json est introuvable ou invalide.");
                $erreurs++;

                continue;
            }

            foreach (array_keys(array_diff_key($reference, $textes)) as $cle) {
                $this->error("[{$locale}] clé manquante : {$cle}");
                $erreurs++;
            }

            foreach (array_keys(array_diff_key($textes, $reference)) as $cle) {
                $this->error("[{$locale}] clé orpheline (absente de fr) : {$cle}");
                $erreurs++;
            }

            foreach (array_intersect_key($reference, $textes) as $cle => $texteFr) {
                $attendus = $this->parametres($texteFr);
                $trouves = $this->parametres($textes[$cle]);

                if ($attendus !== $trouves) {
                    $this->error(sprintf(
                        '[%s] paramètres divergents pour %s : attendu [%s], trouvé [%s]',
                        $locale,
                        $cle,
                        implode(', ', $attendus),
                        implode(', ', $trouves),
                    ));
                    $erreurs++;
                }
            }
        }

        if ($erreurs > 0) {
            return self::FAILURE;
        }

        $this->info('Les langues sont cohérentes avec '.self::REFERENCE.'.');

        return self::SUCCESS;
    }

    /** @return array<string, string>|null clé => texte, null si le fichier est absent ou invalide */
    private function charger(string $locale): ?array
    {
        $chemin = lang_path($locale.'.json');

        if (! is_file($chemin)) {
            return null;
        }

        $donnees = json_decode((string) file_get_contents($chemin), true);

        if (! is_array($donnees)) {
            return null;
        }

        $textes = [];
        foreach ($donnees as $cle => $texte) {
            $textes[(string) $cle] = is_string($texte) ? $texte : '';
        }

        return $textes;
    }

    /**
     * Paramètres d'un texte (`:nom`), triés et dédoublonnés. Pas de modificateur /u :
     * un paramètre suivi de caractères japonais (`:nomさん`) s'arrête au dernier caractère ASCII.
     *
     * @return list<string>
     */
    private function parametres(string $texte): array
    {
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $texte, $trouves);

        $parametres = array_values(array_unique($trouves[0]));
        sort($parametres);

        return $parametres;
    }
}
