<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Inscriptions\FormulaireInscription;
use App\Livewire\Site\DocumentConditions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ConditionsGeneralesTest extends TestCase
{
    use RefreshDatabase;

    public function test_sans_pdf_le_formulaire_renvoie_aux_tarifs(): void
    {
        Storage::fake('local');

        Livewire::test(FormulaireInscription::class)->assertDontSee('Conditions générales (PDF)');
        $this->get(route('inscription.conditions'))->assertNotFound();
    }

    public function test_le_comite_met_en_ligne_le_pdf_et_le_formulaire_y_renvoie(): void
    {
        Storage::fake('local');
        $comite = User::factory()->avecRole(Role::Comite)->create();

        // Le bloc de gestion n'apparaît que pour le comité.
        $this->get(route('inscription'))->assertOk()->assertDontSee('Choisir le PDF');
        $this->actingAs($comite)->get(route('inscription'))->assertSee('Choisir le PDF');

        Livewire::actingAs($comite)->test(DocumentConditions::class)
            ->set('fichier', UploadedFile::fake()->createWithContent('cgv.pdf', 'pas un pdf'))
            ->call('enregistrer')
            ->assertHasErrors('fichier');

        Livewire::actingAs($comite)->test(DocumentConditions::class)
            ->set('fichier', UploadedFile::fake()->createWithContent('cgv.pdf', '%PDF-1.4 saison 2026-2027'))
            ->call('enregistrer')
            ->assertRedirect(route('inscription'));

        Storage::disk('local')->assertExists(DocumentConditions::CHEMIN);
        $this->get(route('inscription.conditions'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        Livewire::test(FormulaireInscription::class)->assertSee(route('inscription.conditions'));

        // Un membre ne peut pas remplacer le PDF.
        Livewire::actingAs(User::factory()->create())->test(DocumentConditions::class)->assertForbidden();
    }
}
