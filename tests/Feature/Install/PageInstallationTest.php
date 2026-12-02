<?php

declare(strict_types=1);

namespace Tests\Feature\Install;

use App\Install\Page;
use App\Models\Organization;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreeBaseInstallation;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Page de l'installateur : verrou, CSRF, CSP, aucun secret réaffiché, échappement, installation de bout en bout. */
final class PageInstallationTest extends TenancyTestCase
{
    use CreeBaseInstallation;

    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();

        config(['kintai.mode' => 'selfhosted']);
        $this->creerBaseInstallation();
        $this->page = new Page($this->baseInstallation, fn () => $this->app);
    }

    /** Jeton CSRF délivré par un premier GET (cookie + champ caché). */
    private function jeton(): string
    {
        $reponse = $this->page->repondre('GET', [], [], [], ['HTTP_HOST' => 'kintai.example.test']);
        $this->assertSame(1, preg_match('/kintai_install=([a-f0-9]{64})/', $reponse['entetes']['Set-Cookie'], $m));

        return $m[1];
    }

    /**
     * @param  array<string, string>  $champs
     * @return array{statut: int, entetes: array<string, string>, corps: string}
     */
    private function poster(array $champs, ?string $jeton = null, ?string $cookie = null): array
    {
        $jeton ??= $this->jeton();

        return $this->page->repondre('POST', [], ['_jeton' => $jeton] + $champs, ['kintai_install' => $cookie ?? $jeton], []);
    }

    public function test_le_formulaire_est_servi_avec_csp_stricte_et_sans_code_inline(): void
    {
        $reponse = $this->page->repondre('GET', [], [], [], ['HTTP_HOST' => 'kintai.example.test', 'HTTPS' => 'on']);

        $this->assertSame(200, $reponse['statut']);
        $this->assertStringContainsString("default-src 'none'", $reponse['entetes']['Content-Security-Policy']);
        $this->assertStringContainsString("frame-ancestors 'none'", $reponse['entetes']['Content-Security-Policy']);
        $this->assertSame('no-store', $reponse['entetes']['Cache-Control']);
        foreach (['HttpOnly', 'SameSite=Strict', 'Secure'] as $attribut) {
            $this->assertStringContainsString($attribut, $reponse['entetes']['Set-Cookie']);
        }

        $corps = $reponse['corps'];
        $this->assertStringContainsString('name="_jeton"', $corps);
        $this->assertStringContainsString('value="https://kintai.example.test"', $corps);
        $this->assertStringNotContainsString('<script', $corps);
        $this->assertStringNotContainsString(' style=', $corps);
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+=/i', $corps);
        // Aucun champ mot de passe n'est prérempli.
        $this->assertDoesNotMatchRegularExpression('/type="password"[^>]*value="[^"]/', $corps);
    }

    public function test_la_langue_suit_le_choix_ou_le_navigateur(): void
    {
        $en = $this->page->repondre('GET', ['lang' => 'en'], [], [], [])['corps'];
        $this->assertStringContainsString('Kintai installation', $en);

        $ja = $this->page->repondre('GET', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => 'ja,en;q=0.5'])['corps'];
        $this->assertStringContainsString('Kintaiのインストール', $ja);
    }

    public function test_une_instance_installee_repond_403_sans_formulaire(): void
    {
        File::put($this->baseInstallation.'/.env', "APP_KEY=base64:abcdef\n");

        foreach (['GET', 'POST'] as $methode) {
            $reponse = $this->page->repondre($methode, [], ['organisation_nom' => 'X'], [], []);
            $this->assertSame(403, $reponse['statut']);
            $this->assertStringNotContainsString('<form', $reponse['corps']);
        }

        $this->assertSame(0, Organization::query()->count());
    }

    public function test_sans_jeton_csrf_valide_rien_n_est_installe(): void
    {
        $jeton = $this->jeton();

        foreach ([
            $this->page->repondre('POST', [], $this->saisieValide(), [], []),
            $this->page->repondre('POST', [], ['_jeton' => $jeton] + $this->saisieValide(), [], []),
            $this->page->repondre('POST', [], ['_jeton' => $jeton] + $this->saisieValide(), ['kintai_install' => str_repeat('a', 64)], []),
            $this->page->repondre('POST', [], ['_jeton' => ['x']] + $this->saisieValide(), ['kintai_install' => $jeton], []),
        ] as $reponse) {
            $this->assertSame(403, $reponse['statut']);
        }

        $this->assertFileDoesNotExist($this->baseInstallation.'/.env');
        $this->assertSame(0, Organization::query()->count());
    }

    public function test_installation_de_bout_en_bout(): void
    {
        $reponse = $this->poster($this->saisieValide());

        $this->assertSame(200, $reponse['statut']);
        $this->assertStringContainsString('Installation terminée', $reponse['corps']);
        $this->assertStringContainsString('href="https://kintai.example.test/connexion"', $reponse['corps']);
        $this->assertStringContainsString('public/install.php', $reponse['corps']);
        $this->assertStringNotContainsString('Motdepasse', $reponse['corps']);
        $this->assertSame(1, Organization::query()->count());

        // Et l'installateur est maintenant verrouillé.
        $this->assertSame(403, $this->page->repondre('GET', [], [], [], [])['statut']);
    }

    public function test_une_saisie_invalide_ne_reaffiche_aucun_secret_et_echappe_le_reste(): void
    {
        $secret = 'Motdepasse-Solide1';
        $reponse = $this->poster([
            'organisation_nom' => '<script>alert(1)</script>',
            'proprietaire_email' => 'pas-un-mail',
            'mot_de_passe' => $secret,
            'mot_de_passe_confirmation' => $secret,
            'db_mot_de_passe' => 'secret-de-base',
        ] + $this->saisieValide());

        $this->assertSame(422, $reponse['statut']);
        $this->assertStringContainsString(__('install.err_email'), $reponse['corps']);
        $this->assertStringNotContainsString($secret, $reponse['corps']);
        $this->assertStringNotContainsString('secret-de-base', $reponse['corps']);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $reponse['corps']);
        $this->assertStringNotContainsString('<script>alert(1)', $reponse['corps']);
        $this->assertFileDoesNotExist($this->baseInstallation.'/.env');
        $this->assertSame(0, Organization::query()->count());
    }

    public function test_un_mot_de_passe_faible_ou_different_est_refuse(): void
    {
        $faible = $this->poster(['mot_de_passe' => 'faible', 'mot_de_passe_confirmation' => 'faible'] + $this->saisieValide());
        $this->assertSame(422, $faible['statut']);
        $this->assertStringContainsString(__('install.err_password_rules'), $faible['corps']);

        $different = $this->poster(['mot_de_passe_confirmation' => 'Autre-Motdepasse2'] + $this->saisieValide());
        $this->assertSame(422, $different['statut']);
        $this->assertStringContainsString(__('install.err_password_confirm'), $different['corps']);
    }

    public function test_des_prerequis_manquants_bloquent_meme_un_envoi_forge(): void
    {
        File::deleteDirectory($this->baseInstallation.'/vendor');

        $reponse = $this->poster($this->saisieValide());

        $this->assertSame(422, $reponse['statut']);
        $this->assertStringContainsString(e(__('install.req_blocked')), $reponse['corps']);
        $this->assertFileDoesNotExist($this->baseInstallation.'/.env');
    }

    public function test_tous_les_textes_de_l_installateur_existent_dans_les_trois_langues(): void
    {
        $gabarit = (string) file_get_contents(base_path('resources/install/page.php'));
        preg_match_all("/'(install\.[a-z_]*[a-z])'/", $gabarit, $dansLeGabarit);
        preg_match_all("/'(install\.[a-z_]*[a-z])'/", (string) file_get_contents(base_path('app/Install/Saisie.php')).(string) file_get_contents(base_path('app/Install/Installateur.php')), $dansLeCode);

        foreach (['fr', 'en', 'ja'] as $code) {
            $textes = json_decode((string) file_get_contents(base_path("lang/{$code}.json")), true);

            foreach (array_unique([...$dansLeGabarit[1], ...$dansLeCode[1]]) as $cle) {
                $this->assertArrayHasKey($cle, $textes, "{$code} : {$cle}");
            }

            foreach (['ignoree', 'activee', 'echec', 'sans_serveur'] as $resultat) {
                $this->assertArrayHasKey('install.license_result_'.$resultat, $textes);
            }
        }
    }
}
