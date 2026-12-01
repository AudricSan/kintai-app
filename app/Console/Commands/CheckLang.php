<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Échoue si une clé de la langue de référence (fr) manque dans une autre langue. */
class CheckLang extends Command
{
    protected $signature = 'lang:check';

    protected $description = 'Vérifie que toutes les clés de lang/fr.json existent dans les autres langues';

    private const REFERENCE = 'fr';

    public function handle(): int
    {
        $reference = $this->cles(self::REFERENCE);

        if ($reference === null) {
            $this->error('lang/'.self::REFERENCE.'.json est introuvable ou invalide.');

            return self::FAILURE;
        }

        $manquantes = 0;

        foreach (array_keys((array) config('kintai.locales')) as $locale) {
            if ($locale === self::REFERENCE) {
                continue;
            }

            $cles = $this->cles((string) $locale);

            if ($cles === null) {
                $this->error("lang/{$locale}.json est introuvable ou invalide.");
                $manquantes++;

                continue;
            }

            foreach (array_diff($reference, $cles) as $cle) {
                $this->error("[{$locale}] clé manquante : {$cle}");
                $manquantes++;
            }
        }

        if ($manquantes > 0) {
            return self::FAILURE;
        }

        $this->info('Toutes les clés de '.self::REFERENCE.' existent dans les autres langues.');

        return self::SUCCESS;
    }

    /** @return list<string>|null clés du fichier, null s'il est absent ou invalide */
    private function cles(string $locale): ?array
    {
        $chemin = lang_path($locale.'.json');

        if (! is_file($chemin)) {
            return null;
        }

        $donnees = json_decode((string) file_get_contents($chemin), true);

        return is_array($donnees) ? array_map('strval', array_keys($donnees)) : null;
    }
}
