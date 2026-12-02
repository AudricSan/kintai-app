<?php

namespace Database\Factories;

use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Store>
 */
class StoreFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'nom' => fake()->company(),
            'code' => strtoupper(fake()->unique()->bothify('??###')),
            'fuseau' => 'Europe/Paris',
            'devise' => 'EUR',
            'semaine_debut' => 1,
            'actif' => true,
        ];
    }
}
