<?php

declare(strict_types=1);

namespace Tests\Feature\SuperAdmin;

use App\Models\Organization;
use App\Models\RoleAssignment;
use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\GereRoles;
use Tests\Feature\Tenancy\TenancyTestCase;

/**
 * Espace du super-admin SaaS : identité centrale, domaines centraux seulement, séparée des organisations.
 * Chaque action (création, suspension, réactivation) est testée contre invités, comptes d'organisation, comptes
 * désactivés, mauvais domaine et mauvais mode. Les requêtes passent par un « pot de cookies » : la session de cet
 * espace est reconstruite à chaque requête (cookie propre), comme en production. La protection CSRF est
 * coupée par Laravel pendant les tests.
 */
final class EspaceSuperAdminTest extends TenancyTestCase
{
    use GereRoles;

    private const CENTRAL = 'http://admin.kintai.test';

    private const MOT_DE_PASSE = 'Un-mot-de-passe-solide-42';

    /** @var array{0: string, 1: string}|null nom et valeur (chiffrée) du cookie de session central */
    private ?array $cookie = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenancy.central_domains' => ['admin.kintai.test']]);
        RateLimiter::clear('super-admin-ip|127.0.0.1');
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return TestResponse<Response>
     */
    private function central(string $methode, string $chemin, array $donnees = []): TestResponse
    {
        // `call()` n'ajoute pas les cookies du client de test : on transmet nous-mêmes celui de la session centrale.
        $reponse = $this->call($methode, self::CENTRAL.$chemin, $donnees, $this->cookie === null ? [] : [$this->cookie[0] => $this->cookie[1]]);

        foreach ($reponse->headers->getCookies() as $cookie) {
            if (str_ends_with($cookie->getName(), '_super_admin')) {
                $this->cookie = $cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() < time() ? null : [$cookie->getName(), (string) $cookie->getValue()];
            }
        }

        return $reponse;
    }

    private function superAdmin(bool $actif = true, string $email = 'root@kintai.test'): SuperAdmin
    {
        return SuperAdmin::query()->create(['nom' => 'Root', 'email' => $email, 'password' => self::MOT_DE_PASSE, 'actif' => $actif]);
    }

    private function connecter(?SuperAdmin $admin = null): SuperAdmin
    {
        $admin ??= $this->superAdmin();
        $this->central('POST', '/super-admin/connexion', ['email' => $admin->email, 'password' => self::MOT_DE_PASSE])->assertRedirect(route('super.organisations'));

        return $admin;
    }

    /** @return list<array{string, string}> méthode et chemin de chaque page protégée */
    private function pagesProtegees(string $organisation = 'inconnue'): array
    {
        return [
            ['GET', '/super-admin/organisations'],
            ['GET', '/super-admin/organisations/creer'],
            ['POST', '/super-admin/organisations'],
            ['GET', "/super-admin/organisations/{$organisation}/suspendre"],
            ['POST', "/super-admin/organisations/{$organisation}/suspendre"],
            ['POST', "/super-admin/organisations/{$organisation}/reactiver"],
            ['POST', '/super-admin/deconnexion'],
        ];
    }

    public function test_l_espace_n_existe_que_sur_un_domaine_central_en_saas(): void
    {
        $this->organisation('alpha', 'alpha.example.test');

        foreach (['http://alpha.example.test', 'http://inconnu.example.test'] as $hote) {
            $this->get($hote.'/super-admin/connexion')->assertNotFound();
            $this->post($hote.'/super-admin/connexion', ['email' => 'a@b.test', 'password' => 'x'])->assertNotFound();
        }

        $this->central('GET', '/super-admin/connexion')->assertOk()->assertSee(__('super.login_title'));

        // Auto-hébergé : l'espace n'existe pas, même sur le domaine central.
        config(['kintai.mode' => 'selfhosted']);
        $this->central('GET', '/super-admin/connexion')->assertNotFound();
    }

    public function test_les_invites_sont_renvoyes_a_la_connexion_pour_chaque_page_protegee(): void
    {
        foreach ($this->pagesProtegees() as [$methode, $chemin]) {
            $this->central($methode, $chemin)->assertRedirect(route('super.login'));
        }
    }

