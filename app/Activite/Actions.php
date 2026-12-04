<?php

declare(strict_types=1);

namespace App\Activite;

/**
 * Catalogue des actions journalisées : seule source des noms (filtre de l'écran, de l'API et traductions
 * `activity.action.<nom>`). Un nom = `sujet.verbe`.
 */
final class Actions
{
    public const CONNEXION = 'auth.login';

    public const CONNEXION_ECHEC = 'auth.login_failed';

    public const SHIFT_CREE = 'shift.created';

    public const SHIFT_MODIFIE = 'shift.updated';

    public const SHIFT_SUPPRIME = 'shift.deleted';

    public const UTILISATEUR_CREE = 'user.created';

    public const UTILISATEUR_MODIFIE = 'user.updated';

    public const UTILISATEUR_DESACTIVE = 'user.deactivated';

    public const UTILISATEUR_REACTIVE = 'user.reactivated';

    public const MAGASIN_CREE = 'store.created';

    public const MAGASIN_MODIFIE = 'store.updated';

    public const MAGASIN_SUPPRIME = 'store.deleted';

    public const ROLE_CREE = 'role.created';

    public const ROLE_MODIFIE = 'role.updated';

    public const ROLE_SUPPRIME = 'role.deleted';

    public const ROLE_ATTRIBUE = 'role.assigned';

    public const ROLE_RETIRE = 'role.revoked';

    public const REGLAGES_MODIFIES = 'settings.updated';

    public const TAUX_HORAIRE_DEFINI = 'salaries.rate_set';

    public const TAUX_TYPE_DEFINI = 'salaries.type_rate_set';

    public const SHIFT_COUT_AJUSTE = 'salaries.shift_adjusted';

    public const IMPORT_TERMINE = 'import.completed';

    public const JOURNAL_PURGE = 'activity.purged';

    public const PALETTE_MODIFIEE = 'appearance.palette_updated';

    public const PALETTE_REINITIALISEE = 'appearance.palette_reset';

    public const MENU_MODIFIE = 'appearance.menu_updated';

    public const MENU_REINITIALISE = 'appearance.menu_reset';

    /** @return list<string> */
    public static function toutes(): array
    {
        return [
            self::CONNEXION, self::CONNEXION_ECHEC,
            self::SHIFT_CREE, self::SHIFT_MODIFIE, self::SHIFT_SUPPRIME,
            self::UTILISATEUR_CREE, self::UTILISATEUR_MODIFIE, self::UTILISATEUR_DESACTIVE, self::UTILISATEUR_REACTIVE,
            self::MAGASIN_CREE, self::MAGASIN_MODIFIE, self::MAGASIN_SUPPRIME,
            self::ROLE_CREE, self::ROLE_MODIFIE, self::ROLE_SUPPRIME, self::ROLE_ATTRIBUE, self::ROLE_RETIRE,
            self::REGLAGES_MODIFIES, self::TAUX_HORAIRE_DEFINI, self::TAUX_TYPE_DEFINI, self::SHIFT_COUT_AJUSTE, self::IMPORT_TERMINE, self::JOURNAL_PURGE,
            self::PALETTE_MODIFIEE, self::PALETTE_REINITIALISEE, self::MENU_MODIFIE, self::MENU_REINITIALISE,
        ];
    }
}
