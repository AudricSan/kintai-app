<?php

declare(strict_types=1);

namespace Kintai\Bundles\Exemple\Http;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;

/** Page du carnet de notes de l'organisation courante. */
final class ExempleController
{
    public function __construct(private readonly Factory $vues) {}

    public function __invoke(): View
    {
        return $this->vues->first(['exemple::index']);
    }
}
