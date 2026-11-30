<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Cours\EditionPageGroupe;
use App\Models\Cours;
use App\Models\Groupe;
use App\Models\JournalModification;
use App\Models\SessionCours;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class EditionPageGroupeTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_moniteur_modifie_la_page_de_son_groupe(): void
    {
        Storage::fake('local');
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $groupe = Groupe::factory()->create(['nom' => 'Parent-enfant', 'prix' => 200]);
        Cours::factory()->for($groupe)->create(['moniteurs' => [$moniteur->id]]);

        // « Mes groupes » et le lien sur la page publique.
        $this->actingAs($moniteur)->get(route('groupes.mes-groupes'))->assertOk()->assertSee('Parent-enfant')->assertSee(route('groupes.edition', $groupe));
        $this->actingAs($moniteur)->get(route('groupes.show', $groupe->slug))->assertSee('Modifier la page')->assertDontSee('Gestion des groupes (nom');

        Livewire::actingAs($moniteur)
            ->test(EditionPageGroupe::class, ['groupe' => $groupe])
            ->set('age', '<p>Dès 2½ ans, jusqu’à l’entrée à l’école.</p>')
            ->set('description', '<p>Bouger <strong>ensemble</strong><script>x</script></p>')
            ->set('prerequis', '<p>Aucun prérequis !</p>')
            ->set('concours', '<p>Journée jeunesse ACVG.</p>')
            ->set('nouvellesPhotos', [UploadedFile::fake()->image('a.jpg', 1600, 900)])
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertRedirect(route('groupes.show', $groupe->slug));

        $groupe->refresh();
        $this->assertSame('<p>Dès 2½ ans, jusqu’à l’entrée à l’école.</p>', $groupe->age);
        $this->assertSame('<p>Bouger <strong>ensemble</strong></p>', $groupe->description);
        $this->assertCount(1, $groupe->photos);
        $this->assertSame('200.00', $groupe->prix, 'Le prix ne change pas.');
        $this->assertTrue(JournalModification::where('sujet_type', Groupe::class)->where('sujet_id', $groupe->id)->where('user_id', $moniteur->id)->exists());
    }

    public function test_logos_sous_la_presentation(): void
    {
        Storage::fake('local');
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $groupe = Groupe::factory()->create();
        Cours::factory()->for($groupe)->create(['moniteurs' => [$moniteur->id]]);
        $logo = fn () => UploadedFile::fake()->image('logo.png', 900, 300);

        Livewire::actingAs($moniteur)
            ->test(EditionPageGroupe::class, ['groupe' => $groupe])
            ->set('nouveauxLogos', [$logo(), $logo(), $logo(), $logo(), $logo(), $logo()])
            ->call('enregistrer')
            ->assertHasErrors('nouveauxLogos');

        Livewire::actingAs($moniteur)
            ->test(EditionPageGroupe::class, ['groupe' => $groupe])
            ->set('nouveauxLogos', [$logo(), $logo()])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $groupe->refresh();
        $this->assertCount(2, $groupe->logos_presentation);
        [$largeur] = getimagesizefromstring(Storage::disk('local')->get('groupes/'.$groupe->logos_presentation[0]));
        $this->assertSame(400, $largeur);

        $this->get(route('groupes.show', $groupe->slug))
            ->assertSeeInOrder(['Présentation', $groupe->urlLogoPresentation(0), $groupe->urlLogoPresentation(1)], false);
        $this->get($groupe->urlLogoPresentation(1))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_delai_du_diaporama_de_1_a_10_secondes(): void
    {
        Storage::fake('local');
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $groupe = Groupe::factory()->create();
        Cours::factory()->for($groupe)->create(['moniteurs' => [$moniteur->id]]);

        Livewire::actingAs($moniteur)
            ->test(EditionPageGroupe::class, ['groupe' => $groupe])
            ->assertSet('delai_diaporama', 5)
            // Pas de réglage du délai tant qu'il n'y a pas au moins 2 photos.
            ->assertDontSee('Délai du diaporama')
            ->set('nouvellesPhotos', [UploadedFile::fake()->image('a.jpg', 1600, 900), UploadedFile::fake()->image('b.jpg', 1600, 900)])
            ->assertSee('Délai du diaporama')
            ->set('delai_diaporama', 11)
            ->call('enregistrer')
            ->assertHasErrors('delai_diaporama')
            ->set('delai_diaporama', 3)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame(3, $groupe->fresh()->delai_diaporama);
        $this->get(route('groupes.show', $groupe->slug))->assertSee('x-data="carrousel(2, 3)"', false);
    }

    public function test_glisser_deposer_pour_ordonner_les_photos(): void
    {
        Storage::fake('local');
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $groupe = Groupe::factory()->create();

        Livewire::actingAs($comite)->test(EditionPageGroupe::class, ['groupe' => $groupe])
            ->set('nouvellesPhotos', [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.jpg', 800, 600), UploadedFile::fake()->image('c.jpg', 800, 600)])
            ->call('enregistrer')
            ->assertHasNoErrors();

        [$a, $b, $c] = $groupe->fresh()->photos;

        Livewire::actingAs($comite)->test(EditionPageGroupe::class, ['groupe' => $groupe->fresh()])
            ->assertSee('wire:sort="trierPhotos"', false)
            ->call('trierPhotos', $c, 0)
            ->assertSet('photos', [$c, $a, $b])
            ->call('trierPhotos', $a, 2)
            ->assertSet('photos', [$c, $b, $a])
            // Une photo inconnue est ignorée.
            ->call('trierPhotos', 'inconnue.jpg', 0)
            ->assertSet('photos', [$c, $b, $a])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame([$c, $b, $a], $groupe->fresh()->photos);
    }

    public function test_le_moniteur_d_une_session_peut_aussi_modifier(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $cours = Cours::factory()->create();
        SessionCours::factory()->for($cours)->create(['moniteurs' => [$moniteur->id]]);

        Livewire::actingAs($moniteur)->test(EditionPageGroupe::class, ['groupe' => $cours->groupe])->assertOk();
    }

    public function test_un_autre_moniteur_ne_peut_pas_modifier(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $groupe = Groupe::factory()->create();
        Cours::factory()->for($groupe)->create(['moniteurs' => [User::factory()->avecRole(Role::Moniteur)->create()->id]]);
        // Moniteur d'un cours inactif : pas de droit non plus.
        Cours::factory()->for($groupe)->create(['moniteurs' => [$moniteur->id], 'actif' => false]);

        Livewire::actingAs($moniteur)->test(EditionPageGroupe::class, ['groupe' => $groupe])->assertForbidden();
        $this->actingAs($moniteur)->get(route('groupes.edition', $groupe))->assertForbidden();
        $this->actingAs($moniteur)->get(route('groupes.show', $groupe->slug))->assertDontSee('Modifier la page');
        $this->actingAs(User::factory()->create())->get(route('groupes.mes-groupes'))->assertForbidden();
    }

    public function test_le_comite_peut_modifier_toutes_les_pages(): void
    {
        $groupe = Groupe::factory()->create();

        Livewire::actingAs(User::factory()->avecRole(Role::Comite)->create())
            ->test(EditionPageGroupe::class, ['groupe' => $groupe])
            ->set('prerequis', '<p>Entrée sur sélection !</p>')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame('<p>Entrée sur sélection !</p>', $groupe->fresh()->prerequis);
    }
}
