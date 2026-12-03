<?php

declare(strict_types=1);

namespace Kintai\Bundles\Exemple\Ecouteurs;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;

/** Note chaque connexion dans le carnet de l'organisation (appelé seulement là où le bundle est actif). */
final class NoterConnexion
{
    public function handle(Login $evenement): void
    {
        // Pas de dépendance au modèle de l'application : le contrat ne la garantit pas.
        $nom = data_get($evenement->user, 'nom', 'inconnu');

        DB::table('exemple_notes')->insert([
            'texte' => 'Connexion de '.$nom,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
