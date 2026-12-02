<?php

declare(strict_types=1);

namespace App\Demandes;

use RuntimeException;

/**
 * La demande n'est plus dans le statut attendu (déjà décidée par quelqu'un d'autre, annulée...) ou la
 * transition n'existe pas. Le message est déjà traduit et peut être montré tel quel.
 */
final class TransitionInvalide extends RuntimeException {}
