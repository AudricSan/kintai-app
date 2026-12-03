<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Tenancy\TenancyTestCase;

/** request()->ip() derrière un proxy : seul un proxy déclaré est cru. */
final class TrustProxiesTest extends TenancyTestCase
{
    private function ipVue(): string
    {
        Route::middleware('web')->get('/_ip', fn (Request $request) => $request->ip());

        return $this
            ->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->get('http://alpha.example.test/_ip', ['X-Forwarded-For' => '203.0.113.9'])
            ->assertOk()
            ->getContent();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->organisation('alpha', 'alpha.example.test');
    }

    public function test_no_trusted_proxy_by_default(): void
    {
        $this->assertSame([], config('kintai.trusted_proxies'));
        $this->assertSame('10.0.0.1', $this->ipVue());
    }

    public function test_listed_proxy_is_trusted(): void
    {
        config(['kintai.trusted_proxies' => ['10.0.0.1']]);

        $this->assertSame('203.0.113.9', $this->ipVue());
    }

    public function test_another_proxy_is_not_trusted(): void
    {
        config(['kintai.trusted_proxies' => ['10.9.9.9']]);

        $this->assertSame('10.0.0.1', $this->ipVue());
    }

    public function test_wildcard_trusts_any_proxy(): void
    {
        config(['kintai.trusted_proxies' => '*']);

        $this->assertSame('203.0.113.9', $this->ipVue());
    }
}
