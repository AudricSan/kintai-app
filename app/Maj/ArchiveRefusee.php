<?php

declare(strict_types=1);

namespace App\Maj;

use RuntimeException;

/** Archive de release refusée (chemin dangereux, contenu inattendu, trop gros...) : rien n'a été écrit dans l'application. */
final class ArchiveRefusee extends RuntimeException {}
