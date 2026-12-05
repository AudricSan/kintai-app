<?php

declare(strict_types=1);

namespace Tests\Feature\Onboarding;

use App\Onboarding\EtatOnboarding;
use Tests\Feature\Tenancy\TenancyTestCase;

/** État d'avancement de l'assistant d'initialisation, stocké par organisation. */
final class EtatOnboardingTest extends TenancyTestCase
{
    public function test_une_etape_est_a_faire_par_defaut(): void
    {
        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));
        $etat = new EtatOnboarding;

        $this->assertSame('afaire', $etat->statut('magasin'));
        $this->assertFalse($etat->termine());
        $this->assertFalse($etat->ignore());
    }

    public function test_marquer_une_etape_est_relu_et_reecrit_sans_doublon(): void
    {
        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));
        $etat = new EtatOnboarding;

        $etat->marquer('magasin', 'passee');
        $this->assertSame('passee', $etat->statut('magasin'));

        $etat->marquer('magasin', 'faite');
        $this->assertSame('faite', $etat->statut('magasin'));
    }

    public function test_statut_invalide_refuse(): void
    {
        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));

        $this->expectException(\InvalidArgumentException::class);
        (new EtatOnboarding)->marquer('magasin', 'bizarre');
    }

    public function test_terminer_et_ignorer(): void
    {
        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));
        $etat = new EtatOnboarding;

        $etat->terminer();
        $this->assertTrue($etat->termine());
        $this->assertFalse($etat->ignore());

        $etat->ignorer();
        $this->assertTrue($etat->ignore());
    }

    public function test_etape_courante_est_la_premiere_a_faire(): void
    {
        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));
        $etat = new EtatOnboarding;
        $ids = ['magasin', 'equipe', 'horaires'];

        $this->assertSame('magasin', $etat->etapeCourante($ids));

        $etat->marquer('magasin', 'faite');
        $etat->marquer('equipe', 'passee');
        $this->assertSame('horaires', $etat->etapeCourante($ids));

        $etat->marquer('horaires', 'faite');
        $this->assertSame('', $etat->etapeCourante($ids));
    }

    public function test_l_etat_d_une_organisation_n_apparait_pas_dans_une_autre(): void
    {
        $alpha = $this->organisation('alpha', 'alpha.example.test');
        $beta = $this->organisation('beta', 'beta.example.test');

        tenancy()->initialize($alpha);
        $etat = new EtatOnboarding;
        $etat->marquer('magasin', 'passee');
        $etat->terminer();
        $etat->ignorer();

        tenancy()->initialize($beta);
        $this->assertSame('afaire', $etat->statut('magasin'));
        $this->assertFalse($etat->termine());
        $this->assertFalse($etat->ignore());

        tenancy()->initialize($alpha);
        $this->assertSame('passee', $etat->statut('magasin'));
        $this->assertTrue($etat->termine());
    }
}
