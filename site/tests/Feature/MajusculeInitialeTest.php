<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\Payeur;
use App\Models\User;
use App\Support\Texte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MajusculeInitialeTest extends TestCase
{
    use RefreshDatabase;

    public function test_premiere_lettre_en_majuscule_le_reste_inchange(): void
    {
        $this->assertSame('Élodie', Texte::majusculeInitiale(' élodie '));
        $this->assertSame('De Rham', Texte::majusculeInitiale('de Rham'));
        $this->assertSame('McDonald', Texte::majusculeInitiale('McDonald'));
        $this->assertSame('', Texte::majusculeInitiale(''));
    }

    public function test_noms_et_adresses_commencent_par_une_majuscule_a_l_enregistrement(): void
    {
        $payeur = Payeur::factory()->create(['prenom' => 'paula', 'nom' => 'fictive', 'rue' => 'rue du test', 'localite' => 'échallens']);
        $this->assertSame(['Paula', 'Fictive', 'Rue du test', 'Échallens'], [$payeur->prenom, $payeur->nom, $payeur->rue, $payeur->localite]);

        $participant = Participant::factory()->create(['prenom' => 'léo', 'nom' => 'fictif']);
        $this->assertSame(['Léo', 'Fictif'], [$participant->fresh()->prenom, $participant->fresh()->nom]);

        $membre = User::factory()->create(['prenom' => 'anna', 'nom' => 'exemple', 'rue' => 'chemin vert', 'localite' => null]);
        $this->assertSame(['Anna', 'Exemple', 'Chemin vert', null], [$membre->prenom, $membre->nom, $membre->rue, $membre->localite]);

        $membre->update(['nom' => 'autre']);
        $this->assertSame('Autre', $membre->fresh()->nom);
    }
}
