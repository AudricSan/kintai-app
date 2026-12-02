<?php

declare(strict_types=1);

namespace App\Licence;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Réglages clé/valeur de l'installation, dans la base **centrale** (jamais celle d'un tenant) :
 * état de la licence, demande de mise à jour... La connexion est nommée explicitement, car un tenant
 * initialisé remplace la connexion par défaut.
 */
final class ReglagesCentraux
{
    private const TABLE = 'central_settings';

    public function texte(string $cle, string $defaut = ''): string
    {
        $valeur = $this->connexion()->table(self::TABLE)->where('key', $cle)->value('value');

        return is_string($valeur) && $valeur !== '' ? $valeur : $defaut;
    }

    public function definir(string $cle, string $valeur): void
    {
        $maintenant = now();

        $this->connexion()->table(self::TABLE)->upsert(
            [['key' => $cle, 'value' => $valeur, 'created_at' => $maintenant, 'updated_at' => $maintenant]],
            ['key'],
            ['value', 'updated_at'],
        );
    }

    /** @param  array<string, string>  $valeurs */
    public function definirPlusieurs(array $valeurs): void
    {
        foreach ($valeurs as $cle => $valeur) {
            $this->definir($cle, $valeur);
        }
    }

    public function oublier(string $cle): void
    {
        $this->connexion()->table(self::TABLE)->where('key', $cle)->delete();
    }

    private function connexion(): ConnectionInterface
    {
        return DB::connection((string) config('tenancy.database.central_connection'));
    }
}
