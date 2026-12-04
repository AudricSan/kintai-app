<?php

declare(strict_types=1);

namespace Tests\Feature\Stores;

use App\Models\Shift;
use App\Models\Store;
use App\Models\TauxHoraire;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Défaut de `stores.devise` : « JPY » (les montants de coût sont saisis en yens) ; les magasins restés en « EUR » y passent. */
final class DeviseParDefautMigrationTest extends TenancyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));
    }

    private function migration(): object
    {
        return require database_path('migrations/tenant/2026_12_15_000100_set_stores_devise_default_to_jpy.php');
    }

    public function test_un_magasin_cree_sans_devise_vaut_jpy(): void
    {
        DB::table('stores')->insert(['nom' => 'Tokyo', 'code' => 'TYO', 'fuseau' => 'Asia/Tokyo', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('JPY', Store::query()->where('code', 'TYO')->firstOrFail()->devise);
        $this->assertSame('JPY', Store::factory()->create()->refresh()->devise);
    }

    public function test_les_magasins_en_eur_passent_a_jpy_et_les_autres_devises_restent(): void
    {
        $eur = Store::factory()->create(['devise' => 'EUR']);
        $usd = Store::factory()->create(['devise' => 'USD']);
        $supprime = Store::factory()->create(['devise' => 'EUR']);
        $supprime->delete();

        $this->migration()->up();

        $this->assertSame('JPY', $eur->refresh()->devise);
        $this->assertSame('USD', $usd->refresh()->devise);
        $this->assertSame('JPY', Store::withTrashed()->findOrFail($supprime->id)->devise);
    }

    public function test_les_lignes_liees_aux_magasins_survivent_a_la_migration(): void
    {
        $store = Store::factory()->create(['devise' => 'EUR']);
        $user = User::factory()->create();
        $user->stores()->attach($store->id);
        $shift = Shift::factory()->create(['store_id' => $store->id, 'user_id' => $user->id]);
        TauxHoraire::query()->create(['user_id' => $user->id, 'store_id' => $store->id, 'montant' => 1000, 'effectif_du' => '2027-01-01']);

        $this->migration()->up();
        $this->migration()->down();
        $this->migration()->up();

        $this->assertSame($store->id, Shift::query()->findOrFail($shift->id)->store_id);
        $this->assertSame(1, TauxHoraire::query()->where('store_id', $store->id)->count());
        $this->assertSame(1, DB::table('store_user')->where('store_id', $store->id)->count());
        $this->assertSame('JPY', $store->refresh()->devise);
    }

    public function test_le_retour_arriere_remet_l_ancien_defaut(): void
    {
        $this->migration()->down();

        DB::table('stores')->insert(['nom' => 'Paris', 'code' => 'PAR', 'fuseau' => 'Europe/Paris', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('EUR', Store::query()->where('code', 'PAR')->firstOrFail()->devise);

        $this->migration()->up();
    }
}
