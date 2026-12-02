<?php

declare(strict_types=1);

namespace Tests\Feature\Planning;

use App\Http\Middleware\ResolveOrganization;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class PlanningMoisTest extends TenancyTestCase
{
    use GereRoles;

    private const HOTE = 'http://alpha.example.test';

    private Store $a;

    private Store $b;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        tenancy()->initialize($this->organisation('alpha', 'alpha.example.test'));

        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Europe/Paris', 'semaine_debut' => 1]);
        $this->b = Store::factory()->create(['nom' => 'Magasin B']);
        $this->ana = $this->employe('Ana', $this->a);

        $this->withoutMiddleware(ResolveOrganization::class);
        $this->actingAs($this->donnerRole(User::factory()->create(), 'manager', $this->a));
    }

    private function employe(string $nom, Store $store): User
    {
        $user = User::factory()->create(['nom' => $nom]);
        $user->stores()->attach($store->id);

        return $user;
    }

    private function shift(User $user, Store $store, string $date, string $debutUtc, string $finUtc, ?ShiftType $type = null): Shift
    {
        return Shift::factory()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'shift_type_id' => $type?->id,
            'date_locale' => $date,
            'debut_utc' => $date.' '.$debutUtc,
            'fin_utc' => $date.' '.$finUtc,
        ]);
    }

    public function test_le_mois_affiche_les_shifts_du_magasin_au_jour_local_de_leur_debut(): void
    {
        // 16 mars 2027, 09:00-17:00 locales (UTC+1) ; nuit du 20 au 21 mars.
        $this->shift($this->ana, $this->a, '2027-03-16', '08:00:00', '16:00:00');
        Shift::factory()->create([
            'store_id' => $this->a->id, 'user_id' => $this->employe('Nuit', $this->a)->id,
            'date_locale' => '2027-03-20', 'debut_utc' => '2027-03-20 21:00:00', 'fin_utc' => '2027-03-21 05:00:00',
        ]);
        $autre = $this->employe('Autre magasin', $this->b);
        $this->shift($autre, $this->b, '2027-03-16', '08:00:00', '16:00:00');

        $html = (string) $this->get(self::HOTE.'/planning/mois?date=2027-03-10')->assertOk()->getContent();

        $this->assertStringContainsString('09:00 Ana', $html);
        $this->assertStringContainsString('22:00 Nuit', $html);
        $this->assertStringNotContainsString('Autre magasin</span>', $html);
        $this->assertSame(1, substr_count($html, '22:00 Nuit'));
        // Mars 2027 : du lundi 1er mars au dimanche 4 avril (5 semaines).
        $this->assertSame(5, substr_count($html, '<tr>') - 1);
    }

    public function test_les_semaines_commencent_le_jour_du_magasin(): void
    {
        $this->a->update(['semaine_debut' => 7]);

        $html = (string) $this->get(self::HOTE.'/planning/mois?date=2027-03-10')->assertOk()->getContent();

        $this->assertLessThan(strpos($html, '>'.__('ui.weekday_1').'<'), strpos($html, '>'.__('ui.weekday_7').'<'));
        // Premier jour affiché : dimanche 28 février.
        $this->assertStringContainsString('date=2027-02-28', $html);
    }

    public function test_un_jour_tres_charge_est_resume_avec_un_lien_vers_la_vue_jour(): void
    {
        foreach (['E1', 'E2', 'E3', 'E4'] as $nom) {
            $this->shift($this->employe($nom, $this->a), $this->a, '2027-03-16', '08:00:00', '16:00:00');
        }

        $html = (string) $this->get(self::HOTE.'/planning/mois?date=2027-03-10')->assertOk()->getContent();

        $this->assertStringContainsString(__('planning.more', ['n' => 1]), $html);
        $this->assertStringContainsString('vue=jour', $html);
    }

    public function test_les_filtres_employe_et_type_s_appliquent(): void
    {
        $matin = ShiftType::factory()->create(['nom' => 'Matin']);
        $matin->magasins()->attach($this->a->id);
        $bob = $this->employe('Bob', $this->a);
        $this->shift($this->ana, $this->a, '2027-03-16', '08:00:00', '16:00:00', $matin);
        $this->shift($bob, $this->a, '2027-03-17', '08:00:00', '16:00:00');

        $parEmploye = (string) $this->get(self::HOTE.'/planning/mois?date=2027-03-10&employe='.$bob->id)->getContent();
        $this->assertStringContainsString('09:00 Bob', $parEmploye);
        $this->assertStringNotContainsString('09:00 Ana', $parEmploye);

        $parType = (string) $this->get(self::HOTE.'/planning/mois?date=2027-03-10&type='.$matin->id)->getContent();
        $this->assertStringContainsString('09:00 Ana', $parType);
        $this->assertStringNotContainsString('09:00 Bob', $parType);
    }

    public function test_il_n_y_a_pas_de_bouton_filtrer_mais_un_formulaire_instantane(): void
    {
        $html = (string) $this->get(self::HOTE.'/planning/mois')->assertOk()->getContent();

        $this->assertSame(1, preg_match('/<form[^>]*data-auto-submit.*?<\/form>/s', $html, $formulaire));
        $this->assertDoesNotMatchRegularExpression('/type="submit"|<button/', $formulaire[0]);
    }

    public function test_un_magasin_hors_perimetre_est_refuse_et_une_date_invalide_est_ignoree(): void
    {
        $this->get(self::HOTE.'/planning/mois?magasin='.$this->b->id)->assertForbidden();
        $this->get(self::HOTE.'/planning/mois?date=2027-02-30')->assertOk();
    }
}
