<?php

declare(strict_types=1);

namespace App\Fichiers;

use RuntimeException;

/** Image refusée : le message est déjà traduit et peut être montré à l'utilisateur. */
final class ImageInvalide extends RuntimeException {}
