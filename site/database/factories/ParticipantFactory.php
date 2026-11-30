<?php

namespace Database\Factories;

use App\Models\Participant;
use App\Models\Payeur;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Participant>
 */
class ParticipantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payeur_id' => Payeur::factory(),
            'est_le_payeur' => false,
            'prenom' => fake()->firstName(),
            'nom' => fake()->lastName(),
            'date_naissance' => now()->subYears(9)->toDateString(),
            'avs' => '756.1234.5678.97',
            'no_fsg' => null,
            'droit_image' => true,
            'autorisation_soins' => true,
            'etudiant' => null,
        ];
    }
}
