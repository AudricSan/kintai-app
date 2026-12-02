<?php

declare(strict_types=1);

namespace App\Maj;

use RuntimeException;

/** Mise à jour refusée **avant** toute modification de l'installation (signature, version, clé absente, verrou...). */
final class MajRefusee extends RuntimeException {}
