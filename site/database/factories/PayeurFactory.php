<?php

namespace Database\Factories;

use App\Models\Payeur;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payeur>
 */
class PayeurFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'prenom' => fake()->firstName(),
            'nom' => fake()->lastName(),
            'mobile' => '+41 79 000 00 00',
            'telephone' => null,
            'email' => fake()->unique()->safeEmail(),
            'rue' => 'Rue du Test',
            'numero' => (string) fake()->numberBetween(1, 99),
            'npa' => '1040',
            'localite' => 'Echallens',
            'date_naissance' => null,
        ];
    }
}
