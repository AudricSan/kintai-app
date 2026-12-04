<?php

declare(strict_types=1);

namespace Tests\Feature\Salaires;

use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Shift;
use App\Models\Store;
use App\Models\TauxHoraire;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppelleApi;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Coût d'un shift dans l'API REST v1 : seulement avec `salaries.view` sur le magasin du shift. */
final class CoutApiTest extends TenancyTestCase
{
    use AppelleApi;

    private Store $a;

    private Store $b;

    private User $employe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerApi();

        $this->dans(function (): void {
            $this->a = Store::factory()->create(['fuseau' => 'Asia/Tokyo']);
            $this->b = Store::factory()->create(['fuseau' => 'Asia/Tokyo']);
            $this->employe = User::factory()->create();
            $this->employe->stores()->attach([$this->a->id, $this->b->id]);
            TauxHoraire::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->a->id, 'montant' => 1250, 'effectif_du' => '2027-01-01']);
        });
    }

    private function shift(string $debut, Store $store): Shift
    {
        return $this->dans(fn (): Shift => Shift::factory()->create([
            'store_id' => $store->id, 'user_id' => $this->employe->id, 'date_locale' => '2027-06-14',
            'debut_utc' => '2027-06-14 '.$debut.':00', 'fin_utc' => '2027-06-14 '.((int) $debut + 1).':00:00', 'duree_minutes' => 60,
        ]));
    }

    private function jetonSansCout(): string
    {
        return $this->jetonPour($this->dans(fn () => $this->donnerRole(User::factory()->create(), 'manager')));
    }

    /** Lecture globale des shifts, `salaries.view` sur le seul magasin B. */
    private function jetonCoutSurB(): string
    {
        return $this->jetonPour($this->dans(function (): User {
            $user = $this->donnerRole(User::factory()->create(), 'manager');
            $role = Role::query()->create(['nom' => 'Compta B', 'slug' => 'compta-b']);
            $role->definirPermissions(['salaries.view']);
            RoleAssignment::query()->create(['user_id' => $user->id, 'role_id' => $role->id, 'store_id' => $this->b->id]);

            return $user;
        }));
    }

    public function test_sans_salaries_view_aucune_cle_de_cout(): void
    {
        $shift = $this->shift('00:00', $this->a);

        $this->getJson('/api/v1/shifts', $this->entete($this->jetonSansCout()))
            ->assertOk()->assertJsonMissingPath('data.0.cout')->assertJsonMissingPath('data.0.cout_ajuste');
        $this->getJson('/api/v1/shifts/'.$shift->id, $this->entete($this->jetonSansCout()))
            ->assertOk()->assertJsonMissingPath('data.cout')->assertJsonMissingPath('data.cout_ajuste');
    }

    public function test_le_proprietaire_voit_le_cout_en_index_et_en_show(): void
    {
        $shift = $this->shift('00:00', $this->a);
        $jeton = $this->jetonPour($this->dans(fn () => $this->donnerRole(User::factory()->create(), 'owner')));

        $this->getJson('/api/v1/shifts', $this->entete($jeton))
            ->assertOk()->assertJsonPath('data.0.cout', 1250)->assertJsonPath('data.0.cout_ajuste', false);
        $this->getJson('/api/v1/shifts/'.$shift->id, $this->entete($jeton))
            ->assertOk()->assertJsonPath('data.cout', 1250);
    }

    public function test_salaries_view_sur_un_autre_magasin_ne_donne_pas_le_cout(): void
    {
        $shiftA = $this->shift('00:00', $this->a);

        $this->getJson('/api/v1/shifts/'.$shiftA->id, $this->entete($this->jetonCoutSurB()))
            ->assertOk()->assertJsonMissingPath('data.cout');
    }

    public function test_totaux_de_cout_limites_aux_magasins_avec_salaries_view(): void
    {
        $this->shift('00:00', $this->a);
        $this->shift('02:00', $this->a);
        $this->shift('04:00', $this->b);
        $owner = $this->jetonPour($this->dans(fn () => $this->donnerRole(User::factory()->create(), 'owner')));
        $url = '/api/v1/shifts/couts?du=2027-06-14&au=2027-06-14';

        $this->getJson($url, $this->entete($owner))->assertOk()
            ->assertJsonPath('data.par_devise.JPY.total', 2500)->assertJsonPath('data.sans_taux', 1)
            ->assertJsonPath('data.par_devise.JPY.par_jour.2027-06-14', 2500)
            ->assertJsonPath('data.par_devise.JPY.par_employe.'.$this->employe->id, 2500)
            ->assertJsonMissingPath('data.devise')->assertJsonMissingPath('data.total');
        // Seul B (sans taux) est visible : rien n'est compté de A.
        $this->getJson($url, $this->entete($this->jetonCoutSurB()))->assertOk()
            ->assertExactJson(['data' => ['par_devise' => [], 'sans_taux' => 1]]);
        $this->getJson($url, $this->entete($this->jetonSansCout()))->assertOk()
            ->assertExactJson(['data' => ['par_devise' => [], 'sans_taux' => 0]]);
    }

    public function test_totaux_de_cout_separes_par_devise_de_magasin(): void
    {
        $this->dans(function (): void {
            $this->b->forceFill(['devise' => 'EUR'])->save();
            TauxHoraire::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->b->id, 'montant' => 50, 'effectif_du' => '2027-01-01']);
        });
        $this->shift('00:00', $this->a);
        $this->shift('04:00', $this->b);
        $owner = $this->jetonPour($this->dans(fn () => $this->donnerRole(User::factory()->create(), 'owner')));

        $reponse = $this->getJson('/api/v1/shifts/couts?du=2027-06-14&au=2027-06-14', $this->entete($owner))->assertOk();

        $this->assertSame(['EUR', 'JPY'], array_keys($reponse->json('data.par_devise')));
        $reponse->assertJsonPath('data.par_devise.JPY.total', 1250)->assertJsonPath('data.par_devise.EUR.total', 50)
            ->assertJsonPath('data.par_devise.EUR.par_jour.2027-06-14', 50)->assertJsonPath('data.sans_taux', 0);
    }

    public function test_totaux_de_cout_exigent_une_fenetre_valide(): void
    {
        $jeton = $this->jetonPour($this->dans(fn () => $this->donnerRole(User::factory()->create(), 'owner')));

        $this->getJson('/api/v1/shifts/couts', $this->entete($jeton))->assertStatus(422);
        $this->getJson('/api/v1/shifts/couts?du=2027-06-15&au=2027-06-14', $this->entete($jeton))->assertStatus(422);
    }

    public function test_cout_null_sans_taux_et_cout_ajuste(): void
    {
        $sansTaux = $this->shift('02:00', $this->b);
        $ajuste = $this->shift('04:00', $this->a);
        $this->dans(fn () => $ajuste->forceFill(['taux_ajuste' => 2000])->save());
        $jeton = $this->jetonPour($this->dans(fn () => $this->donnerRole(User::factory()->create(), 'owner')));

        $this->getJson('/api/v1/shifts/'.$sansTaux->id, $this->entete($jeton))
            ->assertOk()->assertJsonPath('data.cout', null)->assertJsonPath('data.cout_ajuste', false);
        $reponse = $this->getJson('/api/v1/shifts/'.$ajuste->id, $this->entete($jeton))->assertOk();
        $reponse->assertJsonPath('data.cout', 2000)->assertJsonPath('data.cout_ajuste', true);
    }

    public function test_le_cout_est_exclusif_au_magasin_du_shift_en_index_mixte(): void
    {
        $this->shift('00:00', $this->a);
        $this->shift('02:00', $this->b);
        $reponse = $this->getJson('/api/v1/shifts', $this->entete($this->jetonCoutSurB()))->assertOk();

        $parMagasin = array_column($reponse->json('data'), null, 'store_id');
        $this->assertArrayNotHasKey('cout', $parMagasin[$this->a->id]);
        $this->assertArrayHasKey('cout', $parMagasin[$this->b->id]);
    }

    public function test_le_nombre_de_requetes_de_l_index_ne_depend_pas_du_nombre_de_shifts(): void
    {
        $this->shift('00:00', $this->a);
        $jeton = $this->jetonPour($this->dans(fn () => $this->donnerRole(User::factory()->create(), 'owner')));

        $compter = function () use ($jeton): int {
            $n = 0;
            DB::listen(function () use (&$n): void {
                $n++;
            });
            $this->getJson('/api/v1/shifts', $this->entete($jeton))->assertOk();

            return $n;
        };

        $compter();
        $avant = $compter();

        foreach (['02:00', '04:00', '06:00', '08:00'] as $debut) {
            $this->shift($debut, $this->a);
        }

        $this->assertSame($avant, $compter());
    }

    public function test_index_vide(): void
    {
        $this->getJson('/api/v1/shifts', $this->entete($this->jetonPour($this->dans(fn () => $this->donnerRole(User::factory()->create(), 'owner')))))
            ->assertOk()->assertJsonCount(0, 'data');
    }
}
