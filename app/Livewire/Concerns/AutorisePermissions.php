<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Auth\Permissions;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Autorisation à chaque action d'un composant : les endpoints Livewire ne rejouent pas les
 * contrôles de la route, et un identifiant public hydraté n'est jamais une preuve de droit.
 */
trait AutorisePermissions
{
    protected function utilisateur(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** Droit sur un magasin précis (null : rôle global). */
    protected function autoriser(string $cle, ?int $storeId = null): void
    {
        abort_unless(Permissions::allows($this->utilisateur(), $cle, $storeId), 403);
    }

    /** Droit dans au moins un périmètre. */
    protected function autoriserQuelquePart(string $cle): void
    {
        abort_unless(Permissions::allowsAnywhere($this->utilisateur(), $cle), 403);
    }
}
