<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Tenancy\TenancyTestCase;

final class ContentSecurityPolicyTest extends TenancyTestCase
{
    private const HOTE = 'http://alpha.example.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->organisation('alpha', 'alpha.example.test');
    }

    /** @return array{0: string, 1: string} nonce et directive script-src */
    private function politique(string $chemin): array
    {
        $reponse = $this->get(self::HOTE.$chemin)->assertOk();
        $entete = (string) $reponse->headers->get('Content-Security-Policy');

        $this->assertSame(1, preg_match('/script-src ([^;]*)/', $entete, $script), 'script-src absent');
        $this->assertSame(1, preg_match("/'nonce-([^']+)'/", $script[1], $nonce), 'nonce absent de script-src');

        return [$nonce[1], $script[1]];
    }

    public function test_header_carries_a_nonce_and_forbids_unsafe_inline_scripts(): void
    {
        [, $scriptSrc] = $this->politique('/connexion');

        $this->assertStringNotContainsString("'unsafe-inline'", $scriptSrc);
        $this->assertStringNotContainsString("'unsafe-eval'", $scriptSrc);
        $this->assertStringNotContainsString('*', $scriptSrc);
    }

    public function test_no_directive_allows_unsafe_inline_for_scripts(): void
    {
        $entete = (string) $this->get(self::HOTE.'/connexion')->headers->get('Content-Security-Policy');

        // default-src s'applique aux scripts si script-src manquait : il ne doit pas non plus l'autoriser.
        $this->assertStringNotContainsString("'unsafe-inline'", $entete);
        $this->assertStringContainsString("object-src 'none'", $entete);
    }

    public function test_every_script_tag_of_the_page_has_the_request_nonce(): void
    {
        foreach (['/connexion', '/mot-de-passe-oublie', '/'] as $chemin) {
            $reponse = $this->get(self::HOTE.$chemin)->assertOk();
            $this->assertSame(1, preg_match("/'nonce-([^']+)'/", (string) $reponse->headers->get('Content-Security-Policy'), $nonce));

            $balises = [];
            preg_match_all('/<script\b[^>]*>/i', (string) $reponse->getContent(), $balises);

            $this->assertNotEmpty($balises[0], "aucun script sur {$chemin}");
            foreach ($balises[0] as $balise) {
                $this->assertStringContainsString('nonce="'.$nonce[1].'"', $balise, "script sans nonce sur {$chemin} : {$balise}");
            }
        }
    }

    public function test_csp_nonce_helper_returns_the_nonce_of_the_header(): void
    {
        [$nonce] = $this->politique('/connexion');

        $this->assertSame($nonce, csp_nonce());
    }

    public function test_a_policy_already_set_by_the_response_is_not_overwritten(): void
    {
        Route::middleware('web')->get('/csp-propre', fn () => response('x')->header('Content-Security-Policy', "default-src 'none'"));

        $reponse = $this->get(self::HOTE.'/csp-propre')->assertOk();

        $this->assertSame("default-src 'none'", $reponse->headers->get('Content-Security-Policy'));
    }

    public function test_nonce_changes_on_every_request(): void
    {
        [$premier] = $this->politique('/connexion');
        [$second] = $this->politique('/connexion');

        $this->assertNotSame($premier, $second);
    }

    public function test_no_inline_style_or_inline_script_in_views(): void
    {
        foreach (File::allFiles(resource_path('views')) as $fichier) {
            $contenu = $fichier->getContents();

            $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $contenu, $fichier->getRelativePathname().' : style inline');
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $contenu, $fichier->getRelativePathname().' : gestionnaire inline');
        }
    }

    public function test_vue_components_have_no_inline_style_handler_or_runtime_template(): void
    {
        $fichiers = File::allFiles(resource_path('js'));
        $composants = array_filter($fichiers, fn ($f): bool => $f->getExtension() === 'vue');

        $this->assertNotEmpty($composants);

        foreach ($fichiers as $fichier) {
            // Les tests Vitest ne sont pas servis au navigateur.
            if (! in_array($fichier->getExtension(), ['vue', 'js'], true) || str_ends_with($fichier->getFilename(), '.test.js')) {
                continue;
            }

            $nom = $fichier->getRelativePathname();
            $contenu = $fichier->getContents();

            // Pas de template compilé à l'exécution (il exigerait unsafe-eval), ni de innerHTML.
            $this->assertDoesNotMatchRegularExpression('/\btemplate\s*:\s*[`\'"]/', $contenu, $nom.' : template en chaîne');
            $this->assertDoesNotMatchRegularExpression('/\.innerHTML\s*=|\binsertAdjacentHTML\b/', $contenu, $nom.' : HTML injecté');
        }

        foreach ($composants as $fichier) {
            $nom = $fichier->getRelativePathname();
            $contenu = $fichier->getContents();

            // Tout le style est dans resources/css (couvert par le test des couleurs en dur).
            $this->assertStringNotContainsString('<style', $contenu, $nom.' : bloc <style>');
            // Seul le style en objet (propriétés personnalisées posées par le CSSOM) est permis, jamais la chaîne.
            $this->assertDoesNotMatchRegularExpression('/\s:?style\s*=\s*"(?!\s*\{)/i', $contenu, $nom.' : style en chaîne');
            // Gestionnaires : @click et consorts, jamais onclick=.
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=\s*["\']/i', $contenu, $nom.' : gestionnaire inline');
            $this->assertDoesNotMatchRegularExpression('/javascript:/i', $contenu, $nom.' : lien javascript:');
        }
    }

    public function test_components_css_has_no_hardcoded_colors(): void
    {
        foreach (File::allFiles(resource_path('css')) as $fichier) {
            if ($fichier->getFilename() === 'tokens.css') {
                continue;
            }

            $this->assertDoesNotMatchRegularExpression(
                '/#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch|color-mix)\(/i',
                $fichier->getContents(),
                $fichier->getRelativePathname().' : couleur en dur (à déplacer dans tokens.css)',
            );
        }
    }
}
