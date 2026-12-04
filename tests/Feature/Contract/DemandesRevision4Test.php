<?php

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Demandes\MoteurDemandes;
use App\Demandes\TransitionInvalide;
use App\Models\Demande;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Plugins\BundleActivations;
use App\Plugins\BundleActivator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Kintai\Bundles\R4Test\Etat;
use Kintai\Contract\Demandes\Statut;
use Kintai\Contract\Evenements\DemandeModifiee;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\ChargeBundleR4;
use Tests\Concerns\ChargeBundles;
use Tests\Concerns\DonneRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Révision 4 et demandes : événement DemandeModifiee, destinataires supplémentaires, refus délégué. */
final class DemandesRevision4Test extends TenancyTestCase
{
    use ChargeBundleR4;
    use ChargeBundles;
    use DonneRoles;

    private const TYPE = 'r4-test.echange';

    private Organization $alpha;

    private Store $a;

    private User $employe;

    private User $collegue;

    private User $manager;

    private User $etranger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerBundleR4();
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'r4-test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create();
        $this->employe = $this->avecDroits(User::factory()->create(['nom' => 'Emma']), ['r4_test.request'], $this->a);
        $this->employe->stores()->attach($this->a->id);
        $this->collegue = User::factory()->create(['nom' => 'Colin']);
        $this->manager = $this->avecDroits(User::factory()->create(['nom' => 'Marc']), ['r4_test.approve'], $this->a);
        $this->etranger = User::factory()->create(['nom' => 'Eve']);
    }

    private function moteur(): MoteurDemandes
    {
        return $this->app->make(MoteurDemandes::class);
    }

    private function brouillon(?int $collegue = null): Demande
    {
        return $this->moteur()->creer($this->employe, self::TYPE, $this->a->id, ['collegue' => $collegue ?? $this->collegue->id]);
    }

    private function soumise(?int $collegue = null): Demande
    {
        return $this->moteur()->soumettre($this->employe, $this->brouillon($collegue)->id);
    }

    public function test_un_bundle_actif_recoit_demande_modifiee_a_chaque_changement(): void
    {
        $demande = $this->soumise();
        $this->moteur()->refuser($this->manager, $demande->id);

        $this->assertSame(["{$demande->id}:->brouillon", "{$demande->id}:brouillon>en_attente", "{$demande->id}:en_attente>refusee"], Etat::$vus);
    }

    public function test_l_evenement_porte_les_donnees_utiles(): void
    {
        $recu = [];
        Event::listen(DemandeModifiee::class, function (DemandeModifiee $e) use (&$recu): void {
            $recu[] = $e;
        });

        $demande = $this->soumise();

        $dernier = end($recu);
        $this->assertInstanceOf(DemandeModifiee::class, $dernier);
        $this->assertSame($demande->id, $dernier->demandeId);
        $this->assertSame(self::TYPE, $dernier->type);
        $this->assertSame(Statut::Brouillon, $dernier->ancien);
        $this->assertSame(Statut::EnAttente, $dernier->nouveau);
        $this->assertSame($this->employe->id, $dernier->acteurId);
        $this->assertSame($this->employe->id, $dernier->demandeurId);
        $this->assertSame($this->a->id, $dernier->magasinId);
    }

    public function test_un_bundle_desactive_ne_recoit_rien(): void
    {
        $demande = $this->brouillon();
        $this->assertCount(1, Etat::$vus);

        $this->app->make(BundleActivator::class)->desactiver($this->alpha, 'r4-test');
        $this->app->make(BundleActivations::class)->flush();
        Event::dispatch(new DemandeModifiee($demande->id, self::TYPE, Statut::Brouillon, Statut::EnAttente, $this->employe->id, $this->employe->id, $this->a->id));

        $this->assertCount(1, Etat::$vus);
    }

    public function test_un_ecouteur_en_echec_n_empeche_ni_la_decision_ni_les_notifications_du_noyau(): void
    {
        Etat::$ecouteurLeve = true;

        $demande = $this->soumise();

        $this->assertSame(Statut::EnAttente, $demande->statut);
        $this->assertSame(1, $this->manager->notifications()->where('data->type', 'demande_a_traiter')->count());
    }

    public function test_le_collegue_est_notifie_a_la_soumission_et_a_la_decision(): void
    {
        $demande = $this->soumise();

        $notif = $this->collegue->notifications()->firstOrFail();
        $this->assertSame('demande_concernee', $notif->data['type']);
        $this->assertSame('notifications.msg.concerned', $notif->data['titre']);
        $this->assertStringContainsString('/demandes/'.$demande->id, $notif->data['chemin']);

        $this->moteur()->approuver($this->manager, $demande->id);
        $this->assertSame(2, $this->collegue->notifications()->count());
    }

    public function test_un_brouillon_ne_notifie_pas_le_collegue(): void
    {
        $this->brouillon();

        $this->assertSame(0, $this->collegue->notifications()->count());
    }

    public function test_un_destinataire_supplementaire_deja_notifie_ne_l_est_pas_deux_fois(): void
    {
        // Le collègue est aussi approbateur : il reçoit « à traiter », pas en plus « concerne ».
        $this->avecDroits($this->collegue, ['r4_test.approve'], $this->a);

        $this->soumise();

        $this->assertSame(1, $this->collegue->notifications()->count());
        $this->assertSame('demande_a_traiter', $this->collegue->notifications()->firstOrFail()->data['type']);
    }

    public function test_le_demandeur_n_est_pas_notifie_comme_destinataire_supplementaire(): void
    {
        $this->soumise($this->employe->id);

        $this->assertSame(0, $this->employe->notifications()->count());
    }

    public function test_le_collegue_voit_et_peut_refuser_mais_pas_approuver(): void
    {
        $demande = $this->soumise();

        $this->assertSame($demande->id, $this->moteur()->voir($this->collegue, $demande->id)->id);
        $this->assertSame(['refuser'], $this->moteur()->actions($this->collegue, $demande->refresh()));

        try {
            $this->moteur()->approuver($this->collegue, $demande->id);
            $this->fail('Un délégué ne peut pas approuver.');
        } catch (AuthorizationException) {
            $this->assertSame(Statut::EnAttente, $demande->refresh()->statut);
        }

        $refusee = $this->moteur()->refuser($this->collegue, $demande->id, 'Non merci');
        $this->assertSame(Statut::Refusee, $refusee->statut);
        $this->assertSame($this->collegue->id, $refusee->decide_par);
        $this->assertSame(1, $this->employe->notifications()->where('data->type', 'demande_decidee')->count());
    }

    public function test_le_delegue_ne_peut_pas_annuler_ni_refuser_une_demande_deja_approuvee(): void
    {
        $demande = $this->soumise();
        $this->moteur()->approuver($this->manager, $demande->id);

        $this->assertSame([], $this->moteur()->actions($this->collegue, $demande->refresh()));

        $this->expectException(TransitionInvalide::class);
        $this->moteur()->refuser($this->collegue, $demande->id);
    }

    public function test_le_delegue_ne_voit_pas_un_brouillon(): void
    {
        $demande = $this->brouillon();

        $this->expectException(HttpException::class);
        $this->moteur()->voir($this->collegue, $demande->id);
    }

    public function test_un_tiers_non_designe_ne_voit_ni_ne_refuse(): void
    {
        $demande = $this->soumise();

        try {
            $this->moteur()->refuser($this->etranger, $demande->id);
            $this->fail('Refus non autorisé accepté.');
        } catch (AuthorizationException) {
            $this->assertSame([], $this->moteur()->actions($this->etranger, $demande->refresh()));
        }

        $this->expectException(HttpException::class);
        $this->moteur()->voir($this->etranger, $demande->id);
    }

    public function test_un_bundle_dont_peut_refuser_leve_une_exception_ne_donne_pas_de_500(): void
    {
        $demande = $this->soumise();
        Etat::$delegueLeve = true;

        // Pour un tiers : simplement pas de droit (404 à la vue, aucune action, refus 403), jamais une exception du bundle.
        $this->assertSame([], $this->moteur()->actions($this->etranger, $demande->refresh()));

        try {
            $this->moteur()->voir($this->etranger, $demande->id);
            $this->fail('Vue accordée.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }

        $this->expectException(AuthorizationException::class);
        $this->moteur()->refuser($this->etranger, $demande->id);
    }

    public function test_le_demandeur_n_est_pas_son_propre_delegue(): void
    {
        $demande = $this->soumise($this->employe->id);

        $this->expectException(AuthorizationException::class);
        $this->moteur()->refuser($this->employe, $demande->id);
    }
}
