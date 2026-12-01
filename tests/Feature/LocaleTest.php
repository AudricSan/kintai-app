<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\ResolveOrganization;
use App\Http\Middleware\SetLocale;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Testing\PendingCommand;
use Tests\Feature\Tenancy\TenancyTestCase;

final class LocaleTest extends TenancyTestCase
{
    private const HOTE = 'http://alpha.example.test';

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');

        // ResolveOrganization oublie le store de session et les gardes en fin de requête (isolation) :
        // les assertions de session et actingAs ne les retrouveraient pas. On initialise donc
        // l'organisation à la main et on neutralise ce middleware pour ces tests.
        tenancy()->initialize($this->alpha);
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    private function utilisateur(?string $locale = null): User
    {
        return $this->alpha->run(fn () => User::factory()->create(['nom' => 'Jean', 'locale' => $locale]));
    }

    public function test_default_locale_is_french(): void
    {
        $this->get(self::HOTE.'/connexion')
            ->assertOk()
            ->assertSee('Connexion')
            ->assertSee('<html lang="fr">', false);
    }

    public function test_locale_follows_the_user_preference(): void
    {
        $this->actingAs($this->utilisateur('en'))
            ->get(self::HOTE.'/')
            ->assertOk()
            ->assertSee('Hello Jean')
            ->assertSee('<html lang="en">', false);
    }

    public function test_user_preference_wins_over_the_cookie(): void
    {
        $this->actingAs($this->utilisateur('ja'))
            ->withCookie(SetLocale::COOKIE, 'en')
            ->get(self::HOTE.'/')
            ->assertSee('こんにちは、Jeanさん');
    }

    public function test_guest_locale_is_read_from_the_session(): void
    {
        $this->withSession(['locale' => 'ja'])
            ->get(self::HOTE.'/connexion')
            ->assertSee('ログイン');
    }

    public function test_guest_locale_falls_back_to_the_cookie(): void
    {
        $this->withCookie(SetLocale::COOKIE, 'en')
            ->get(self::HOTE.'/connexion')
            ->assertSee('Sign in');
    }

    public function test_unsupported_locale_is_ignored(): void
    {
        $this->withSession(['locale' => 'xx'])
            ->get(self::HOTE.'/connexion')
            ->assertSee('Connexion');
    }

    public function test_switching_language_persists_it_for_the_user(): void
    {
        $utilisateur = $this->utilisateur();

        $this->actingAs($utilisateur)
            ->from(self::HOTE.'/')
            ->post(self::HOTE.'/langue', ['locale' => 'ja'])
            ->assertRedirect(self::HOTE.'/')
            ->assertSessionHas('locale', 'ja')
            ->assertCookie(SetLocale::COOKIE, 'ja');

        $this->assertSame('ja', $this->alpha->run(fn () => User::query()->findOrFail($utilisateur->id)->locale));
    }

    public function test_switching_language_as_guest_uses_session_and_cookie(): void
    {
        $this->post(self::HOTE.'/langue', ['locale' => 'en'])
            ->assertSessionHas('locale', 'en')
            ->assertCookie(SetLocale::COOKIE, 'en');
    }

    public function test_switching_to_an_unknown_language_is_refused(): void
    {
        $this->post(self::HOTE.'/langue', ['locale' => 'xx'])
            ->assertSessionHasErrors('locale');
    }

    public function test_missing_english_key_falls_back_to_french(): void
    {
        $dossier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kintai-repli-'.uniqid('', true);
        mkdir($dossier);
        file_put_contents($dossier.'/fr.json', '{"repli.seulement_fr": "Texte français", "repli.partout": "Partout fr"}');
        file_put_contents($dossier.'/en.json', '{"repli.partout": "Everywhere en"}');

        try {
            app('translator')->getLoader()->addJsonPath($dossier);
            app('translator')->setLoaded([]); // oublie les fichiers déjà chargés
            app()->setLocale('en');

            $this->assertSame('Texte français', __('repli.seulement_fr'));
            // Une clé présente en anglais n'est pas remplacée par le français.
            $this->assertSame('Everywhere en', __('repli.partout'));
        } finally {
            array_map('unlink', glob($dossier.'/*.json') ?: []);
            rmdir($dossier);
        }
    }

    public function test_language_selector_is_rendered_on_auth_pages(): void
    {
        $reponse = $this->get(self::HOTE.'/mot-de-passe-oublie')->assertOk();

        foreach (config('kintai.locales') as $nom) {
            $reponse->assertSee($nom);
        }
    }

    public function test_every_supported_locale_has_all_french_keys(): void
    {
        $this->artisan('lang:check')->assertSuccessful();
    }

    /** @param array<string, string> $fichiers locale => contenu JSON */
    private function lancerCheckLang(array $fichiers): PendingCommand
    {
        $dossier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kintai-lang-'.uniqid('', true);
        mkdir($dossier);
        foreach ($fichiers as $locale => $json) {
            file_put_contents($dossier.'/'.$locale.'.json', $json);
        }
        $this->app->useLangPath($dossier);
        $this->beforeApplicationDestroyed(function () use ($dossier): void {
            array_map('unlink', glob($dossier.'/*.json') ?: []);
            rmdir($dossier);
        });

        return $this->artisan('lang:check');
    }

    public function test_check_lang_fails_when_a_key_is_missing(): void
    {
        $this->lancerCheckLang(['fr' => '{"a": "A", "b": "B"}', 'en' => '{"a": "A"}', 'ja' => '{"a": "A", "b": "B"}'])
            ->expectsOutputToContain('[en] clé manquante : b')
            ->assertFailed();
    }

    public function test_check_lang_fails_on_an_orphan_key(): void
    {
        $this->lancerCheckLang(['fr' => '{"a": "A"}', 'en' => '{"a": "A"}', 'ja' => '{"a": "A", "z": "Z"}'])
            ->expectsOutputToContain('[ja] clé orpheline (absente de fr) : z')
            ->assertFailed();
    }

    public function test_check_lang_fails_on_diverging_placeholders(): void
    {
        $this->lancerCheckLang([
            'fr' => '{"a": "Bonjour :nom, :seconds s"}',
            'en' => '{"a": "Hello :name, :seconds s"}',
            'ja' => '{"a": "こんにちは、:nomさん、:seconds秒"}',
        ])
            ->expectsOutputToContain('[en] paramètres divergents pour a')
            ->assertFailed();
    }
}
