<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Vite;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Manifeste Vite factice : les tests n'exigent pas un `npm run build` préalable,
        // mais passent par le vrai rendu des balises (donc par le nonce CSP).
        Vite::useBuildDirectory('../tests/fixtures/vite');
        Vite::useManifestFilename('manifest.json');
    }
}
