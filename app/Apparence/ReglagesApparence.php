<?php

declare(strict_types=1);

namespace App\Apparence;

use Illuminate\Support\Facades\DB;

/**
 * Accès minimal à la table tenant `settings` (clé/valeur) pour l'apparence. Utilise la connexion par défaut,
 * donc celle de l'organisation initialisée : rien n'est partagé entre organisations.
 */
final class ReglagesApparence
{
    public function lire(string $cle): ?string
    {
        $valeur = DB::table('settings')->where('key', $cle)->value('value');

        return is_string($valeur) && $valeur !== '' ? $valeur : null;
    }

    public function definir(string $cle, string $valeur): void
    {
        $maintenant = now();

        DB::table('settings')->upsert(
            [['key' => $cle, 'value' => $valeur, 'created_at' => $maintenant, 'updated_at' => $maintenant]],
            ['key'],
            ['value', 'updated_at'],
        );
    }

    public function oublier(string ...$cles): void
    {
        DB::table('settings')->whereIn('key', $cles)->delete();
    }
}
