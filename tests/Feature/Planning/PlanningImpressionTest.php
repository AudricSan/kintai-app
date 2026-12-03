<?php

declare(strict_types=1);

namespace Tests\Feature\Planning;

use App\Http\Middleware\ResolveOrganization;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class PlanningImpressionTest extends TenancyTestCase
{
    use GereRoles;

    private const HOTE = 'http://alpha.example.test';

    private Store $a;

    private Store $b;

    protected function setUp(): void
    {
        parent::setUp();

        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));

        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Europe/Paris', 'semaine_debut' => 1]);
        $this->b = Store::factory()->create(['nom' => 'Magasin B']);

        $this->withoutMiddleware(ResolveOrganization::class);
        $this->actingAs($this->donnerRole(User::factory()->create(), 'manager', $this->a));
    }

    private function employe(string $nom, Store $store): User
    {
        $user = User::factory()->create(['nom' => $nom]);
        $user->stores()->attach($store->id);

        return $user;
    }

    private function page(string $query = 'date=2027-03-10'): string
    {
        return (string) $this->get(self::HOTE.'/planning/impression?'.$query)->assertOk()->getContent();
    }

    public function test_la_page_montre_les_sept_jours_de_la_semaine_sans_colonne_de_noms(): void
    {
        $html = $this->page();

        $this->assertSame(7, substr_count($html, 'class="impression__jour"'));
        // Pas de tableau ni de colonne « employé » : le nom est dans chaque entrée.
        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringNotContainsString('<th', $html);
        // Semaine du lundi 8 au dimanche 14 mars 2027.
        $this->assertStringContainsString('id="jour-2027-03-08"', $html);
        $this->assertStringContainsString('id="jour-2027-03-14"', $html);
        $this->assertStringNotContainsString('id="jour-2027-03-15"', $html);
    }

    public function test_les_entrees_sont_en_heures_locales_triees_et_limitees_au_magasin(): void
    {
        $ana = $this->employe('Ana', $this->a);
        $bob = $this->employe('Bob', $this->a);
        $autre = $this->employe('Autre magasin', $this->b);
        // 10 mars 2027 (UTC+1) : Bob 13:00-21:00, Ana 09:00-17:00 locales.
        Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $bob->id, 'date_locale' => '2027-03-10', 'debut_utc' => '2027-03-10 12:00:00', 'fin_utc' => '2027-03-10 20:00:00']);
        Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $ana->id, 'date_locale' => '2027-03-10', 'debut_utc' => '2027-03-10 08:00:00', 'fin_utc' => '2027-03-10 16:00:00']);
        Shift::factory()->create(['store_id' => $this->b->id, 'user_id' => $autre->id, 'date_locale' => '2027-03-10']);

        $html = $this->page();

        $this->assertStringContainsString('09:00 – 17:00', $html);
        $this->assertStringContainsString('13:00 – 21:00', $html);
        $this->assertLessThan(strpos($html, 'Bob'), strpos($html, 'Ana'));
        $this->assertStringNotContainsString('Autre magasin', $html);
    }

    public function test_une_nuit_est_marquee_plus_un_et_sa_suite_figure_le_lendemain(): void
    {
        $nuit = $this->employe('Noctambule', $this->a);
        // 10 mars 22:00 -> 11 mars 06:00 locales.
        Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $nuit->id, 'date_locale' => '2027-03-10', 'debut_utc' => '2027-03-10 21:00:00', 'fin_utc' => '2027-03-11 05:00:00']);

        $html = $this->page();

        $this->assertStringContainsString('22:00 – 06:00 (+1)', $html);
        $this->assertStringContainsString('00:00 – 06:00', $html);
        $this->assertStringContainsString(__('planning.print_continued'), $html);
        $this->assertSame(2, substr_count($html, 'Noctambule'));
    }

    public function test_la_suite_d_une_nuit_commencee_la_semaine_precedente_figure_le_premier_jour(): void
    {
        $nuit = $this->employe('Noctambule', $this->a);
        // Dimanche 7 mars 22:00 -> lundi 8 mars 06:00 : le dimanche est de la semaine précédente.
        Shift::factory()->create(['store_id' => $this->a->id, 'user_id' => $nuit->id, 'date_locale' => '2027-03-07', 'debut_utc' => '2027-03-07 21:00:00', 'fin_utc' => '2027-03-08 05:00:00']);

        $html = $this->page();

        $this->assertStringContainsString('00:00 – 06:00', $html);
        $this->assertStringNotContainsString('22:00 – 06:00 (+1)', $html);
    }

    public function test_les_semaines_commencent_le_jour_du_magasin(): void
    {
        $this->a->update(['semaine_debut' => 7]);

        $html = $this->page();

        // Semaine du dimanche 7 au samedi 13 mars.
        $this->assertStringContainsString('id="jour-2027-03-07"', $html);
        $this->assertStringContainsString('id="jour-2027-03-13"', $html);
    }

    public function test_l_impression_automatique_n_est_declenchee_que_sur_demande_sans_script_inline(): void
    {
        $this->assertStringNotContainsString('data-autoprint', $this->page());

        $html = $this->page('date=2027-03-10&autoprint=1');
        $this->assertMatchesRegularExpression('/<body[^>]*data-autoprint/', $html);

        $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=|\sonclick\s*=/i', $html);
        preg_match_all('/<script\b[^>]*>/i', $html, $balises);
        foreach ($balises[0] as $balise) {
            $this->assertStringContainsString('nonce="'.app('csp.nonce').'"', $balise);
        }
    }

    public function test_la_feuille_de_style_impose_l_a4_paysage(): void
    {
        $css = (string) file_get_contents(resource_path('css/planning.css'));

        // Page nommée : le format paysage ne s'applique qu'à la page d'impression, jamais aux autres pages.
        $this->assertMatchesRegularExpression('/@page\s+planning\s*\{[^}]*size:\s*A4 landscape/', $css);
        $this->assertDoesNotMatchRegularExpression('/@page\s*\{/', $css);
        $this->assertMatchesRegularExpression('/\.impression\s*\{[^}]*page:\s*planning/', $css);
        $this->assertStringContainsString('grid-template-columns: repeat(7, 1fr)', $css);
    }

    public function test_un_magasin_hors_perimetre_est_refuse(): void
    {
        $this->get(self::HOTE.'/planning/impression?magasin='.$this->b->id)->assertForbidden();
    }
}
