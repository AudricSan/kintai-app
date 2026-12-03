<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Préférences de notification d'un utilisateur : par type, canal in-app et canal e-mail (activés par défaut). */
final class Preferences
{
    /** @return array{in_app: bool, email: bool} */
    public function pour(User $utilisateur, TypeNotification $type): array
    {
        $ligne = DB::table('notification_preferences')->where('user_id', $utilisateur->id)->where('cle', $type->value)->first();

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

        foreach (TypeNotification::cases() as $type) {
            $prefs[$type->value] = $this->pour($utilisateur, $type);
        }

        return $prefs;
    }

    /**
     * Enregistre les préférences de l'utilisateur ; les types inconnus sont ignorés.
     *
     * @param  array<string, array{in_app?: mixed, email?: mixed}>  $prefs
     */
    public function enregistrer(User $utilisateur, array $prefs): void
    {
        foreach (TypeNotification::cases() as $type) {
            $choix = $prefs[$type->value] ?? [];

            DB::table('notification_preferences')->updateOrInsert(
                ['user_id' => $utilisateur->id, 'cle' => $type->value],
                ['in_app' => (bool) ($choix['in_app'] ?? false), 'email' => (bool) ($choix['email'] ?? false)],
            );
        }
    }
}