    public function test_un_utilisateur_d_organisation_n_ouvre_pas_l_espace_central(): void
    {
        $alpha = $this->organisation('alpha', 'alpha.example.test');
        $proprietaire = $alpha->run(fn () => $this->donnerRole(User::factory()->create(), 'owner'));

        // Même connecté dans son organisation (garde `web`), il n'a rien ici : la garde `super_admin` est distincte.
        $this->actingAs($proprietaire);
        foreach ($this->pagesProtegees($alpha->getTenantKey()) as [$methode, $chemin]) {
            $this->central($methode, $chemin)->assertRedirect(route('super.login'));
        }
        $this->assertTrue($alpha->fresh()->isActive());
    }

    public function test_une_session_super_admin_n_ouvre_pas_les_organisations(): void
    {
        $this->organisation('alpha', 'alpha.example.test');
        $this->connecter();
        $this->assertNotNull($this->cookie);

        // Le cookie de l'espace central, présenté à une organisation, n'ouvre rien (nom de cookie propre, garde distincte).
        $reponse = $this->withUnencryptedCookie($this->cookie[0], $this->cookie[1])->get('http://alpha.example.test/magasins');

        $reponse->assertRedirect();
        $this->assertStringContainsString('/connexion', (string) $reponse->headers->get('Location'));
    }

    public function test_connexion_refus_uniforme_et_limitation(): void
    {
        $this->superAdmin();
        $this->superAdmin(actif: false, email: 'ancien@kintai.test');

        // Mauvais mot de passe, compte inconnu, compte désactivé : la même réponse, le même message.
        foreach ([['root@kintai.test', 'mauvais'], ['inconnu@kintai.test', self::MOT_DE_PASSE], ['ancien@kintai.test', self::MOT_DE_PASSE]] as [$email, $mdp]) {
            $this->cookie = null;
            $this->central('POST', '/super-admin/connexion', ['email' => $email, 'password' => $mdp])->assertRedirect();
            $this->central('GET', '/super-admin/connexion')->assertOk()->assertSee(__('auth.failed'));
            $this->central('GET', '/super-admin/organisations')->assertRedirect(route('super.login'));
        }

        // 5 essais, puis blocage même avec le bon mot de passe.
        $this->cookie = null;
        RateLimiter::clear('super-admin|root@kintai.test|127.0.0.1');
        for ($i = 0; $i < 5; $i++) {
            $this->central('POST', '/super-admin/connexion', ['email' => 'root@kintai.test', 'password' => 'faux'.$i]);
        }
        $this->central('POST', '/super-admin/connexion', ['email' => 'root@kintai.test', 'password' => self::MOT_DE_PASSE]);
        $this->central('GET', '/super-admin/organisations')->assertRedirect(route('super.login'));
    }

    public function test_la_session_a_son_propre_cookie_et_la_connexion_ouvre_la_liste(): void
    {
        $this->organisation('alpha', 'alpha.example.test');
        $this->superAdmin();

        $reponse = $this->central('POST', '/super-admin/connexion', ['email' => 'root@kintai.test', 'password' => self::MOT_DE_PASSE]);

        $noms = array_map(fn ($cookie): string => $cookie->getName(), $reponse->headers->getCookies());
        $this->assertNotEmpty(array_filter($noms, fn (string $nom): bool => str_ends_with($nom, '_super_admin')), 'cookies : '.implode(', ', $noms));

        $this->central('GET', '/super-admin/organisations')->assertOk()->assertSee('Alpha')->assertSee('alpha.example.test');
    }

    public function test_un_compte_desactive_est_deconnecte_a_la_requete_suivante(): void
    {
        $admin = $this->connecter();
        $this->central('GET', '/super-admin/organisations')->assertOk();

        $admin->update(['actif' => false]);

        $this->central('GET', '/super-admin/organisations')->assertRedirect(route('super.login'));
        $this->central('GET', '/super-admin/organisations')->assertRedirect(route('super.login'));
    }

    public function test_deconnexion(): void
    {
        $this->connecter();

        $this->central('POST', '/super-admin/deconnexion')->assertRedirect(route('super.login'));
        $this->central('GET', '/super-admin/organisations')->assertRedirect(route('super.login'));
    }

