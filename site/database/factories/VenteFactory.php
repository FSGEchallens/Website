<?php

namespace Database\Factories;

use App\Models\Vente;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Vente>
 */
class VenteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $titre = 'Vidéo du spectacle '.fake()->unique()->numberBetween(2026, 2999);

        return [
            'titre' => $titre,
            'slug' => Str::slug($titre),
            'description' => '<p>La vidéo complète du spectacle.</p>',
            'prix' => 30,
            'quantite_max' => 5,
            'ouverte' => true,
            'date_fin' => null,
            'lien_produit' => null,
            'message_lien' => null,
        ];
    }
}
