<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Activite\Actions;
use App\Apparence\Contraste;
use App\Apparence\MenuPrincipal;
use App\Apparence\Palette;
use App\Http\Middleware\ResolveOrganization;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Onboarding\EtatOnboarding;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Apparence de l'organisation : palette validée (hex, contraste), menu principal configurable, droits, isolation. */
final class ApparenceTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        // Ces écrans ne testent pas l’assistant : on évite sa redirection initiale.
        (new EtatOnboarding)->ignorer();
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    private function proprietaire(): User
    {
        return $this->donnerRole(User::factory()->create(), 'owner');
    }

    /** @return TestResponse<Response> */
    private function enregistrer(string $clair, string $sombre): TestResponse
    {
        return $this->post(route('admin.appearance.palette'), ['clair' => $clair, 'sombre' => $sombre]);
    }

    private function brut(string $cle): ?string
    {
        $valeur = DB::table('settings')->where('key', $cle)->value('value');

        return is_string($valeur) ? $valeur : null;
    }

    public function test_seules_des_couleurs_hexadecimales_a_six_chiffres_sont_acceptees(): void
    {
        foreach (['#1d4ed8', '#ABCDEF'] as $ok) {
            $this->assertTrue(Contraste::estHex($ok));
        }

        foreach (['red', '#fff', '#1d4ed8;}', "#1d4ed8\n", 'rgb(0,0,0)', 'url(x)', '#1d4ed8</style>', '', '#gggggg'] as $ko) {
            $this->assertFalse(Contraste::estHex($ko), $ko);
        }
    }

    public function test_le_contraste_wcag_est_calcule(): void
    {
        $this->assertEqualsWithDelta(21.0, Contraste::rapport('#000000', '#ffffff'), 0.01);
        $this->assertEqualsWithDelta(1.0, Contraste::rapport('#777777', '#777777'), 0.001);
    }

    public function test_une_valeur_injectee_est_refusee_et_rien_n_est_enregistre(): void
    {
        $this->actingAs($this->proprietaire());

        $this->enregistrer('#1d4ed8;}</style><script>alert(1)</script>', '#7da2ff')
            ->assertRedirect();

        $this->assertNull($this->brut(Palette::CLE));

        $this->get(route('admin.appearance').'?apercu=1&clair='.urlencode('red;}</style><script>x</script>').'&sombre=%237da2ff')
            ->assertOk()
            ->assertSee(__('appearance.error_hex'))
            ->assertDontSee('<script>x', false);
    }

    public function test_une_valeur_corrompue_en_base_n_est_jamais_rendue(): void
    {
        DB::table('settings')->insert(['key' => Palette::CLE, 'value' => json_encode(['clair' => '#1d4ed8;}</style><script>z</script>', 'sombre' => '#7da2ff']), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->proprietaire());

        $this->get(route('home'))->assertOk()->assertDontSee('<script>z', false)->assertDontSee('--color-focus', false);
    }

    public function test_un_contraste_insuffisant_est_refuse_avec_un_message(): void
    {
        $this->actingAs($this->proprietaire());

        $this->enregistrer('#ffff00', '#7da2ff')->assertRedirect();
        $this->assertNull($this->brut(Palette::CLE));

        $this->get(route('admin.appearance').'?apercu=1&clair=%23ffff00&sombre=%23222222')
            ->assertOk()
            ->assertSee('Contraste insuffisant')
            ->assertSee('minimum requis 4.5:1');
    }

    public function test_une_palette_valide_est_appliquee_aux_themes_clair_et_sombre(): void
    {
        $this->actingAs($this->proprietaire());

        $this->enregistrer('#0B3D91', '#9ecbff')->assertRedirect(route('admin.appearance'));

        $page = $this->get(route('home'))->assertOk();
        $css = $page->getContent();
        $this->assertMatchesRegularExpression('/<style nonce="[^"]+">:root\{--color-primary:#0b3d91;/', $css);
        $this->assertStringContainsString("@media (prefers-color-scheme: dark){:root:not([data-theme='light']){--color-primary:#9ecbff;", $css);
        $this->assertStringContainsString(":root[data-theme='dark']{--color-primary:#9ecbff;", $css);
        $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $css);
    }

    public function test_l_apercu_s_applique_a_la_page_sans_rien_enregistrer(): void
    {
        $this->actingAs($this->proprietaire());

        $this->get(route('admin.appearance').'?apercu=1&clair=%230b3d91&sombre=%239ecbff')
            ->assertOk()
            ->assertSee('--color-primary:#0b3d91', false)
            ->assertSee(__('appearance.preview_title'));

        $this->assertNull($this->brut(Palette::CLE));
    }

    public function test_la_reinitialisation_rend_le_theme_par_defaut(): void
    {
        $this->actingAs($this->proprietaire());
        $this->enregistrer('#0b3d91', '#9ecbff');

        $this->post(route('admin.appearance.palette.reset'))->assertRedirect();

        $this->assertNull($this->brut(Palette::CLE));
        $this->get(route('home'))->assertDontSee('--color-focus', false);
    }

    public function test_sans_la_permission_tout_est_refuse_en_403(): void
    {
        $manager = $this->donnerRole(User::factory()->create(), 'manager');
        $this->actingAs($manager);

        $this->get(route('admin.appearance'))->assertForbidden();
        $this->enregistrer('#0b3d91', '#9ecbff')->assertForbidden();
        $this->post(route('admin.appearance.palette.reset'))->assertForbidden();
        $this->post(route('admin.appearance.menu'), [])->assertForbidden();
        $this->post(route('admin.appearance.menu.reset'))->assertForbidden();
        $this->assertNull($this->brut(Palette::CLE));
    }

    public function test_un_role_par_magasin_ne_suffit_pas(): void
    {
        // La permission `admin.*` exige un rôle global : un propriétaire limité à un magasin est refusé.
        $magasin = Store::factory()->create();
        $this->actingAs($this->donnerRole(User::factory()->create(), 'owner', $magasin));

        $this->get(route('admin.appearance'))->assertForbidden();
    }

    public function test_ordre_et_visibilite_du_menu_s_appliquent(): void
    {
        $proprietaire = $this->proprietaire();
        $this->actingAs($proprietaire);

        $this->post(route('admin.appearance.menu'), [
            'position' => ['notifications' => 1, 'availabilities' => 2, 'planning' => 3, 'shifts' => 4, 'admin' => 5],
            'visible' => ['notifications' => 1, 'availabilities' => 1, 'planning' => 1, 'admin' => 1],
        ])->assertRedirect();

        $menu = $this->app->make(MenuPrincipal::class)->pour($proprietaire);
        $this->assertSame(['notifications', 'availabilities', 'planning', 'admin'], array_column($menu, 'cle'));

        // Masquer n'est pas interdire : la route reste accessible à qui en a le droit.
        $this->get(route('shifts.index'))->assertOk();
        $this->get(route('home'))->assertDontSee(route('shifts.index'), false);
    }

    public function test_les_entrees_obligatoires_ne_se_masquent_pas(): void
    {
        $proprietaire = $this->proprietaire();
        $this->actingAs($proprietaire);

        // Aucune case cochée, y compris l'administration : elle reste.
        $this->post(route('admin.appearance.menu'), ['position' => ['admin' => 1], 'visible' => []])->assertRedirect();

        $this->assertSame(['admin'], array_column($this->app->make(MenuPrincipal::class)->pour($proprietaire), 'cle'));
        $this->assertNotContains('admin', $this->app->make(MenuPrincipal::class)->masquees());
        $this->get(route('admin.appearance'))->assertOk();
    }

    public function test_masquer_une_entree_n_accorde_aucun_droit(): void
    {
        $employe = $this->donnerRole(User::factory()->create(), 'employee');
        $this->app->make(MenuPrincipal::class)->definir(['availabilities', 'planning'], ['notifications']);

        $this->actingAs($employe);
        $menu = array_column($this->app->make(MenuPrincipal::class)->pour($employe), 'cle');
        $this->assertNotContains('notifications', $menu);
        $this->assertNotContains('admin', $menu);
        $this->get(route('admin.home'))->assertForbidden();
        $this->get(route('admin.appearance'))->assertForbidden();
    }

    public function test_les_cles_inconnues_sont_ignorees_et_la_reinitialisation_rend_l_ordre_par_defaut(): void
    {
        $proprietaire = $this->proprietaire();
        $menu = $this->app->make(MenuPrincipal::class);
        $defaut = array_column($menu->pour($proprietaire), 'cle');

        $menu->definir(['bidon', 'admin', 'planning'], ['bidon', 'shifts']);
        $this->assertSame(['admin', 'planning'], $menu->ordre());
        $this->assertSame(['shifts'], $menu->masquees());

        $menu->reinitialiser();
        $this->assertSame($defaut, array_column($menu->pour($proprietaire), 'cle'));
    }

    public function test_palette_et_menu_sont_journalises_sans_nom_ni_donnee_personnelle(): void
    {
        $proprietaire = $this->proprietaire();
        $this->actingAs($proprietaire);

        $this->enregistrer('#1D4ED8', '#7DA2FF')->assertRedirect();
        $this->post(route('admin.appearance.menu'), [
            'position' => ['notifications' => 1, 'availabilities' => 2, 'planning' => 3, 'shifts' => 4, 'admin' => 5],
            'visible' => ['notifications' => 1, 'availabilities' => 1, 'planning' => 1, 'admin' => 1],
        ])->assertRedirect();
        $this->post(route('admin.appearance.palette.reset'))->assertRedirect();
        $this->post(route('admin.appearance.menu.reset'))->assertRedirect();

        $palette = ActivityLog::query()->where('action', Actions::PALETTE_MODIFIEE)->sole();
        $this->assertSame($proprietaire->id, $palette->user_id);
        $this->assertSame(['clair' => '#1d4ed8', 'sombre' => '#7da2ff'], $palette->meta);

        $menu = ActivityLog::query()->where('action', Actions::MENU_MODIFIE)->sole();
        $this->assertSame(['notifications', 'availabilities', 'planning', 'shifts'], array_slice($menu->meta['ordre'], 0, 4));
        $this->assertContains('shifts', $menu->meta['masquees']);
        $this->assertNotContains('admin', $menu->meta['masquees']);

        $this->assertSame(1, ActivityLog::query()->where('action', Actions::PALETTE_REINITIALISEE)->count());
        $this->assertSame(1, ActivityLog::query()->where('action', Actions::MENU_REINITIALISE)->count());
        $this->assertStringNotContainsString($proprietaire->nom, json_encode(ActivityLog::query()->get()->toArray(), JSON_UNESCAPED_UNICODE));
    }

    public function test_les_reglages_sont_isoles_par_organisation(): void
    {
        $beta = $this->organisation('beta', 'beta.example.test');
        $this->app->make(Palette::class)->definir('#0b3d91', '#9ecbff');
        $this->app->make(MenuPrincipal::class)->definir(['admin'], ['shifts']);

        $beta->run(function (): void {
            $this->assertNull($this->app->make(Palette::class)->enregistree());
            $this->assertSame([], $this->app->make(MenuPrincipal::class)->ordre());
            $this->assertSame([], $this->app->make(MenuPrincipal::class)->masquees());
        });

        $this->assertSame(['clair' => '#0b3d91', 'sombre' => '#9ecbff'], $this->app->make(Palette::class)->enregistree());
    }
}
