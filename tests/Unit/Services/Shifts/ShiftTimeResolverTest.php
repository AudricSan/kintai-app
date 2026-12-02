<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Shifts;

use App\Services\Shifts\ShiftTimeResolver;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ShiftTimeResolverTest extends TestCase
{
    /** @param array{debut_utc: CarbonImmutable, fin_utc: CarbonImmutable, date_locale: string} $horaire */
    private function minutes(array $horaire): int
    {
        return intdiv($horaire['fin_utc']->getTimestamp() - $horaire['debut_utc']->getTimestamp(), 60);
    }

    public function test_un_shift_de_nuit_finit_le_lendemain(): void
    {
        $horaire = (new ShiftTimeResolver)->resolve('Europe/Paris', '2027-06-14', '22:00', '06:00');

        $this->assertSame('2027-06-14 20:00:00', $horaire['debut_utc']->format('Y-m-d H:i:s'));
        $this->assertSame('2027-06-15 04:00:00', $horaire['fin_utc']->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $horaire['debut_utc']->getTimezone()->getName());
        $this->assertSame(480, $this->minutes($horaire));
        $this->assertSame('2027-06-14', $horaire['date_locale']);
    }

    public function test_la_nuit_du_passage_a_l_heure_d_ete_dure_7h(): void
    {
        $horaire = (new ShiftTimeResolver)->resolve('Europe/Paris', '2027-03-27', '22:00', '06:00');

        // 22:00 CET = 21:00 UTC ; 06:00 CEST = 04:00 UTC : 7 h réelles, pas 8.
        $this->assertSame('2027-03-27 21:00:00', $horaire['debut_utc']->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-28 04:00:00', $horaire['fin_utc']->format('Y-m-d H:i:s'));
        $this->assertSame(420, $this->minutes($horaire));
        $this->assertSame('2027-03-27', $horaire['date_locale']);
    }

    public function test_la_nuit_du_retour_a_l_heure_d_hiver_dure_9h(): void
    {
        $horaire = (new ShiftTimeResolver)->resolve('Europe/Paris', '2027-10-30', '22:00', '06:00');

        $this->assertSame(540, $this->minutes($horaire));
    }

    public function test_la_date_locale_est_celle_du_debut_dans_le_fuseau_du_magasin(): void
    {
        // 22:30 à Tokyo (UTC+9) le 14 juin = 13:30 UTC le même jour ; 00:30 à Tokyo = 15:30 UTC la veille.
        $soir = (new ShiftTimeResolver)->resolve('Asia/Tokyo', '2027-06-14', '22:30', '23:30');
        $this->assertSame('2027-06-14', $soir['date_locale']);
        $this->assertSame('2027-06-14 13:30:00', $soir['debut_utc']->format('Y-m-d H:i:s'));

        $nuit = (new ShiftTimeResolver)->resolve('Asia/Tokyo', '2027-06-14', '00:30', '06:00');
        $this->assertSame('2027-06-14', $nuit['date_locale']);
        $this->assertSame('2027-06-13 15:30:00', $nuit['debut_utc']->format('Y-m-d H:i:s'));

        // À Los Angeles (UTC-7 en été), 22:30 locale est le lendemain en UTC : le jour local reste celui du début.
        $ouest = (new ShiftTimeResolver)->resolve('America/Los_Angeles', '2027-06-14', '22:30', '23:30');
        $this->assertSame('2027-06-14', $ouest['date_locale']);
        $this->assertSame('2027-06-15 05:30:00', $ouest['debut_utc']->format('Y-m-d H:i:s'));
    }

    public function test_fin_egale_debut_est_refuse(): void
    {
        $this->expectException(ValidationException::class);

        (new ShiftTimeResolver)->resolve('Europe/Paris', '2027-06-14', '08:00', '08:00');
    }

    public function test_une_fin_qui_precede_le_debut_en_temps_reel_est_refusee(): void
    {
        // Nuit du passage à l'heure d'été : 02:30 n'existe pas (devient 03:30), 03:00 précède donc le début réel.
        $this->expectException(ValidationException::class);

        (new ShiftTimeResolver)->resolve('Europe/Paris', '2027-03-28', '02:30', '03:00');
    }

    public function test_une_date_ou_une_heure_invalide_est_refusee(): void
    {
        foreach ([['2027-02-30', '08:00', '12:00'], ['2027-13-01', '08:00', '12:00'], ['2027-06-14', '25:00', '12:00'], ['2027-06-14', '08:00', '12h'], ['hier', '08:00', '12:00']] as [$date, $debut, $fin]) {
            try {
                (new ShiftTimeResolver)->resolve('Europe/Paris', $date, $debut, $fin);
                $this->fail("Accepté à tort : {$date} {$debut} {$fin}");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
