<?php

declare(strict_types=1);

namespace Tests\Feature\Salaires;

use App\Activite\Actions;
use App\Auth\Permissions;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\TauxHoraire;
use App\Models\TauxHoraireType;
use App\Models\User;
use App\Services\Shifts\AjustementsShift;
use App\Services\Shifts\CoutShift;
use App\Services\Shifts\Majorations;
use App\Services\Shifts\ReglagesCout;
use App\Services\Shifts\ShiftWriter;
use App\Services\Shifts\TauxHoraires;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Majorations nuit / jour férié, taux par type de shift (tranches) et ajustement par shift, dans CoutShift. */
final class MajorationsCoutTest extends TenancyTestCase
{
    use GereRoles;

    private Organization $alpha;

    private Store $a;

    private User $employe;

    private User $proprio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Asia/Tokyo']);
        $this->employe = User::factory()->create(['nom' => 'Employé A']);
        $this->employe->stores()->attach($this->a->id);
        $this->proprio = $this->donnerRole(User::factory()->create(), 'owner');
    }

    private function taux(int $montant, string $jour = '2027-01-01'): void
    {
        TauxHoraire::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->a->id, 'montant' => $montant, 'effectif_du' => $jour]);
    }

    private function shift(string $date, string $debut, string $fin, int $pause = 0, ?int $typeId = null): Shift
    {
        return app(ShiftWriter::class)->create($this->proprio, [
            'store_id' => $this->a->id,
            'user_id' => $this->employe->id,
            'date' => $date,
            'heure_debut' => $debut,
            'heure_fin' => $fin,
            'pause_minutes' => $pause,
            'shift_type_id' => $typeId,
        ]);
    }

    /** @param  list<string>  $feries */
    private function majorations(int $nuit = 100, int $ferie = 100, array $feries = []): void
    {
        app(ReglagesCout::class)->definir($this->proprio, new Majorations('22:00', '05:00', $nuit, $ferie, $feries));
    }

    private function type(string $debut, string $fin, int $ordre = 0, ?int $montant = null, string $effectifDu = '2027-01-01'): ShiftType
    {
        $type = ShiftType::factory()->create(['heure_debut' => $debut, 'heure_fin' => $fin, 'ordre' => $ordre]);
        $type->magasins()->attach($this->a->id);

        if ($montant !== null) {
            TauxHoraireType::query()->create(['user_id' => $this->employe->id, 'store_id' => $this->a->id, 'shift_type_id' => $type->id, 'montant' => $montant, 'effectif_du' => $effectifDu]);
        }

        return $type;
    }

    private function cout(Shift $shift): ?int
    {
        return app(CoutShift::class)->pour($shift->fresh());
    }

    public function test_sans_reglage_le_cout_reste_taux_fois_duree_nette(): void
    {
        $this->taux(1234);

        foreach ([['09:00', '17:00', 0], ['09:00', '17:00', 45], ['22:00', '06:00', 30], ['10:00', '10:07', 0]] as $i => [$debut, $fin, $pause]) {
            $shift = $this->shift('2027-06-'.(10 + 2 * $i), $debut, $fin, $pause);

            $this->assertSame(CoutShift::calculer(1234, $shift->duree_minutes), $this->cout($shift), "$debut-$fin pause $pause");
        }
    }

    public function test_la_nuit_est_majoree_sur_les_minutes_de_la_plage(): void
    {
        $this->taux(1000);
        $this->majorations(nuit: 125);

        // 20:00-22:00 à 100 %, 22:00-02:00 à 125 %.
        $this->assertSame(2000 + 5000, $this->cout($this->shift('2027-06-14', '20:00', '02:00')));
    }

    public function test_un_shift_du_petit_matin_est_majore_comme_la_nuit(): void
    {
        $this->taux(1000);
        $this->majorations(nuit: 150);

        // 01:00-05:00 est dans la plage 22:00-05:00 qui passe minuit.
        $this->assertSame(6000, $this->cout($this->shift('2027-06-14', '01:00', '05:00')));
        // 04:00-06:00 : une heure de nuit, une heure normale.
        $this->assertSame(1500 + 1000, $this->cout($this->shift('2027-06-16', '04:00', '06:00')));
    }

    public function test_la_pause_reduit_les_minutes_au_prorata_des_tranches(): void
    {
        $this->taux(1000);
        $this->majorations(nuit: 125);

        // Brut 360 min (120 à 100 %, 240 à 125 %), net 300 : 42 000 000 x 300 / (360 x 6 000) = 5 833,33.
        $shift = $this->shift('2027-06-14', '20:00', '02:00', 60);

        $this->assertSame(300, $shift->duree_minutes);
        $this->assertSame(5833, $this->cout($shift));
    }

    public function test_un_jour_ferie_majore_les_minutes_de_ce_jour_local(): void
    {
        $this->taux(1000);
        $this->majorations(ferie: 130, feries: ['2027-07-01']);

        // Commence le 30 juin 22:00, finit le 1er juillet 06:00 : 2 h normales, 6 h fériées.
        $this->assertSame(2000 + 7800, $this->cout($this->shift('2027-06-30', '22:00', '06:00')));
        // Un jour non férié n'est pas touché.
        $this->assertSame(8000, $this->cout($this->shift('2027-07-02', '09:00', '17:00')));
    }

    public function test_nuit_et_ferie_s_additionnent(): void
    {
        $this->taux(1000);
        $this->majorations(nuit: 125, ferie: 135, feries: ['2027-07-01']);

        // 23:00-00:00 : nuit seule (125 %) ; 00:00-01:00 : nuit et férié (100 + 25 + 35 = 160 %).
        $this->assertSame(1250 + 1600, $this->cout($this->shift('2027-06-30', '23:00', '01:00')));
    }

    public function test_un_coefficient_ferie_sans_jour_ferie_ne_change_rien(): void
    {
        $this->taux(1000);
        $this->majorations(ferie: 200);

        $this->assertSame(8000, $this->cout($this->shift('2027-07-01', '09:00', '17:00')));
    }

    public function test_les_majorations_sont_propres_a_l_organisation(): void
    {
        $this->majorations(nuit: 150);
        $autre = $this->organisation('beta', 'beta.example.test');
        tenancy()->initialize($autre);

        $this->assertSame(100, app(ReglagesCout::class)->lire()->nuitPourcent);
    }

    public function test_un_taux_par_type_paie_la_tranche_de_ce_type(): void
    {
        $this->taux(1000);
        $this->type('17:00', '22:00', 0, 1500);

        // 15:00-19:00 : 2 h au taux de base, 2 h dans la tranche du soir.
        $this->assertSame(2000 + 3000, $this->cout($this->shift('2027-06-14', '15:00', '19:00')));
    }

    public function test_le_taux_par_type_suit_l_historique_par_date_d_effet(): void
    {
        $this->taux(1000);
        $this->type('17:00', '22:00', 0, 1500, '2027-07-01');

        $this->assertSame(4000, $this->cout($this->shift('2027-06-30', '17:00', '21:00')));
        $this->assertSame(6000, $this->cout($this->shift('2027-07-01', '17:00', '21:00')));
    }

    public function test_une_tranche_sans_taux_propre_est_payee_au_taux_de_base(): void
    {
        $this->taux(1000);
        $this->type('17:00', '22:00', 0, null);

        $this->assertSame(4000, $this->cout($this->shift('2027-06-14', '17:00', '21:00')));
    }

    public function test_les_tranches_qui_se_chevauchent_ne_comptent_une_minute_qu_une_fois(): void
    {
        $this->taux(1000);
        $this->type('08:00', '12:00', 0, 2000);
        $this->type('10:00', '14:00', 1, 3000);

        // 10:00-12:00 appartient au type d'ordre 0 : 4 h à 2000 + 2 h à 3000 (12:00-14:00).
        $this->assertSame(8000 + 6000, $this->cout($this->shift('2027-06-14', '08:00', '14:00')));
    }

    public function test_une_tranche_qui_passe_minuit_couvre_le_petit_matin(): void
    {
        $this->taux(1000);
        $this->type('22:00', '06:00', 0, 1400);

        $this->assertSame(1400 * 2, $this->cout($this->shift('2027-06-14', '02:00', '04:00')));
    }

    public function test_le_taux_par_type_se_cumule_avec_les_majorations(): void
    {
        $this->taux(1000);
        $this->type('22:00', '06:00', 0, 1400);
        $this->majorations(nuit: 125);

        // 23:00-01:00 : 2 h à 1400 x 125 %.
        $this->assertSame(3500, $this->cout($this->shift('2027-06-14', '23:00', '01:00')));
    }

    public function test_une_minute_hors_tranche_sans_taux_de_base_rend_un_cout_inconnu(): void
    {
        $this->type('17:00', '22:00', 0, 1500);

        $this->assertNull($this->cout($this->shift('2027-06-14', '15:00', '19:00')));
        // Entièrement dans la tranche : tout est tarifé.
        $this->assertSame(3000, $this->cout($this->shift('2027-06-16', '17:00', '19:00')));
    }

    public function test_un_taux_ajuste_remplace_les_taux_mais_pas_les_majorations(): void
    {
        $this->taux(1000);
        $this->type('17:00', '22:00', 0, 1500);
        $this->majorations(nuit: 125);
        $shift = $this->shift('2027-06-14', '20:00', '23:00');
        app(AjustementsShift::class)->definir($this->proprio, $shift, 2000, null);

        // 2 h à 2000, 1 h de nuit à 2000 x 125 %.
        $this->assertSame(4000 + 2500, $this->cout($shift));
    }

    public function test_un_taux_ajuste_donne_un_cout_meme_sans_taux_de_base(): void
    {
        $shift = $this->shift('2027-06-14', '09:00', '11:00');
        $this->assertNull($this->cout($shift));

        app(AjustementsShift::class)->definir($this->proprio, $shift, 900, null);

        $this->assertSame(1800, $this->cout($shift));
    }

    public function test_des_minutes_ajustees_remplacent_la_duree_nette(): void
    {
        $this->taux(1000);
        $shift = $this->shift('2027-06-14', '09:00', '17:00', 60);

        app(AjustementsShift::class)->definir($this->proprio, $shift, null, 360);

        $this->assertSame(6000, $this->cout($shift));

        app(AjustementsShift::class)->definir($this->proprio, $shift, null, null);

        $this->assertSame(7000, $this->cout($shift));
    }

    public function test_l_ajustement_exige_salaries_manage_sur_le_magasin_et_est_journalise(): void
    {
        $this->taux(1000);
        $shift = $this->shift('2027-06-14', '09:00', '10:00');
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);

        try {
            app(AjustementsShift::class)->definir($manager, $shift, 5000, null);
            $this->fail('Un manager sans salaries.manage ne doit pas pouvoir ajuster.');
        } catch (AuthorizationException) {
            $this->assertNull($shift->fresh()->taux_ajuste);
        }

        app(AjustementsShift::class)->definir($this->proprio, $shift, 5000, 30);

        $this->assertSame(2500, $this->cout($shift));
        $log = ActivityLog::query()->where('action', Actions::SHIFT_COUT_AJUSTE)->firstOrFail();
        $this->assertSame($this->a->id, $log->store_id);
        $this->assertSame(5000, $log->meta['taux']);
    }

    public function test_un_ajustement_negatif_est_refuse(): void
    {
        $shift = $this->shift('2027-06-14', '09:00', '10:00');

        $this->expectException(InvalidArgumentException::class);
        app(AjustementsShift::class)->definir($this->proprio, $shift, -1, null);
    }

    public function test_definir_un_taux_par_type_exige_salaries_manage_et_n_ajoute_pas_de_doublon(): void
    {
        $type = $this->type('17:00', '22:00');
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $service = app(TauxHoraires::class);

        try {
            $service->definirPourType($manager, $this->employe, $this->a, $type, 1500, '2027-01-01');
            $this->fail('Refus attendu.');
        } catch (AuthorizationException) {
            $this->assertSame(0, TauxHoraireType::query()->count());
        }

        $service->definirPourType($this->proprio, $this->employe, $this->a, $type, 1500, '2027-01-01');
        $service->definirPourType($this->proprio, $this->employe, $this->a, $type, 1500, '2027-02-01');
        $service->definirPourType($this->proprio, $this->employe, $this->a, $type, 1600, '2027-03-01');

        $this->assertSame(2, TauxHoraireType::query()->count());
        $this->assertSame(0, TauxHoraire::query()->count());
    }

    public function test_les_reglages_exigent_salaries_manage_global_et_se_relisent(): void
    {
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);

        $this->expectException(AuthorizationException::class);
        try {
            app(ReglagesCout::class)->definir($manager, new Majorations(nuitPourcent: 125));
        } finally {
            $this->assertSame(100, app(ReglagesCout::class)->lire()->nuitPourcent);
        }
    }

    public function test_les_reglages_valides_se_relisent_et_sont_journalises(): void
    {
        app(ReglagesCout::class)->definir($this->proprio, new Majorations('21:30', '06:00', 130, 150, ['2027-07-01', '2027-01-01', '2027-07-01']));

        $lu = app(ReglagesCout::class)->lire();

        $this->assertSame(['21:30', '06:00', 130, 150, ['2027-01-01', '2027-07-01']], [$lu->nuitDebut, $lu->nuitFin, $lu->nuitPourcent, $lu->feriePourcent, $lu->feries]);
        $this->assertSame(1, ActivityLog::query()->where('action', Actions::REGLAGES_MODIFIES)->count());
    }

    public function test_des_majorations_invalides_sont_refusees(): void
    {
        foreach ([
            fn () => new Majorations(nuitDebut: '25:00'),
            fn () => new Majorations(nuitPourcent: 99),
            fn () => new Majorations(feriePourcent: 501),
            fn () => new Majorations(feries: ['2027-02-30']),
            fn () => new Majorations(feries: ['demain']),
        ] as $creer) {
            try {
                $creer();
                $this->fail('Une valeur invalide doit être refusée.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** Utilisateur dont le rôle `salaries.manage` est limité à un magasin. */
    private function gestionnaireDe(Store $store): User
    {
        $role = Role::query()->create(['nom' => 'Compta '.$store->id, 'slug' => 'compta-'.$store->id]);
        $role->definirPermissions(['salaries.manage', 'salaries.view']);
        $user = User::factory()->create();
        RoleAssignment::query()->create(['user_id' => $user->id, 'role_id' => $role->id, 'store_id' => $store->id]);
        Permissions::flush();

        return $user;
    }

    public function test_les_reglages_refusent_salaries_manage_limite_a_un_magasin(): void
    {
        $this->expectException(AuthorizationException::class);

        app(ReglagesCout::class)->definir($this->gestionnaireDe($this->a), new Majorations(nuitPourcent: 125));
    }

    public function test_l_ajustement_et_le_taux_par_type_refusent_salaries_manage_d_un_autre_magasin(): void
    {
        $autreMagasin = Store::factory()->create(['fuseau' => 'Asia/Tokyo']);
        $gestionnaireB = $this->gestionnaireDe($autreMagasin);
        $shift = $this->shift('2027-06-14', '09:00', '10:00');
        $type = $this->type('17:00', '22:00');

        foreach ([
            fn () => app(AjustementsShift::class)->definir($gestionnaireB, $shift, 5000, null),
            fn () => app(TauxHoraires::class)->definirPourType($gestionnaireB, $this->employe, $this->a, $type, 1500, '2027-01-01'),
        ] as $ecrire) {
            try {
                $ecrire();
                $this->fail('Refus attendu : salaries.manage porte sur un autre magasin.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertNull($shift->fresh()->taux_ajuste);
        $this->assertSame(0, TauxHoraireType::query()->count());
    }

    public function test_le_calcul_detaille_sans_regle_effective_egale_le_calcul_simple(): void
    {
        $this->taux(1234);
        // Un taux de type hors des heures du shift force le calcul détaillé sans qu'aucune règle ne change le résultat.
        $this->type('18:00', '20:00', 0, 9999);

        foreach ([['09:00', '17:00', 45], ['22:00', '06:00', 30], ['10:00', '10:07', 0]] as $i => [$debut, $fin, $pause]) {
            $shift = $this->shift('2027-06-'.(10 + 2 * $i), $debut, $fin, $pause);

            $this->assertSame(CoutShift::calculer(1234, $shift->duree_minutes), $this->cout($shift), "$debut-$fin pause $pause");
        }
    }

    public function test_les_ajustements_ne_sont_pas_serialises_avec_le_shift(): void
    {
        $shift = $this->shift('2027-06-14', '09:00', '10:00');
        app(AjustementsShift::class)->definir($this->proprio, $shift, 5000, 30);

        $this->assertArrayNotHasKey('taux_ajuste', $shift->fresh()->toArray());
        $this->assertArrayNotHasKey('minutes_ajustees', $shift->fresh()->toArray());
    }
}
