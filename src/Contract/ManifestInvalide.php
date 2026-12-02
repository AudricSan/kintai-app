<?php

declare(strict_types=1);

namespace Kintai\Contract;

use RuntimeException;

/** Le fichier `bundle.json` est absent, illisible ou incomplet. */
final class ManifestInvalide extends RuntimeException {}
