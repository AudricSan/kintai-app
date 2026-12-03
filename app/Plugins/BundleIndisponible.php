<?php

declare(strict_types=1);

namespace App\Plugins;

use RuntimeException;

/** Le bundle demandé n'est pas chargé sur ce serveur (absent, incompatible, refusé ou en erreur). */
final class BundleIndisponible extends RuntimeException {}
