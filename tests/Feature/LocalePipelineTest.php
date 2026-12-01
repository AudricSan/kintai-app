<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use Tests\Feature\Tenancy\TenancyTestCase;

/** La langue fonctionne aussi avec la chaîne complète de middlewares (résolution d'organisation comprise). */
final class LocalePipelineTest extends TenancyTestCase
{
    public function test_cookie_locale_applies_through_the_full_middleware_stack(): void
    {
        $this->organisation('alpha', 'alpha.example.test');

        $this->withCookie(SetLocale::COOKIE, 'ja')
            ->get('http://alpha.example.test/connexion')
            ->assertOk()
            ->assertSee('ログイン')
            ->assertSee('<html lang="ja">', false);
    }
}
