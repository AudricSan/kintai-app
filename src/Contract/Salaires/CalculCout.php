<?php

declare(strict_types=1);

namespace Kintai\Contract\Salaires;

/**
 * Coût des shifts (révision 5), par la seule source de calcul du noyau : taux de l'employé historisés par date d'effet,
 * taux par type de shift (tranches), majorations de nuit et de jour férié de l'organisation, ajustement par shift.
 * Un bundle (ex. rapport de salaires) la résout par le conteneur (`app(CalculCout::class)`), n'importe jamais de classe
 * du noyau et ne refait jamais ce calcul.
 *
 * Montants : entiers dans l'unité de la devise du magasin du shift (`stores.devise`, ex. yen), arrondis au demi vers le haut.
 * Les magasins d'une organisation peuvent avoir des devises différentes : ne jamais additionner des montants de devises
 * différentes (voir `par_devise` de `coutPeriode()`). `devise()` reste la devise globale de l'instance (repli).
 * Un shift sans taux applicable a un coût `null` (inconnu), jamais 0, et reste hors des totaux (compté dans `sans_taux`).
 * Droits : l'acteur (utilisateur actif de l'organisation courante) doit détenir `salaries.view` sur le magasin du shift ;
 * sur une période, seuls les magasins où il la détient sont comptés.
 */
interface CalculCout
{
    /** Code ISO de la devise globale de l'instance (« JPY »), repli quand un magasin n'a pas de devise propre. */
    public function devise(): string;

    /**
     * Coût d'un shift, ou null s'il n'a aucun taux applicable.
     *
     * @throws CalculRefuse shift introuvable, acteur inconnu, ou `salaries.view` manquant sur son magasin
     */
    public function coutShift(int $acteurId, int $shiftId): ?int;

    /**
     * Coût des shifts dont le jour local de début est dans [$du, $au] (Y-m-d, bornes incluses), éventuellement pour un seul
     * employé et/ou un seul magasin. Les shifts supprimés sont ignorés.
     *
     * `par_employe` et `par_magasin` : montant total par identifiant ; `sans_taux` : nombre de shifts sans taux (hors totaux).
     * `par_devise` (ajout compatible, ensuite de la révision 5) : mêmes totaux séparés par devise de magasin, triés par code ISO,
     * `{ « JPY » : {total, par_employe, par_magasin}, ... }`. `devise` est la devise des montants quand elle est unique dans le
     * résultat (ou celle du magasin demandé quand rien n'est compté), sinon la devise globale de l'instance : `total`,
     * `par_employe` (et `par_magasin` d'un même employé réparti sur plusieurs devises) additionnent alors des devises
     * différentes et ne sont pas exploitables ; lire `par_devise`.
     *
     * @return array{devise: string, total: int, par_employe: array<int, int>, par_magasin: array<int, int>, sans_taux: int, par_devise: array<string, array{total: int, par_employe: array<int, int>, par_magasin: array<int, int>}>}
     *
     * @throws CalculRefuse dates invalides ou `$au` avant `$du`, acteur inconnu, ou `salaries.view` manquant sur le magasin demandé
     */
    public function coutPeriode(int $acteurId, string $du, string $au, ?int $employeId = null, ?int $magasinId = null): array;
}
