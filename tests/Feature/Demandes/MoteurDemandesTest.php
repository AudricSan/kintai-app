<?php

declare(strict_types=1);

namespace Tests\Feature\Demandes;

use App\Auth\Permissions;
use App\Demandes\Events\DemandeChangee;
use App\Demandes\MoteurDemandes;
use App\Demandes\TransitionInvalide;
use App\Models\Demande;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Plugins\BundleActivator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Kintai\Bundles\DemandeTest\Etat;
use Kintai\Contract\Demandes\Statut;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\ChargeBundleDemandes;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Machine d'état, droits et traçabilité du moteur de demandes, avec le bundle de test (type « congé »). */
final class MoteurDemandesTest extends TenancyTestCase
{
    use ChargeBundleDemandes;
    use ChargeBundles;
    use GereRoles;

    private const TYPE = 'demande-test.conge';

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $employe;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundleDemandes();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'demande-test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create(['nom' => 'Magasin A']);
        $this->b = Store::factory()->create(['nom' => 'Magasin B']);
        $this->employe = $this->avecDroits(User::factory()->create(), ['demande_test.request'], $this->a);
        $this->employe->stores()->attach($this->a->id);
        $this->manager = $this->avecDroits(User::factory()->create(), ['demande_test.approve'], $this->a);
    }

    /** @param  list<string>  $cles */
    private function avecDroits(User $user, array $cles, ?Store $store): User
    {
        $role = Role::query()->create(['nom' => 'R'.uniqid(), 'slug' => 'r'.uniqid()]);

        foreach ($cles as $cle) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'cle' => $cle]);
        }

        DB::table('role_assignments')->insert(['user_id' => $user->id, 'role_id' => $role->id, 'store_id' => $store?->id]);
        Permissions::flush();

        return $user;
    }

    private function moteur(): MoteurDemandes
    {
        return $this->app->make(MoteurDemandes::class);
    }

    /** @return array<string, mixed> */
    private function donnees(string $debut = '2027-06-14', string $fin = '2027-06-16'): array
    {
        return ['debut' => $debut, 'fin' => $fin, 'motif' => 'Vacances'];
    }

    private function enAttente(): Demande
    {
        $demande = $this->moteur()->creer($this->employe, self::TYPE, $this->a->id, $this->donnees());
        $this->moteur()->soumettre($this->employe, $demande->id);

        return $demande->fresh();
    }

    public function test_cycle_complet_et_historique(): void
    {
        $demande = $this->moteur()->creer($this->employe, self::TYPE, $this->a->id, $this->donnees());
        $this->assertSame(Statut::Brouillon, $demande->statut);

        $this->moteur()->soumettre($this->employe, $demande->id);
        $approuvee = $this->moteur()->approuver($this->manager, $demande->id, 'Bon repos');

        $this->assertSame(Statut::Approuvee, $approuvee->statut);
        $this->assertSame($this->manager->id, $approuvee->decide_par);
        $this->assertNotNull($approuvee->decide_le);
        $this->assertSame('Bon repos', $approuvee->commentaire_decision);

        $historique = $approuvee->evenements()->get();
        $this->assertSame([null, 'brouillon', 'en_attente'], $historique->map(fn ($e) => $e->de_statut?->value)->all());
        $this->assertSame(['brouillon', 'en_attente', 'approuvee'], $historique->map(fn ($e) => $e->vers_statut->value)->all());
        $this->assertSame([$this->employe->id, $this->employe->id, $this->manager->id], $historique->pluck('acteur_id')->all());
        $this->assertSame('Bon repos', $historique->last()->commentaire);
    }

    public function test_le_hook_du_type_suit_chaque_transition(): void
    {
        $demande = $this->enAttente();
        $this->moteur()->approuver($this->manager, $demande->id);

        $this->assertSame([[$demande->id, null, 'brouillon'], [$demande->id, 'brouillon', 'en_attente'], [$demande->id, 'en_attente', 'approuvee']], Etat::$journal);
        $this->assertArrayHasKey($demande->id, Etat::$absences);

        $this->moteur()->annuler($this->employe, $demande->id);
        $this->assertArrayNotHasKey($demande->id, Etat::$absences);
    }

    public function test_une_erreur_du_hook_annule_la_transition_et_l_historique(): void
    {
        $demande = $this->enAttente();
        Etat::$echouer = true;

        try {
            $this->moteur()->approuver($this->manager, $demande->id);
            $this->fail('Le hook en échec aurait dû annuler la transition.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(Statut::EnAttente, $demande->fresh()->statut);
        $this->assertSame(2, $demande->evenements()->count());
    }

    public function test_une_deuxieme_decision_est_refusee(): void
    {
        $demande = $this->enAttente();
        $autreManager = $this->avecDroits(User::factory()->create(), ['demande_test.approve'], null);

        $this->moteur()->approuver($this->manager, $demande->id);

        $this->expectException(TransitionInvalide::class);
        $this->moteur()->refuser($autreManager, $demande->id);
    }

    public function test_une_decision_apres_changement_de_statut_est_refusee(): void
    {
        $demande = $this->enAttente();

        // Un autre approbateur a déjà refusé : cette décision ne doit rien écraser.
        Demande::query()->whereKey($demande->id)->update(['statut' => 'refusee']);

        try {
            $this->moteur()->approuver($this->manager, $demande->id);
            $this->fail('Transition acceptée sur un statut périmé.');
        } catch (TransitionInvalide) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(Statut::Refusee, $demande->fresh()->statut);
    }

    public function test_les_transitions_interdites(): void
    {
        $brouillon = $this->moteur()->creer($this->employe, self::TYPE, $this->a->id, $this->donnees());

        foreach ([fn () => $this->moteur()->approuver($this->manager, $brouillon->id), fn () => $this->moteur()->refuser($this->manager, $brouillon->id)] as $action) {
            try {
                $action();
                $this->fail('Décision sur un brouillon acceptée.');
            } catch (TransitionInvalide|HttpException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->moteur()->annuler($this->employe, $brouillon->id);

        $this->expectException(TransitionInvalide::class);
        $this->moteur()->soumettre($this->employe, $brouillon->id);
    }

    public function test_refusee_est_terminale(): void
    {
        $demande = $this->enAttente();
        $this->moteur()->refuser($this->manager, $demande->id, 'Période chargée');

        $this->assertSame(Statut::Refusee, $demande->fresh()->statut);
        $this->assertSame('Période chargée', $demande->fresh()->commentaire_decision);

        $this->expectException(TransitionInvalide::class);
        $this->moteur()->annuler($this->employe, $demande->id);
    }

    public function test_pas_d_auto_approbation(): void
    {
        $manager = $this->avecDroits(User::factory()->create(), ['demande_test.request', 'demande_test.approve'], $this->a);
        $manager->stores()->attach($this->a->id);
        $demande = $this->moteur()->creer($manager, self::TYPE, $this->a->id, $this->donnees());
        $this->moteur()->soumettre($manager, $demande->id);

        $this->expectException(AuthorizationException::class);
        $this->moteur()->approuver($manager, $demande->id);
    }

    public function test_un_approbateur_d_un_autre_magasin_ne_decide_pas(): void
    {
        $demande = $this->enAttente();
        $autre = $this->avecDroits(User::factory()->create(), ['demande_test.approve'], $this->b);

        $this->expectException(AuthorizationException::class);
        $this->moteur()->approuver($autre, $demande->id);
    }

    public function test_un_simple_employe_ne_decide_pas(): void
    {
        $demande = $this->enAttente();
        $collegue = $this->avecDroits(User::factory()->create(), ['demande_test.request'], $this->a);

        $this->expectException(AuthorizationException::class);
        $this->moteur()->approuver($collegue, $demande->id);
    }

    public function test_la_permission_est_reverifiee_a_chaque_action(): void
    {
        $demande = $this->enAttente();
        DB::table('role_assignments')->where('user_id', $this->manager->id)->delete();
        Permissions::flush();

        $this->expectException(AuthorizationException::class);
        $this->moteur()->approuver($this->manager, $demande->id);
    }

    public function test_un_tiers_n_annule_pas_la_demande_d_un_autre(): void
    {
        $demande = $this->enAttente();
        $collegue = $this->avecDroits(User::factory()->create(), ['demande_test.request'], $this->a);

        $this->expectException(AuthorizationException::class);
        $this->moteur()->annuler($collegue, $demande->id);
    }

    public function test_un_approbateur_revoque_une_demande_approuvee_mais_pas_une_demande_en_attente(): void
    {
        $demande = $this->enAttente();

        try {
            $this->moteur()->annuler($this->manager, $demande->id);
            $this->fail('Annulation par un tiers d\'une demande en attente acceptée.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        $this->moteur()->approuver($this->manager, $demande->id);
        $this->assertSame(Statut::Annulee, $this->moteur()->annuler($this->manager, $demande->id, 'Erreur de saisie')->statut);
    }

    public function test_seul_le_demandeur_modifie_et_soumet_son_brouillon(): void
    {
        $brouillon = $this->moteur()->creer($this->employe, self::TYPE, $this->a->id, $this->donnees());
        $collegue = $this->avecDroits(User::factory()->create(), ['demande_test.request'], $this->a);
        $collegue->stores()->attach($this->a->id);

        foreach ([fn () => $this->moteur()->soumettre($collegue, $brouillon->id), fn () => $this->moteur()->modifier($collegue, $brouillon->id, $this->a->id, $this->donnees())] as $action) {
            try {
                $action();
                $this->fail('Action d\'un tiers acceptée.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $modifiee = $this->moteur()->modifier($this->employe, $brouillon->id, $this->a->id, $this->donnees('2027-07-01', '2027-07-02'));
        $this->assertSame('2027-07-01', $modifiee->donnees['debut']);
    }

    public function test_une_demande_soumise_n_est_plus_modifiable(): void
    {
        $demande = $this->enAttente();

        $this->expectException(TransitionInvalide::class);
        $this->moteur()->modifier($this->employe, $demande->id, $this->a->id, $this->donnees());
    }

    public function test_deposer_exige_la_permission_et_l_affectation_au_magasin(): void
    {
        // Permission sur le magasin B seulement.
        $employe = $this->avecDroits(User::factory()->create(), ['demande_test.request'], $this->b);

        try {
            $this->moteur()->creer($employe, self::TYPE, $this->a->id, $this->donnees());
            $this->fail('Dépôt sans permission sur le magasin accepté.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        // Permission présente mais employé non affecté au magasin.
        $this->expectException(ValidationException::class);
        $this->moteur()->creer($employe, self::TYPE, $this->b->id, $this->donnees());
    }

    public function test_un_type_inconnu_est_refuse(): void
    {
        $this->expectException(ValidationException::class);
        $this->moteur()->creer($this->employe, 'demande-test.inconnu', $this->a->id, $this->donnees());
    }

    public function test_les_donnees_sont_validees_par_le_noyau_puis_par_le_type(): void
    {
        foreach ([
            ['debut' => 'pas une date', 'fin' => '2027-06-16'],
            ['fin' => '2027-06-16'],
            ['debut' => '2027-06-14', 'fin' => '2027-06-16', 'motif' => str_repeat('x', 201)],
        ] as $donnees) {
            try {
                $this->moteur()->creer($this->employe, self::TYPE, $this->a->id, $donnees);
                $this->fail('Données de forme invalide acceptées.');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }

        try {
            $this->moteur()->creer($this->employe, self::TYPE, $this->a->id, $this->donnees('2027-06-16', '2027-06-14'));
            $this->fail('Règle du type ignorée.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('donnees.fin', $e->errors());
        }

        $this->assertSame(0, Demande::query()->count());
    }

    public function test_les_cles_non_declarees_sont_ecartees(): void
    {
        $demande = $this->moteur()->creer($this->employe, self::TYPE, $this->a->id, $this->donnees() + ['user_id' => 999, 'statut' => 'approuvee']);

        $this->assertSame(['debut', 'fin', 'motif'], array_keys($demande->donnees));
        $this->assertSame(Statut::Brouillon, $demande->statut);
        $this->assertSame($this->employe->id, $demande->user_id);
    }

    public function test_voir_ne_revele_pas_les_demandes_des_autres(): void
    {
        $brouillon = $this->moteur()->creer($this->employe, self::TYPE, $this->a->id, $this->donnees());
        $soumise = $this->enAttente();
        $collegue = $this->avecDroits(User::factory()->create(), ['demande_test.request'], $this->a);
        $autreMagasin = $this->avecDroits(User::factory()->create(), ['demande_test.approve'], $this->b);

        $this->assertSame($soumise->id, $this->moteur()->voir($this->employe, $soumise->id)->id);
        $this->assertSame($soumise->id, $this->moteur()->voir($this->manager, $soumise->id)->id);

        foreach ([[$collegue, $soumise], [$autreMagasin, $soumise], [$this->manager, $brouillon]] as [$acteur, $demande]) {
            try {
                $this->moteur()->voir($acteur, $demande->id);
                $this->fail('Demande visible à tort.');
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }

        $this->expectException(HttpException::class);
        $this->moteur()->voir($this->employe, 99999);
    }

    public function test_les_listes_respectent_le_perimetre(): void
    {
        $demande = $this->enAttente();
        $autreMagasin = $this->avecDroits(User::factory()->create(), ['demande_test.approve'], $this->b);
        $global = $this->avecDroits(User::factory()->create(), ['demande_test.approve'], null);

        $this->assertSame([$demande->id], $this->moteur()->aTraiter($this->manager)->pluck('id')->all());
        $this->assertSame([$demande->id], $this->moteur()->aTraiter($global)->pluck('id')->all());
        $this->assertSame([], $this->moteur()->aTraiter($autreMagasin)->pluck('id')->all());
        $this->assertSame([], $this->moteur()->aTraiter($this->employe)->pluck('id')->all());
        $this->assertSame([$demande->id], $this->moteur()->mesDemandes($this->employe)->pluck('id')->all());
        $this->assertSame([], $this->moteur()->mesDemandes($this->manager)->pluck('id')->all());
    }

    public function test_les_approbateurs_exclus_le_demandeur_et_les_inactifs(): void
    {
        $demande = $this->enAttente();
        $global = $this->avecDroits(User::factory()->create(), ['demande_test.approve'], null);
        $inactif = $this->avecDroits(User::factory()->create(['actif' => false]), ['demande_test.approve'], $this->a);
        $this->avecDroits(User::factory()->create(), ['demande_test.approve'], $this->b);
        $this->avecDroits($this->employe, ['demande_test.approve'], $this->a);

        $ids = $this->moteur()->approbateurs($demande)->pluck('id')->sort()->values()->all();

        $this->assertSame([$this->manager->id, $global->id], $ids);
        $this->assertNotContains($inactif->id, $ids);
    }

    public function test_une_demande_n_est_plus_accessible_quand_le_bundle_est_desactive(): void
    {
        $demande = $this->enAttente();
        $this->app->make(BundleActivator::class)->desactiver($this->alpha, 'demande-test');
        Permissions::flush();

        foreach ([fn () => $this->moteur()->approuver($this->manager, $demande->id), fn () => $this->moteur()->voir($this->employe, $demande->id)] as $action) {
            try {
                $action();
                $this->fail('Demande d\'un bundle inactif accessible.');
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }

        $this->assertSame([], $this->moteur()->mesDemandes($this->employe)->pluck('id')->all());
        $this->assertSame(Statut::EnAttente, $demande->fresh()->statut);
    }

    public function test_l_evenement_part_apres_la_transaction_et_une_panne_n_annule_rien(): void
    {
        $journal = Log::spy();
        $demande = $this->enAttente();

        Event::listen(DemandeChangee::class, function (): void {
            throw new \RuntimeException('Boîte aux lettres en panne');
        });

        $this->moteur()->approuver($this->manager, $demande->id);

        $this->assertSame(Statut::Approuvee, $demande->fresh()->statut);
        $journal->shouldHaveReceived('warning')->once();
    }
}
