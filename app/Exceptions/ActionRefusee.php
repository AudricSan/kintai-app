<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Action métier refusée : le message est déjà traduit et peut être montré tel quel à l'utilisateur. */
final class ActionRefusee extends RuntimeException {}
