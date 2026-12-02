<?php

namespace Database\Factories;

use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fabrique de test : écrit directement les colonnes (hors ShiftWriter) ; les valeurs *_utc sont en UTC.
 *
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'user_id' => User::factory(),
            'debut_utc' => '2027-06-14 07:00:00',
            'fin_utc' => '2027-06-14 15:00:00',
            'date_locale' => '2027-06-14',
            'pause_minutes' => 0,
            'duree_minutes' => 480,
        ];
    }
}
