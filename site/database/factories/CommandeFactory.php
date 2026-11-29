<?php

namespace Database\Factories;

use App\Models\Commande;
use App\Models\Vente;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Commande>
 */
class CommandeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vente_id' => Vente::factory(),
            'prenom' => fake()->firstName(),
            'nom' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'quantite' => 1,
            'montant' => 30,
        ];
    }

    public function payee(): static
    {
        return $this->state(fn () => ['statut' => Commande::PAYEE, 'payee_le' => now()]);
    }
}
