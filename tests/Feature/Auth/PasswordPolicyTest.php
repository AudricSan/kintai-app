<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Politique de mots de passe par défaut (Password::defaults()). */
final class PasswordPolicyTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function faibles(): array
    {
        return [
            'trop court' => ['Abcdef12345'],
            'sans majuscule' => ['abcdefghij12'],
            'sans minuscule' => ['ABCDEFGHIJ12'],
            'sans chiffre' => ['Abcdefghijkl'],
        ];
    }

    #[DataProvider('faibles')]
    public function test_weak_passwords_are_refused(string $motDePasse): void
    {
        $this->assertTrue($this->echoue($motDePasse));
    }

    public function test_strong_password_is_accepted(): void
    {
        $this->assertFalse($this->echoue('Mot2passe-solide'));
    }

    public function test_messages_exist_in_every_language(): void
    {
        foreach (['fr', 'en', 'ja'] as $langue) {
            app()->setLocale($langue);
            $validateur = Validator::make(['password' => 'abcdefghijkl'], ['password' => [Password::defaults()]]);

            $this->assertTrue($validateur->fails());
            $this->assertStringNotContainsString('validation.password', $validateur->errors()->first('password'), $langue);
        }
    }

    public function test_leak_check_only_runs_in_production(): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);

        $this->echoue('Mot2passe-solide');
        Http::assertNothingSent();

        $this->app['env'] = 'production';
        $this->echoue('Mot2passe-solide');
        Http::assertSentCount(1);
    }

    private function echoue(string $motDePasse): bool
    {
        return Validator::make(['password' => $motDePasse], ['password' => [Password::defaults()]])->fails();
    }
}
