<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Shifts\Import;

use App\Services\Shifts\Import\GridImportException;
use App\Services\Shifts\Import\GridLayout;
use App\Services\Shifts\Import\GridParseResult;
use App\Services\Shifts\Import\GridShiftParser;
use App\Services\Shifts\Import\ImportWarning;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

/** Les fichiers .xlsx sont fabriqués ici (noms inventés) dans un dossier temporaire : aucun binaire committé. */
final class GridShiftParserTest extends TestCase
{
    private const ROUGE = 'FFFF0000';

    private const BLEU = 'FF0000FF';

    private Spreadsheet $book;

    private Worksheet $sheet;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        $this->book = new Spreadsheet;
        $this->sheet = $this->book->getActiveSheet();
        $this->sheet->setTitle('2501');
        $this->jour(1, 1);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
    }

    /** Écrit le jour dans le bloc $bloc (1 = lignes 1-9) : date en colonne A, ligne 3 du bloc. */
    private function jour(int $bloc, int $jour): void
    {
        $this->sheet->setCellValue([1, ($bloc - 1) * 9 + 3], $jour);
    }

    /** Colore les colonnes [$de, $a] (lettres de la grille : D = 4) de la ligne $ligne ; nom dans la 1re cellule. */
    private function plage(int $ligne, int $de, int $a, ?string $couleur, ?string $nom = null, bool $bordures = false): void
    {
        for ($c = $de; $c <= $a; $c++) {
            $style = $this->sheet->getStyle(Coordinate::stringFromColumnIndex($c).$ligne);
            if ($couleur !== null) {
                $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($couleur);
            }
            if ($bordures) {
                $style->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
                $style->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN);
            }
        }
        if ($nom !== null) {
            $this->sheet->setCellValue([$de, $ligne], $nom);
        }
    }

    private function parse(string $nomFichier = '2025年01月.xlsx', ?GridLayout $layout = null): GridParseResult
    {
        $dossier = sys_get_temp_dir();
        $chemin = $dossier.DIRECTORY_SEPARATOR.'grid-'.bin2hex(random_bytes(6)).'.xlsx';
        (new Xlsx($this->book))->save($chemin);
        $this->files[] = $chemin;
        [$annee, $mois] = GridShiftParser::periodFromFileName($nomFichier);

        return (new GridShiftParser($layout ?? new GridLayout))->parse($chemin, $annee, $mois);
    }

    public function test_cas_nominal(): void
    {
        $this->plage(2, 4, 19, self::ROUGE, 'Tanaka'); // D..S = 06:00 -> 14:00

        $r = $this->parse();

        $this->assertCount(1, $r->shifts);
        $s = $r->shifts[0];
        $this->assertSame(['Tanaka', '2025-01-01', '06:00', '14:00', false, '2501', 2], [
            $s->nomExcel, $s->date, $s->debut, $s->fin, $s->finLendemain, $s->feuille, $s->ligne,
        ]);
        $this->assertSame([], $r->warnings);
    }

    public function test_deux_shifts_le_meme_jour_et_un_autre_jour(): void
    {
        $this->plage(2, 4, 11, self::ROUGE, 'Tanaka');
        $this->plage(3, 12, 19, self::BLEU, 'Suzuki');
        $this->jour(2, 2);
        $this->plage(11, 4, 11, self::ROUGE, 'Tanaka');

        $r = $this->parse();

        $this->assertCount(3, $r->shifts);
        $this->assertSame(['2025-01-01', '2025-01-01', '2025-01-02'], array_map(fn ($s) => $s->date, $r->shifts));
        $this->assertSame('Suzuki', $r->shifts[1]->nomExcel);
        $this->assertSame(['10:00', '14:00'], [$r->shifts[1]->debut, $r->shifts[1]->fin]);
    }

    public function test_nom_propage_par_couleur(): void
    {
        $this->plage(2, 4, 11, self::ROUGE, 'Tanaka');
        $this->plage(3, 12, 19, self::ROUGE); // même couleur, sans nom

        $r = $this->parse();

        $this->assertCount(2, $r->shifts);
        $this->assertSame('Tanaka', $r->shifts[1]->nomExcel);
    }

    public function test_segments_courts_fusionnes_et_bruit_ignore(): void
    {
        // Grille de 15 min par colonne : un segment d'une colonne est sous le seuil de bruit (30 min).
        $layout = new GridLayout(minutesPerColumn: 15);
        $this->plage(2, 4, 7, self::ROUGE, 'Tanaka');
        $this->plage(2, 8, 8, self::BLEU);           // bruit encadré par deux couleurs différentes de lui...
        $this->plage(2, 9, 12, self::ROUGE);         // ... mais prev et next rouges : fusion
        $this->plage(4, 4, 4, self::ROUGE, 'Suzuki'); // bruit isolé : ignoré

        $r = $this->parse(layout: $layout);

        $this->assertCount(1, $r->shifts);
        $this->assertSame(['Tanaka', '06:00', '08:15'], [$r->shifts[0]->nomExcel, $r->shifts[0]->debut, $r->shifts[0]->fin]);
    }

    public function test_fond_blanc_sans_bordures_ignore_et_blanc_borde_long_accepte(): void
    {
        $this->sheet->setCellValue('D2', 'Ito');                        // texte seul, sans fond ni bordure
        $this->plage(3, 4, 19, null, 'Sato', bordures: true);           // blanc + bordures haut/bas + 8 h : shift
        $this->plage(4, 4, 9, null, 'Kato', bordures: true);            // blanc + bordures mais 3 h : absence

        $r = $this->parse();

        $this->assertSame(['Sato'], array_map(fn ($s) => $s->nomExcel, $r->shifts));
    }

    public function test_segment_colore_sans_nom_donne_un_avertissement(): void
    {
        $this->plage(2, 4, 11, self::BLEU);

        $r = $this->parse();

        $this->assertSame([], $r->shifts);
        $codes = array_map(fn ($w) => $w->code, $r->warnings);
        $this->assertContains(ImportWarning::NO_NAME, $codes);
        $this->assertContains(ImportWarning::NO_SHIFT, $codes);
    }

    public function test_doublon_strict_dedoublonne(): void
    {
        $this->plage(2, 4, 11, self::ROUGE, 'Tanaka');
        $this->plage(3, 4, 11, self::ROUGE, 'Tanaka');

        $r = $this->parse();

        $this->assertCount(1, $r->shifts);
        $this->assertSame(ImportWarning::DUPLICATE, $r->warnings[0]->code);
    }

    public function test_feuille_non_reconnue_lit_toutes_les_feuilles_avec_avertissement(): void
    {
        $this->sheet->setTitle('Janvier');
        $this->plage(2, 4, 11, self::ROUGE, 'Tanaka');

        $r = $this->parse();

        $this->assertCount(1, $r->shifts);
        $this->assertSame(ImportWarning::UNRECOGNIZED_SHEETS, $r->warnings[0]->code);
    }

    public function test_feuille_hors_motif_ignoree_quand_une_feuille_reconnue_existe(): void
    {
        $autre = $this->book->createSheet();
        $autre->setTitle('Notes');
        $autre->setCellValue([1, 3], 1);
        $autre->getStyle('D2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::ROUGE);
        $autre->setCellValue('D2', 'Fantome');
        $this->plage(2, 4, 11, self::ROUGE, 'Tanaka');

        $r = $this->parse();

        $this->assertSame(['Tanaka'], array_map(fn ($s) => $s->nomExcel, $r->shifts));
    }

    public function test_jour_invalide_pour_le_mois_avertit_sans_bloquer(): void
    {
        $this->jour(2, 31); // 31 février
        $this->plage(11, 4, 11, self::ROUGE, 'Tanaka');
        $this->plage(2, 4, 11, self::ROUGE, 'Suzuki');

        $r = $this->parse('2025年02月.xlsx');

        $this->assertSame(['Suzuki'], array_map(fn ($s) => $s->nomExcel, $r->shifts));
        $this->assertSame(ImportWarning::BAD_DATE, $r->warnings[0]->code);
        $this->assertSame(10, $r->warnings[0]->ligne);
    }

    public function test_fin_apres_minuit(): void
    {
        $this->plage(2, 44, 52, self::ROUGE, 'Tanaka'); // colonnes AR..AZ

        $s = $this->parse()->shifts[0];

        $this->assertSame(['02:00', '06:30', true], [$s->debut, $s->fin, $s->finLendemain]);
    }

    public function test_nom_de_fichier_sans_periode_leve_une_erreur_claire(): void
    {
        $this->expectException(GridImportException::class);
        $this->expectExceptionMessage('YYYY年MM月');

        GridShiftParser::periodFromFileName('planning.xlsx');
    }

    public function test_mois_hors_limites_leve_une_erreur(): void
    {
        $this->expectException(GridImportException::class);

        GridShiftParser::periodFromFileName('2025年13月.xlsx');
    }

    public function test_fichier_illisible_leve_une_erreur(): void
    {
        $chemin = sys_get_temp_dir().DIRECTORY_SEPARATOR.'grid-'.bin2hex(random_bytes(6)).'.xlsx';
        file_put_contents($chemin, 'pas un xlsx');
        $this->files[] = $chemin;

        $this->expectException(GridImportException::class);

        (new GridShiftParser)->parse($chemin, 2025, 1);
    }
}
