<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Préférences de notification d'un utilisateur : par type (noyau ou bundle actif, voir {@see TypesNotification}),
 * canal in-app et canal e-mail (activés par défaut).
 */
final class Preferences
{
    public function __construct(private readonly TypesNotification $types) {}

    /** @return array{in_app: bool, email: bool} */
    public function pour(User $utilisateur, TypeNotification|string $type): array
    {
        $cle = $type instanceof TypeNotification ? $type->value : $type;
        $ligne = DB::table('notification_preferences')->where('user_id', $utilisateur->id)->where('cle', $cle)->first();

        return $ligne === null ? ['in_app' => true, 'email' => true] : ['in_app' => (bool) $ligne->in_app, 'email' => (bool) $ligne->email];
    }

    /**
     * Toutes les préférences de l'utilisateur, un type = une entrée.
     *
     * @return array<string, array{in_app: bool, email: bool}>
     */
    public function toutes(User $utilisateur): array
    {
        $prefs = [];

        foreach (array_keys($this->types->libelles()) as $cle) {
            $prefs[$cle] = $this->pour($utilisateur, $cle);
        }

        return $prefs;
    }

    /**
     * Enregistre les préférences de l'utilisateur ; les types inconnus (ou d'un bundle inactif) sont ignorés.
     *
     * @param  array<string, array{in_app?: mixed, email?: mixed}>  $prefs
     */
    public function enregistrer(User $utilisateur, array $prefs): void
    {
        foreach (array_keys($this->types->libelles()) as $cle) {
            $choix = $prefs[$cle] ?? [];

            DB::table('notification_preferences')->updateOrInsert(
                ['user_id' => $utilisateur->id, 'cle' => $cle],
                ['in_app' => (bool) ($choix['in_app'] ?? false), 'email' => (bool) ($choix['email'] ?? false)],
            );
        }
    }
}
