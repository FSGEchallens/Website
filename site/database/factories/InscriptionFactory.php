<?php

namespace Database\Factories;

use App\Models\Cours;
use App\Models\Inscription;
use App\Models\Participant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Inscription>
 */
class InscriptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'participant_id' => Participant::factory(),
            'cours_id' => Cours::factory(),
            'cours_origine' => null,
            'statut' => 'inscrit',
            'a_facturer' => 'non',
            'date_inscription' => now(),
            'remarque' => null,
            'conditions_acceptees' => true,
            'benevolat_accepte' => true,
        ];
    }
}
