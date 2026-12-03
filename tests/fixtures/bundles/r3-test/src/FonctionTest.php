<?php

declare(strict_types=1);

namespace Kintai\Bundles\R3Test;

use Kintai\Contract\Magasins\FonctionMagasin;

final class FonctionTest implements FonctionMagasin
{
    public function cle(): string
    {
        return 'photos';
    }

    public function libelle(): string
    {
        return 'Photos du magasin';
    }

    public function permission(): string
    {
        return 'r3_test.voir';
    }
}
