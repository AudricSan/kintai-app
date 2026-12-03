<?php

declare(strict_types=1);

namespace Tests\Feature\Planning;

use App\Http\Middleware\ResolveOrganization;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class PlanningPageTest extends TenancyTestCase
{
    use GereRoles;

    private const HOTE = 'http://alpha.example.test';

    private Store $a;

    private Store $b;

    protected function setUp(): void
    {
        parent::setUp();

        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));

        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Pacific/Auckland']);
        $this->b = Store::factory()->create(['nom' => 'Magasin B']);

        // Voir PlanningApiTest : l'organisation est déjà initialisée, on garde l'utilisateur de actingAs.
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    /** @return array<string, mixed> */
    private function config(string $url): array
    {
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertIsString($html);
        $this->assertSame(1, preg_match('/<div data-planning data-config="([^"]*)"/', $html, $correspondance));

        $config = json_decode(html_entity_decode($correspondance[1]), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($config);

        return $config;
    }

    public function test_la_page_monte_l_ilot_avec_sa_configuration_sans_script_inline(): void
    {
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->actingAs($manager);

        $reponse = $this->get(self::HOTE.'/planning')->assertOk();
        $html = (string) $reponse->getContent();

        $this->assertStringContainsString('data-planning', $html);
        // Aucun script inline : tous les <script> portent le nonce de la requête.
        preg_match_all('/<script\b[^>]*>/i', $html, $balises);
        $nonce = app('csp.nonce');
        foreach ($balises[0] as $balise) {
            $this->assertStringContainsString('nonce="'.$nonce.'"', $balise);
        }
        $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $html);

        $config = $this->config(self::HOTE.'/planning?vue=jour&date=2027-03-29');
        $this->assertSame($this->a->id, $config['magasin']);
        $this->assertSame('jour', $config['vue']);
        $this->assertSame('2027-03-29', $config['date']);
        $this->assertSame('/planning/api/donnees', $config['urls']['donnees']);
        $this->assertNotSame('', $config['csrf']);
        $this->assertSame(__('planning.title'), $config['messages']['planning.title']);
    }

    public function test_une_date_invalide_retombe_sur_aujourd_hui_dans_le_fuseau_du_magasin(): void
    {
        $this->actingAs($this->donnerRole(User::factory()->create(), 'manager', $this->a));
        $this->travelTo(now()->setDate(2027, 6, 1)->setTime(23, 30)->utc());

        $config = $this->config(self::HOTE.'/planning?date=2027-02-30');

        // 23:30 UTC le 1er juin = 2 juin à Auckland.
        $this->assertSame('2027-06-02', $config['date']);
        $this->assertSame('2027-06-02', $config['aujourdhui']);
    }

    public function test_un_magasin_hors_perimetre_est_refuse(): void
    {
        $this->actingAs($this->donnerRole(User::factory()->create(), 'manager', $this->a));

        $this->get(self::HOTE.'/planning?magasin='.$this->b->id)->assertForbidden();
    }

    public function test_les_libelles_de_l_ilot_suivent_la_langue(): void
    {
        $this->actingAs($this->donnerRole(User::factory()->create(['locale' => 'en']), 'manager', $this->a));

        $this->assertSame('Schedule', $this->config(self::HOTE.'/planning')['messages']['planning.title']);
    }

    public function test_sans_connexion_la_page_redirige_vers_la_connexion(): void
    {
        $this->get(self::HOTE.'/planning')->assertRedirect('/connexion');
    }

    public function test_un_utilisateur_sans_droit_de_lecture_est_refuse(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(self::HOTE.'/planning')->assertForbidden();
    }

    public function test_toutes_les_cles_de_traduction_utilisees_par_l_ilot_existent_dans_les_trois_langues(): void
    {
        $utilisees = [];
        foreach (File::allFiles(resource_path('js/planning')) as $fichier) {
            if (preg_match_all("/\bt\('(planning\.[a-z_]+)'/", $fichier->getContents(), $trouvees) > 0) {
                $utilisees = array_merge($utilisees, $trouvees[1]);
            }
        }

        $this->assertNotEmpty($utilisees);

        foreach (['fr', 'en', 'ja'] as $langue) {
            $cles = json_decode((string) file_get_contents(base_path("lang/{$langue}.json")), true, flags: JSON_THROW_ON_ERROR);
            $this->assertIsArray($cles);
            foreach (array_unique($utilisees) as $cle) {
                $this->assertArrayHasKey($cle, $cles, "{$langue} : clé {$cle} manquante");
            }
        }
    }
}
