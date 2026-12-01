<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Livewire\Auth\ForgotPassword;
use App\Models\User;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\Mime\Email;
use Tests\Feature\Tenancy\TenancyTestCase;

/** Le lien du mail de réinitialisation ne dépend jamais de l'en-tête Host de la requête. */
final class ResetLinkTest extends TenancyTestCase
{
    /** Demande un lien pour jean@example.test et renvoie l'URL trouvée dans le mail. */
    private function lienRecu(): string
    {
        Livewire::test(ForgotPassword::class)->set('email', 'jean@example.test')->call('envoyer');

        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        $messages = $transport->messages();
        $this->assertCount(1, $messages);
        $mail = $messages[0]->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $mail);

        $this->assertSame(1, preg_match('#https?://[^\s"<>]+/reinitialisation/[^\s"<>]+#', (string) $mail->getTextBody(), $lien));

        return html_entity_decode($lien[0]);
    }

    public function test_saas_link_uses_the_organization_domain_even_with_a_forged_host(): void
    {
        $alpha = $this->organisation('alpha', 'alpha.example.test');
        $alpha->run(fn () => User::factory()->create(['email' => 'jean@example.test']));
        tenancy()->initialize($alpha);

        // En-tête Host forgé : ni url() ni la requête ne doivent influencer le lien.
        $this->app['request']->headers->set('host', 'evil.test');

        $this->assertSame('alpha.example.test', parse_url($this->lienRecu(), PHP_URL_HOST));
    }

    public function test_saas_request_with_an_unknown_host_is_refused(): void
    {
        $this->organisation('alpha', 'alpha.example.test');

        $this->get('http://evil.test/mot-de-passe-oublie')->assertNotFound();
    }

    public function test_selfhosted_link_uses_the_app_url_even_with_a_forged_host(): void
    {
        config(['kintai.mode' => 'selfhosted', 'app.url' => 'https://kintai.example.org']);
        $organisation = $this->organisation('unique');
        $organisation->run(fn () => User::factory()->create(['email' => 'jean@example.test']));
        tenancy()->initialize($organisation);

        $this->app['request']->headers->set('host', 'evil.test');

        $this->assertSame('kintai.example.org', parse_url($this->lienRecu(), PHP_URL_HOST));
    }

    public function test_trusted_hosts_are_the_app_url_in_selfhosted_mode_only(): void
    {
        config(['app.url' => 'https://kintai.example.org']);

        config(['kintai.mode' => 'selfhosted']);
        $this->assertSame(['^kintai\.example\.org$'], $this->app->make(TrustHosts::class)->hosts());

        config(['kintai.mode' => 'saas']);
        $this->assertSame([], $this->app->make(TrustHosts::class)->hosts());
    }
}
