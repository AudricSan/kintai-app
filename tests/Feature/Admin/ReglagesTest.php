<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Auth\PermissionCatalog;
use App\Http\Middleware\ResolveOrganization;
use App\Livewire\Admin\Reglages;
use App\Livewire\Stores\Form as StoresForm;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Reglages\ReglagesInstance;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\DonneRoles;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Réglages d'instance : onglets identité, fuseau, maintenance et e-mail (expéditeur, SMTP chiffré, envoi de test). */
final class ReglagesTest extends TenancyTestCase
{
    use DonneRoles;
    use GereRoles;

    private Organization $alpha;

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        tenancy()->initialize($this->alpha);
        $this->withoutMiddleware(ResolveOrganization::class);
        $this->proprietaire = $this->donnerRole(User::factory()->create(['email' => 'owner@alpha.test']), 'owner');
    }

    private function reglages(): ReglagesInstance
    {
        return app(ReglagesInstance::class);
    }

    public function test_la_permission_est_au_catalogue_et_la_migration_l_accorde_au_proprietaire(): void
    {
        $this->assertTrue(PermissionCatalog::exists('admin.settings'));

        DB::table('role_permissions')->where('cle', 'admin.settings')->delete();
        $migration = require database_path('migrations/tenant/2026_12_09_000100_grant_settings_permission_to_owner.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, DB::table('role_permissions')->where('role_id', Role::owner()->id)->where('cle', 'admin.settings')->count());
    }

    public function test_acces_403_sans_droit_et_lien_dans_la_navigation(): void
    {
        $manager = $this->donnerRole(User::factory()->create(), 'manager', Store::factory()->create());

        $this->get(route('admin.settings'))->assertRedirect(route('login'));

        $this->actingAs($manager);
        $this->get(route('admin.settings'))->assertForbidden();
        Livewire::test(Reglages::class)->assertForbidden();

        $this->actingAs($this->proprietaire);
        $this->get(route('admin.settings'))->assertOk()->assertSee(__('settings.org_name'));
        $this->get(route('admin.home'))->assertOk()->assertSee(route('admin.settings'), false);
    }

    public function test_une_action_revérifie_le_droit(): void
    {
        $this->actingAs($this->proprietaire);
        $composant = Livewire::test(Reglages::class)->set('fuseau', 'Asia/Tokyo');

        $this->actingAs($this->donnerRole(User::factory()->create(), 'employee'));
        $composant->call('enregistrerFuseau')->assertForbidden();
        $this->assertSame('', $this->reglages()->texte(ReglagesInstance::FUSEAU));
    }

    public function test_identite_nom_et_langue_par_defaut(): void
    {
        $this->actingAs($this->proprietaire);

        Livewire::test(Reglages::class)
            ->assertSet('nom', 'Alpha')
            ->set('nom', 'Alpha Corp')
            ->set('langue', 'ja')
            ->call('enregistrerIdentite')
            ->assertHasNoErrors();

        $this->assertSame('Alpha Corp', Organization::query()->findOrFail($this->alpha->getKey())->nom);
        $this->assertSame('ja', $this->reglages()->texte(ReglagesInstance::LANGUE));

        // Un visiteur sans préférence reçoit la langue de l'organisation.
        auth()->logout();
        $this->get(route('login'))->assertOk()->assertSee('<html lang="ja"', false);
    }

    public function test_identite_refuse_un_nom_vide_et_une_langue_inconnue(): void
    {
        $this->actingAs($this->proprietaire);

        Livewire::test(Reglages::class)
            ->set('nom', '')
            ->set('langue', 'xx')
            ->call('enregistrerIdentite')
            ->assertHasErrors(['nom', 'langue']);

        $this->assertSame('', $this->reglages()->texte(ReglagesInstance::LANGUE));
    }

    public function test_le_fuseau_est_valide_et_propose_aux_nouveaux_magasins(): void
    {
        $this->actingAs($this->proprietaire);

        Livewire::test(Reglages::class)->set('fuseau', 'Mars/Olympus')->call('enregistrerFuseau')->assertHasErrors('fuseau');
        $this->assertSame('', $this->reglages()->texte(ReglagesInstance::FUSEAU));

        Livewire::test(Reglages::class)->set('fuseau', 'Asia/Tokyo')->call('enregistrerFuseau')->assertHasNoErrors();

        Livewire::test(StoresForm::class)->assertSet('fuseau', 'Asia/Tokyo');
    }

    public function test_les_reglages_sont_propres_a_chaque_organisation(): void
    {
        $this->reglages()->definir([ReglagesInstance::FUSEAU => 'Asia/Tokyo']);
        $beta = $this->organisation('beta', 'beta.example.test');

        $beta->run(fn () => $this->assertSame('', app(ReglagesInstance::class)->texte(ReglagesInstance::FUSEAU)));
    }

    public function test_maintenance_bloque_tout_le_monde_sauf_le_proprietaire(): void
    {
        $manager = $this->donnerRole(User::factory()->create(), 'manager', Store::factory()->create());

        $this->actingAs($this->proprietaire);
        Livewire::test(Reglages::class)
            ->set('maintenanceActive', true)
            ->set('maintenanceMessage', 'Retour à 18 h <b>promis</b>')
            ->call('enregistrerMaintenance')
            ->assertHasNoErrors();

        // Propriétaire : exempté.
        $this->get(route('planning.index'))->assertOk();
        $this->get(route('admin.settings'))->assertOk();

        // Invité : 503 avec le message (échappé), mais la page de connexion reste ouverte.
        auth()->logout();
        $this->get(route('home'))->assertStatus(503)->assertSee('Retour à 18 h &lt;b&gt;promis&lt;/b&gt;', false)->assertHeader('Retry-After');
        $this->get(route('login'))->assertOk();

        // Utilisateur sans le droit : 503 et déconnexion.
        $this->actingAs($manager);
        $this->get(route('planning.index'))->assertStatus(503);
        $this->assertGuest();

        // Désactivation par le propriétaire.
        $this->actingAs($this->proprietaire);
        Livewire::test(Reglages::class)->set('maintenanceActive', false)->call('enregistrerMaintenance');
        auth()->logout();
        $this->get(route('home'))->assertOk();
    }

    public function test_maintenance_message_par_defaut_et_api_en_503_json(): void
    {
        $this->reglages()->definir([ReglagesInstance::MAINTENANCE_ACTIVE => '1']);

        $this->get(route('home'))->assertStatus(503)->assertSee(__('settings.maintenance_default'));
        $this->getJson('/api/v1/moi')->assertStatus(401);
    }

    public function test_expediteur_applique_a_la_configuration_de_messagerie(): void
    {
        $this->actingAs($this->proprietaire);

        Livewire::test(Reglages::class)
            ->set('expediteurAdresse', 'rh@alpha.test')
            ->set('expediteurNom', 'RH Alpha')
            ->call('enregistrerMail')
            ->assertHasNoErrors();

        $this->assertSame('rh@alpha.test', config('mail.from.address'));
        $this->assertSame('RH Alpha', config('mail.from.name'));

        // Sortie du tenant : la configuration de l'installation revient.
        tenancy()->end();
        $this->assertNotSame('rh@alpha.test', config('mail.from.address'));
        tenancy()->initialize($this->alpha);
        $this->assertSame('rh@alpha.test', config('mail.from.address'));
    }

    public function test_expediteur_invalide_refuse(): void
    {
        $this->actingAs($this->proprietaire);

        Livewire::test(Reglages::class)->set('expediteurAdresse', 'pas-une-adresse')->call('enregistrerMail')->assertHasErrors('expediteurAdresse');
    }

    public function test_smtp_stocke_chiffre_jamais_affiche_et_applique_en_auto_heberge(): void
    {
        config(['kintai.mode' => 'selfhosted']);
        $this->actingAs($this->proprietaire);

        $composant = Livewire::test(Reglages::class, ['onglet' => 'mail'])
            ->set('smtpHote', 'smtp.alpha.test')
            ->set('smtpPort', '465')
            ->set('smtpChiffrement', 'ssl')
            ->set('smtpUtilisateur', 'robot')
            ->set('smtpMotDePasse', 'S3cret-à-ne-pas-voir')
            ->call('enregistrerMail')
            ->assertHasNoErrors()
            ->assertSet('smtpMotDePasse', '')
            ->assertDontSee('S3cret-à-ne-pas-voir');

        $brut = DB::table('settings')->where('key', ReglagesInstance::SMTP_MOT_DE_PASSE)->value('value');
        $this->assertNotSame('S3cret-à-ne-pas-voir', $brut);
        $this->assertStringNotContainsString('S3cret', (string) $brut);
        $this->assertSame('S3cret-à-ne-pas-voir', $this->reglages()->motDePasseSmtp());

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.alpha.test', config('mail.mailers.smtp.host'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('S3cret-à-ne-pas-voir', config('mail.mailers.smtp.password'));

        // Vide à la réécriture : le mot de passe est conservé ; la case l'efface.
        $composant->call('enregistrerMail');
        $this->assertSame('S3cret-à-ne-pas-voir', $this->reglages()->motDePasseSmtp());
        $composant->set('smtpEffacerMotDePasse', true)->call('enregistrerMail');
        $this->assertNull($this->reglages()->motDePasseSmtp());
        $this->assertFalse($this->reglages()->aUnMotDePasseSmtp());
    }

    public function test_smtp_valide_hote_et_port(): void
    {
        config(['kintai.mode' => 'selfhosted']);
        $this->actingAs($this->proprietaire);

        Livewire::test(Reglages::class)
            ->set('smtpHote', 'bad host;rm')
            ->set('smtpPort', '99999')
            ->call('enregistrerMail')
            ->assertHasErrors(['smtpHote', 'smtpPort']);
    }

    public function test_en_saas_le_smtp_de_l_organisation_est_ignore(): void
    {
        $this->actingAs($this->proprietaire);

        Livewire::test(Reglages::class, ['onglet' => 'mail'])
            ->assertSee(__('settings.smtp_saas'))
            ->set('smtpHote', 'smtp.pirate.test')
            ->call('enregistrerMail');

        $this->assertSame('', $this->reglages()->texte(ReglagesInstance::SMTP_HOTE));
        $this->assertNotSame('smtp.pirate.test', config('mail.mailers.smtp.host'));
    }

    public function test_envoi_de_test_a_l_adresse_de_l_utilisateur(): void
    {
        $this->actingAs($this->proprietaire);
        $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        Livewire::test(Reglages::class, ['onglet' => 'mail'])
            ->call('envoyerTest')
            ->assertSet('erreur', false)
            ->assertSee('owner@alpha.test');

        $messages = $transport->messages();
        $this->assertCount(1, $messages);
        $this->assertSame('owner@alpha.test', $messages[0]->getEnvelope()->getRecipients()[0]->getAddress());
    }

    public function test_envoi_de_test_en_echec_donne_une_erreur_lisible_sans_le_mot_de_passe(): void
    {
        config(['kintai.mode' => 'selfhosted']);
        $this->actingAs($this->proprietaire);

        $composant = Livewire::test(Reglages::class, ['onglet' => 'mail'])
            ->set('smtpHote', '127.0.0.1')
            ->set('smtpPort', '1')
            ->set('smtpMotDePasse', 'S3cret-à-ne-pas-voir')
            ->call('enregistrerMail')
            ->call('envoyerTest')
            ->assertSet('erreur', true);

        $message = (string) $composant->get('message');
        $this->assertStringContainsString(substr(__('settings.test_failed', ['erreur' => '']), 0, 10), $message);
        $this->assertStringNotContainsString('S3cret', $message);
        $composant->assertDontSee('S3cret-à-ne-pas-voir');
    }

    public function test_envoi_de_test_limite_par_minute(): void
    {
        $this->actingAs($this->proprietaire);
        $composant = Livewire::test(Reglages::class);

        foreach (range(1, 5) as $_) {
            $composant->call('envoyerTest')->assertSet('erreur', false);
        }

        $composant->call('envoyerTest')->assertSet('erreur', true);
    }

    public function test_onglet_inconnu_retombe_sur_l_identite(): void
    {
        $this->actingAs($this->proprietaire);

        Livewire::test(Reglages::class, ['onglet' => 'inconnu'])->assertSet('onglet', 'identite');
    }
}
