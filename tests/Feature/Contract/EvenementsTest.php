<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Livewire\Users\Form;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Plugins\BundleActivator;
use App\Services\Shifts\ShiftWriter;
use Illuminate\Support\Facades\Event;
use Kintai\Bundles\R3Test\Etat;
use Kintai\Contract\Evenements\EmployeCree;
use Kintai\Contract\Evenements\ShiftEnregistre;
use Kintai\Contract\Evenements\ShiftOuvertClos;
use Livewire\Livewire;
use Tests\Concerns\ChargeBundleR3;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Événements du noyau écoutables par les bundles : émis aux bons points, sans effet si aucun écouteur ou bundle inactif. */
final class EvenementsTest extends TenancyTestCase
{
    use ChargeBundleR3;
    use ChargeBundles;
    use GereRoles;

    private Organization $alpha;

    private Store $a;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundleR3();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        $this->a = Store::factory()->create(['fuseau' => 'Europe/Paris']);
        $this->manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->actingAs($this->manager);
    }

    private function creerEmploye(): void
    {
        Livewire::test(Form::class)
            ->set('nom', 'Nouvel employé')
            ->set('email', 'nouveau@example.test')
            ->set('magasins', [(string) $this->a->id])
            ->set('roles_magasin', [$this->a->id => (string) Role::query()->where('slug', 'employee')->firstOrFail()->id])
            ->call('enregistrer')
            ->assertHasNoErrors();
    }

    private function ecrireShift(): int
    {
        $employe = User::factory()->create();
        $employe->stores()->attach($this->a->id);

        return app(ShiftWriter::class)->create($this->manager, [
            'store_id' => $this->a->id, 'user_id' => $employe->id, 'date' => '2027-03-30', 'heure_debut' => '09:00', 'heure_fin' => '17:00',
        ])->id;
    }

    public function test_un_ecouteur_d_un_bundle_actif_est_appele(): void
    {
        app(BundleActivator::class)->activer($this->alpha, 'r3-test');

        $this->creerEmploye();
        $id = User::query()->where('email', 'nouveau@example.test')->firstOrFail()->id;
        $shift = $this->ecrireShift();

        $this->assertContains("EmployeCree:{$id}", Etat::$vus);
        $this->assertContains("ShiftEnregistre:{$shift}", Etat::$vus);
    }

    public function test_un_bundle_desactive_n_est_pas_appele(): void
    {
        $this->creerEmploye();
        $this->ecrireShift();

        $this->assertSame([], Etat::$vus);
    }

    public function test_sans_ecouteur_aucun_effet_ni_erreur(): void
    {
        // Aucun bundle activé : les écrans et le rédacteur de shifts fonctionnent normalement.
        $this->creerEmploye();

        $this->assertGreaterThan(0, $this->ecrireShift());
    }

    public function test_un_ecouteur_qui_leve_une_exception_ne_casse_pas_l_ecriture(): void
    {
        Event::listen(ShiftEnregistre::class, function (): void {
            throw new \RuntimeException('boum');
        });

        $this->assertGreaterThan(0, $this->ecrireShift());
    }

    public function test_les_evenements_portent_des_identifiants(): void
    {
        $this->assertSame(5, (new EmployeCree(5))->utilisateurId);
        $this->assertTrue((new ShiftEnregistre(1, 2, 3, true))->creation);
        $this->assertSame(9, (new ShiftOuvertClos(9, 3, 4))->shiftId);
    }
}
