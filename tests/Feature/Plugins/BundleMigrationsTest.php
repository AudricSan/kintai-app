<?php

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Plugins\BundleActivator;
use App\Plugins\BundleLoader;
use App\Plugins\Etat;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ChargeBundles;
use Tests\Feature\Tenancy\TenancyTestCase;

final class BundleMigrationsTest extends TenancyTestCase
{
    use ChargeBundles;

    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
    }

    private function aLaTable(Organization $organisation, string $table): bool
    {
        return $organisation->run(fn (): bool => Schema::hasTable($table));
    }

    public function test_activer_cree_les_tables_du_bundle_dans_l_organisation_seulement(): void
    {
        $this->chargerExemple();

        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');

        $this->assertTrue($this->aLaTable($this->alpha, 'exemple_notes'));
        $this->assertFalse($this->aLaTable($this->beta, 'exemple_notes'));
    }

    public function test_l_ecouteur_et_le_widget_d_exemple_utilisent_la_base_de_l_organisation(): void
    {
        $this->chargerExemple();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');

        $this->alpha->run(function (): void {
            Event::dispatch(new Login('web', User::factory()->create(['nom' => 'Alice']), false));
            $this->assertSame(['Connexion de Alice'], DB::table('exemple_notes')->pluck('texte')->all());
        });

        // Beta n'a ni la table ni l'activation : l'événement ne touche à rien (sinon : table absente).
        $this->beta->run(fn () => Event::dispatch(new Login('web', User::factory()->create(), false)));
        $this->assertFalse($this->aLaTable($this->beta, 'exemple_notes'));
    }

    public function test_un_nom_de_migration_sans_le_slug_met_le_bundle_en_erreur(): void
    {
        $this->autoriser('mig-nu');
        $dossier = $this->creerBundle('mig-nu', corps: "public function migrations(): ?string { return 'migrations'; }");
        File::ensureDirectoryExists($dossier.'/migrations');
        File::put($dossier.'/migrations/2026_12_03_000100_create_things_table.php', '<?php return null;');

        $resultat = $this->app->make(BundleLoader::class)->chargerUn($dossier);

        $this->assertSame(Etat::EnErreur, $resultat->etat);
        $this->assertStringContainsString('mig_nu', (string) $resultat->raison);
    }

    public function test_kintai_tenants_migrate_rattrape_les_bundles_actifs_en_retard(): void
    {
        $this->chargerExemple();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');

        // Alpha « en retard » : la table du bundle et sa trace de migration ont disparu.
        $this->alpha->run(function (): void {
            Schema::drop('exemple_notes');
            DB::table('migrations')->where('migration', 'like', '%exemple%')->delete();
        });
        $this->assertFalse($this->aLaTable($this->alpha, 'exemple_notes'));

        $this->artisan('kintai:tenants:migrate')->assertExitCode(0);

        $this->assertTrue($this->aLaTable($this->alpha, 'exemple_notes'));
        $this->assertFalse($this->aLaTable($this->beta, 'exemple_notes'));
    }

    public function test_kintai_tenants_migrate_donne_au_proprietaire_les_cles_ajoutees_par_une_mise_a_jour(): void
    {
        $this->chargerExemple();
        $this->app->make(BundleActivator::class)->activer($this->alpha, 'exemple');

        // Comme si la version précédente du bundle n'avait pas la clé « manage ».
        $this->alpha->run(fn () => DB::table('role_permissions')->where('cle', 'exemple.manage')->delete());

        $this->artisan('kintai:tenants:migrate')->assertExitCode(0);

        $this->alpha->run(fn () => $this->assertContains('exemple.manage', Role::owner()->permissions()));
    }

    public function test_un_echec_de_migration_de_bundle_est_visible_et_ne_bloque_ni_le_noyau_ni_les_autres(): void
    {
        $this->autoriser('mig-casse');
        $dossier = $this->creerBundle('mig-casse', corps: "public function migrations(): ?string { return 'migrations'; }");
        File::ensureDirectoryExists($dossier.'/migrations');
        File::put(
            $dossier.'/migrations/2026_12_03_000100_mig_casse_boom.php',
            "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        throw new RuntimeException('boum de migration');\n    }\n};\n",
        );
        $this->assertSame(Etat::Charge, $this->app->make(BundleLoader::class)->chargerUn($dossier)->etat);

        // Alpha active le bundle (ligne posée à la main : l'activateur refuserait) et retarde son schéma noyau.
        $this->alpha->run(function (): void {
            DB::table('bundle_activations')->insert(['slug' => 'mig-casse', 'actif' => true, 'created_at' => now(), 'updated_at' => now()]);
            Schema::drop('settings');
            DB::table('migrations')->where('migration', 'like', '%settings%')->delete();
        });
        $this->beta->run(function (): void {
            Schema::drop('settings');
            DB::table('migrations')->where('migration', 'like', '%settings%')->delete();
        });

        $this->artisan('kintai:tenants:migrate')
            ->expectsOutputToContain('ÉCHEC')
            ->expectsOutputToContain('2 organisation(s), 1 échec(s).')
            ->assertExitCode(1);

        // Le noyau d'alpha est migré malgré l'échec du bundle, et beta aussi.
        $this->assertTrue($this->aLaTable($this->alpha, 'settings'));
        $this->assertTrue($this->aLaTable($this->beta, 'settings'));
    }

    public function test_l_activation_d_un_bundle_dont_la_migration_echoue_n_active_rien(): void
    {
        $this->autoriser('mig-casse2');
        $dossier = $this->creerBundle('mig-casse2', corps: "public function migrations(): ?string { return 'migrations'; }");
        File::ensureDirectoryExists($dossier.'/migrations');
        File::put($dossier.'/migrations/2026_12_03_000100_mig_casse2_boom.php', "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        throw new RuntimeException('boum');\n    }\n};\n");
        $this->app->make(BundleLoader::class)->chargerUn($dossier);

        try {
            $this->app->make(BundleActivator::class)->activer($this->alpha, 'mig-casse2');
            $this->fail('L\'activation aurait dû échouer.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('mig-casse2', $e->getMessage());
        }

        $this->alpha->run(fn () => $this->assertSame(0, DB::table('bundle_activations')->count()));
    }
}
