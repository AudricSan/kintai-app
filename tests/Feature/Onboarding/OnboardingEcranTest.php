<?php

declare(strict_types=1);

namespace Tests\Feature\Onboarding;

use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Admin\Onboarding;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Onboarding\EtapeOnboarding;
use App\Onboarding\Etapes;
use App\Onboarding\EtatOnboarding;
use Livewire\Livewire;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Écran de l'assistant d'initialisation : droits, navigation, enregistrement, fin et abandon. */
final class OnboardingEcranTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        config(['kintai.mode' => 'selfhosted']);
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    protected function tearDown(): void
    {
        Etapes::remplacer(null);
        parent::tearDown();
    }

    private function proprietaire(): User
    {
        return $this->donnerRole(User::factory()->create(), 'owner');
    }

    private function avecEtapesFictives(): void
    {
        Etapes::remplacer([EtapeFictiveA::class, EtapeFictiveB::class]);
    }

    public function test_le_proprietaire_voit_la_premiere_etape(): void
    {
        $this->avecEtapesFictives();
        $this->actingAs($this->proprietaire());

        $this->get(route('admin.onboarding'))->assertOk()->assertSee('Etape A');
        Livewire::test(Onboarding::class)->assertSet('etape', 'a');
    }

    public function test_sans_etape_concrete_le_recapitulatif_s_affiche_directement(): void
    {
        Etapes::remplacer([]);
        $this->actingAs($this->proprietaire());

        Livewire::test(Onboarding::class)->assertSet('etape', 'recap');
    }

    public function test_passer_marque_passee_et_avance(): void
    {
        $this->avecEtapesFictives();
        $this->actingAs($this->proprietaire());

        Livewire::test(Onboarding::class)->call('passer')->assertSet('etape', 'b');

        $this->assertSame(EtatOnboarding::PASSEE, (new EtatOnboarding)->statut('a'));
    }

    public function test_enregistrer_marque_faite_et_avance_sinon_affiche_les_erreurs(): void
    {
        $this->avecEtapesFictives();
        $this->actingAs($this->proprietaire());

        Livewire::test(Onboarding::class)
            ->set('saisie', ['nom' => ''])
            ->call('enregistrer')
            ->assertSet('etape', 'a')
            ->set('saisie', ['nom' => 'ok'])
            ->call('enregistrer')
            ->assertSet('etape', 'b');

        $this->assertSame(EtatOnboarding::FAITE, (new EtatOnboarding)->statut('a'));
    }

    public function test_navigation_suivante_et_precedente_jusqu_au_recapitulatif(): void
    {
        $this->avecEtapesFictives();
        $this->actingAs($this->proprietaire());

        Livewire::test(Onboarding::class)
            ->call('suivante')->assertSet('etape', 'b')
            ->call('suivante')->assertSet('etape', 'recap')
            ->call('suivante')->assertSet('etape', 'recap')
            ->call('precedente')->assertSet('etape', 'b');
    }

    public function test_un_role_limite_a_un_magasin_recoit_403(): void
    {
        $magasin = Store::factory()->create();
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $magasin);
        $this->actingAs($manager);

        $this->get(route('admin.onboarding'))->assertForbidden();
        Livewire::test(Onboarding::class)->assertForbidden();
    }

    public function test_les_actions_revérifient_le_droit(): void
    {
        $this->avecEtapesFictives();

        foreach (['suivante', 'precedente', 'passer', 'enregistrer', 'terminer', 'ignorer'] as $action) {
            $composant = Livewire::actingAs($this->proprietaire())->test(Onboarding::class);

            // Le droit disparaît entre l'affichage et l'action.
            $this->actingAs($this->donnerRole(User::factory()->create(), 'employee'));
            $composant->call($action)->assertForbidden();
        }

        $this->assertFalse((new EtatOnboarding)->termine());
        $this->assertFalse((new EtatOnboarding)->ignore());
    }

    public function test_terminer_pose_le_drapeau_sur_le_recapitulatif_seulement(): void
    {
        $this->avecEtapesFictives();
        $this->actingAs($this->proprietaire());

        $composant = Livewire::test(Onboarding::class)->call('terminer');
        $this->assertFalse((new EtatOnboarding)->termine());

        $composant->call('suivante')->call('suivante')->assertSet('etape', 'recap')
            ->call('terminer')->assertRedirect(route('home'));
        $this->assertTrue((new EtatOnboarding)->termine());
    }

    public function test_ignorer_pose_le_drapeau(): void
    {
        $this->actingAs($this->proprietaire());

        Livewire::test(Onboarding::class)->call('ignorer');

        $this->assertTrue((new EtatOnboarding)->ignore());
    }

    public function test_une_etape_falsifiee_par_le_client_est_ramenee_a_une_etape_valide(): void
    {
        $this->avecEtapesFictives();
        $this->actingAs($this->proprietaire());

        Livewire::test(Onboarding::class)->set('etape', 'inconnue')->call('passer')->assertSet('etape', 'recap');
    }
}

abstract class EtapeFictive implements EtapeOnboarding
{
    public function donnees(): array
    {
        return [];
    }

    public function enregistrer(array $saisie): array
    {
        return ($saisie['nom'] ?? '') === '' ? ['nom' => 'onboarding.error_required'] : [];
    }

    public function resume(): ?string
    {
        return null;
    }

    public function disponible(): bool
    {
        return true;
    }
}

final class EtapeFictiveA extends EtapeFictive
{
    public function id(): string
    {
        return 'a';
    }

    public function titre(): string
    {
        return 'Etape A';
    }
}

final class EtapeFictiveB extends EtapeFictive
{
    public function id(): string
    {
        return 'b';
    }

    public function titre(): string
    {
        return 'Etape B';
    }
}