    public function test_suspendre_puis_reactiver_une_organisation_sans_toucher_a_ses_donnees(): void
    {
        $alpha = $this->organisation('alpha', 'alpha.example.test');
        $alpha->run(fn () => User::factory()->create(['email' => 'alice@alpha.test']));
        $this->connecter();
        $journal = Log::spy();
        $id = $alpha->getTenantKey();

        // Page de confirmation d'abord (aucun JavaScript), puis action.
        $this->central('GET', "/super-admin/organisations/{$id}/suspendre")->assertOk()->assertSee('alpha.example.test');
        $this->assertTrue($alpha->fresh()->isActive());

        $this->central('POST', "/super-admin/organisations/{$id}/suspendre")->assertRedirect(route('super.organisations'));

        $this->assertFalse($alpha->fresh()->isActive());
        $this->central('GET', '/super-admin/organisations')->assertSee(__('super.suspended', ['nom' => 'Alpha']));
        // Ses utilisateurs ne peuvent plus entrer (revue ciblée n°1)...
        $this->get('http://alpha.example.test/connexion')->assertForbidden();
        // ... mais rien n'est supprimé.
        $this->assertSame(1, $alpha->run(fn (): int => User::query()->count()));
        $journal->shouldHaveReceived('info')->withArgs(fn (string $message, array $contexte): bool => str_contains($message, 'suspendue') && ($contexte['slug'] ?? '') === 'alpha');

        // Idempotent.
        $this->central('POST', "/super-admin/organisations/{$id}/suspendre")->assertRedirect();
        $this->assertFalse($alpha->fresh()->isActive());

        $this->central('POST', "/super-admin/organisations/{$id}/reactiver")->assertRedirect(route('super.organisations'));
        $this->assertTrue($alpha->fresh()->isActive());
        $this->get('http://alpha.example.test/connexion')->assertOk();
    }

    public function test_une_organisation_inconnue_repond_404_sans_rien_creer(): void
    {
        $this->connecter();

        foreach ([['GET', 'suspendre'], ['POST', 'suspendre'], ['POST', 'reactiver']] as [$methode, $action]) {
            $this->central($methode, "/super-admin/organisations/n-existe-pas/{$action}")->assertNotFound();
        }
    }

