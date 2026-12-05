<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Admin\SauvegardesEcran;
use App\Models\Organization;
use App\Models\Store;
use App\Models\User;
use App\Onboarding\EtatOnboarding;
use App\Sauvegardes\Sauvegardes;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;
use ZipArchive;

/** Sauvegardes : archive (bases + fichiers), rétention, commande, endpoint cron, écran et téléchargement. */
final class SauvegardesTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;

    private Organization $alpha;

    private string $dossierSauvegardes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dossierSauvegardes = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kintai-backups-'.uniqid('', true);
        config(['kintai.sauvegardes.dossier' => $this->dossierSauvegardes, 'kintai.sauvegardes.conserver' => 2]);
        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->alpha->run(fn () => Storage::disk('local')->put('documents/notes.txt', 'contenu alpha'));
    }

    protected function tearDown(): void
    {
        tenancy()->end();
        File::deleteDirectory($this->dossierSauvegardes);

        parent::tearDown();
    }

    /** @return list<string> */
    private function entrees(string $archive): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($archive));
        $noms = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $noms[] = (string) $zip->getNameIndex($i);
        }

        $zip->close();

        return $noms;
    }

    /** Une seconde de décalage entre deux archives (le nom porte l'heure). */
    private function archiveSuivante(Sauvegardes $service): string
    {
        $chemin = $service->creer();
        // Renomme dans le passé pour garder des noms distincts sans dormir.
        $nouveau = $this->dossierSauvegardes.DIRECTORY_SEPARATOR.'kintai-'.date('Ymd', time() - 86400 * random_int(1, 9000)).'-'.date('His').'.zip';
        rename($chemin, $nouveau);

        return $nouveau;
    }

    public function test_l_archive_contient_les_bases_les_fichiers_et_un_manifeste(): void
    {
        $archive = app(Sauvegardes::class)->creer();

        $this->assertMatchesRegularExpression(Sauvegardes::MOTIF_NOM, basename($archive));
        $entrees = $this->entrees($archive);
        $this->assertContains('kintai-sauvegarde.json', $entrees);
        $this->assertContains('fichiers/'.$this->alpha->getTenantKey().'/prive/documents/notes.txt', $entrees);
        $this->assertNotEmpty(array_filter($entrees, fn (string $e): bool => str_starts_with($e, 'bases/')));

        $zip = new ZipArchive;
        $zip->open($archive);
        $this->assertSame('contenu alpha', $zip->getFromName('fichiers/'.$this->alpha->getTenantKey().'/prive/documents/notes.txt'));
        $zip->close();
        // Aucun reste de travail dans le dossier.
        $this->assertSame([], glob($this->dossierSauvegardes.DIRECTORY_SEPARATOR.'.tmp-*') ?: []);
    }

    public function test_la_retention_garde_les_plus_recentes(): void
    {
        $service = app(Sauvegardes::class);
        $this->archiveSuivante($service);
        $this->archiveSuivante($service);
        $this->archiveSuivante($service);
        $recente = basename($service->creer());

        $noms = array_column($service->liste(), 'nom');
        $this->assertCount(2, $noms);
        $this->assertContains($recente, $noms);
    }

    public function test_le_nom_d_une_archive_est_filtre(): void
    {
        $service = app(Sauvegardes::class);
        $nom = basename($service->creer());

        $this->assertNotNull($service->chemin($nom));
        foreach (['../.env', '..\\.env', 'kintai-20260101-000000.zip/../../.env', 'autre.zip', "{$nom}\0", ''] as $invalide) {
            $this->assertNull($service->chemin($invalide), $invalide);
            $this->assertFalse($service->supprimer($invalide));
        }
        $this->assertTrue($service->supprimer($nom));
    }

    public function test_la_commande_cree_l_archive(): void
    {
        $this->assertSame(0, Artisan::call('kintai:backup'));
        $this->assertCount(1, app(Sauvegardes::class)->liste());
    }

    public function test_l_endpoint_cron_n_existe_pas_sans_jeton_regle(): void
    {
        config(['kintai.cron.token' => '']);

        $this->postJson('/api/cron/sauvegarde', [], ['Authorization' => 'Bearer x'])->assertNotFound();
    }

    public function test_l_endpoint_cron_exige_le_bon_jeton_en_bearer(): void
    {
        config(['kintai.cron.token' => 'jeton-de-test-cron']);

        $this->postJson('/api/cron/sauvegarde')->assertUnauthorized();
        $this->postJson('/api/cron/sauvegarde', [], ['Authorization' => 'Bearer mauvais'])->assertUnauthorized();
        // Jamais dans l'URL ni dans le corps.
        $this->postJson('/api/cron/sauvegarde?token=jeton-de-test-cron', ['token' => 'jeton-de-test-cron'])->assertUnauthorized();
        $this->assertSame([], app(Sauvegardes::class)->liste());

        $this->postJson('/api/cron/sauvegarde', [], ['Authorization' => 'Bearer jeton-de-test-cron'])->assertOk()->assertJsonPath('ok', true);
        $this->assertCount(1, app(Sauvegardes::class)->liste());
    }

    public function test_l_ecran_et_le_telechargement_sont_reserves_au_proprietaire_en_auto_heberge(): void
    {
        config(['kintai.mode' => 'selfhosted']);
        $nom = basename(app(Sauvegardes::class)->creer());
        tenancy()->initialize($this->alpha);
        $this->withoutMiddleware(ResolveOrganization::class);
        (new EtatOnboarding)->ignorer();
        $proprietaire = $this->donnerRole(User::factory()->create(), 'owner');
        $manager = $this->donnerRole(User::factory()->create(), 'manager', Store::factory()->create());

        $this->get(route('admin.backups'))->assertRedirect(route('login'));
        $this->get(route('admin.backups.download', $nom))->assertRedirect(route('login'));

        $this->actingAs($manager);
        $this->get(route('admin.backups'))->assertForbidden();
        $this->get(route('admin.backups.download', $nom))->assertForbidden();

        $this->actingAs($proprietaire);
        $this->get(route('admin.backups'))->assertOk()->assertSee($nom);
        $this->get(route('admin.backups.download', $nom))->assertOk()->assertDownload($nom);
        $this->get(route('admin.backups.download', 'kintai-20200101-000000.zip'))->assertNotFound();
        $this->get(route('admin.backups.download', '..%2F.env'))->assertNotFound();
    }

    public function test_en_saas_l_ecran_et_le_telechargement_repondent_404(): void
    {
        // Mode saas (défaut des tests de tenancy) : l'archive contient les données de toutes les organisations.
        $nom = basename(app(Sauvegardes::class)->creer());
        tenancy()->initialize($this->alpha);
        $this->withoutMiddleware(ResolveOrganization::class);
        (new EtatOnboarding)->ignorer();
        $this->actingAs($this->donnerRole(User::factory()->create(), 'owner'));

        $this->get(route('admin.backups'))->assertNotFound();
        $this->get(route('admin.backups.download', $nom))->assertNotFound();
        $this->get(route('admin.home'))->assertOk()->assertDontSee(route('admin.backups'), false);
    }

    public function test_l_ecran_lance_supprime_et_revérifie_les_droits(): void
    {
        config(['kintai.mode' => 'selfhosted']);
        tenancy()->initialize($this->alpha);
        $this->withoutMiddleware(ResolveOrganization::class);
        (new EtatOnboarding)->ignorer();
        $this->actingAs($this->donnerRole(User::factory()->create(), 'owner'));
        $service = app(Sauvegardes::class);

        $composant = Livewire::test(SauvegardesEcran::class)->call('sauvegarder')->assertSet('erreur', false);
        $this->assertCount(1, $service->liste());
        $this->assertContains('fichiers/'.$this->alpha->getTenantKey().'/prive/documents/notes.txt', $this->entrees((string) $service->chemin($service->liste()[0]['nom'])));

        $composant->call('supprimer', '../.env')->assertSet('erreur', true);
        $composant->call('supprimer', $service->liste()[0]['nom'])->assertSet('erreur', false);
        $this->assertSame([], $service->liste());

        $this->actingAs($this->donnerRole(User::factory()->create(), 'employee'));
        Livewire::test(SauvegardesEcran::class)->assertForbidden();
    }
}
