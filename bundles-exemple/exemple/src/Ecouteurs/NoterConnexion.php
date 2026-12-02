<?php

declare(strict_types=1);

namespace Kintai\Bundles\Exemple\Ecouteurs;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;

/** Note chaque connexion dans le carnet de l'organisation (appelé seulement là où le bundle est actif). */
final class NoterConnexion
{
    public function handle(Login $evenement): void
    {
        $nom = $evenement->user instanceof User ? $evenement->user->nom : 'inconnu';

        DB::table('exemple_notes')->insert([
            'texte' => 'Connexion de '.$nom,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
