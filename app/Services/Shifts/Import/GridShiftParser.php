<?php

declare(strict_types=1);

namespace App\Services\Shifts\Import;

use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Style;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Lit la grille japonaise de l'ancien Kintai (un bloc de lignes par jour, une colonne par pas de 30 min) et renvoie
 * les shifts détectés, sans rien écrire ni autoriser : l'appelant gère permissions, magasin, employés et conversion UTC.
 *
 * Règles (comportement de l'ancien import) :
 * - feuilles dont le titre est « 4 chiffres », sinon toutes les feuilles ;
 * - un segment = suite contiguë de cellules à fond non blanc (ou à bordure haut/bas) de même couleur et mêmes bordures ;
 * - le nom d'employé est le premier texte non numérique du segment ; un segment coloré sans nom reprend le nom le plus
 *   fréquent de sa couleur dans le fichier ;
 * - segment coloré + nom valide = shift ; segment blanc = shift seulement avec nom, bordures haut ET bas et durée >= 4 h ;
 * - un segment sous le seuil de bruit est fusionné s'il est encadré par deux segments de même couleur sur la même
 *   ligne, sinon ignoré ;
 * - doublon strict (nom, date, début, fin) : première occurrence gardée, avertissement.
 */
final class GridShiftParser
{
    public function __construct(private readonly GridLayout $layout = new GridLayout) {}

    /**
     * Extrait année et mois d'un nom de fichier « …YYYY年MM月… ».
     *
     * @return array{0: int, 1: int} [année, mois]
     *
     * @throws GridImportException
     */
    public static function periodFromFileName(string $fileName): array
    {
        if (! preg_match('/(\d{4})年(\d{1,2})月/u', $fileName, $m)) {
            throw GridImportException::invalidFileName();
        }

        $year = (int) $m[1];
        $month = (int) $m[2];
        if ($month < 1 || $month > 12 || $year < 1970) {
            throw GridImportException::invalidPeriod($year, $month);
        }

        return [$year, $month];
    }

    /** @throws GridImportException */
    public function parse(string $path, int $year, int $month): GridParseResult
    {
        if ($month < 1 || $month > 12 || $year < 1970) {
            throw GridImportException::invalidPeriod($year, $month);
        }

        try {
            $reader = new XlsxReader;
            if (! $reader->canRead($path)) {
                throw GridImportException::unreadable();
            }
            $spreadsheet = $reader->load($path);
        } catch (GridImportException $e) {
            throw $e;
        } catch (Throwable) {
            throw GridImportException::unreadable();
        }

        $warnings = [];
        $all = $spreadsheet->getAllSheets();
        $sheets = array_values(array_filter($all, fn (Worksheet $s): bool => preg_match($this->layout->sheetPattern, $s->getTitle()) === 1));
        if ($sheets === []) {
            $sheets = $all;
            $warnings[] = new ImportWarning(ImportWarning::UNRECOGNIZED_SHEETS, $all[0]->getTitle());
        }

        $segments = [];
        foreach ($sheets as $sheet) {
            array_push($segments, ...$this->scanSheet($sheet, $year, $month, $warnings));
        }
        $spreadsheet->disconnectWorksheets();

        $segments = $this->propagateNames($segments);
        $segments = $this->mergeNoise($segments);

        $shifts = [];
        $seen = [];
        foreach ($segments as $s) {
            if (! $this->isShift($s)) {
                if ($s['color'] !== null && ! $this->isWhite($s['color']) && ! $this->validName($s['name'])) {
                    $warnings[] = new ImportWarning(ImportWarning::NO_NAME, $s['sheet'], $s['row'], $s['date']);
                }

                continue;
            }

            [$debut, $fin, $lendemain] = $this->times($s['start'], $s['end']);
            $key = implode('|', [$s['name'], $s['date'], $debut, $fin]);
            if (isset($seen[$key])) {
                $warnings[] = new ImportWarning(ImportWarning::DUPLICATE, $s['sheet'], $s['row'], $s['date']);

                continue;
            }
            $seen[$key] = true;
            $shifts[] = new ParsedShift((string) $s['name'], $s['date'], $debut, $fin, $lendemain, $s['sheet'], $s['row']);
        }

        if ($shifts === []) {
            $warnings[] = new ImportWarning(ImportWarning::NO_SHIFT, $sheets[0]->getTitle());
        }

        return new GridParseResult($shifts, $warnings);
    }

    /**
     * @param  list<ImportWarning>  $warnings
     * @return list<array{sheet: string, row: int, date: string, start: int, end: int, color: ?string, top: bool, bottom: bool, name: ?string}>
     */
    private function scanSheet(Worksheet $sheet, int $year, int $month, array &$warnings): array
    {
        $l = $this->layout;
        $out = [];
        $highest = $sheet->getHighestRow();

        for ($block = 1; $block <= $highest; $block += $l->blockSize) {
            $raw = $this->findDate($sheet, $block);
            if ($raw === null) {
                continue;
            }
            $date = $this->toDate($raw, $year, $month);
            if ($date === null) {
                $warnings[] = new ImportWarning(ImportWarning::BAD_DATE, $sheet->getTitle(), $block);

                continue;
            }

            for ($i = 1; $i <= $l->shiftRows; $i++) {
                array_push($out, ...$this->scanRow($sheet, $block + $i, $date));
            }
        }

        return $out;
    }

    /** @return list<array{sheet: string, row: int, date: string, start: int, end: int, color: ?string, top: bool, bottom: bool, name: ?string}> */
    private function scanRow(Worksheet $sheet, int $row, string $date): array
    {
        $l = $this->layout;
        $segments = [];
        $cur = null;

        for ($col = $l->firstColumn; $col <= $l->lastColumn + 1; $col++) {
            $inGrid = $col <= $l->lastColumn;
            $color = $top = $bottom = null;
            if ($inGrid) {
                $style = $sheet->getCell([$col, $row])->getStyle();
                $color = $this->fillColor($style);
                $borders = $style->getBorders();
                $top = $this->hasBorder($borders->getTop());
                $bottom = $this->hasBorder($borders->getBottom());
            }

            if (! $inGrid || ($color === null && ! $top && ! $bottom)) {
                if ($cur !== null) {
                    $cur['end'] = $col - 1;
                    $segments[] = $cur;
                    $cur = null;
                }

                continue;
            }

            if ($cur !== null && ($cur['color'] !== $color || $cur['top'] !== $top || $cur['bottom'] !== $bottom)) {
                $cur['end'] = $col - 1;
                $segments[] = $cur;
                $cur = null;
            }

            if ($cur === null) {
                $cur = ['sheet' => $sheet->getTitle(), 'row' => $row, 'date' => $date, 'start' => $col, 'end' => $col,
                    'color' => $color, 'top' => $top, 'bottom' => $bottom, 'name' => null];
            }
            $cur['name'] ??= $this->cellName($sheet, $col, $row);
        }

        return $segments;
    }

    private function findDate(Worksheet $sheet, int $block): mixed
    {
        foreach ($this->layout->dateRowOffsets as $offset) {
            $value = $this->cellValue($sheet, 1, $block + $offset);
            if ($value !== null && trim((string) $value) !== '') {
                return $value;
            }
        }

        return null;
    }

    /** Le jour vient de la grille ; année et mois viennent des paramètres (nom du fichier). */
    private function toDate(mixed $raw, int $year, int $month): ?string
    {
        $day = null;
        if (is_numeric($raw)) {
            $n = (float) $raw;
            if ($n >= 1 && $n <= 31 && floor($n) === $n) {
                $day = (int) $n;
            } else {
                try {
                    $day = (int) ExcelDate::excelToDateTimeObject($n)->format('j');
                } catch (Throwable) {
                    return null;
                }
            }
        } elseif (is_string($raw)) {
            if (preg_match('/^(\d{1,2})\s*日?$/u', trim($raw), $m)) {
                $day = (int) $m[1];
            } elseif (($ts = strtotime($raw)) !== false) {
                $day = (int) date('j', $ts);
            }
        }

        if ($day === null || ! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private function cellValue(Worksheet $sheet, int $col, int $row): mixed
    {
        $cell = $sheet->getCell([$col, $row]);
        try {
            return $cell->getCalculatedValue();
        } catch (Throwable) {
            return $cell->getValue();
        }
    }

    /** Texte de la cellule, sans les valeurs purement numériques (heures de la frise). */
    private function cellName(Worksheet $sheet, int $col, int $row): ?string
    {
        $value = $this->cellValue($sheet, $col, $row);
        if ($value === null || $value === '' || ! is_scalar($value)) {
            return null;
        }
        $text = trim((string) preg_replace('/[\s\x{00A0}\x{3000}]+/u', ' ', (string) $value));

        return $text === '' || preg_match('/^\d+$/', $text) === 1 ? null : $text;
    }

    private function fillColor(Style $style): ?string
    {
        $fill = $style->getFill();
        if ($fill->getFillType() === Fill::FILL_NONE) {
            return null;
        }
        $argb = strtoupper($fill->getStartColor()->getARGB() ?? '');

        return in_array($argb, ['', '00000000', 'FFFFFFFF'], true) ? null : $argb;
    }

    private function hasBorder(Border $border): bool
    {
        return $border->getBorderStyle() !== Border::BORDER_NONE;
    }

    private function isWhite(?string $color): bool
    {
        return $color === null || in_array($color, ['FFFFFFFF', 'FFFFFF', 'FF000000'], true);
    }

    private function validName(?string $name): bool
    {
        return $name !== null && mb_strlen(trim($name)) > 1 && preg_match('/^\d+$/', trim($name)) !== 1;
    }

    /** @param array{color: ?string, top: bool, bottom: bool, name: ?string, start: int, end: int} $s */
    private function isShift(array $s): bool
    {
        if (! $this->validName($s['name'])) {
            return false;
        }
        if (! $this->isWhite($s['color'])) {
            return true;
        }

        return $s['top'] && $s['bottom'] && $this->minutes($s) >= $this->layout->whiteMinMinutes;
    }

    /** @param array{start: int, end: int} $s */
    private function minutes(array $s): int
    {
        return ($s['end'] - $s['start'] + 1) * $this->layout->minutesPerColumn;
    }

    /**
     * @param  list<array{sheet: string, row: int, date: string, start: int, end: int, color: ?string, top: bool, bottom: bool, name: ?string}>  $segments
     * @return list<array{sheet: string, row: int, date: string, start: int, end: int, color: ?string, top: bool, bottom: bool, name: ?string}>
     */
    private function propagateNames(array $segments): array
    {
        $freq = [];
        foreach ($segments as $s) {
            if ($s['color'] !== null && $s['name'] !== null) {
                $freq[$s['color']][$s['name']] = ($freq[$s['color']][$s['name']] ?? 0) + 1;
            }
        }
        foreach ($segments as &$s) {
            if ($s['name'] === null && $s['color'] !== null && isset($freq[$s['color']])) {
                arsort($freq[$s['color']]);
                $s['name'] = (string) array_key_first($freq[$s['color']]);
            }
        }

        return $segments;
    }

    /**
     * Segment sous le seuil de bruit : fusionné avec ses voisins s'ils ont la même couleur (même feuille, ligne, jour),
     * sinon ignoré.
     *
     * @param  list<array{sheet: string, row: int, date: string, start: int, end: int, color: ?string, top: bool, bottom: bool, name: ?string}>  $segments
     * @return list<array{sheet: string, row: int, date: string, start: int, end: int, color: ?string, top: bool, bottom: bool, name: ?string}>
     */
    private function mergeNoise(array $segments): array
    {
        $groups = [];
        foreach ($segments as $s) {
            $groups[$s['sheet'].'|'.$s['date'].'|'.$s['row']][] = $s;
        }

        $result = [];
        foreach ($groups as $group) {
            $out = [];
            for ($i = 0, $n = count($group); $i < $n; $i++) {
                $s = $group[$i];
                if ($this->minutes($s) >= $this->layout->noiseMinutes) {
                    $out[] = $s;

                    continue;
                }
                $prev = $out === [] ? null : $out[array_key_last($out)];
                $next = $group[$i + 1] ?? null;
                if ($prev !== null && $next !== null && $prev['color'] !== null && $prev['color'] === $next['color']) {
                    $prev['end'] = $next['end'];
                    $prev['bottom'] = $next['bottom'];
                    $prev['name'] ??= $next['name'];
                    $out[array_key_last($out)] = $prev;
                    $i++;
                }
            }
            array_push($result, ...$out);
        }

        return $result;
    }

    /** @return array{0: string, 1: string, 2: bool} début, fin (HH:MM), fin le lendemain */
    private function times(int $startCol, int $endCol): array
    {
        $l = $this->layout;
        $start = $l->baseHour * 60 + ($startCol - $l->firstColumn) * $l->minutesPerColumn;
        $end = $l->baseHour * 60 + ($endCol + 1 - $l->firstColumn) * $l->minutesPerColumn;

        return [
            sprintf('%02d:%02d', intdiv($start, 60) % 24, $start % 60),
            sprintf('%02d:%02d', intdiv($end, 60) % 24, $end % 60),
            $end > 1440,
        ];
    }
}
