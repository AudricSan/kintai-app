<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use Kintai\Contract\Droits\DroitsMagasin;

/**
 * Service du contrat (révision 6) : délègue à {@see Permissions}, après avoir relu l'utilisateur par identifiant dans la base
 * de l'organisation courante (un identifiant d'une autre organisation n'y existe pas) et vérifié qu'il est actif.
 */
final class DroitsMagasinNoyau implements DroitsMagasin
{
    public function peut(int $utilisateurId, string $cle, ?int $storeId = null): bool
    {
        $utilisateur = $this->utilisateur($utilisateurId);

        return $utilisateur !== null && Permissions::allows($utilisateur, $cle, $storeId);
    }

    public function magasinsPour(int $utilisateurId, string $cle): ?array
    {
        $utilisateur = $this->utilisateur($utilisateurId);

        // Inconnu : liste vide (jamais null, qui voudrait dire « toute l'organisation »).
        return $utilisateur === null ? [] : Permissions::storeIdsFor($utilisateur, $cle);
    }

    private function utilisateur(int $id): ?User
    {
        return tenant() === null ? null : User::query()->actifs()->find($id);
    }
}
