<?php

declare(strict_types=1);

namespace Tests\Feature\Stores;

use App\Livewire\Stores\Form;
use App\Livewire\Stores\Index;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class StoreCrudTest extends TenancyTestCase
{
    use GereRoles;

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        $this->actingAs($this->donnerRole(User::factory()->create(), 'owner'));
    }

    /** @return Testable<Form> */
    private function remplir(string $code = 'PAR01', string $fuseau = 'Europe/Paris'): Testable
    {
        return Livewire::test(Form::class)
            ->set('nom', 'Paris centre')
            ->set('code', $code)
            ->set('fuseau', $fuseau);
    }

    public function test_un_magasin_se_cree_par_le_formulaire(): void
    {
        $this->remplir()->call('enregistrer')->assertHasNoErrors()->assertRedirect(route('stores.index'));

        $store = Store::query()->firstOrFail();
        $this->assertSame('Europe/Paris', $store->fuseau);
        $this->assertSame('EUR', $store->devise);
        $this->assertSame(1, $store->semaine_debut);
        $this->assertTrue($store->actif);
    }

    public function test_un_fuseau_invalide_est_refuse(): void
    {
        $this->remplir('PAR01', 'Mars/Phobos')->call('enregistrer')->assertHasErrors(['fuseau']);

        $this->assertSame(0, Store::query()->count());
    }

    public function test_le_code_est_unique_dans_l_organisation(): void
    {
        Store::factory()->create(['code' => 'PAR01']);

        $this->remplir('PAR01')->call('enregistrer')->assertHasErrors(['code']);

        $this->assertSame(1, Store::query()->count());
    }

    public function test_modifier_un_magasin_garde_son_propre_code(): void
    {
        $store = Store::factory()->create(['code' => 'PAR01']);

        Livewire::test(Form::class, ['store' => $store])
            ->set('nom', 'Renommé')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame('Renommé', $store->fresh()?->nom);
    }

    public function test_deux_organisations_peuvent_avoir_le_meme_code_de_magasin(): void
    {
        Store::factory()->create(['code' => 'PAR01']);

        $beta = $this->organisation('beta', 'beta.example.test');
        $beta->run(function (): void {
            Store::factory()->create(['code' => 'PAR01']);
            $this->assertSame(1, Store::query()->count());
        });

        // Retour dans alpha : son magasin est toujours seul.
        tenancy()->initialize($this->alpha);
        $this->assertSame(1, Store::query()->count());
    }

    public function test_un_magasin_sans_shift_se_supprime_en_douceur(): void
    {
        $store = Store::factory()->create();

        Livewire::test(Index::class)->call('supprimer', $store->id)->assertHasNoErrors();

        $this->assertSoftDeleted($store);
    }

    public function test_la_liste_se_filtre_instantanement_par_nom_ou_code(): void
    {
        Store::factory()->create(['nom' => 'Lyon Part-Dieu', 'code' => 'LYO01']);
        Store::factory()->create(['nom' => 'Paris Bastille', 'code' => 'PAR01']);

        Livewire::test(Index::class)
            ->set('recherche', 'lyon')
            ->assertSee('Lyon Part-Dieu')
            ->assertDontSee('Paris Bastille')
            ->set('recherche', 'PAR01')
            ->assertSee('Paris Bastille')
            ->assertDontSee('Lyon Part-Dieu');
    }

    public function test_un_magasin_avec_des_shifts_futurs_ne_peut_pas_etre_supprime(): void
    {
        $this->markTestSkipped('Task 5');
    }

    public function test_un_utilisateur_peut_etre_affecte_a_un_magasin(): void
    {
        $store = Store::factory()->create();
        $user = User::factory()->create();

        $store->utilisateurs()->attach($user->id, ['code_employe_magasin' => 'A1']);

        $this->assertSame([$store->id], $user->stores()->pluck('stores.id')->all());
    }
}
