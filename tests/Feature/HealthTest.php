<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class HealthTest extends TestCase
{
    /** La route de santé intégrée à Laravel répond 200. */
    public function test_up_route_returns_200(): void
    {
        $this->get('/up')->assertStatus(200);
    }
}
