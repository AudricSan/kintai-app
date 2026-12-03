<?php

declare(strict_types=1);

namespace Tests\Feature\Maj;

use App\Maj\FabriqueSauvegarde;
use App\Maj\MajEchouee;
use App\Maj\MajRefusee;
use App\Maj\ModeMaintenanceApplication;
use App\Maj\ProcessExecuteur;
use App\Maj\ResultatCommande;
use App\Maj\SauvegardeMysql;
use App\Maj\SauvegardeSqlite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ExecuteurFictif;
use Tests\Concerns\FabriqueArchives;
use Tests\Concerns\NecessiteSqlite;
use Tests\TestCase;

final class SauvegardesTest extends TestCase
{
    use FabriqueArchives;
    use NecessiteSqlite;
    use RefreshDatabase;

    public function test_sqlite_sauvegarde_et_restaure_les_bases_avec_leurs_fichiers_wal(): void
    {
        $dossier = $this->dossierTemporaire('bases');
        $centrale = $dossier.'/database.sqlite';
        $organisation = $dossier.'/tenant1.sqlite';
        file_put_contents($centrale, 'centrale-v1');
        file_put_contents($organisation, 'org-v1');
        file_put_contents($organisation.'-wal', 'wal-v1');

        $sauvegarde = new SauvegardeSqlite([$centrale, $organisation]);
        $sauvegarde->verifier();
        $copie = $this->dossierTemporaire('copie');
        $sauvegarde->sauvegarder($copie);

        file_put_contents($centrale, 'centrale-ABIMEE');
        file_put_contents($organisation, 'org-ABIMEE');
        unlink($organisation.'-wal');

        $sauvegarde->restaurer($copie);

        $this->assertSame('centrale-v1', file_get_contents($centrale));
        $this->assertSame('org-v1', file_get_contents($organisation));
        $this->assertSame('wal-v1', file_get_contents($organisation.'-wal'));
    }

    public function test_sqlite_refuse_une_base_illisible_et_une_restauration_sans_manifeste(): void
    {
        $sauvegarde = new SauvegardeSqlite([$this->dossierTemporaire('x').'/absente.sqlite']);

        try {
            $sauvegarde->verifier();
            $this->fail('Base absente.');
        } catch (MajRefusee) {
            // attendu
        }

        $this->expectException(MajEchouee::class);
        $sauvegarde->restaurer($this->dossierTemporaire('vide'));
    }

    public function test_mysql_utilise_mysqldump_sans_mot_de_passe_en_argument(): void
    {
        $executeur = new ExecuteurFictif;
        $cibles = [
            ['base' => 'kintai', 'hote' => '127.0.0.1', 'port' => '3306', 'utilisateur' => 'kintai', 'mot_de_passe' => 's3cret'],
            ['base' => 'tenantalpha', 'hote' => '127.0.0.1', 'port' => '3306', 'utilisateur' => 'kintai', 'mot_de_passe' => 's3cret'],
        ];
        $sauvegarde = new SauvegardeMysql($executeur, $cibles, 'mysqldump', 'mysql', '/app');
        $dossier = $this->dossierTemporaire('dump');

        $sauvegarde->sauvegarder($dossier);

        $this->assertCount(2, $executeur->appels);
        foreach ($executeur->appels as $i => $appel) {
            $this->assertSame('mysqldump', $appel['commande'][0]);
            $this->assertContains('--single-transaction', $appel['commande']);
            $this->assertContains('--result-file='.$dossier.'/'.$cibles[$i]['base'].'.sql', $appel['commande']);
            $this->assertSame(['MYSQL_PWD' => 's3cret'], $appel['environnement']);
            $this->assertStringNotContainsString('s3cret', implode(' ', $appel['commande']));
        }
    }

    public function test_mysql_restaure_par_le_client_en_envoyant_le_dump(): void
    {
        $executeur = new ExecuteurFictif;
        $sauvegarde = new SauvegardeMysql($executeur, [['base' => 'kintai', 'hote' => 'db', 'port' => '3307', 'utilisateur' => 'u', 'mot_de_passe' => 'p']], 'mysqldump', 'mysql', '/app');

        $sauvegarde->restaurer('/sauvegardes/x');

        $appel = $executeur->appels[0];
        $this->assertSame(['mysql', '--host=db', '--port=3307', '--user=u', 'kintai'], $appel['commande']);
        $this->assertSame('/sauvegardes/x/kintai.sql', $appel['entree']);
        $this->assertSame(['MYSQL_PWD' => 'p'], $appel['environnement']);
    }

    public function test_mysql_refuse_si_un_binaire_est_absent_ou_si_une_commande_echoue(): void
    {
        $cible = [['base' => 'kintai', 'hote' => 'h', 'port' => '1', 'utilisateur' => 'u', 'mot_de_passe' => 'p']];
        $sansDump = new ExecuteurFictif(fn (array $c): ?ResultatCommande => $c[0] === 'mysqldump' ? new ResultatCommande(127) : null);

        try {
            (new SauvegardeMysql($sansDump, $cible))->verifier();
            $this->fail('mysqldump absent.');
        } catch (MajRefusee $e) {
            $this->assertStringContainsString('mysqldump', $e->getMessage());
        }

        $enEchec = new ExecuteurFictif(fn (array $c): ResultatCommande => new ResultatCommande(2, 'access denied'));

        $this->expectException(MajEchouee::class);
        (new SauvegardeMysql($enEchec, $cible))->sauvegarder($this->dossierTemporaire('dump'));
    }

    public function test_la_fabrique_refuse_un_pilote_non_pris_en_charge(): void
    {
        config(['tenancy.database.central_connection' => 'autre', 'database.connections.autre' => ['driver' => 'sqlsrv']]);

        $this->expectException(MajRefusee::class);

        FabriqueSauvegarde::creer(new ExecuteurFictif);
    }

    public function test_la_fabrique_choisit_la_sauvegarde_sqlite(): void
    {
        $this->exigerSqlite();

        config(['tenancy.database.central_connection' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);

        $this->assertInstanceOf(SauvegardeSqlite::class, FabriqueSauvegarde::creer(new ExecuteurFictif));
    }

    public function test_le_processus_reel_lance_php_dans_un_nouveau_processus(): void
    {
        $resultat = (new ProcessExecuteur(60))->executer([PHP_BINARY, '-r', 'echo getenv("MA_VARIABLE");'], sys_get_temp_dir(), ['MA_VARIABLE' => 'bonjour']);

        $this->assertTrue($resultat->reussie());
        $this->assertStringContainsString('bonjour', $resultat->sortie);

        $echec = (new ProcessExecuteur(60))->executer([PHP_BINARY, '-r', 'exit(3);'], sys_get_temp_dir());
        $this->assertSame(3, $echec->code);
    }

    public function test_la_maintenance_reelle_bascule_l_application(): void
    {
        $maintenance = new ModeMaintenanceApplication;
        $this->assertFalse($this->app->isDownForMaintenance());

        try {
            $maintenance->activer();
            $this->assertTrue($this->app->isDownForMaintenance());
        } finally {
            $maintenance->desactiver();
        }

        $this->assertFalse($this->app->isDownForMaintenance());
    }
}
