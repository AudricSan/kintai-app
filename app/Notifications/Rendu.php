<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Demandes\TypesDeDemande;
use App\Models\Demande;

/**
 * Rend un message de notification dans la langue COURANTE (celle du lecteur, ou celle du destinataire pendant l'envoi
 * d'un e-mail). Les notifications stockent une clé de langue et des paramètres, jamais du texte déjà traduit :
 *  - `xxx_cle` : clé de langue traduite puis exposée sous `:xxx` ;
 *  - `demande` : identifiant d'une demande, exposé sous `:resume` (résumé du type, recalculé dans la langue courante) ;
 *  - tout autre paramètre est du texte tel quel.
 */
final class Rendu
{
    /** @param  array<string, mixed>  $params */
    public static function texte(string $titre, array $params): string
    {
        return __($titre, self::parametres($params));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, string>
     */
    public static function parametres(array $params): array
    {
        $rendus = [];

        foreach ($params as $nom => $valeur) {
            if ($nom === 'demande') {
                $rendus['resume'] = self::resume((int) (is_scalar($valeur) ? $valeur : 0));
            } elseif (str_ends_with($nom, '_cle')) {
                $rendus[substr($nom, 0, -4)] = __(is_scalar($valeur) ? (string) $valeur : '');
            } else {
                $rendus[$nom] = is_scalar($valeur) ? (string) $valeur : '';
            }
        }

        return $rendus;
    }

    private static function resume(int $id): string
    {
        $demande = Demande::query()->find($id);

        if ($demande === null) {
            return '';
        }

        return app(TypesDeDemande::class)->trouver($demande->type)?->resume($demande->vue()) ?? '';
    }
}
