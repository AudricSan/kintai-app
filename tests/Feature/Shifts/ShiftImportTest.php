<?php

declare(strict_types=1);

namespace Tests\Feature\Shifts;

use App\Activite\Actions;
use App\Auth\Permissions;
use App\Http\Middleware\ResolveOrganization;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Shift;
use App\Models\ShiftImportAlias;
use App\Models\ShiftType;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\Import\ImportedFileStore;
use App\Services\Shifts\ShiftWriter;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Import Excel de shifts. Les classeurs sont fabriqués ici avec des noms inventés : aucun fichier réel. */
final class ShiftImportTest extends TenancyTestCase
{
    use GereRoles;

    private const HOTE = 'http://alpha.example.test';

    private Organization $alpha;

    private Store $a;

    private Store $b;

    private User $manager;

    private User $tanaka;

    private User $suzuki;

    /** @var list<string> */
    private array $fichiers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);

        $this->a = Store::factory()->create(['nom' => 'Magasin A', 'fuseau' => 'Europe/Paris']);
        $this->b = Store::factory()->create(['nom' => 'Magasin B', 'fuseau' => 'Europe/Paris']);
        $this->manager = $this->donnerRole(User::factory()->create(), 'manager', $this->a);
        $this->tanaka = User::factory()->create(['nom' => 'Tanaka']);
        $this->tanaka->stores()->attach($this->a->id);
        $this->suzuki = User::factory()->create(['nom' => 'Suzuki']);
        $this->suzuki->stores()->attach($this->a->id);

        $this->withoutMiddleware(ResolveOrganization::class);
        $this->actingAs($this->manager);
    }

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int, 3: int}>  $plages  [nom, jour, colonne début (4 = 06:00), colonne fin incluse]
     */
    private function classeur(array $plages, string $nom = '2027年03月.xlsx'): UploadedFile
    {
        $livre = new Spreadsheet;
        $feuille = $livre->getActiveSheet();
        $feuille->setTitle('2703');
        $bloc = 0;
        $couleurs = ['FFFF0000', 'FF0000FF', 'FF00AA00'];

        foreach ($plages as $i => [$employe, $jour, $de, $a]) {
            // Un bloc de 9 lignes par jour ; une ligne de shift par plage, couleur propre à la ligne.
            $ligneBase = ($bloc = $i) * 9;
            $feuille->setCellValue([1, $ligneBase + 3], $jour);
            for ($c = $de; $c <= $a; $c++) {
                $feuille->getStyle(Coordinate::stringFromColumnIndex($c).($ligneBase + 2))
                    ->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($couleurs[$i % 3]);
            }
            $feuille->setCellValue([$de, $ligneBase + 2], $employe);
        }

        $chemin = sys_get_temp_dir().DIRECTORY_SEPARATOR.'import-'.bin2hex(random_bytes(6)).'.xlsx';
        (new Xlsx($livre))->save($chemin);
        $this->fichiers[] = $chemin;

        return new UploadedFile($chemin, $nom, null, null, true);
    }

    /** @return TestResponse<Response> */
    private function envoyer(UploadedFile $fichier, ?Store $magasin = null): TestResponse
    {
        return $this->post(self::HOTE.'/shifts/importer', ['magasin' => ($magasin ?? $this->a)->id, 'fichier' => $fichier]);
    }

    /**
     * D..S = 06:00-14:00.
     *
     * @return array{0: string, 1: int, 2: int, 3: int}
     */
    private function standard(string $nom = 'Tanaka', int $jour = 1): array
    {
        return [$nom, $jour, 4, 19];
    }

    public function test_la_permission_est_donnee_au_manager_et_pas_a_l_employe(): void
    {
        $this->get(self::HOTE.'/shifts/importer')->assertOk();

        $employe = $this->donnerRole(User::factory()->create(), 'employee');
        $this->actingAs($employe);
        $this->get(self::HOTE.'/shifts/importer')->assertForbidden();
        $this->envoyer($this->classeur([$this->standard()]))->assertForbidden();
        $this->post(self::HOTE.'/shifts/importer/confirmer')->assertForbidden();
        $this->get(self::HOTE.'/shifts/importer/apercu')->assertForbidden();
    }

    public function test_le_lien_n_apparait_qu_avec_la_permission(): void
    {
        $this->get(self::HOTE.'/shifts')->assertSee(route('shifts.import.form', [], false));

        $role = Role::query()->create(['nom' => 'Sans import', 'slug' => 'sans-import']);
        foreach (['shifts.view', 'shifts.create', 'shifts.update'] as $cle) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'cle' => $cle]);
        }
        $autre = $this->donnerRole(User::factory()->create(), 'sans-import');
        $this->actingAs($autre);

        $this->get(self::HOTE.'/shifts')->assertOk()->assertDontSee('/shifts/importer');
        $this->get(self::HOTE.'/shifts/importer')->assertForbidden();
    }

    public function test_un_magasin_hors_perimetre_est_refuse(): void
    {
        $this->envoyer($this->classeur([$this->standard()]), $this->b)->assertForbidden();
        $this->assertSame([], Storage::disk('local')->files(ImportedFileStore::DIRECTORY));
    }

    public function test_l_apercu_n_ecrit_rien(): void
    {
        $this->envoyer($this->classeur([$this->standard(), $this->standard('Inconnu', 2)]))->assertRedirect(self::HOTE.'/shifts/importer/apercu');

        $this->get(self::HOTE.'/shifts/importer/apercu')
            ->assertOk()
            ->assertSee('Tanaka')
            ->assertSee(__('shifts_import.status_ok'))
            ->assertSee(__('shifts_import.status_unknown_employee'));

        $this->assertSame(0, Shift::query()->count());
        $this->assertSame(0, ShiftImportAlias::query()->count());
    }

    public function test_la_confirmation_ecrit_par_le_writer_en_utc_et_donne_le_rapport(): void
    {
        $type = ShiftType::factory()->create(['heure_debut' => '06:00', 'heure_fin' => '14:00', 'pause_minutes' => 30]);
        $type->magasins()->attach($this->a->id);

        $this->envoyer($this->classeur([$this->standard()]));
        $this->get(self::HOTE.'/shifts/importer/apercu')->assertOk();

        $reponse = $this->post(self::HOTE.'/shifts/importer/confirmer')->assertOk();
        $reponse->assertSee(__('shifts_import.report_created', ['count' => 1]));

        $shift = Shift::query()->sole();
        $this->assertSame([$this->a->id, $this->tanaka->id, $this->manager->id, '2027-03-01', $type->id], [
            $shift->store_id, $shift->user_id, $shift->created_by, $shift->date_locale, $shift->shift_type_id,
        ]);
        // 1er mars 2027 : UTC+1 à Paris, 06:00 locale = 05:00 UTC.
        $this->assertSame(['2027-03-01 05:00', '2027-03-01 13:00'], [$shift->debutUtc()->format('Y-m-d H:i'), $shift->finUtc()->format('Y-m-d H:i')]);
        $this->assertSame(450, $shift->duree_minutes);

        // Journal d'activité : une ligne de synthèse, décomptes seulement, aucun nom.
        $journal = ActivityLog::query()->where('action', Actions::IMPORT_TERMINE)->sole();
        $this->assertSame([$this->manager->id, $this->a->id], [$journal->user_id, $journal->store_id]);
        $this->assertSame(['crees' => 1, 'reaffectes' => 0, 'ignores' => 0], $journal->meta);

        // Le fichier est effacé et la confirmation ne se rejoue pas.
        $this->assertSame([], Storage::disk('local')->files(ImportedFileStore::DIRECTORY));
        $this->post(self::HOTE.'/shifts/importer/confirmer')->assertRedirect(self::HOTE.'/shifts/importer');
        $this->assertSame(1, Shift::query()->count());
    }

    public function test_import_partiel_avec_rapport_sans_aucune_suppression(): void
    {
        // Existant : Tanaka le 1er (06:00-14:00, identique), Suzuki le 2 de 08:00 à 16:00 (conflit avec 06:00-14:00).
        $writer = app(ShiftWriter::class);
        $identique = $writer->create($this->manager, ['store_id' => $this->a->id, 'user_id' => $this->tanaka->id, 'date' => '2027-03-01', 'heure_debut' => '06:00', 'heure_fin' => '14:00']);
        $existant = $writer->create($this->manager, ['store_id' => $this->a->id, 'user_id' => $this->suzuki->id, 'date' => '2027-03-02', 'heure_debut' => '08:00', 'heure_fin' => '16:00']);

        $this->envoyer($this->classeur([
            $this->standard('Tanaka', 1),   // doublon
            $this->standard('Suzuki', 2),   // conflit
            $this->standard('Inconnu', 3),  // employé inconnu
            $this->standard('Suzuki', 4),   // ok
        ]));

        $this->get(self::HOTE.'/shifts/importer/apercu')->assertOk()
            ->assertSee(__('shifts_import.status_duplicate'))
            ->assertSee(__('shifts_import.status_conflict'))
            ->assertSee(__('shifts_import.status_unknown_employee'));

        $this->post(self::HOTE.'/shifts/importer/confirmer')->assertOk()
            ->assertSee(__('shifts_import.report_created', ['count' => 1]))
            ->assertSee(__('shifts_import.report_skipped', ['count' => 3]));

        $this->assertSame(3, Shift::query()->count());
        $this->assertNotNull(Shift::query()->find($identique->id));
        $this->assertNotNull(Shift::query()->find($existant->id));
        $this->assertSame(1, Shift::query()->where('date_locale', '2027-03-04')->where('user_id', $this->suzuki->id)->count());
    }

    public function test_chevauchement_dans_le_fichier(): void
    {
        $this->envoyer($this->classeur([['Tanaka', 1, 4, 19], ['Tanaka', 1, 12, 27]]));

        $this->get(self::HOTE.'/shifts/importer/apercu')->assertOk()->assertSee(__('shifts_import.status_overlap'));
        $this->post(self::HOTE.'/shifts/importer/confirmer')->assertOk();

        $this->assertSame(1, Shift::query()->count());
    }

    public function test_alias_pour_un_nom_inconnu(): void
    {
        $this->envoyer($this->classeur([$this->standard('田中')]));
        $this->get(self::HOTE.'/shifts/importer/apercu')->assertOk()->assertSee(__('shifts_import.aliases_title'));

        $employeB = User::factory()->create(['nom' => 'Autre']);
        $employeB->stores()->attach($this->b->id);
        $inactif = User::factory()->create(['nom' => 'Inactif', 'actif' => false]);
        $inactif->stores()->attach($this->a->id);

        $empreinte = sha1('田中');
        // Employé d'un autre magasin ou inactif : refusé, aucun alias.
        $this->post(self::HOTE.'/shifts/importer/alias', ['alias' => [$empreinte => $employeB->id]])->assertRedirect();
        $this->post(self::HOTE.'/shifts/importer/alias', ['alias' => [$empreinte => $inactif->id]])->assertRedirect();
        $this->assertSame(0, ShiftImportAlias::query()->count());

        $this->post(self::HOTE.'/shifts/importer/alias', ['alias' => [$empreinte => $this->suzuki->id]])->assertRedirect();
        $alias = ShiftImportAlias::query()->sole();
        $this->assertSame([$this->a->id, $this->suzuki->id], [$alias->store_id, $alias->user_id]);

        $this->get(self::HOTE.'/shifts/importer/apercu')->assertOk()->assertDontSee(__('shifts_import.aliases_title'));
        $this->post(self::HOTE.'/shifts/importer/confirmer')->assertOk();
        $this->assertSame($this->suzuki->id, Shift::query()->sole()->user_id);
    }

    public function test_un_shift_d_un_employe_desactive_est_reaffecte_au_nouvel_employe(): void
    {
        $ancien = User::factory()->create(['nom' => 'Tanaka', 'actif' => false]);
        $ancien->stores()->attach($this->a->id);
        $this->tanaka->update(['nom' => 'Tanaka (nouveau)']);
        $nouveau = User::factory()->create(['nom' => 'Tanaka']);
        $nouveau->stores()->attach($this->a->id);
        // Le premier Tanaka (actif) est renommé : seul « nouveau » porte le nom exact.
        $type = ShiftType::factory()->create(['heure_debut' => '06:00', 'heure_fin' => '14:00', 'pause_minutes' => 0]);
        $type->magasins()->attach($this->a->id);
        $orphelin = Shift::factory()->create([
            'store_id' => $this->a->id, 'user_id' => $ancien->id, 'shift_type_id' => $type->id,
            'debut_utc' => '2027-03-01 05:00:00', 'fin_utc' => '2027-03-01 13:00:00', 'date_locale' => '2027-03-01',
            'pause_minutes' => 20, 'duree_minutes' => 460, 'notes' => 'à garder',
        ]);

        $this->envoyer($this->classeur([$this->standard()]));
        $this->get(self::HOTE.'/shifts/importer/apercu')->assertOk()->assertSee(__('shifts_import.status_reassign'));
        $this->assertSame($ancien->id, $orphelin->fresh()->user_id);

        $this->post(self::HOTE.'/shifts/importer/confirmer')->assertOk()
            ->assertSee(__('shifts_import.report_reassigned', ['count' => 1]));

        $this->assertSame(1, Shift::query()->count());
        $apres = $orphelin->fresh();
        $this->assertSame([$nouveau->id, 20, 'à garder'], [$apres->user_id, $apres->pause_minutes, $apres->notes]);
    }

    public function test_une_erreur_du_writer_sur_une_ligne_n_arrete_pas_les_autres(): void
    {
        // Le type de 06:00-14:00 a une pause de 10 h : le writer refuse cette ligne (pause >= durée), pas l'autre.
        $type = ShiftType::factory()->create(['heure_debut' => '06:00', 'heure_fin' => '14:00', 'pause_minutes' => 600]);
        $type->magasins()->attach($this->a->id);

        $this->envoyer($this->classeur([$this->standard('Tanaka', 1), ['Suzuki', 2, 8, 15]]));

        $this->post(self::HOTE.'/shifts/importer/confirmer')->assertOk()
            ->assertSee(__('shifts_import.report_created', ['count' => 1]))
            ->assertSee(__('shifts.error_break'));

        $this->assertSame([$this->suzuki->id], Shift::query()->pluck('user_id')->all());
    }

    public function test_fichiers_invalides(): void
    {
        $this->envoyer($this->classeur([$this->standard()], 'planning.xlsx'))->assertSessionHasErrors('fichier');

        $texte = tempnam(sys_get_temp_dir(), 'imp');
        $this->fichiers[] = $texte;
        file_put_contents($texte, 'pas un classeur');
        $this->envoyer(new UploadedFile($texte, '2027年03月.xlsx', null, null, true))->assertSessionHasErrors('fichier');
        $this->envoyer(new UploadedFile($texte, '2027年03月.csv', null, null, true))->assertSessionHasErrors('fichier');

        $this->post(self::HOTE.'/shifts/importer', ['magasin' => $this->a->id])->assertSessionHasErrors('fichier');
        $this->assertSame([], Storage::disk('local')->files(ImportedFileStore::DIRECTORY));
        $this->assertSame(0, Shift::query()->count());
    }

    public function test_les_fichiers_expires_sont_purges(): void
    {
        $disque = Storage::disk('local');
        $disque->put(ImportedFileStore::DIRECTORY.'/vieux.xlsx', 'x');
        touch($disque->path(ImportedFileStore::DIRECTORY.'/vieux.xlsx'), time() - 2 * ImportedFileStore::LIFETIME_SECONDS);

        $this->envoyer($this->classeur([$this->standard()]));

        $this->assertFalse($disque->exists(ImportedFileStore::DIRECTORY.'/vieux.xlsx'));
        $this->assertCount(1, $disque->files(ImportedFileStore::DIRECTORY));
    }

    public function test_la_confirmation_est_refusee_si_le_droit_est_retire_apres_l_envoi(): void
    {
        $this->envoyer($this->classeur([$this->standard()]));
        RoleAssignment::query()->where('user_id', $this->manager->id)->delete();
        Permissions::flush();

        $this->post(self::HOTE.'/shifts/importer/confirmer')->assertForbidden();
        $this->assertSame(0, Shift::query()->count());
    }
}