    public function test_aucune_route_ne_supprime_une_organisation(): void
    {
        $routeur = $this->app->make(Router::class);
        $vues = 0;

        foreach ($routeur->getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'super-admin')) {
                $vues++;
                $this->assertNotContains('DELETE', $route->methods(), $route->uri());
                $this->assertStringNotContainsString('supprimer', $route->uri());
            }
        }

        $this->assertGreaterThan(5, $vues);
    }

    public function test_creer_une_organisation_cree_son_premier_proprietaire_et_lui_ecrit(): void
    {
        Notification::fake();
        $this->connecter();

        $this->central('POST', '/super-admin/organisations', [
            'nom' => 'Gamma SA', 'slug' => 'gamma', 'domaine' => 'Gamma.Example.Test',
            'proprietaire_nom' => 'Gaby', 'proprietaire_email' => 'Gaby@Gamma.Test',
        ])->assertRedirect();

        $gamma = Organization::query()->where('slug', 'gamma')->firstOrFail();
        $this->central('GET', '/super-admin/organisations?cree='.$gamma->getTenantKey().'&courriel=1')->assertSee(__('super.created_mail_sent', ['nom' => 'Gamma SA']));
        // Un identifiant inventé n'affiche aucun message (rien du client n'est repris dans la page).
        $this->central('GET', '/super-admin/organisations?cree=<script>x</script>&courriel=1')->assertOk()->assertDontSee('<script>x', false)->assertDontSee(__('super.created_mail_sent', ['nom' => '']));
        $this->assertSame('gamma.example.test', $gamma->domaine);
        $proprietaire = $gamma->run(function (): User {
            $utilisateur = User::query()->where('email', 'gaby@gamma.test')->firstOrFail();
            $this->assertTrue(RoleAssignment::query()->where('user_id', $utilisateur->id)->whereNull('store_id')->exists());
            Notification::assertSentTo($utilisateur, ResetPassword::class);

            return $utilisateur;
        });
        // Aucun mot de passe connu : il est choisi par le lien reçu.
        $this->assertFalse(Hash::check(self::MOT_DE_PASSE, (string) $proprietaire->password));
    }

    public function test_une_panne_d_envoi_n_annule_pas_la_creation(): void
    {
        config(['mail.default' => 'mailer-inexistant']);
        $this->connecter();

        $this->central('POST', '/super-admin/organisations', [
            'nom' => 'Delta', 'slug' => 'delta', 'domaine' => 'delta.example.test',
            'proprietaire_nom' => 'Dan', 'proprietaire_email' => 'dan@delta.test',
        ])->assertRedirect();

        $delta = Organization::query()->where('slug', 'delta')->firstOrFail();
        $this->central('GET', '/super-admin/organisations?cree='.$delta->getTenantKey().'&courriel=0')->assertSee(__('super.created_mail_failed', ['nom' => 'Delta']));
    }

    public function test_validation_de_la_creation(): void
    {
        $this->organisation('alpha', 'alpha.example.test');
        $this->connecter();
        $valide = ['nom' => 'N', 'slug' => 'nouvelle', 'domaine' => 'nouvelle.example.test', 'proprietaire_nom' => 'P', 'proprietaire_email' => 'p@x.test'];

        foreach ([
            ['slug' => 'Pas Valide'], ['slug' => 'alpha'], ['slug' => '1abc'],
            ['domaine' => 'alpha.example.test'], ['domaine' => 'admin.kintai.test'], ['domaine' => 'pas un domaine'], ['domaine' => 'http://x.test'], ['domaine' => 'localhost'],
            ['proprietaire_email' => 'pas-un-email'], ['nom' => ''],
        ] as $mauvais) {
            $this->central('POST', '/super-admin/organisations', $mauvais + $valide)->assertRedirect();
        }

        $this->assertSame(1, Organization::query()->count());
    }

    public function test_la_commande_cree_un_super_admin_avec_un_mot_de_passe_saisi_en_invite_masquee(): void
    {
        $this->artisan('kintai:super-admin:creer', ['email' => 'Nouveau@Kintai.test', '--nom' => 'Nouveau'])
            ->expectsQuestion('Mot de passe', self::MOT_DE_PASSE)
            ->expectsQuestion('Confirmer le mot de passe', self::MOT_DE_PASSE)
            ->expectsOutputToContain('créé')
            ->assertExitCode(0);

        $admin = SuperAdmin::query()->where('email', 'nouveau@kintai.test')->firstOrFail();
        $this->assertTrue(Hash::check(self::MOT_DE_PASSE, $admin->password));
        $this->assertTrue($admin->actif);
    }

    public function test_la_commande_refuse_un_mot_de_passe_faible_un_doublon_et_l_auto_heberge(): void
    {
        $this->artisan('kintai:super-admin:creer', ['email' => 'faible@kintai.test'])
            ->expectsQuestion('Mot de passe', 'court')->expectsQuestion('Confirmer le mot de passe', 'court')
            ->assertExitCode(1);
        $this->artisan('kintai:super-admin:creer', ['email' => 'diff@kintai.test'])
            ->expectsQuestion('Mot de passe', self::MOT_DE_PASSE)->expectsQuestion('Confirmer le mot de passe', 'autre')
            ->assertExitCode(1);
        $this->superAdmin();
        $this->artisan('kintai:super-admin:creer', ['email' => 'root@kintai.test'])
            ->expectsQuestion('Mot de passe', self::MOT_DE_PASSE)->expectsQuestion('Confirmer le mot de passe', self::MOT_DE_PASSE)
            ->assertExitCode(1);

        config(['kintai.mode' => 'selfhosted']);
        $this->artisan('kintai:super-admin:creer', ['email' => 'x@kintai.test'])->assertExitCode(1);

        $this->assertSame(1, SuperAdmin::query()->count());
    }

    public function test_les_pages_sont_sans_style_inline_ni_script_sans_nonce(): void
    {
        $this->connecter();

        foreach (['/super-admin/organisations', '/super-admin/organisations/creer'] as $chemin) {
            $html = (string) $this->central('GET', $chemin)->assertOk()->getContent();

            $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $html);
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $html);
            preg_match_all('/<script\b[^>]*>/i', $html, $balises);
            foreach ($balises[0] as $balise) {
                $this->assertStringContainsString('nonce=', $balise);
            }
        }
    }
}
