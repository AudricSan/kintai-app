<?php

declare(strict_types=1);

namespace Kintai\Bundles\R4Test;

use Kintai\Contract\Notifications\TypeDeNotification;

final class TypeAvis implements TypeDeNotification
{
    public function cle(): string
    {
        return 'avis';
    }

    public function libelle(): string
    {
        return 'Avis de test';
    }
}
