<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\Shift;
use App\Services\Shifts\CoutsVisibles;
use PHPUnit\Framework\TestCase;

/** Totaux de coût de la grille : jour, employé, fenêtre ; sans nouveau calcul. */
final class CoutsVisiblesTotauxTest extends TestCase
{
    private function shift(int $id, int $userId, string $jour): Shift
    {
        return (new Shift)->forceFill(['id' => $id, 'user_id' => $userId, 'date_locale' => $jour]);
    }

    public function test_totaux_par_jour_et_par_employe(): void
    {
        $shifts = [$this->shift(1, 10, '2027-06-14'), $this->shift(2, 11, '2027-06-14'), $this->shift(3, 10, '2027-06-15')];
        $visibles = [
            1 => ['cout' => 1000, 'ajuste' => false],
            2 => ['cout' => 500, 'ajuste' => false],
            3 => ['cout' => 250, 'ajuste' => true],
        ];

        $this->assertSame(
            ['total' => 1750, 'par_jour' => ['2027-06-14' => 1500, '2027-06-15' => 250], 'par_employe' => [10 => 1250, 11 => 500], 'sans_taux' => 0],
            CoutsVisibles::totaux($shifts, $visibles, '2027-06-14', '2027-06-20'),
        );
    }

    public function test_sans_taux_compte_a_part_jamais_comme_zero(): void
    {
        $shifts = [$this->shift(1, 10, '2027-06-14'), $this->shift(2, 10, '2027-06-14')];
        $visibles = [1 => ['cout' => 800, 'ajuste' => false], 2 => ['cout' => null, 'ajuste' => false]];

        $totaux = CoutsVisibles::totaux($shifts, $visibles, '2027-06-14', '2027-06-14');

        $this->assertSame(800, $totaux['total']);
        $this->assertSame(1, $totaux['sans_taux']);
    }

    public function test_ignore_les_shifts_hors_fenetre_et_non_visibles(): void
    {
        $shifts = [$this->shift(1, 10, '2027-06-13'), $this->shift(2, 10, '2027-06-14'), $this->shift(3, 10, '2027-06-14')];
        // Le shift 3 n'est pas dans `visibles` (droit refusé) ; le 1 est la nuit de la veille, hors fenêtre.
        $visibles = [1 => ['cout' => 900, 'ajuste' => false], 2 => ['cout' => 100, 'ajuste' => false]];

        $totaux = CoutsVisibles::totaux($shifts, $visibles, '2027-06-14', '2027-06-14');

        $this->assertSame(100, $totaux['total']);
        $this->assertSame(['2027-06-14' => 100], $totaux['par_jour']);
    }
}
