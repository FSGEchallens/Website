<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Inscriptions\FicheInscription;
use App\Models\Cours;
use App\Models\Groupe;
use App\Models\Inscription;
use App\Models\Participant;
use App\Models\Payeur;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FicheInscriptionTest extends TestCase
{
    use RefreshDatabase;

    private function inscription(Cours $cours, array $participant = []): Inscription
    {
        return Inscription::factory()->create([
            'cours_id' => $cours->id, 'statut' => 'nouvelle', 'cours_origine' => 'Ancien libellé - Mardi',
            'participant_id' => Participant::factory()->create(['prenom' => 'Léo', 'nom' => 'Fictif', 'mobile' => '079 pas valable'] + $participant)->id,
        ]);
    }

    public function test_lecture_champs_separes_sans_ancien_libelle_ni_badge(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $inscription = $this->inscription(Cours::factory()->create());

        Livewire::actingAs($comite)->test(FicheInscription::class, ['inscription' => $inscription->id])
            ->assertSee('✎ Modifier')
            ->assertSeeHtml('<dt>Prénom</dt><dd>Léo</dd>')
            ->assertSeeHtml('<dt>Nom</dt><dd>Fictif</dd>')
            ->assertDontSee('Ancien libellé')
            ->assertDontSee('badge--statut');
    }

    public function test_le_comite_modifie_inscription_gymnaste_et_representant(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $autreGroupe = Cours::factory()->create(['groupe_id' => Groupe::factory()->create(['nom' => 'Autre'])->id]);
        $inscription = $this->inscription(Cours::factory()->create());

        $page = Livewire::actingAs($comite)->test(FicheInscription::class, ['inscription' => $inscription->id])
            ->call('modifier')
            ->assertSet('edition', true)
            ->assertSet('gymnaste.prenom', 'Léo')
            // Le mobile repris de l'ancien site n'est pas vérifié tant qu'il n'est pas modifié ; un n° AVS modifié l'est.
            ->set('gymnaste.avs', '756.0000.0000.00')
            ->call('enregistrer')
            ->assertHasErrors('gymnaste.avs')
            ->set('gymnaste.avs', '7561234567897')
            ->set('gymnaste.prenom', 'théo')
            ->set('inscriptionForm.statut', 'inscrit')
            ->set('inscriptionForm.a_facturer', 'oui_special')
            ->set('inscriptionForm.info_facturation', '1 adulte avec ses 2 jumeaux, -40 %')
            ->set('inscriptionForm.cours_id', (string) $autreGroupe->id)
            ->set('representant.rue', 'rue neuve')
            ->set('representant.mobile', '078 111 22 33')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSet('edition', false)
            ->assertSee('Les modifications ont été enregistrées.');

        $inscription->refresh();
        $this->assertSame(['inscrit', 'oui_special', '1 adulte avec ses 2 jumeaux, -40 %', $autreGroupe->id], [$inscription->statut, $inscription->a_facturer, $inscription->info_facturation, $inscription->cours_id]);
        $this->assertSame('Théo', $inscription->participant->prenom);
        $this->assertSame('756.1234.5678.97', $inscription->participant->avs);
        $this->assertSame('079 pas valable', $inscription->participant->mobile);
        $this->assertSame('Rue neuve', $inscription->participant->payeur->rue);
        $this->assertSame('+41 78 111 22 33', $inscription->participant->payeur->mobile);
    }

    public function test_le_moniteur_change_de_cours_seulement_dans_le_meme_groupe(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $groupe = Groupe::factory()->create();
        $sonCours = Cours::factory()->create(['groupe_id' => $groupe->id, 'moniteurs' => [$moniteur->id], 'moniteurs_principaux' => [$moniteur->id]]);
        $memeGroupe = Cours::factory()->create(['groupe_id' => $groupe->id, 'jour' => 4]);
        $ailleurs = Cours::factory()->create();
        $inscription = $this->inscription($sonCours);

        $page = Livewire::actingAs($moniteur)->test(FicheInscription::class, ['inscription' => $inscription->id])
            ->call('modifier')
            ->assertSee('Vous pouvez choisir un autre cours de ce groupe.')
            ->set('inscriptionForm.cours_id', (string) $ailleurs->id)
            ->call('enregistrer')
            ->assertHasErrors('inscriptionForm.cours_id');
        $this->assertSame($sonCours->id, $inscription->fresh()->cours_id);

        // Cours du même groupe dont il n'est pas responsable : enregistré, puis retour à la liste.
        $page->set('inscriptionForm.cours_id', (string) $memeGroupe->id)
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertRedirect(route('inscriptions.gestion'));
        $this->assertSame($memeGroupe->id, $inscription->fresh()->cours_id);
    }

    public function test_adulte_inscrit_lui_meme_un_seul_nom(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        // Date de naissance mal saisie (1892) aussi sur les coordonnées, où le champ est caché pour un adulte.
        $payeur = Payeur::factory()->create(['prenom' => 'Anna', 'nom' => 'Adulte', 'date_naissance' => '1892-04-02']);
        $inscription = $this->inscription(Cours::factory()->create(), ['payeur_id' => $payeur->id, 'est_le_payeur' => true, 'prenom' => 'Anna', 'nom' => 'Adulte',
            'date_naissance' => '1892-04-02']);

        Livewire::actingAs($comite)->test(FicheInscription::class, ['inscription' => $inscription->id])
            ->assertSee('Adresse et coordonnées')
            ->call('modifier')
            ->set('gymnaste.nom', 'Mariée')
            ->set('gymnaste.date_naissance', '1992-04-02')
            ->set('gymnaste.sexe', 'f')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame(['Mariée', '1992-04-02'], [$payeur->fresh()->nom, $payeur->fresh()->date_naissance->toDateString()]);
        $this->assertSame(['1992-04-02', 'f'], [$inscription->participant->fresh()->date_naissance->toDateString(), $inscription->participant->fresh()->sexe]);
    }

    public function test_la_famille_n_affiche_pas_les_demissions_ni_annulations(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $cours = Cours::factory()->create();
        $inscription = $this->inscription($cours);
        $payeurId = $inscription->participant->payeur_id;

        foreach (['inscrit' => 'Active', 'demission' => 'Partie', 'annule' => 'Annulee'] as $statut => $prenom) {
            Inscription::factory()->create(['cours_id' => $cours->id, 'statut' => $statut,
                'participant_id' => Participant::factory()->create(['prenom' => $prenom, 'payeur_id' => $payeurId])->id]);
        }

        Livewire::actingAs($comite)->test(FicheInscription::class, ['inscription' => $inscription->id])
            ->assertSee('Autres inscriptions de la famille')
            ->assertSee('Active')->assertDontSee('Partie')->assertDontSee('Annulee');
    }
}
