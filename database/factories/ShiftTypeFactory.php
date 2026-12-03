<?php

namespace Database\Factories;

use App\Models\ShiftType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShiftType>
 */
class ShiftTypeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'nom' => fake()->word(),
            'code' => strtoupper(fake()->unique()->bothify('???###')),
            'heure_debut' => '09:00',
            'heure_fin' => '17:00',
            'pause_minutes' => 0,
            'couleur' => '#3366CC',
            'ordre' => 0,
            'actif' => true,
        ];
    }
}
