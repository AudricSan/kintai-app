<?php

declare(strict_types=1);

namespace App\Services\Shifts\Import;

/**
 * Une ligne lue, avec ce que l'import en ferait aujourd'hui. Seuls OK et REASSIGN s'écrivent.
 */
final readonly class PlannedRow
{
    public const OK = 'ok';

    /** Un shift existant (autre horaire) de l'employé chevauche celui-ci. */
    public const CONFLICT = 'conflict';

    /** Chevauche une autre ligne du même fichier pour le même employé. */
    public const OVERLAP = 'overlap';

    public const UNKNOWN_EMPLOYEE = 'unknown_employee';

    /** Un shift identique appartient à un employé désactivé de même nom : il sera réaffecté. */
    public const REASSIGN = 'reassign';

    /** Le même shift existe déjà pour cet employé. */
    public const DUPLICATE = 'duplicate';

    /** Horaire inutilisable (fin non cohérente, durée nulle). */
    public const INVALID = 'invalid';

    public function __construct(
        public ParsedShift $shift,
        public string $status,
        public ?int $userId = null,
        public ?string $userName = null,
        /** Shift existant à réaffecter (statut REASSIGN). */
        public ?int $reassignShiftId = null,
        public ?int $shiftTypeId = null,
    ) {}

    public function writable(): bool
    {
        return $this->status === self::OK || $this->status === self::REASSIGN;
    }
}
