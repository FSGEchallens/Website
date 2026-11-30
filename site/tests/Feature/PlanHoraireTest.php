<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Batiment;
use App\Models\Cours;
use App\Models\Groupe;
use App\Models\Salle;
use App\Models\User;
use App\Services\PlanHoraire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanHoraireTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_horaire_des_cours_et_sessions(): void
    {
        $batiment = Batiment::factory()->create(['nom' => 'Echallens, Court-Champ 3-4']);
        $cc3 = Salle::factory()->for($batiment)->create(['nom' => 'Salle 3', 'acronyme' => 'CC3']);
        $cc4 = Salle::factory()->for($batiment)->create(['nom' => 'Salle 4', 'acronyme' => 'CC4']);
        $responsable = User::factory()->avecRole(Role::Moniteur)->create(['prenom' => 'Odile', 'nom' => 'Fictive']);
        $aide = User::factory()->avecRole(Role::Moniteur)->create(['prenom' => 'Kim', 'nom' => 'Exemple']);

        $enfantine = Groupe::factory()->create(['nom' => 'Enfantines', 'age' => '<p>1-2 Harmos</p>', 'visible' => true]);
        Cours::factory()->create(['groupe_id' => $enfantine->id, 'jour' => 2, 'heure_debut' => '17:45', 'heure_fin' => '18:45',
            'salles' => [$cc4->id], 'moniteurs' => [$aide->id, $responsable->id], 'moniteurs_principaux' => [$responsable->id], 'remarque' => '<p>COMPLET</p>']);
        Cours::factory()->create(['groupe_id' => $enfantine->id, 'jour' => 2, 'heure_debut' => '16:30', 'heure_fin' => '17:30', 'salles' => [$cc4->id]]);

        $agres = Groupe::factory()->create(['nom' => 'Agrès kids concours', 'visible' => true]);
        $concours = Cours::factory()->create(['groupe_id' => $agres->id, 'jour' => null, 'heure_debut' => null, 'heure_fin' => null,
            'salles' => [$cc3->id, $cc4->id], 'moniteurs' => [$aide->id], 'moniteurs_principaux' => [$aide->id]]);
        $concours->sessions()->create(['jour' => 2, 'heure_debut' => '18:00', 'heure_fin' => '20:00']);
        $concours->sessions()->create(['jour' => 4, 'heure_debut' => '18:00', 'heure_fin' => '20:00', 'salles' => [$cc3->id]]);

        // Exclus : cours inactif, groupe masqué.
        Cours::factory()->create(['groupe_id' => $agres->id, 'jour' => 1, 'heure_debut' => '08:00', 'heure_fin' => '09:00', 'actif' => false]);
        Cours::factory()->create(['groupe_id' => Groupe::factory()->create(['nom' => 'Groupe caché', 'visible' => false])->id, 'jour' => 1]);

        $plan = app(PlanHoraire::class)->construire();

        $this->assertSame(['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi'], array_values($plan['jours']));
        $this->assertSame([], $plan['colonnes'][1]);
        $this->assertSame(['16h30 - 17h30', '17h45 - 18h45', '18h00 - 20h00'], array_column($plan['colonnes'][2], 'horaire'));
        $this->assertSame(3, $plan['lignes']);

        $mardi = $plan['colonnes'][2][1];
        $this->assertSame('CC4', $mardi['salles']);
        $this->assertArrayNotHasKey('age', $mardi);
        $this->assertSame(['Odile Fictive', 'Kim Exemple'], $mardi['moniteurs']);
        $this->assertSame('COMPLET', $mardi['remarque']);

        $this->assertSame('CC3 + CC4', $plan['colonnes'][2][2]['salles']);
        $this->assertSame('CC3', $plan['colonnes'][4][0]['salles']);
        $this->assertSame(['Kim Exemple'], $plan['colonnes'][4][0]['moniteurs']);
    }

    public function test_acces_et_version_a_imprimer(): void
    {
        Cours::factory()->create(['groupe_id' => Groupe::factory()->create(['nom' => 'Zumba', 'visible' => true])->id, 'jour' => 1, 'heure_debut' => '20:00', 'heure_fin' => '21:00']);

        $this->actingAs(User::factory()->create())->get(route('plan-horaire'))->assertForbidden();

        $this->actingAs(User::factory()->avecRole(Role::Moniteur)->create());
        $this->get(route('plan-horaire'))->assertOk()->assertSee('Plan horaire')->assertSee('20h00 - 21h00')->assertSee('Zumba');
        $this->get(route('plan-horaire', ['impression' => 1]))->assertOk()->assertSee('size: A4 landscape', false)->assertSee('Zumba');

        // Export Word : document .docx valide, en A4 paysage, avec le créneau.
        $reponse = $this->get(route('plan-horaire', ['format' => 'docx']))->assertOk()->assertDownload('plan-horaire-'.now()->format('Y-m-d').'.docx');
        $chemin = $reponse->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($chemin));
        $document = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        $this->assertNotFalse(simplexml_load_string($document));
        $this->assertStringContainsString('w:orient="landscape"', $document);
        $this->assertStringContainsString('20h00 - 21h00', $document);
        $this->assertStringContainsString('Zumba', $document);
    }
}
