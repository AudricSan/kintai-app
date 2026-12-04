<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Demandes\MoteurDemandes;
use App\Models\Demande;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Plugins\BundleActivator;
use Kintai\Contract\Demandes\ClotureDemandes;
use Kintai\Contract\Demandes\ClotureRefusee;
use Kintai\Contract\Demandes\Statut;
use Tests\Concerns\ChargeBundleR4;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\DonneRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Révision 6 : ClotureDemandes (refus en lot par le moteur de demandes, droits revérifiés, organisation courante seulement). */
final class ClotureDemandesTest extends TenancyTestCase
{
    use ChargeBundleR4;
    use ChargeBundles;
    use DonneRoles;

    private const TYPE = 'r4-test.echange';

    private Organization $alpha;

    private Store $a;

    private User $manager;

    private User $cible;

    /** @var list<User> */
    private array $candidats = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundleR4();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'r4-test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create();
        $this->manager = $this->avecDroits(User::factory()->create(), ['r4_test.approve'], $this->a);
        $this->cible = User::factory()->create();

        foreach (range(1, 3) as $i) {
            $this->candidats[] = $this->candidat();
        }
    }

    private function candidat(): User
    {
        $user = $this->avecDroits(User::factory()->create(), ['r4_test.request'], $this->a);
        $user->stores()->attach($this->a->id);

        return $user;
    }

    private function service(): ClotureDemandes
    {
        return $this->app->make(ClotureDemandes::class);
    }

    private function soumettre(User $demandeur, int $valeur, bool $soumettre = true): Demande
    {
        $moteur = $this->app->make(MoteurDemandes::class);
        $demande = $moteur->creer($demandeur, self::TYPE, $this->a->id, ['collegue' => $valeur]);

        return $soumettre ? $moteur->soumettre($demandeur, $demande->id) : $demande;
    }

    private function statut(Demande $demande): Statut
    {
        return Demande::query()->findOrFail($demande->id)->statut;
    }

    public function test_clore_refuse_les_autres_candidatures_en_attente_sauf_la_retenue(): void
    {
        [$x, $y, $z] = $this->candidats;
        $gagnante = $this->soumettre($x, $this->cible->id);
        $autre1 = $this->soumettre($y, $this->cible->id);
        $autre2 = $this->soumettre($z, $this->cible->id);
        $ailleurs = $this->soumettre($x, $this->manager->id);
        $brouillon = $this->soumettre($y, $this->cible->id, false);

        $clos = $this->service()->clore($this->manager->id, self::TYPE, 'collegue', $this->cible->id, $gagnante->id, 'Poste pourvu');

        $this->assertSame(2, $clos);
        $this->assertSame(Statut::EnAttente, $this->statut($gagnante));
        $this->assertSame(Statut::Refusee, $this->statut($autre1));
        $this->assertSame(Statut::Refusee, $this->statut($autre2));
        $this->assertSame(Statut::EnAttente, $this->statut($ailleurs));
        $this->assertSame(Statut::Brouillon, $this->statut($brouillon));

        $fermee = Demande::query()->findOrFail($autre1->id);
        $this->assertSame($this->manager->id, $fermee->decide_par);
        $this->assertSame('Poste pourvu', $fermee->commentaire_decision);
        // Le moteur a tracé la décision et notifié le demandeur.
        $this->assertGreaterThan(0, $fermee->demandeur->notifications()->count());
        $this->assertDatabaseHas('demande_evenements', ['demande_id' => $autre1->id, 'vers_statut' => 'refusee', 'acteur_id' => $this->manager->id]);
    }

    public function test_la_valeur_est_comparee_comme_texte_et_aucune_correspondance_donne_zero(): void
    {
        $this->soumettre($this->candidats[0], $this->cible->id);

        $this->assertSame(0, $this->service()->clore($this->manager->id, self::TYPE, 'collegue', 'abc'));
        $this->assertSame(0, $this->service()->clore($this->manager->id, self::TYPE, 'absente', $this->cible->id));
        $this->assertSame(1, $this->service()->clore($this->manager->id, self::TYPE, 'collegue', (string) $this->cible->id));
    }

    public function test_un_acteur_sans_droit_de_refus_ne_clot_rien(): void
    {
        $demande = $this->soumettre($this->candidats[0], $this->cible->id);
        $simple = User::factory()->create();

        try {
            $this->service()->clore($simple->id, self::TYPE, 'collegue', $this->cible->id);
            $this->fail('Clôture sans droit acceptée.');
        } catch (ClotureRefusee $e) {
            $this->assertTrue($e->nonAutorise);
        }

        $this->assertSame(Statut::EnAttente, $this->statut($demande));
    }

    public function test_un_droit_manquant_sur_une_seule_demande_n_en_clot_aucune(): void
    {
        $this->soumettre($this->candidats[0], $this->cible->id);
        $autreMagasin = Store::factory()->create();
        $etranger = $this->avecDroits(User::factory()->create(), ['r4_test.request'], $autreMagasin);
        $etranger->stores()->attach($autreMagasin->id);
        $this->app->make(MoteurDemandes::class)->soumettre($etranger, $this->app->make(MoteurDemandes::class)->creer($etranger, self::TYPE, $autreMagasin->id, ['collegue' => $this->cible->id])->id);

        try {
            $this->service()->clore($this->manager->id, self::TYPE, 'collegue', $this->cible->id);
            $this->fail('Clôture partielle acceptée.');
        } catch (ClotureRefusee $e) {
            $this->assertTrue($e->nonAutorise);
        }

        $this->assertSame(0, Demande::query()->where('statut', Statut::Refusee->value)->count());
    }

    public function test_le_delegue_designe_par_le_type_peut_clore(): void
    {
        $demande = $this->soumettre($this->candidats[0], $this->cible->id);

        $this->assertSame(1, $this->service()->clore($this->cible->id, self::TYPE, 'collegue', $this->cible->id));
        $this->assertSame(Statut::Refusee, $this->statut($demande));
    }

    public function test_le_demandeur_ne_clot_pas_sa_propre_demande(): void
    {
        $this->soumettre($this->candidats[0], $this->cible->id);

        $this->expectException(ClotureRefusee::class);
        $this->service()->clore($this->candidats[0]->id, self::TYPE, 'collegue', $this->cible->id);
    }

    public function test_acteur_inconnu_ou_inactif_type_inconnu_et_hors_organisation_sont_refuses(): void
    {
        $inactif = $this->avecDroits(User::factory()->create(['actif' => false]), ['r4_test.approve'], $this->a);

        foreach ([987654, $inactif->id] as $acteur) {
            try {
                $this->service()->clore($acteur, self::TYPE, 'collegue', 1);
                $this->fail('Acteur invalide accepté.');
            } catch (ClotureRefusee $e) {
                $this->assertTrue($e->nonAutorise);
            }
        }

        try {
            $this->service()->clore($this->manager->id, 'inconnu.type', 'collegue', 1);
            $this->fail('Type inconnu accepté.');
        } catch (ClotureRefusee $e) {
            $this->assertFalse($e->nonAutorise);
        }

        $service = $this->service();
        tenancy()->end();
        $this->expectException(ClotureRefusee::class);
        $service->clore($this->manager->id, self::TYPE, 'collegue', 1);
    }

    public function test_isolation_entre_organisations_aux_identifiants_identiques(): void
    {
        $demande = $this->soumettre($this->candidats[0], $this->cible->id);

        $beta = $this->organisation('beta', 'beta.example.test');
        $this->app->make(BundleActivator::class)->activer($beta, 'r4-test');
        tenancy()->initialize($beta);
        $this->a = Store::factory()->create();
        $manager = $this->avecDroits(User::factory()->create(), ['r4_test.approve'], $this->a);
        $cible = User::factory()->create();
        $candidats = [$this->candidat(), $this->candidat(), $this->candidat()];
        $this->assertSame($this->manager->id, $manager->id);
        $this->assertSame($this->cible->id, $cible->id);
        $demandeBeta = $this->soumettre($candidats[0], $cible->id);
        $this->assertSame($demande->id, $demandeBeta->id);

        // Beta clôt la sienne : celle d'alpha, de même identifiant, reste en attente.
        $this->assertSame(1, $this->service()->clore($manager->id, self::TYPE, 'collegue', $cible->id));
        $this->assertSame(Statut::Refusee, $this->statut($demandeBeta));

        tenancy()->initialize($this->alpha);
        $this->assertSame(Statut::EnAttente, $this->statut($demande));
        $this->assertSame(1, $this->service()->clore($this->manager->id, self::TYPE, 'collegue', $this->cible->id));
    }
}
