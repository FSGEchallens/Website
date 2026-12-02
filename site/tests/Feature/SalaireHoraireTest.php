<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Membres\FicheMembre;
use App\Livewire\Membres\SalairesHoraires;
use App\Models\JournalModification;
use App\Models\SalaireHoraire;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SalaireHoraireTest extends TestCase
{
    use RefreshDatabase;

    private function comite(): User
    {
        return User::factory()->avecRole(Role::Comite)->create();
    }

    public function test_salaire_valable_a_une_date(): void
    {
        $moniteur = User::factory()->create();
        SalaireHoraire::create(['user_id' => $moniteur->id, 'valable_des' => '2026-01-01', 'montant' => 25, 'motif' => 'Début']);
        SalaireHoraire::create(['user_id' => $moniteur->id, 'valable_des' => '2026-12-01', 'montant' => 30, 'motif' => 'Brevet J+S']);

        $this->assertNull($moniteur->salaireHoraireAu('2025-12-31'));
        $this->assertSame(25.0, $moniteur->salaireHoraireAu('2026-11-30'));
        $this->assertSame(30.0, $moniteur->salaireHoraireAu('2026-12-01'));
        $this->assertSame(30.0, $moniteur->salaireHoraireAu('2027-05-01'));
    }

    public function test_le_comite_ajoute_un_salaire_avec_date_et_motif_obligatoire(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();

        Livewire::actingAs($this->comite())->test(FicheMembre::class, ['membre' => $moniteur])
            ->assertSee('Salaire horaire')->assertSeeLivewire(SalairesHoraires::class);

        $tableau = Livewire::actingAs($this->comite())->test(SalairesHoraires::class, ['membre' => $moniteur])
            ->call('ouvrirAjout')->assertSet('ajout', true)
            ->set('valable_des', '2026-09-01')->set('montant', '25,50')->call('ajouter')->assertHasErrors('motif')
            ->set('motif', 'Brevet J+S obtenu')->call('ajouter')->assertHasNoErrors()
            ->assertSee('01.09.2026')->assertSee('25.50')->assertSee('Brevet J+S obtenu');

        $salaire = SalaireHoraire::sole();
        $this->assertSame(['25.50', 'Brevet J+S obtenu'], [$salaire->montant, $salaire->motif]);
        $this->assertTrue(JournalModification::where('sujet_type', SalaireHoraire::class)->exists());

        // Même date : refusé ; suppression d'une ligne.
        $tableau->call('ouvrirAjout')->set('valable_des', '2026-09-01')->set('montant', '30')->set('motif', 'Doublon')->call('ajouter')->assertHasErrors('valable_des');
        $tableau->call('supprimer', $salaire->id);
        $this->assertSame(0, SalaireHoraire::count());
    }

    public function test_le_comite_ne_modifie_pas_le_salaire_d_un_administrateur(): void
    {
        $admin = User::factory()->avecRole(Role::Administrateur)->create();

        Livewire::actingAs($this->comite())->test(SalairesHoraires::class, ['membre' => $admin])->assertForbidden();
        Livewire::actingAs($admin)->test(SalairesHoraires::class, ['membre' => $admin])->call('ouvrirAjout')->assertSet('ajout', true);
    }

    public function test_le_membre_voit_son_historique_en_lecture_seule(): void
    {
        $membre = User::factory()->avecRole(Role::Moniteur)->create();
        SalaireHoraire::create(['user_id' => $membre->id, 'valable_des' => '2026-01-01', 'montant' => 27.5, 'motif' => 'Saison 2026']);

        $this->actingAs($membre)->get(route('profil'))->assertOk()->assertSee('27.50')->assertSee('Saison 2026');
        Livewire::actingAs($membre)->test(SalairesHoraires::class, ['membre' => $membre, 'lectureSeule' => true])
            ->assertDontSee('+ Nouveau salaire')->call('ouvrirAjout')->assertForbidden();

        // Sans salaire : rien n'est affiché dans le profil.
        $autre = User::factory()->create();
        $this->actingAs($autre)->get(route('profil'))->assertOk()->assertDontSee('Salaire horaire');
    }

    public function test_modifier_une_ligne_de_salaire(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $ancien = SalaireHoraire::create(['user_id' => $moniteur->id, 'valable_des' => '2026-01-01', 'montant' => 25, 'motif' => 'Début']);
        $salaire = SalaireHoraire::create(['user_id' => $moniteur->id, 'valable_des' => '2026-09-01', 'montant' => 28, 'motif' => 'Faute de frappe']);

        Livewire::actingAs($this->comite())->test(SalairesHoraires::class, ['membre' => $moniteur])
            ->call('modifier', $salaire->id)->assertSee('Modifier le salaire horaire')
            ->assertSet('montant', '28.00')->assertSet('valable_des', '2026-09-01')
            // Une autre ligne commence déjà le 01.01.2026 : refusé.
            ->set('valable_des', '2026-01-01')->call('ajouter')->assertHasErrors('valable_des')
            ->set('valable_des', '2026-08-15')->set('montant', '29.50')->set('motif', 'Brevet J+S obtenu')->call('ajouter')->assertHasNoErrors()
            ->assertSee('Le salaire horaire a été modifié.');

        $salaire->refresh();
        $this->assertSame(['2026-08-15', '29.50', 'Brevet J+S obtenu'], [$salaire->valable_des->toDateString(), $salaire->montant, $salaire->motif]);
        $this->assertSame(2, SalaireHoraire::count());
        $this->assertSame('25.00', $ancien->fresh()->montant);
    }
}
