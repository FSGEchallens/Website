<?php

namespace Database\Factories;

use App\Models\DocumentMembre;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentMembre>
 */
class DocumentMembreFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'titre' => 'Document '.fake()->unique()->word(),
            'description' => '<p>'.fake()->sentence().'</p>',
            'lien' => null,
        ];
    }
}
