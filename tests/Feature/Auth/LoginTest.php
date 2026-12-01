<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Logout;
use App\Livewire\Auth\ResetPassword;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Symfony\Component\Mime\Email;
use Tests\Feature\Tenancy\TenancyTestCase;

final class LoginTest extends TenancyTestCase
{
    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->organisation('alpha', 'alpha.example.test');
        $this->beta = $this->organisation('beta', 'beta.example.test');
    }

    private function utilisateur(Organization $organisation, string $email = 'jean@example.test', ?string $code = 'EMP001'): User
    {
        return $organisation->run(fn () => User::factory()->create([
            'email' => $email,
            'code_employe' => $code,
            'password' => 'secret-123',
        ]));
    }

    public function test_login_with_email(): void
    {
        $this->utilisateur($this->alpha);
        tenancy()->initialize($this->alpha);

        Livewire::test(Login::class)
            ->set('identifiant', 'Jean@Example.test')
            ->set('password', 'secret-123')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertAuthenticated();
    }

    public function test_login_with_employee_code(): void
    {
        $this->utilisateur($this->alpha);
        tenancy()->initialize($this->alpha);

        Livewire::test(Login::class)
            ->set('identifiant', 'EMP001')
            ->set('password', 'secret-123')
            ->call('login')
            ->assertHasNoErrors();

        $this->assertAuthenticated();
    }

    public function test_wrong_password_is_refused(): void
    {
        $this->utilisateur($this->alpha);
        tenancy()->initialize($this->alpha);

        Livewire::test(Login::class)
            ->set('identifiant', 'jean@example.test')
            ->set('password', 'mauvais')
            ->call('login')
            ->assertHasErrors(['identifiant']);

        $this->assertGuest();
    }

    /** 5 essais puis blocage : même le bon mot de passe est refusé pendant le blocage. */
    public function test_login_is_throttled_after_five_attempts(): void
    {
        $this->utilisateur($this->alpha);
        tenancy()->initialize($this->alpha);

        $composant = Livewire::test(Login::class)->set('identifiant', 'jean@example.test');

        for ($i = 0; $i < Login::MAX_TENTATIVES; $i++) {
            $composant->set('password', 'mauvais')->call('login')->assertHasErrors(['identifiant']);
        }

        $composant->set('password', 'secret-123')->call('login')->assertHasErrors(['identifiant']);
        $this->assertGuest();
        $this->assertStringContainsString('Trop de tentatives', (string) $composant->errors()->first('identifiant'));
    }

    /** Un utilisateur du tenant A ne peut pas se connecter dans le tenant B. */
    public function test_user_of_tenant_a_cannot_login_on_tenant_b(): void
    {
        $this->utilisateur($this->alpha);

        tenancy()->initialize($this->beta);

        Livewire::test(Login::class)
            ->set('identifiant', 'jean@example.test')
            ->set('password', 'secret-123')
            ->call('login')
            ->assertHasErrors(['identifiant']);

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    /** Même e-mail et même code dans deux organisations : autorisé, sans collision. */
    public function test_same_email_can_exist_in_two_tenants(): void
    {
        $this->utilisateur($this->alpha);
        $this->utilisateur($this->beta);

        $this->assertSame(1, $this->alpha->run(fn () => User::query()->count()));
        $this->assertSame(1, $this->beta->run(fn () => User::query()->count()));
    }

    /** Vraie tentative de connexion HTTP (snapshot Livewire) sur une organisation suspendue. */
    public function test_suspended_organization_refuses_a_real_login_without_session(): void
    {
        $this->utilisateur($this->alpha);

        $page = $this->get('http://alpha.example.test/connexion')->assertOk();
        preg_match('/wire:snapshot="([^"]+)"/', (string) $page->getContent(), $m);
        $this->assertNotEmpty($m, 'Snapshot Livewire introuvable.');
        $snapshot = html_entity_decode($m[1]);

        $this->alpha->update(['statut' => Organization::STATUT_SUSPENDED]);
        $sessionsAvant = $this->nombreFichiersSession();

        $this->get('http://alpha.example.test/connexion')->assertForbidden();

        $reponse = $this->postJson('http://alpha.example.test'.Livewire::getUpdateUri(), [
            '_token' => 'x',
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => ['identifiant' => 'jean@example.test', 'password' => 'secret-123'],
                'calls' => [['path' => '', 'method' => 'login', 'params' => []]],
            ]],
        ], ['X-Livewire' => 'true']);

        $reponse->assertForbidden();
        $this->assertCount(0, $reponse->headers->getCookies(), 'Aucun cookie de session ne doit être émis.');
        $this->assertSame($sessionsAvant, $this->nombreFichiersSession(), 'Aucune session ne doit être créée.');
        $this->assertGuest();
    }

    /** Sur un domaine central, aucune connexion n'est possible (404). */
    public function test_login_is_impossible_on_central_domain(): void
    {
        config(['tenancy.central_domains' => ['central.example.test']]);

        $this->get('http://central.example.test/connexion')->assertNotFound();
        $this->postJson('http://central.example.test'.Livewire::getUpdateUri(), ['components' => []], ['X-Livewire' => 'true'])
            ->assertNotFound();
    }

    public function test_forgot_password_sends_mail_for_known_address(): void
    {
        $this->utilisateur($this->alpha);
        tenancy()->initialize($this->alpha);

        Livewire::test(ForgotPassword::class)
            ->set('email', 'jean@example.test')
            ->call('envoyer')
            ->assertSet('envoye', true);

        $messages = $this->messagesEnvoyes();
        $this->assertCount(1, $messages);
        $this->assertSame('jean@example.test', $messages[0]->getTo()[0]->getAddress());
        $this->assertStringContainsString('/reinitialisation/', $messages[0]->getBody()->bodyToString());
    }

    public function test_forgot_password_does_not_reveal_unknown_address(): void
    {
        tenancy()->initialize($this->alpha);

        Livewire::test(ForgotPassword::class)
            ->set('email', 'inconnu@example.test')
            ->call('envoyer')
            ->assertSet('envoye', true);

        $this->assertCount(0, $this->messagesEnvoyes());
    }

    public function test_reset_password_with_valid_token(): void
    {
        $user = $this->utilisateur($this->alpha);
        tenancy()->initialize($this->alpha);
        $token = Password::createToken($user);

        Livewire::test(ResetPassword::class, ['token' => $token])
            ->set('email', 'jean@example.test')
            ->set('password', 'nouveau-mdp-1')
            ->set('password_confirmation', 'nouveau-mdp-1')
            ->call('reinitialiser')
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('nouveau-mdp-1', $this->alpha->run(fn () => User::query()->findOrFail($user->id)->password)));
    }

    public function test_reset_password_with_invalid_token_is_refused(): void
    {
        $user = $this->utilisateur($this->alpha);
        tenancy()->initialize($this->alpha);

        Livewire::test(ResetPassword::class, ['token' => 'faux'])
            ->set('email', 'jean@example.test')
            ->set('password', 'nouveau-mdp-1')
            ->set('password_confirmation', 'nouveau-mdp-1')
            ->call('reinitialiser')
            ->assertHasErrors(['email']);

        $this->assertTrue(Hash::check('secret-123', $this->alpha->run(fn () => User::query()->findOrFail($user->id)->password)));
    }

    public function test_logout_ends_the_session(): void
    {
        $user = $this->utilisateur($this->alpha);
        tenancy()->initialize($this->alpha);
        Auth::login($user);

        Livewire::test(Logout::class)->call('logout')->assertRedirect(route('login'));

        $this->assertGuest();
    }

    /**
     * E-mails « envoyés » par le transport `array` (MAIL_MAILER des tests) : Mail::fake()
     * n'enregistre pas les notifications par e-mail, le transport réel les rend vraiment.
     *
     * @return list<Email>
     */
    private function messagesEnvoyes(): array
    {
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        $emails = [];
        foreach ($transport->messages() as $message) {
            $original = $message->getOriginalMessage();
            if ($original instanceof Email) {
                $emails[] = $original;
            }
        }

        return $emails;
    }

    private function nombreFichiersSession(): int
    {
        return count(glob(storage_path('framework/sessions/*')) ?: []);
    }
}
