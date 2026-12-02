<?php

declare(strict_types=1);

namespace Kintai\Bundles\Exemple;

use Kintai\Contract\Bundle;
use Kintai\Contract\Navigation;
use Kintai\Contract\Widget;

/** Bundle d'exemple : un carnet de notes par organisation, pour montrer chaque point d'extension. */
final class ExempleBundle extends Bundle
{
    public function routes(): string
    {
        return 'routes.php';
    }

    public function vues(): string
    {
        return 'resources/views';
    }

    public function langues(): string
    {
        return 'lang';
    }

    /** @return array<string, list<string>> */
    public function permissions(): array
    {
        return ['exemple' => ['view', 'manage']];
    }

    /** @return list<Navigation> */
    public function navigation(): array
    {
        return [new Navigation('exemple.title', 'index', 'exemple.view', 50)];
    }

    /** @return list<Widget> */
    public function widgets(): array
    {
        return [new Widget('resume', 'widgets.resume', 'exemple.view', 10)];
    }
}
