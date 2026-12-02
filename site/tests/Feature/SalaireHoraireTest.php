<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Membres\FicheMembre;
use App\Models\JournalModification;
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

    public function test_un_changement_demande_un_motif_inscrit_au_journal(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();

        $composant = Livewire::actingAs($this->comite())
            ->test(FicheMembre::class, ['membre' => $moniteur])
            // Le champ est visible pour tous les membres, même vide.
            ->assertSee('Salaire horaire (CHF)')
            ->call('modifier')
            ->assertSee('Salaire horaire (CHF)')
            ->set('salaire_horaire', '25,50')
            ->call('enregistrer')
            // Pas encore enregistré : la fenêtre du motif s'ouvre.
            ->assertSet('demanderMotif', true)
            ->assertSee('Motif du changement')
            ->call('enregistrer')
            ->assertHasErrors('motifSalaire');

        $this->assertNull($moniteur->fresh()->salaire_horaire);

        $composant->set('motifSalaire', 'Brevet J+S obtenu')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertRedirect(route('membres.index'));

        $this->assertSame('25.50', $moniteur->fresh()->salaire_horaire);

        $entree = JournalModification::where('sujet_type', User::class)->where('sujet_id', $moniteur->id)->latest('id')->firstOrFail();
        $this->assertSame('Motif du changement de salaire : Brevet J+S obtenu', $entree->note);
        $this->assertSame('25.50', $entree->nouvelles_valeurs['salaire_horaire'] ?? null);

        // Au survol du montant : infobulle avec le dernier motif enregistré.
        Livewire::actingAs($this->comite())
            ->test(FicheMembre::class, ['membre' => $moniteur->fresh()])
            ->assertSee('data-infobulle="Dernier motif ('.now()->timezone('Europe/Zurich')->format('d.m.Y'), false)
            ->assertSee(': Brevet J+S obtenu"', false);
    }

    public function test_pas_d_infobulle_sans_motif_enregistre(): void
    {
        $moniteur = User::factory()->create();
        $moniteur->forceFill(['salaire_horaire' => 30])->save();

        Livewire::actingAs($this->comite())
            ->test(FicheMembre::class, ['membre' => $moniteur])
            ->assertSee('Salaire horaire (CHF)')
            ->assertDontSee('Dernier motif');
    }

    public function test_sans_changement_de_salaire_aucun_motif_n_est_demande(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $moniteur->forceFill(['salaire_horaire' => 30])->save();

        Livewire::actingAs($this->comite())
            ->test(FicheMembre::class, ['membre' => $moniteur])
            ->assertSee('Salaire horaire (CHF)')
            ->call('modifier')
            ->set('localite', 'Echallens')
            ->call('enregistrer')
            ->assertSet('demanderMotif', false)
            ->assertRedirect(route('membres.index'));
    }

    public function test_annuler_la_fenetre_n_enregistre_rien(): void
    {
        $moniteur = User::factory()->create();

        Livewire::actingAs($this->comite())
            ->test(FicheMembre::class, ['membre' => $moniteur])
            ->call('modifier')
            ->set('salaire_horaire', '20')
            ->call('enregistrer')
            ->call('annulerMotif')
            ->assertSet('demanderMotif', false)
            ->assertNoRedirect();

        $this->assertNull($moniteur->fresh()->salaire_horaire);
    }

    public function test_le_membre_voit_son_salaire_seulement_s_il_est_renseigne(): void
    {
        $membre = User::factory()->create();

        $this->actingAs($membre)->get(route('profil'))->assertOk()->assertDontSee('Salaire horaire');

        $membre->forceFill(['salaire_horaire' => 27.5])->save();
        $this->actingAs($membre)->get(route('profil'))->assertSee('CHF 27.50 / heure');
    }
}
