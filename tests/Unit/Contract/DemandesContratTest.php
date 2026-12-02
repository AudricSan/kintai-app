<?php

declare(strict_types=1);

namespace Tests\Unit\Contract;

use InvalidArgumentException;
use Kintai\Contract\Absences\Absence;
use Kintai\Contract\Demandes\Champ;
use Kintai\Contract\Demandes\Statut;
use PHPUnit\Framework\TestCase;

/** Briques du contrat de la révision 1 : statuts, champs de formulaire, absences. */
final class DemandesContratTest extends TestCase
{
    public function test_la_machine_d_etat_n_autorise_que_les_transitions_prevues(): void
    {
        $this->assertTrue(Statut::Brouillon->peutPasserA(Statut::EnAttente));
        $this->assertTrue(Statut::Brouillon->peutPasserA(Statut::Annulee));
        $this->assertFalse(Statut::Brouillon->peutPasserA(Statut::Approuvee));
        $this->assertTrue(Statut::EnAttente->peutPasserA(Statut::Approuvee));
        $this->assertTrue(Statut::EnAttente->peutPasserA(Statut::Refusee));
        $this->assertTrue(Statut::EnAttente->peutPasserA(Statut::Annulee));
        $this->assertFalse(Statut::EnAttente->peutPasserA(Statut::Brouillon));
        $this->assertTrue(Statut::Approuvee->peutPasserA(Statut::Annulee));
        $this->assertFalse(Statut::Approuvee->peutPasserA(Statut::Refusee));
    }

    public function test_refusee_et_annulee_sont_finales(): void
    {
        foreach ([Statut::Refusee, Statut::Annulee] as $statut) {
            $this->assertTrue($statut->estFinal());

            foreach (Statut::cases() as $cible) {
                $this->assertFalse($statut->peutPasserA($cible));
            }
        }

        $this->assertFalse(Statut::Approuvee->estFinal());
    }

    public function test_un_champ_invalide_est_refuse(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Champ('Debut', Champ::DATE, 'x');
    }

    public function test_un_type_de_champ_inconnu_est_refuse(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Champ('debut', 'couleur', 'x');
    }

    public function test_une_absence_valide_et_ses_bornes(): void
    {
        $absence = new Absence(1, '2027-01-02', '2027-01-02', 'Congé');

        $this->assertTrue($absence->bloquante);

        $this->expectException(InvalidArgumentException::class);
        new Absence(1, '2027-01-03', '2027-01-02', 'Congé');
    }

    public function test_une_date_d_absence_mal_formee_est_refusee(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Absence(1, '02/01/2027', '2027-01-02', 'Congé');
    }
}
