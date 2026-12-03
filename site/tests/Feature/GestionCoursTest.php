<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Cours\GestionCours;
use App\Models\Batiment;
use App\Models\Cours;
use App\Models\Decompte;
use App\Models\Groupe;
use App\Models\Inscription;
use App\Models\JournalModification;
use App\Models\LigneDecompte;
use App\Models\Salle;
use App\Models\SessionCours;
use App\Models\User;
use App\Services\PlanHoraire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GestionCoursTest extends TestCase
{
    use RefreshDatabase;

    private function comite(): User
    {
        return User::factory()->avecRole(Role::Comite)->create();
    }

    public function test_la_page_est_reservee_au_comite_et_a_l_administrateur(): void
    {
        $this->get(route('cours.gestion'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->avecRole(Role::Moniteur)->create())->get(route('cours.gestion'))->assertForbidden();
        $this->actingAs($this->comite())->get(route('cours.gestion'))->assertOk()->assertSee('<h1>Groupes</h1>', false);
    }

    public function test_l_arbre_affiche_groupes_cours_et_sessions(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create(['prenom' => 'Léa', 'nom' => 'Exemple']);
        $groupe = Groupe::factory()->create(['nom' => 'Agrès test', 'prix' => 300]);
        $cours = Cours::factory()->for($groupe)->create(['jour' => null, 'heure_debut' => null, 'heure_fin' => null, 'moniteurs' => [$moniteur->id]]);
        SessionCours::factory()->for($cours)->create(['jour' => 2, 'heure_debut' => '18:00', 'heure_fin' => '20:00']);
        SessionCours::factory()->for($cours)->create(['jour' => 4, 'heure_debut' => '18:00', 'heure_fin' => '20:00', 'salles' => [Salle::factory()->create(['nom' => 'Salle B'])->id]]);

        Livewire::actingAs($this->comite())
            ->test(GestionCours::class)
            ->assertSee('Agrès test')
            ->assertSee('CHF 300')
            ->assertSee('2 sessions par semaine')
            ->assertSee('Mardi 18:00–20:00')
            ->assertSee('Jeudi 18:00–20:00')
            ->assertSee('Léa Exemple (comme le cours)')
            ->assertSee('Salle B');
    }

    public function test_creer_un_groupe_puis_un_cours_avec_moniteurs(): void
    {
        $principal = User::factory()->avecRole(Role::Moniteur)->create();
        $second = User::factory()->avecRole(Role::Comite)->create();

        $composant = Livewire::actingAs($this->comite())
            ->test(GestionCours::class)
            ->call('nouveauGroupe')
            ->set('donnees.nom', 'Gym-danse plaisir')
            ->set('donnees.description', '<p>Texte <script>alert(1)</script></p>')
            ->set('donnees.prix', '220')
            ->set('donnees.age', '<p>De <strong>6</strong> à 7 ans<script>x</script></p>')
            ->set('donnees.infos_tarif', '<ul><li>3 cours d’essai</li><li onclick="x">Assurance</li></ul>')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $groupe = Groupe::firstOrFail();
        $this->assertSame('gym-danse-plaisir', $groupe->slug);
        $this->assertSame('jeunesse', $groupe->categorie, 'Jeunesse par défaut.');

        $composant->call('modifierGroupe', $groupe->id)
            ->assertSee('<option value="adulte">Adulte</option>', false)
            ->assertSee('<option value="parents-enfants">Parents-enfants</option>', false)
            ->set('donnees.categorie', 'autre')
            ->call('enregistrer')
            ->assertHasErrors(['donnees.categorie' => 'in'])
            ->set('donnees.categorie', 'adulte')
            ->call('enregistrer')
            ->assertHasNoErrors();
        $this->assertSame('Adulte', $groupe->fresh()->libelleCategorie());

        // L'adresse n'est pas affichée, et reste la même si le nom change ; un 2e groupe du même nom en reçoit une autre.
        $composant->call('modifierGroupe', $groupe->id)
            ->assertDontSee('Adresse de la page')
            ->set('donnees.nom', 'Gym-danse plaisir (6-7 ans)')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->call('nouveauGroupe')
            ->set('donnees.nom', 'Gym-danse plaisir')
            ->call('enregistrer')
            ->assertHasNoErrors();
        $this->assertSame('gym-danse-plaisir', $groupe->fresh()->slug);
        $this->assertSame('gym-danse-plaisir-2', Groupe::latest('id')->first()->slug);
        $this->assertStringNotContainsString('script', (string) $groupe->description);
        $this->assertSame('220.00', $groupe->prix);
        $this->assertSame('<p>De <strong>6</strong> à 7 ans</p>', $groupe->age);
        $this->assertStringNotContainsString('onclick', (string) $groupe->infos_tarif);
        $this->assertStringContainsString('<li>Assurance</li>', (string) $groupe->infos_tarif);

        $composant->call('nouveauCours', $groupe->id)
            ->set('donnees.jour', '1')
            ->set('donnees.heure_debut', '17:30')
            ->set('donnees.heure_fin', '18:30')
            ->set('donnees.salle', 'Echallens, Court-Champ 4')
            ->set('moniteurAAjouter', $second->id)->call('ajouterMoniteur')
            // Le premier ajouté est coché « Principal » d'office.
            ->assertSet('donnees.principaux', [$second->id])
            ->set('moniteurAAjouter', $principal->id)->call('ajouterMoniteur')
            ->assertSee('Principal')
            // Plusieurs moniteurs principaux possibles.
            ->set('donnees.principaux', [(string) $second->id, (string) $principal->id])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $cours = Cours::firstOrFail();
        $this->assertSame([$second->id, $principal->id], $cours->moniteurs);
        $this->assertSame([$second->id, $principal->id], $cours->idsMoniteursPrincipaux());
        $this->assertTrue($cours->estMoniteurPrincipal($principal->id));

        // Décocher puis retirer un moniteur.
        $composant->call('modifierCours', $cours->id)
            ->assertSet('donnees.principaux', [$second->id, $principal->id])
            ->set('donnees.principaux', [(string) $principal->id])
            ->call('retirerMoniteur', 0)
            ->assertSet('donnees.moniteurs', [$principal->id])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame([$principal->id], $cours->fresh()->moniteurs);
        $this->assertSame([$principal->id], $cours->fresh()->idsMoniteursPrincipaux());
        $this->assertSame('Lundi 17:30–18:30', $cours->libelleHoraire());
        $this->assertTrue(JournalModification::where('sujet_type', Cours::class)->exists());
    }

    public function test_tous_les_membres_sont_proposes_et_la_salle_se_choisit_dans_la_liste(): void
    {
        $membre = User::factory()->avecRole(Role::Membre)->create(['prenom' => 'Zoé', 'nom' => 'Simplemembre']);
        $courtChamp = Batiment::factory()->create(['nom' => 'Echallens, Court-Champ']);
        $salle = Salle::factory()->for($courtChamp)->create(['nom' => 'Salle 3', 'acronyme' => 'CC3']);
        $salle4 = Salle::factory()->for($courtChamp)->create(['nom' => 'Salle 4', 'acronyme' => 'CC4']);
        $ailleurs = Salle::factory()->for(Batiment::factory()->create(['nom' => 'Poliez-le-Grand']))->create(['nom' => 'Grande salle']);
        $groupe = Groupe::factory()->create();

        Livewire::actingAs($this->comite())
            ->test(GestionCours::class)
            ->call('nouveauCours', $groupe->id)
            ->assertSee('Simplemembre Zoé')
            // Liste déroulante à cases à cocher, groupées par bâtiment.
            ->assertSee('<div class="choix-multiple__titre">Echallens, Court-Champ</div>', false)
            ->assertSee('<div class="choix-multiple__titre">Poliez-le-Grand</div>', false)
            ->set('moniteurAAjouter', $membre->id)->call('ajouterMoniteur')
            ->set('donnees.salles', [(string) $salle->id])
            // Une salle d'un autre bâtiment cochée en plus : fenêtre « OK »…
            ->set('donnees.salles', [(string) $salle->id, (string) $ailleurs->id])
            ->assertSet('sallesRefusees', [$ailleurs->id])
            ->assertSee('Les salles d’un cours doivent être dans le même bâtiment.')
            // … l'enregistrement est refusé tant qu'elle est cochée…
            ->call('enregistrer')
            ->assertHasErrors('donnees.salles')
            // … et OK la décoche.
            ->call('confirmerRefusSalles')
            ->assertSet('sallesRefusees', [])
            ->assertSet('donnees.salles', [$salle->id])
            // … deux salles du même bâtiment : accepté.
            ->set('donnees.salles', [(string) $salle->id, (string) $salle4->id])
            ->assertHasNoErrors()
            ->call('enregistrer')
            ->assertHasNoErrors();

        $cours = Cours::firstOrFail();
        $this->assertSame([$membre->id], $cours->moniteurs);
        $this->assertSame([$salle->id, $salle4->id], $cours->salles);

        // Dans l'arbre : les acronymes des salles (plus courts) ; sans acronyme, le libellé complet.
        Livewire::actingAs($this->comite())->test(GestionCours::class)->assertSee('CC3 + CC4')->assertDontSee('Court-Champ – Salle 3');
        $salle4->update(['acronyme' => null]);
        Livewire::actingAs($this->comite())->test(GestionCours::class)->assertSee('CC3 + Echallens, Court-Champ – Salle 4');
    }

    public function test_des_salles_de_batiments_differents_sont_refusees(): void
    {
        $a = Salle::factory()->create();
        $b = Salle::factory()->create();

        Livewire::actingAs($this->comite())
            ->test(GestionCours::class)
            ->call('nouveauCours', Groupe::factory()->create()->id)
            ->set('donnees.salles', [$a->id, $b->id])
            ->call('enregistrer')
            ->assertHasErrors('donnees.salles');
    }

    public function test_un_moniteur_ou_une_salle_inconnus_sont_refuses(): void
    {
        $groupe = Groupe::factory()->create();

        Livewire::actingAs($this->comite())
            ->test(GestionCours::class)
            ->call('nouveauCours', $groupe->id)
            ->set('donnees.moniteurs', [999999])
            ->set('donnees.salles', [999999])
            ->call('enregistrer')
            ->assertHasErrors(['donnees.moniteurs.0', 'donnees.salles.0']);
    }

    public function test_un_cours_avec_sessions_n_a_plus_d_horaire_propre(): void
    {
        $cours = Cours::factory()->create(['jour' => 2, 'heure_debut' => '18:00', 'heure_fin' => '19:00']);

        $composant = Livewire::actingAs($this->comite())
            ->test(GestionCours::class)
            ->call('modifierCours', $cours->id)
            ->assertSee('Début')
            // Première session : l'horaire du cours est vidé.
            ->call('nouvelleSession', $cours->id)
            ->set('donnees.jour', '4')->set('donnees.heure_debut', '18:00')->set('donnees.heure_fin', '20:00')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertNull($cours->fresh()->jour);
        $this->assertNull($cours->fresh()->heure_debut);

        // Dans la fiche du cours, le jour et les heures ne sont plus proposés.
        $composant->call('modifierCours', $cours->id)
            ->assertSee('Ce cours a')
            ->assertDontSee('id="champ-jour"', false)
            ->set('donnees.jour', '1')->set('donnees.heure_debut', '10:00')->set('donnees.heure_fin', '11:00')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertNull($cours->fresh()->jour, 'Ignoré pour un cours avec sessions.');
    }

    public function test_trier_les_moniteurs(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->avecRole(Role::Moniteur)->create()->all();
        $cours = Cours::factory()->create(['moniteurs' => [$a->id, $b->id, $c->id], 'moniteurs_principaux' => [$a->id]]);

        Livewire::actingAs($this->comite())
            ->test(GestionCours::class)
            ->call('modifierCours', $cours->id)
            ->assertSee('wire:sort="trierMoniteurs"', false)
            // Glisser-déposer : C en premier.
            ->call('trierMoniteurs', $c->id, 0)
            ->assertSet('donnees.moniteurs', [$c->id, $a->id, $b->id])
            // Flèche : A descend d'un cran.
            ->call('deplacerMoniteur', 1, 1)
            ->assertSet('donnees.moniteurs', [$c->id, $b->id, $a->id])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame([$c->id, $b->id, $a->id], $cours->fresh()->moniteurs);
        $this->assertSame([$a->id], $cours->fresh()->idsMoniteursPrincipaux(), 'Les coches « Principal » ne bougent pas.');
    }

    public function test_horaire_d_une_session_obligatoire_et_fin_apres_debut(): void
    {
        $cours = Cours::factory()->create();

        Livewire::actingAs($this->comite())
            ->test(GestionCours::class)
            ->call('nouvelleSession', $cours->id)
            ->call('enregistrer')
            ->assertHasErrors(['donnees.jour', 'donnees.heure_debut', 'donnees.heure_fin'])
            ->set('donnees.jour', '4')
            ->set('donnees.heure_debut', '20:00')
            ->set('donnees.heure_fin', '18:00')
            ->call('enregistrer')
            ->assertHasErrors(['donnees.heure_fin' => 'after']);
    }

    public function test_un_groupe_avec_des_cours_ne_peut_pas_etre_supprime(): void
    {
        $cours = Cours::factory()->create();

        Livewire::actingAs($this->comite())
            ->test(GestionCours::class)
            ->call('supprimer', 'groupe', $cours->groupe_id)
            ->assertSee('Supprimez d’abord les cours')
            ->call('supprimer', 'cours', $cours->id)
            ->call('supprimer', 'groupe', $cours->groupe_id);

        $this->assertSame(0, Groupe::count());
    }

    public function test_changer_l_ordre_des_groupes(): void
    {
        $a = Groupe::factory()->create(['ordre' => 1]);
        $b = Groupe::factory()->create(['ordre' => 2]);

        Livewire::actingAs($this->comite())
            ->test(GestionCours::class)
            ->call('deplacer', 'groupe', $b->id, -1);

        $this->assertSame([$b->id, $a->id], Groupe::dansLOrdre()->pluck('id')->all());
    }

    public function test_un_moniteur_ne_peut_rien_modifier(): void
    {
        Livewire::actingAs(User::factory()->avecRole(Role::Moniteur)->create())
            ->test(GestionCours::class)
            ->assertForbidden();
    }

    public function test_pas_de_suppression_si_des_donnees_y_sont_liees(): void
    {
        $groupe = Groupe::factory()->create(['nom' => 'Agrès']);
        $cours = Cours::factory()->create(['groupe_id' => $groupe->id]);
        Inscription::factory()->create(['cours_id' => $cours->id, 'statut' => 'demission']);

        Livewire::actingAs($this->comite())->test(GestionCours::class)
            ->call('supprimer', 'cours', $cours->id)->assertSee('inscription(s)')->assertSee('Actif');
        $this->assertModelExists($cours);

        $vide = Groupe::factory()->create(['nom' => 'Sans cours']);
        $decompte = Decompte::create(['user_id' => User::factory()->create()->id, 'titre' => 'Test', 'statut' => 'ouvert']);
        LigneDecompte::create(['decompte_id' => $decompte->id, 'type' => 'cours', 'groupe_id' => $vide->id, 'date' => '2026-11-03', 'quantite' => 60, 'taux' => 30, 'montant' => 30]);

        Livewire::actingAs($this->comite())->test(GestionCours::class)
            ->call('supprimer', 'groupe', $vide->id)->assertSee('notes de frais')->assertSee('Affiché');
        $this->assertModelExists($vide);
    }

    public function test_un_cours_a_des_aide_moniteurs_en_plus_des_moniteurs(): void
    {
        $groupe = Groupe::factory()->create(['nom' => 'Agrès aides']);
        $cours = Cours::factory()->create(['groupe_id' => $groupe->id, 'jour' => 2, 'heure_debut' => '18:00', 'heure_fin' => '19:00']);
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $aide = User::factory()->avecRole(Role::AideMoniteur)->create(['prenom' => 'Léa', 'nom' => 'Aidante']);

        $composant = Livewire::actingAs($this->comite())->test(GestionCours::class)
            ->call('modifierCours', $cours->id)
            ->set('moniteurAAjouter', $moniteur->id)->call('ajouterMoniteur')
            ->set('aideAAjouter', $moniteur->id)->call('ajouterAide')
            ->assertSet('donnees.aides', [])
            ->set('aideAAjouter', $aide->id)->call('ajouterAide')
            ->assertSet('donnees.aides', [$aide->id])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $cours->refresh();
        $this->assertSame([$moniteur->id], $cours->idsMoniteurs());
        $this->assertSame([$aide->id], $cours->idsAides());
        $composant->assertSee('Aides : Léa Aidante');

        // Plan horaire et « Cours donnés ».
        $plan = app(PlanHoraire::class)->construire();
        $this->assertSame(['Léa Aidante'], $plan['colonnes'][2][0]['aides']);
        $this->assertTrue($aide->coursDonnes()->sole()['aide']);
        $this->assertSame(['moniteur ou aide-moniteur de 1 cours ou session(s)'], $aide->donneesLiees());
    }

    public function test_la_page_publique_affiche_les_aides_sous_les_moniteurs(): void
    {
        $groupe = Groupe::factory()->create(['nom' => 'Agrès public', 'visible' => true]);
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create(['prenom' => 'Odile', 'nom' => 'Exemple']);
        $aide = User::factory()->avecRole(Role::AideMoniteur)->create(['prenom' => 'Léa', 'nom' => 'Aidante']);
        Cours::factory()->create(['groupe_id' => $groupe->id, 'jour' => 2, 'heure_debut' => '18:00', 'heure_fin' => '19:30',
            'moniteurs' => [$moniteur->id], 'moniteurs_principaux' => [$moniteur->id], 'aides' => [$aide->id], 'actif' => true]);

        $this->get(route('groupes.show', $groupe->slug))->assertOk()
            ->assertSeeInOrder(['Moniteur·trice responsable', 'Odile Exemple', 'Aide-moniteur·trice', 'Léa Aidante']);
        $this->assertSame(1, substr_count($this->get(route('groupes.show', $groupe->slug))->getContent(), 'Écrire un message'), 'Pas de bouton pour l’aide.');
    }
}
