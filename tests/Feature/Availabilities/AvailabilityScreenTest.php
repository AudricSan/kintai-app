<?php

declare(strict_types=1);

namespace Tests\Feature\Availabilities;

use App\Livewire\Availabilities\Edit;
use App\Models\Availability;
use App\Models\Store;
use App\Models\User;
use Livewire\Livewire;
use Tests\Feature\Tenancy\TenancyTestCase;

final class AvailabilityScreenTest extends TenancyTestCase
{
    private Store $a;

    private Store $b;

    private User $moi;

    private User $collegue;

    protected function setUp(): void
    {
        parent::setUp();

        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));
        $this->a = Store::factory()->create(['nom' => 'Magasin A']);
        $this->b = Store::factory()->create(['nom' => 'Magasin B']);
        $this->moi = User::factory()->create();
        $this->moi->stores()->attach($this->a->id);
        $this->collegue = User::factory()->create();
        $this->collegue->stores()->attach([$this->a->id, $this->b->id]);
        $this->actingAs($this->moi);
    }

    public function test_un_employe_enregistre_ses_disponibilites(): void
    {
        Livewire::test(Edit::class)
            ->set('jours.2.disponible', false)
            ->set('jours.3.heure_debut', '08:00')
            ->set('jours.3.heure_fin', '12:00')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $mardi = Availability::query()->where('user_id', $this->moi->id)->where('jour_semaine', 2)->firstOrFail();
        $this->assertFalse($mardi->disponible);
        $this->assertSame($this->a->id, $mardi->store_id);
        $mercredi = Availability::query()->where('user_id', $this->moi->id)->where('jour_semaine', 3)->firstOrFail();
        $this->assertSame('08:00', $mercredi->heure_debut);

        // Rechargement : les valeurs sont relues, et un second enregistrement met à jour sans doublon.
        Livewire::test(Edit::class)->assertSet('jours.2.disponible', false)->call('enregistrer');
        $this->assertSame(1, Availability::query()->where('user_id', $this->moi->id)->where('jour_semaine', 2)->count());
    }

    public function test_un_employe_ne_modifie_que_ses_propres_disponibilites(): void
    {
        $existante = Availability::query()->create(['user_id' => $this->collegue->id, 'store_id' => $this->a->id, 'jour_semaine' => 2, 'disponible' => true]);

        Livewire::test(Edit::class)->set('jours.2.disponible', false)->call('enregistrer');

        // Les lignes du collègue sont intactes, et aucune n'est créée à son nom.
        $this->assertTrue($existante->fresh()?->disponible);
        $this->assertSame(1, Availability::query()->where('user_id', $this->collegue->id)->count());
        $this->assertSame(0, Availability::query()->where('user_id', '!=', $this->moi->id)->where('disponible', false)->count());
    }

    public function test_un_magasin_forge_hors_de_ses_affectations_est_refuse(): void
    {
        Livewire::test(Edit::class)
            ->set('store_id', (string) $this->b->id)
            ->call('enregistrer')
            ->assertHasErrors(['store_id']);

        $this->assertSame(0, Availability::query()->where('store_id', $this->b->id)->count());
    }

    public function test_une_heure_invalide_est_refusee(): void
    {
        Livewire::test(Edit::class)->set('jours.1.heure_debut', '25:00')->call('enregistrer')->assertHasErrors(['jours.1.heure_debut']);

        $this->assertSame(0, Availability::query()->count());
    }
}
