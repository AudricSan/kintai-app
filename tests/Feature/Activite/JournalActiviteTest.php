<?php

declare(strict_types=1);

namespace Tests\Feature\Activite;

use App\Activite\Actions;
use App\Activite\Journal;
use App\Exceptions\ActionRefusee;
use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Admin\JournalActivite;
use App\Livewire\Auth\Login;
use App\Livewire\Roles\Form as RoleForm;
use App\Livewire\Stores\Form as StoreForm;
use App\Livewire\Stores\Index as StoreIndex;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Onboarding\EtatOnboarding;
use App\Services\RoleAssigner;
use App\Services\Shifts\ShiftWriter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\AppelleApi;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Journal d'activité : écriture aux actions sensibles, écran, API, purge, isolation par organisation. */
final class JournalActiviteTest extends TenancyTestCase
{
    use AppelleApi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparerApi();
        tenancy()->initialize($this->alpha);
        // Hors sujet ici : on évite la redirection initiale vers l’assistant.
        (new EtatOnboarding)->ignorer();
        $this->withoutMiddleware(ResolveOrganization::class);
    }

    private function proprietaire(): User
    {
        return $this->donnerRole(User::factory()->create(), 'owner');
    }

    private function ligne(string $action, ?User $user = null, ?Store $store = null, ?string $date = null): ActivityLog
    {
        $ligne = ActivityLog::query()->create([
            'user_id' => $user?->id, 'action' => $action, 'store_id' => $store?->id, 'created_at' => $date ?? now(),
        ]);

        return $ligne;
    }

    // --- Écran et droits ---------------------------------------------------------------------------------

    public function test_l_ecran_est_interdit_hors_role_global_admin_activity(): void
    {
        $magasin = Store::factory()->create();

        $this->get(route('admin.activity'))->assertRedirect(route('login'));

        foreach ([
            $this->donnerRole(User::factory()->create(), 'employee'),
            $this->donnerRole(User::factory()->create(), 'manager', $magasin),
            $this->avecDroits(User::factory()->create(), ['admin.activity'], $magasin),
        ] as $utilisateur) {
            $this->actingAs($utilisateur)->get(route('admin.activity'))->assertForbidden();
        }

        $this->actingAs($this->proprietaire())->get(route('admin.activity'))->assertOk()->assertSee(__('activity.title'));
    }

    public function test_le_composant_refuse_un_utilisateur_sans_droit(): void
    {
        $this->actingAs($this->donnerRole(User::factory()->create(), 'manager'));

        Livewire::test(JournalActivite::class)->assertForbidden();
    }

    public function test_les_filtres_et_la_pagination(): void
    {
        $proprietaire = $this->proprietaire();
        $autre = User::factory()->create();
        $magasin = Store::factory()->create(['nom' => 'Paris']);

        $this->ligne(Actions::SHIFT_CREE, $proprietaire, $magasin, '2027-01-10 10:00:00');
        $this->ligne(Actions::CONNEXION, $autre, null, '2027-02-10 10:00:00');
        $this->ligne(Actions::CONNEXION, $proprietaire, null, '2027-03-10 10:00:00');

        $this->actingAs($proprietaire);
        $page = fn (array $filtres) => Livewire::test(JournalActivite::class)->set($filtres)->viewData('lignes');

        $this->assertCount(3, $page([]));
        $this->assertCount(2, $page(['action' => Actions::CONNEXION]));
        $this->assertCount(1, $page(['utilisateur' => (string) $autre->id]));
        $this->assertCount(1, $page(['magasin' => (string) $magasin->id]));
        $this->assertCount(2, $page(['du' => '2027-02-01']));
        $this->assertCount(2, $page(['au' => '2027-02-10']));
        $this->assertCount(1, $page(['du' => '2027-02-10', 'au' => '2027-02-10']));
        // Valeurs forgées : rien n'est filtré, rien n'est élargi.
        $this->assertCount(3, $page(['action' => 'nimporte.quoi', 'du' => 'pas-une-date', 'utilisateur' => '1 OR 1=1']));

        for ($i = 0; $i < 30; $i++) {
            $this->ligne(Actions::SHIFT_MODIFIE, $proprietaire);
        }

        $composant = Livewire::test(JournalActivite::class);
        $this->assertCount(25, $composant->viewData('lignes'));
        $composant->call('suivante');
        $this->assertCount(8, $composant->viewData('lignes'));
        $composant->call('suivante')->assertSet('page', 3);
        $this->assertSame(2, $composant->viewData('pageCourante'));
        $composant->set('action', Actions::CONNEXION)->assertSet('page', 1);
    }

    // --- Écriture aux actions ----------------------------------------------------------------------------

    public function test_connexion_et_echec_sans_l_identifiant_saisi(): void
    {
        $user = User::factory()->create(['email' => 'jean@example.test', 'password' => 'secret-123456']);

        Livewire::test(Login::class)->set('identifiant', 'jean@example.test')->set('password', 'mauvais-mdp-saisi')->call('login');

        $echec = ActivityLog::query()->where('action', Actions::CONNEXION_ECHEC)->firstOrFail();
        $this->assertNull($echec->user_id);
        $this->assertSame($user->id, $echec->sujet_id);
        $this->assertStringNotContainsString('mauvais-mdp-saisi', json_encode($echec->getAttributes(), JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('jean@example.test', json_encode($echec->getAttributes(), JSON_THROW_ON_ERROR));

        Livewire::test(Login::class)->set('identifiant', 'jean@example.test')->set('password', 'secret-123456')->call('login');

        $this->assertSame($user->id, ActivityLog::query()->where('action', Actions::CONNEXION)->firstOrFail()->user_id);
    }

    public function test_les_shifts_passent_par_le_writer_et_sont_journalises_sans_les_notes(): void
    {
        $magasin = Store::factory()->create();
        $manager = $this->donnerRole(User::factory()->create(), 'manager', $magasin);
        $employe = User::factory()->create();
        $employe->stores()->attach($magasin->id);

        $writer = fn (): ShiftWriter => app()->make(ShiftWriter::class);
        $shift = $writer()->create($manager, [
            'store_id' => $magasin->id, 'user_id' => $employe->id, 'date' => '2027-06-14',
            'heure_debut' => '09:00', 'heure_fin' => '17:00', 'notes' => 'note-privee',
        ]);
        $writer()->update($manager, $shift, [
            'store_id' => $magasin->id, 'user_id' => $employe->id, 'date' => '2027-06-14', 'heure_debut' => '10:00', 'heure_fin' => '17:00',
        ]);
        $writer()->delete($manager, Shift::query()->findOrFail($shift->id));

        $this->assertSame(
            [Actions::SHIFT_CREE, Actions::SHIFT_MODIFIE, Actions::SHIFT_SUPPRIME],
            ActivityLog::query()->orderBy('id')->pluck('action')->all(),
        );
        $ligne = ActivityLog::query()->orderBy('id')->firstOrFail();
        $this->assertSame($manager->id, $ligne->user_id);
        $this->assertSame($magasin->id, $ligne->store_id);
        $this->assertSame($shift->id, $ligne->sujet_id);
        $this->assertSame('shift', $ligne->sujet_type);
        $this->assertStringNotContainsString('note-privee', (string) DB::table('activity_logs')->pluck('meta')->implode(''));
    }

    public function test_un_shift_refuse_ne_laisse_aucune_ligne(): void
    {
        $magasin = Store::factory()->create();
        $employe = User::factory()->create();
        $employe->stores()->attach($magasin->id);

        try {
            app()->make(ShiftWriter::class)->create(User::factory()->create(), [
                'store_id' => $magasin->id, 'user_id' => $employe->id, 'date' => '2027-06-14', 'heure_debut' => '09:00', 'heure_fin' => '17:00',
            ]);
            $this->fail('Autorisation attendue.');
        } catch (AuthorizationException) {
            $this->assertSame(0, ActivityLog::query()->count());
        }
    }

    public function test_magasins_et_roles_sont_journalises(): void
    {
        $proprietaire = $this->proprietaire();
        $this->actingAs($proprietaire);

        Livewire::test(StoreForm::class)
            ->set('nom', 'Lyon')->set('code', 'LYO')->set('fuseau', 'Europe/Paris')->set('devise', 'EUR')
            ->call('enregistrer');
        $magasin = Store::query()->where('code', 'LYO')->firstOrFail();

        Livewire::test(StoreIndex::class)->call('supprimer', $magasin->id);

        Livewire::test(RoleForm::class)->set('nom', 'Chef')->set('slug', 'chef')->set('permissions', ['shifts.view'])->call('enregistrer');

        $this->assertSame(
            [Actions::MAGASIN_CREE, Actions::MAGASIN_SUPPRIME, Actions::ROLE_CREE],
            ActivityLog::query()->orderBy('id')->pluck('action')->all(),
        );
        $role = ActivityLog::query()->where('action', Actions::ROLE_CREE)->firstOrFail();
        $this->assertSame(['shifts.view'], $role->meta['ajoutees']);
        $this->assertSame($proprietaire->id, $role->user_id);
        // Magasin supprimé : l'historique reste (pas de clé étrangère).
        $this->assertSame($magasin->id, ActivityLog::query()->where('action', Actions::MAGASIN_SUPPRIME)->firstOrFail()->store_id);
    }

    public function test_attribution_de_role_seulement_si_elle_change_quelque_chose(): void
    {
        $proprietaire = $this->proprietaire();
        $cible = User::factory()->create();
        $role = Role::query()->where('slug', 'employee')->firstOrFail();
        $assigner = app(RoleAssigner::class);

        $assigner->attribuer($proprietaire, $cible, $role);
        $assigner->attribuer($proprietaire, $cible, $role);
        $assigner->retirer($proprietaire, $cible, $role);
        $assigner->retirer($proprietaire, $cible, $role);

        $this->assertSame([Actions::ROLE_ATTRIBUE, Actions::ROLE_RETIRE], ActivityLog::query()->orderBy('id')->pluck('action')->all());
    }

    public function test_un_refus_metier_ne_journalise_rien(): void
    {
        $proprietaire = $this->proprietaire();

        $this->expectException(ActionRefusee::class);

        try {
            app(RoleAssigner::class)->retirer($proprietaire, $proprietaire, Role::owner());
        } finally {
            $this->assertSame(0, ActivityLog::query()->count());
        }
    }

    public function test_les_metadonnees_ecartent_secrets_et_notes(): void
    {
        app(Journal::class)->enregistrer('x.test', null, null, null, [
            'mot_de_passe' => 'a', 'api_token' => 'b', 'notes' => 'c', 'ok' => 'visible', 'objet' => new \stdClass,
        ]);

        $this->assertSame(['ok' => 'visible'], ActivityLog::query()->firstOrFail()->meta);
    }

    // --- Isolation ---------------------------------------------------------------------------------------

    public function test_le_journal_est_propre_a_chaque_organisation(): void
    {
        config(['kintai.mode' => 'saas']);
        $beta = $this->organisation('beta', 'beta.example.test');
        $this->ligne(Actions::CONNEXION);

        $this->assertSame(0, $beta->run(fn () => ActivityLog::query()->count()));

        $beta->run(fn () => app(Journal::class)->enregistrer(Actions::CONNEXION, null));
        $this->assertSame(1, ActivityLog::query()->count());
        $this->assertSame(1, $beta->run(fn () => ActivityLog::query()->count()));
    }

    // --- Purge -------------------------------------------------------------------------------------------

    public function test_la_purge_visite_chaque_organisation_et_respecte_la_retention(): void
    {
        config(['kintai.mode' => 'saas']);
        $beta = $this->organisation('beta', 'beta.example.test');
        $creer = function (): void {
            ActivityLog::query()->create(['action' => 'x.vieux', 'created_at' => now()->subDays(400)]);
            ActivityLog::query()->create(['action' => 'x.recent', 'created_at' => now()->subDays(10)]);
        };
        $this->alpha->run($creer);
        $beta->run($creer);
        tenancy()->end();

        config(['kintai.activite.retention_jours' => 365]);
        $this->assertSame(0, Artisan::call('kintai:activite:purger'));

        foreach ([$this->alpha, $beta] as $organisation) {
            $actions = $organisation->run(fn () => ActivityLog::query()->orderBy('id')->pluck('action')->all());
            $this->assertSame(['x.recent', Actions::JOURNAL_PURGE], $actions, $organisation->slug);
        }
    }

    public function test_une_retention_a_zero_conserve_tout(): void
    {
        ActivityLog::query()->create(['action' => 'x.vieux', 'created_at' => now()->subDays(4000)]);
        tenancy()->end();

        config(['kintai.activite.retention_jours' => 0]);
        Artisan::call('kintai:activite:purger');

        $this->assertSame(1, $this->alpha->run(fn () => ActivityLog::query()->count()));

        Artisan::call('kintai:activite:purger', ['--jours' => 30]);
        $this->assertSame(1, $this->alpha->run(fn () => ActivityLog::query()->where('action', 'x.vieux')->count() + 1));
        $this->assertSame(0, $this->alpha->run(fn () => ActivityLog::query()->where('action', 'x.vieux')->count()));
    }

    // --- Permission --------------------------------------------------------------------------------------

    public function test_la_migration_accorde_la_cle_au_proprietaire_et_est_idempotente(): void
    {
        DB::table('role_permissions')->where('cle', 'admin.activity')->delete();

        $migration = require database_path('migrations/tenant/2026_12_10_000200_grant_activity_permission_to_owner.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, DB::table('role_permissions')->where('role_id', Role::owner()->id)->where('cle', 'admin.activity')->count());
        $this->assertSame(0, DB::table('role_permissions')->where('cle', 'admin.activity')->where('role_id', '!=', Role::owner()->id)->count());
    }
}
