<?php

declare(strict_types=1);

namespace Tests\Feature\Demandes;

use App\Demandes\MoteurDemandes;
use App\Models\User;
use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Même parcours avec le VRAI bundle « congés » (dépôt voisin `kintai-bundle-timeoff`, ou KINTAI_BUNDLE_TIMEOFF_PATH).
 * Ignoré quand le dépôt est absent (intégration continue du noyau) : le parcours est alors couvert par le bundle de test.
 */
final class ParcoursCongesTest extends ParcoursDemandesTestCase
{
    protected function chargerBundle(): void
    {
        $chemin = getenv('KINTAI_BUNDLE_TIMEOFF_PATH') ?: dirname(base_path()).DIRECTORY_SEPARATOR.'kintai-bundle-timeoff';

        if (! is_file($chemin.DIRECTORY_SEPARATOR.'bundle.json')) {
            $this->markTestSkipped("Dépôt kintai-bundle-timeoff introuvable ({$chemin}).");
        }

        $this->autoriser('timeoff');
        $charge = $this->app->make(BundleLoader::class)->chargerUn($chemin);

        $this->assertSame(Etat::Charge, $charge->etat, (string) $charge->raison);
    }

    protected function slug(): string
    {
        return 'timeoff';
    }

    protected function typeId(): string
    {
        return 'timeoff.conges';
    }

    protected function cleDemander(): string
    {
        return 'timeoff.request';
    }

    protected function cleApprouver(): string
    {
        return 'timeoff.approve';
    }

    public function test_deux_demandes_qui_se_chevauchent_sont_refusees(): void
    {
        $moteur = $this->app->make(MoteurDemandes::class);
        $premiere = $moteur->creer($this->employe, $this->typeId(), $this->a->id, $this->donneesDemande());
        $moteur->soumettre($this->employe, $premiere->id);

        $this->expectException(ValidationException::class);
        $moteur->creer($this->employe, $this->typeId(), $this->a->id, ['debut' => '2027-06-16', 'fin' => '2027-06-18']);
    }

    public function test_le_solde_annuel_facultatif_est_applique(): void
    {
        $moteur = $this->app->make(MoteurDemandes::class);
        DB::table('timeoff_reglages')->insert(['cle' => 'jours_par_an', 'valeur' => '4']);

        // 3 jours demandés sur 4 : accepté ; puis 2 jours de plus : refusé (solde de 1 jour).
        $premiere = $moteur->creer($this->employe, $this->typeId(), $this->a->id, $this->donneesDemande());
        $moteur->soumettre($this->employe, $premiere->id);

        try {
            $moteur->creer($this->employe, $this->typeId(), $this->a->id, ['debut' => '2027-07-01', 'fin' => '2027-07-02']);
            $this->fail('Demande acceptée au-delà du solde.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('donnees.fin', $e->errors());
        }

        $derniere = $moteur->creer($this->employe, $this->typeId(), $this->a->id, ['debut' => '2027-07-01', 'fin' => '2027-07-01']);
        $this->assertSame('2027-07-01', $derniere->donnees['debut']);
    }

    public function test_la_page_de_reglages_est_reservee_au_droit_de_configuration(): void
    {
        $this->actingAs($this->manager)->get('http://alpha.example.test/extensions/timeoff/reglages')->assertForbidden();

        $admin = $this->avecDroits(User::factory()->create(), ['timeoff.configure'], null);
        $this->actingAs($admin)->get('http://alpha.example.test/extensions/timeoff/reglages')->assertOk()->assertSee('jours_par_an', false);

        $this->actingAs($admin)->post('http://alpha.example.test/extensions/timeoff/reglages', ['jours_par_an' => 25])->assertRedirect();
        $this->assertSame('25', DB::table('timeoff_reglages')->where('cle', 'jours_par_an')->value('valeur'));

        $this->actingAs($admin)->post('http://alpha.example.test/extensions/timeoff/reglages', ['jours_par_an' => ''])->assertRedirect();
        $this->assertNull(DB::table('timeoff_reglages')->where('cle', 'jours_par_an')->value('valeur'));

        $this->actingAs($admin)->post('http://alpha.example.test/extensions/timeoff/reglages', ['jours_par_an' => 400])->assertSessionHasErrors('jours_par_an');

        // Un droit limité à un magasin ne suffit pas pour un réglage d'organisation.
        $local = $this->avecDroits(User::factory()->create(), ['timeoff.configure'], $this->a);
        $this->actingAs($local)->post('http://alpha.example.test/extensions/timeoff/reglages', ['jours_par_an' => 3])->assertForbidden();
    }

    public function test_les_reglages_n_existent_pas_dans_l_organisation_sans_le_bundle(): void
    {
        tenancy()->end();
        tenancy()->initialize($this->beta);
        $admin = $this->avecDroits(User::factory()->create(), ['timeoff.configure'], null);

        $this->actingAs($admin)->get('http://beta.example.test/extensions/timeoff/reglages')->assertNotFound();
    }
}
