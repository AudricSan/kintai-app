<?php

declare(strict_types=1);

namespace Kintai\Contract\Demandes;

use InvalidArgumentException;

/**
 * Champ du formulaire d'un type de demande. Le noyau fabrique le formulaire et fait la validation de
 * forme (obligatoire, format, longueur) ; les règles croisées restent à {@see TypeDeDemande::valider()}.
 */
final class Champ
{
    public const DATE = 'date';

    public const TEXTE = 'texte';

    public const TEXTE_LONG = 'texte_long';

    public const ENTIER = 'entier';

    public const TYPES = [self::DATE, self::TEXTE, self::TEXTE_LONG, self::ENTIER];

    /**
     * @param  string  $nom  identifiant (`^[a-z][a-z0-9_]*$`), clé dans les données de la demande
     * @param  string  $libelle  clé de langue du libellé
     * @param  int  $max  longueur maximale (texte) ou valeur maximale (entier)
     */
    public function __construct(
        public readonly string $nom,
        public readonly string $type,
        public readonly string $libelle,
        public readonly bool $requis = false,
        public readonly int $max = 1000,
    ) {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $nom) !== 1 || ! in_array($type, self::TYPES, true) || trim($libelle) === '' || $max < 1) {
            throw new InvalidArgumentException("Champ de demande invalide : {$nom}");
        }
    }
}
