<?php

declare(strict_types=1);

namespace App\Install;

use RuntimeException;

/** L'installation s'arrête proprement : `cleTraduction` est montrée à l'utilisateur (jamais le détail technique, qui peut citer un secret). */
final class InstallationRefusee extends RuntimeException
{
    public function __construct(public readonly string $cleTraduction)
    {
        parent::__construct($cleTraduction);
    }
}
