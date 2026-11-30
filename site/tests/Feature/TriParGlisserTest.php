<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Cours\EditionPageGroupe;
use App\Livewire\Cours\GestionSalles;
use App\Livewire\Site\GestionResultats;
use App\Models\Batiment;
use App\Models\Groupe;
use App\Models\Resultat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Glisser-déposer (wire:sort) partout où il y a plusieurs photos ou logos.
 */
class TriParGlisserTest extends TestCase
{
    use RefreshDatabase;

    private function comite(): User
    {
        return User::factory()->avecRole(Role::Comite)->create();
    }

    public function test_photos_d_un_batiment(): void
    {
        $batiment = Batiment::factory()->create();
        $batiment->forceFill(['photos' => ['a.jpg', 'b.jpg', 'c.jpg']])->save();

        Livewire::actingAs($this->comite())->test(GestionSalles::class)
            ->call('modifier', $batiment->id)
            ->assertSee('wire:sort="trierPhotos"', false)
            ->call('trierPhotos', 'c.jpg', 0)
            ->assertSet('photos', ['c.jpg', 'a.jpg', 'b.jpg'])
            ->call('trierPhotos', 'inconnue.jpg', 0)
            ->assertSet('photos', ['c.jpg', 'a.jpg', 'b.jpg']);
    }

    public function test_photos_d_un_resultat(): void
    {
        $resultat = Resultat::factory()->create();
        $resultat->forceFill(['photos' => ['a.jpg', 'b.jpg']])->save();

        Livewire::actingAs($this->comite())->test(GestionResultats::class)
            ->call('modifier', $resultat->id)
            ->assertSee('wire:sort="trierPhotos"', false)
            ->call('trierPhotos', 'b.jpg', 0)
            ->assertSet('photos', ['b.jpg', 'a.jpg']);
    }

    public function test_logos_sous_la_presentation(): void
    {
        $groupe = Groupe::factory()->create();
        $groupe->forceFill(['logos_presentation' => ['l1.png', 'l2.png', 'l3.png']])->save();

        Livewire::actingAs($this->comite())->test(EditionPageGroupe::class, ['groupe' => $groupe])
            ->assertSee('wire:sort="trierLogos"', false)
            ->call('trierLogos', 'l1.png', 2)
            ->assertSet('logos', ['l2.png', 'l3.png', 'l1.png']);
    }
}
