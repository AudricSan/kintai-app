<?php

declare(strict_types=1);

namespace Kintai\Contract\Shifts;

/**
 * Écriture de shifts par un bundle (révision 4), via le point d'écriture unique du noyau : droits de l'acteur sur le
 * magasin, validation, chevauchement, absences bloquantes, journal d'activité, webhook et événement `ShiftEnregistre`.
 * Un bundle la résout par le conteneur (`app(EcritureShifts::class)`) et n'importe jamais de classe du noyau.
 *
 * `$donnees` : `store_id`, `user_id`, `date` (Y-m-d, jour local du début), `heure_debut` et `heure_fin` (H:i, heure
 * locale du magasin), et facultatifs `shift_type_id`, `pause_minutes`, `notes`.
 * Tout est relu en base par identifiant ; l'acteur doit être un utilisateur actif de l'organisation courante.
 */
interface EcritureShifts
{
    /**
     * @param  array<string, mixed>  $donnees
     * @return int identifiant du shift créé
     *
     * @throws EcritureRefusee
     */
    public function creer(int $acteurId, array $donnees): int;

    /**
     * Modifie un shift : les clés absentes de `$donnees` gardent leur valeur actuelle.
     *
     * @param  array<string, mixed>  $donnees
     *
     * @throws EcritureRefusee
     */
    public function modifier(int $acteurId, int $shiftId, array $donnees): void;

    /**
     * Donne le shift à un autre employé (même horaire, même magasin).
     *
     * @throws EcritureRefusee
     */
    public function reassigner(int $acteurId, int $shiftId, int $utilisateurId): void;

    /**
     * Échange les employés de deux shifts (révision 6), en une seule transaction. Mêmes contrôles que `reassigner` (droit de
     * l'acteur sur le magasin de chacun des deux shifts, employé actif et affecté au magasin d'arrivée, absences bloquantes)
     * mais le chevauchement est évalué sur l'état final : deux shifts qui se chevauchent le même jour peuvent s'échanger. Tout
     * ou rien ; le journal, le webhook et `ShiftEnregistre` (un par shift) partent après la validation de la transaction, et
     * jamais si l'échange est refusé. Refusé aussi si les deux shifts ont déjà le même employé.
     *
     * @throws EcritureRefusee
     */
    public function echanger(int $acteurId, int $shiftIdA, int $shiftIdB): void;

    /** @throws EcritureRefusee */
    public function supprimer(int $acteurId, int $shiftId): void;
}
