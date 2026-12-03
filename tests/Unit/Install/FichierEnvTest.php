<?php

declare(strict_types=1);

namespace Tests\Unit\Install;

use App\Install\FichierEnv;
use App\Install\Saisie;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Écriture du .env : relecture à l'identique par dotenv, aucune injection de ligne ; règles de saisie. */
final class FichierEnvTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function valeursPiegees(): array
    {
        return [
            'simple' => ['abc123'],
            'guillemet' => ['a"b'],
            'antislash' => ['a\\b'],
            'antislash et guillemet' => ['a\\"b'],
            'dollar' => ['pa$$word$HOME'],
            'dièse' => ['pass#word'],
            'espace' => ['pass word'],
            'apostrophe' => ["it's"],
            'égal' => ['a=b=c'],
            'accents' => ['Mötdépasse-é'],
            'point-virgule' => ['a;b&c|d'],
            'vide' => [''],
            'tout' => ['p"a\\ss$HOME#x y=z\'`'],
        ];
    }

    #[DataProvider('valeursPiegees')]
    public function test_chaque_valeur_est_relue_a_l_identique_par_dotenv(string $valeur): void
    {
        $contenu = FichierEnv::appliquer("A=1\nDB_PASSWORD=\nZ=fin\n", ['DB_PASSWORD' => $valeur]);
        $lu = Dotenv::parse($contenu);

        $this->assertSame($valeur, $lu['DB_PASSWORD']);
        // Les autres lignes ne bougent pas et rien n'a été injecté.
        $this->assertSame('1', $lu['A']);
        $this->assertSame('fin', $lu['Z']);
        $this->assertSame(['A', 'DB_PASSWORD', 'Z'], array_keys($lu));
    }

    #[DataProvider('valeursInterdites')]
    public function test_un_saut_de_ligne_ou_un_octet_nul_est_refuse(string $valeur): void
    {
        $this->expectException(InvalidArgumentException::class);

        FichierEnv::appliquer("A=1\n", ['DB_PASSWORD' => $valeur]);
    }

    /** @return array<string, array{string}> */
    public static function valeursInterdites(): array
    {
        return [
            'lf' => ["x\nAPP_DEBUG=true"],
            'cr' => ["x\rAPP_ENV=local"],
            'crlf' => ["x\r\nAPP_KEY=pirate"],
            'nul' => ["x\0y"],
        ];
    }

    public function test_une_cle_commentee_est_remplacee_a_sa_place_et_une_cle_absente_est_ajoutee(): void
    {
        $contenu = FichierEnv::appliquer("A=1\n# DB_HOST=127.0.0.1\nB=2\n", ['DB_HOST' => 'db.exemple', 'NOUVELLE' => 'x']);

        $this->assertSame("A=1\nDB_HOST=db.exemple\nB=2\n\nNOUVELLE=x\n", $contenu);
    }

    public function test_un_nom_de_variable_invalide_est_refuse(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FichierEnv::appliquer('', ['a b' => '1']);
    }

    public function test_sans_modele_le_fichier_ne_contient_que_les_valeurs(): void
    {
        $this->assertSame("\nAPP_KEY=base64:abc=\n", FichierEnv::appliquer('', ['APP_KEY' => 'base64:abc=']));
    }

    /** @return array<string, array{string, bool}> */
    public static function motsDePasse(): array
    {
        return [
            'valide' => ['Motdepasse-Solide1', true],
            'court' => ['Abcdef1', false],
            'sans chiffre' => ['Motdepasse-Solide', false],
            'sans majuscule' => ['motdepasse-solide1', false],
            'sans minuscule' => ['MOTDEPASSE-SOLIDE1', false],
            'douze exactement' => ['Abcdefghij1k', true],
            'onze' => ['Abcdefghij1', false],
            'accents' => ['Éclairage2026é', true],
            'espaces' => ['Mot de passe 12 Long', true],
        ];
    }

    #[DataProvider('motsDePasse')]
    public function test_les_regles_du_mot_de_passe_suivent_password_defaults(string $motDePasse, bool $attendu): void
    {
        $this->assertSame($attendu, Saisie::motDePasseValide($motDePasse));
        $this->assertSame($attendu, Validator::make(['p' => $motDePasse], ['p' => ['required', Password::defaults()]])->passes());
    }

    public function test_la_saisie_normalise_et_signale_chaque_erreur_sans_exception(): void
    {
        $resultat = Saisie::valider(['base' => 'oracle', 'app_url' => 'ftp://x', 'proprietaire_email' => 'pas-un-mail', 'mot_de_passe' => 'faible', 'organisation_nom' => '', 'licence_cle' => "a b\n"]);

        $this->assertEqualsCanonicalizing(
            ['base', 'app_url', 'proprietaire_email', 'mot_de_passe', 'organisation_nom', 'proprietaire_nom', 'licence_cle'],
            array_keys($resultat['erreurs']),
        );
        // Une valeur qui n'est pas une chaîne (tableau forgé) devient vide, jamais une erreur PHP.
        $this->assertSame('', Saisie::valider(['organisation_nom' => ['x']])['valeurs']['organisation_nom']);
        $this->assertSame('fr', $resultat['valeurs']['langue']);
    }

    public function test_les_champs_mysql_ne_sont_controles_qu_avec_mysql(): void
    {
        $sqlite = Saisie::valider(['base' => 'sqlite', 'db_hote' => '???']);
        $this->assertArrayNotHasKey('db_hote', $sqlite['erreurs']);

        if (! extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('pdo_mysql absent.');
        }

        $mysql = Saisie::valider(['base' => 'mysql', 'db_hote' => 'a b', 'db_port' => '70000', 'db_nom' => 'x;drop', 'db_utilisateur' => '', 'db_mot_de_passe' => "a\nb"]);
        $this->assertEqualsCanonicalizing(['db_hote', 'db_port', 'db_nom', 'db_utilisateur', 'db_mot_de_passe'], array_values(array_intersect(array_keys($mysql['erreurs']), ['db_hote', 'db_port', 'db_nom', 'db_utilisateur', 'db_mot_de_passe'])));
    }
}
