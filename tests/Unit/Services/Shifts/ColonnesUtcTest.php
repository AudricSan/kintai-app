<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Shifts;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Les colonnes *_utc des shifts ne se lisent ni ne s'écrivent hors du modèle et du résolveur d'horaires :
 * partout ailleurs, une conversion implicite de fuseau est un bug en puissance (voir ShiftTimeResolver).
 */
final class ColonnesUtcTest extends TestCase
{
    private const AUTORISES = ['Models/Shift.php', 'Services/Shifts/ShiftTimeResolver.php'];

    public function test_aucune_colonne_utc_hors_du_modele_et_du_resolveur(): void
    {
        $racine = dirname(__DIR__, 4);
        $fautifs = [];

        foreach (['app', 'resources/views'] as $dossier) {
            $iterateur = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($racine.'/'.$dossier, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($iterateur as $fichier) {
                $chemin = str_replace('\\', '/', (string) $fichier);
                $relatif = substr($chemin, strlen($racine) + 1);

                if (! str_ends_with($chemin, '.php') || in_array(preg_replace('#^app/#', '', $relatif), self::AUTORISES, true)) {
                    continue;
                }

                if (preg_match('/(debut|fin)_utc/', (string) file_get_contents($chemin)) === 1) {
                    $fautifs[] = $relatif;
                }
            }
        }

        $this->assertSame([], $fautifs, 'Colonnes *_utc utilisées hors de Shift et ShiftTimeResolver.');
    }
}
