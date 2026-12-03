<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Espace\Aide;
use App\Livewire\Espace\InformationsATelecharger;
use App\Models\DocumentMembre;
use App\Models\JournalModification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class InformationsATelechargerTest extends TestCase
{
    use RefreshDatabase;

    private function pdf(string $contenu = '%PDF-1.4 règlement'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('reglement.pdf', $contenu);
    }

    public function test_le_comite_ajoute_une_information_avec_pdf_et_lien(): void
    {
        Storage::fake('local');
        $comite = User::factory()->avecRole(Role::Comite)->create();

        Livewire::actingAs($comite)->test(InformationsATelecharger::class)
            ->call('ajouter')
            ->set('titre', 'Règlement des moniteurs')
            ->set('description', '<p>À lire <strong>avant</strong> la saison.<script>x</script></p>')
            ->set('lien', 'https://exemple.ch/infos')
            ->set('fichier', $this->pdf())
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSee('Règlement des moniteurs');

        $document = DocumentMembre::sole();
        $this->assertSame('<p>À lire <strong>avant</strong> la saison.</p>', $document->description);
        $this->assertSame('reglement.pdf', $document->nom_fichier);
        Storage::disk('local')->assertExists($document->cheminFichier());

        // Un membre connecté voit la liste et télécharge le PDF.
        $membre = User::factory()->create();
        $this->actingAs($membre)->get(route('documents.index'))
            ->assertOk()
            ->assertSee('Règlement des moniteurs')
            ->assertSee(route('documents.fichier', $document))
            ->assertSee('https://exemple.ch/infos')
            ->assertDontSee('+ Ajouter une information');
        $this->actingAs($membre)->get(route('documents.fichier', $document))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_le_comite_change_l_ordre(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $composant = Livewire::actingAs($comite)->test(InformationsATelecharger::class);

        foreach (['Premier', 'Deuxième', 'Troisième'] as $titre) {
            $composant->call('ajouter')->set('titre', $titre)->call('enregistrer')->assertHasNoErrors();
        }

        // Les nouvelles informations se placent en haut.
        $this->assertSame(['Troisième', 'Deuxième', 'Premier'], DocumentMembre::dansLOrdre()->pluck('titre')->all());

        $premier = DocumentMembre::where('titre', 'Premier')->sole();
        $composant->call('deplacer', $premier->id, -1)->assertSee('Monter');
        $this->assertSame(['Troisième', 'Premier', 'Deuxième'], DocumentMembre::dansLOrdre()->pluck('titre')->all());

        $this->actingAs(User::factory()->create())->get(route('documents.index'))
            ->assertSeeInOrder(['Troisième', 'Premier', 'Deuxième'])
            ->assertDontSee('aria-label="Monter"', false);

        Livewire::actingAs(User::factory()->create())->test(InformationsATelecharger::class)
            ->call('deplacer', $premier->id, -1)
            ->assertForbidden();
    }

    public function test_les_visiteurs_ne_voient_rien(): void
    {
        $document = DocumentMembre::factory()->create();

        $this->get(route('documents.index'))->assertRedirect(route('login'));
        $this->get(route('documents.fichier', $document))->assertRedirect(route('login'));
    }

    public function test_un_membre_ne_peut_pas_modifier(): void
    {
        Livewire::actingAs(User::factory()->create())->test(InformationsATelecharger::class)
            ->call('ajouter')
            ->assertForbidden();
    }

    public function test_un_faux_pdf_est_refuse_et_la_suppression_archive_le_fichier(): void
    {
        Storage::fake('local');
        $comite = User::factory()->avecRole(Role::Comite)->create();

        Livewire::actingAs($comite)->test(InformationsATelecharger::class)
            ->call('ajouter')
            ->set('titre', 'Faux')
            ->set('fichier', $this->pdf('<html>pas un pdf</html>'))
            ->call('enregistrer')
            ->assertHasErrors('fichier');

        Livewire::actingAs($comite)->test(InformationsATelecharger::class)
            ->call('ajouter')
            ->set('titre', 'Vrai')
            ->set('fichier', $this->pdf())
            ->call('enregistrer')
            ->assertHasNoErrors();

        $document = DocumentMembre::sole();
        $chemin = $document->cheminFichier();

        Livewire::actingAs($comite)->test(InformationsATelecharger::class)->call('supprimer', $document->id);

        $this->assertSame(0, DocumentMembre::count());
        Storage::disk('local')->assertMissing($chemin);
        $this->assertNotEmpty(JournalModification::where('sujet_type', DocumentMembre::class)->latest('id')->first()->fichiers);
    }

    public function test_la_page_aide_montre_les_guides_selon_le_niveau(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();

        Livewire::actingAs($comite)->test(Aide::class)
            ->assertSee('+ Ajouter un guide')
            ->call('ajouter')
            ->set('titre', 'Guide du comité')
            ->set('role_minimal', 'comite')
            ->call('enregistrer')
            ->assertHasNoErrors();
        Livewire::actingAs($comite)->test(Aide::class)
            ->call('ajouter')->set('titre', 'Guide des notes de frais')->call('enregistrer')->assertHasNoErrors();

        $guide = DocumentMembre::firstWhere('titre', 'Guide du comité');
        $this->assertSame('aide', $guide->rubrique);

        // Un membre ne voit que le guide pour tous ; les guides ne sont pas dans « Informations à télécharger ».
        $membre = User::factory()->create();
        Livewire::actingAs($membre)->test(Aide::class)
            ->assertSee('Guide des notes de frais')->assertDontSee('Guide du comité');
        Livewire::actingAs($comite)->test(InformationsATelecharger::class)->assertDontSee('Guide du comité');
        $this->actingAs($membre)->get(route('documents.fichier', $guide))->assertForbidden();
        $this->actingAs($membre)->get(route('aide.index'))->assertOk();
    }
}
