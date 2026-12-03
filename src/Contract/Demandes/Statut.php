<?php

declare(strict_types=1);

namespace Kintai\Contract\Demandes;

/**
 * Statut d'une demande. La machine d'état est stricte : seules les transitions de
 * {@see self::transitions()} existent, le noyau n'en accepte aucune autre.
 */
enum Statut: string
{
    case Brouillon = 'brouillon';
    case EnAttente = 'en_attente';
    case Approuvee = 'approuvee';
    case Refusee = 'refusee';
    case Annulee = 'annulee';

    /** @return list<self> statuts atteignables depuis celui-ci */
    public function transitions(): array
    {
        return match ($this) {
            self::Brouillon => [self::EnAttente, self::Annulee],
            self::EnAttente => [self::Approuvee, self::Refusee, self::Annulee],
            self::Approuvee => [self::Annulee],
            self::Refusee, self::Annulee => [],
        };
    }

    public function peutPasserA(self $cible): bool
    {
        return in_array($cible, $this->transitions(), true);
    }

    /** Un statut final ne bouge plus jamais. */
    public function estFinal(): bool
    {
        return $this->transitions() === [];
    }
}
