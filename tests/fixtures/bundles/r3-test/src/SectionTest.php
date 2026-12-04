<?php

declare(strict_types=1);

namespace Kintai\Bundles\R3Test;

use Kintai\Contract\Profil\SectionProfil;

final class SectionTest implements SectionProfil
{
    public function cle(): string
    {
        return 'carte';
    }

    public function vue(): string
    {
        return 'section';
    }

    public function permission(): string
    {
        return 'r3_test.voir';
    }
}
