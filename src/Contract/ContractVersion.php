<?php

declare(strict_types=1);

namespace Kintai\Contract;

/**
 * Version (majeure) du contrat entre le noyau et les bundles. Elle ne change que si le contrat
 * casse la compatibilité : un bundle déclare celle pour laquelle il a été écrit.
 */
final class ContractVersion
{
    public const COURANTE = 1;
}
