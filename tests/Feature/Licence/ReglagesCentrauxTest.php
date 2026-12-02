<?php

declare(strict_types=1);

namespace Tests\Feature\Licence;

use App\Licence\ReglagesCentraux;
use Tests\Feature\Tenancy\TenancyTestCase;

final class ReglagesCentrauxTest extends TenancyTestCase
{
    public function test_lecture_ecriture_et_valeur_par_defaut(): void
    {
        $reglages = new ReglagesCentraux;

        $this->assertSame('', $reglages->texte('licence.cle'));
        $this->assertSame('x', $reglages->texte('licence.cle', 'x'));

        $reglages->definir('licence.cle', 'ABC');
        $reglages->definir('licence.cle', 'DEF');

        $this->assertSame('DEF', $reglages->texte('licence.cle'));
        $this->assertSame(1, $this->app['db']->connection()->table('central_settings')->count());
    }

    public function test_definir_plusieurs_et_oublier(): void
    {
        $reglages = new ReglagesCentraux;
        $reglages->definirPlusieurs(['a' => '1', 'b' => '2']);
        $reglages->oublier('a');

        $this->assertSame('', $reglages->texte('a'));
        $this->assertSame('2', $reglages->texte('b'));
    }

    public function test_la_base_centrale_est_utilisee_meme_avec_une_organisation_initialisee(): void
    {
        $reglages = new ReglagesCentraux;
        $reglages->definir('k', 'central');

        // Un tenant initialisé remplace la connexion par défaut : les réglages restent centraux.
        $valeur = $this->organisation('alpha')->run(fn (): string => (new ReglagesCentraux)->texte('k'));

        $this->assertSame('central', $valeur);
    }
}
