<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Batiment;
use App\Models\Cours;
use App\Models\Groupe;
use App\Models\Salle;
use App\Models\SessionCours;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupesPublicsTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_menu_presente_les_groupes_par_categorie(): void
    {
        Groupe::factory()->create(['nom' => 'Baby test', 'slug' => 'baby-test', 'categorie' => 'parents-enfants']);
        Groupe::factory()->create(['nom' => 'Agrès test', 'slug' => 'agres-test', 'categorie' => 'jeunesse']);
        Groupe::factory()->create(['nom' => 'Zumba test', 'slug' => 'zumba-test', 'categorie' => 'adulte']);
        Groupe::factory()->create(['nom' => 'Groupe caché', 'categorie' => 'adulte', 'visible' => false]);

        $this->get(route('accueil'))
            ->assertOk()
            ->assertSeeInOrder(['Parents-enfants', 'Baby test', 'Jeunesse', 'Agrès test', 'Adulte', 'Zumba test', 'Tarifs et conditions'])
            ->assertSee(route('groupes.show', 'agres-test'))
            ->assertDontSee('Groupe caché');

        // Le menu est en cache : il est reconstruit quand un groupe change.
        Groupe::where('slug', 'zumba-test')->first()->update(['nom' => 'Zumba renommée']);
        $this->get(route('accueil'))->assertSee('Zumba renommée');
    }

    public function test_la_vue_d_ensemble_liste_les_groupes_visibles(): void
    {
        $groupe = Groupe::factory()->create(['nom' => 'Agrès test', 'categorie' => 'jeunesse', 'prix' => 250, 'age' => '<p>De 7 à 14 ans.</p>']);
        Cours::factory()->for($groupe)->create(['jour' => 4, 'heure_debut' => '18:00', 'heure_fin' => '20:00']);
        Groupe::factory()->create(['nom' => 'Groupe caché', 'visible' => false]);

        $this->get(route('groupes.index'))
            ->assertOk()
            ->assertSee('Agrès test')
            ->assertSee('De 7 à 14 ans.')
            ->assertSee('Jeudi 18:00–20:00')
            ->assertSee('CHF 250.–')
            ->assertDontSee('Groupe caché');
    }

    public function test_la_page_d_un_groupe(): void
    {
        $batiment = Batiment::factory()->create(['nom' => 'Echallens, Court-Champ 3-4', 'latitude' => 46.63638, 'longitude' => 6.63278]);
        $salle3 = Salle::factory()->for($batiment)->create(['nom' => 'Salle 3']);
        $salle4 = Salle::factory()->for($batiment)->create(['nom' => 'Salle 4']);
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create(['prenom' => 'Léa', 'nom' => 'Fictive', 'mobile' => '+41 79 000 00 01', 'email' => 'lea.fictive@gymechallens.ch', 'email_prive' => 'lea.privee@exemple.ch']);

        $groupe = Groupe::factory()->create([
            'nom' => 'Agrès kids concours', 'categorie' => 'jeunesse', 'prix' => 300,
            'description' => '<p>Pratiquer les agrès de manière <strong>intensive</strong>.</p>',
            'concours' => '<p>Divers concours.</p>', 'infos_tarif' => '<ul><li>Assurance</li></ul>',
        ]);
        $cours = Cours::factory()->for($groupe)->create([
            'jour' => null, 'heure_debut' => null, 'heure_fin' => null,
            'salles' => [$salle3->id, $salle4->id], 'moniteurs' => [$moniteur->id], 'remarque' => '<p>COMPLET pour 2026-2027</p>',
        ]);
        SessionCours::factory()->for($cours)->create(['jour' => 2, 'heure_debut' => '18:00', 'heure_fin' => '20:00']);
        SessionCours::factory()->for($cours)->create(['jour' => 4, 'heure_debut' => '18:00', 'heure_fin' => '20:00']);
        Cours::factory()->for($groupe)->create(['jour' => 5, 'heure_debut' => '17:00', 'heure_fin' => '18:00', 'actif' => false]);

        $this->get(route('groupes.show', $groupe->slug))
            ->assertOk()
            ->assertSeeInOrder(['Présentation', 'intensive'])
            ->assertSee('<strong>intensive</strong>', false)
            ->assertSee('Écrire un message')
            ->assertDontSee('Tous les tarifs et conditions')
            // Une fiche par cours : les deux sessions, puis la salle et le moniteur (communs) une seule fois.
            ->assertSeeInOrder(['2 entraînements par semaine', 'Session 1', 'Mardi 18:00–20:00', 'Session 2', 'Jeudi 18:00–20:00', 'Echallens, Court-Champ 3-4 – Salle 3 + Salle 4', 'Léa Fictive'])
            ->assertSee('COMPLET pour 2026-2027')
            ->assertSee('Divers concours.')
            ->assertSee('CHF 300.–')
            ->assertSee('query=46.636380%2C6.632780', false)
            ->assertDontSee('Vendredi 17:00', false)
            ->assertDontSee('Horaires et lieux')
            // E-mail société affiché, jamais l'e-mail privé ; le mobile seulement si le moniteur l'a choisi.
            ->assertSee('lea.fictive@gymechallens.ch')
            ->assertDontSee('lea.privee@exemple.ch')
            ->assertDontSee('+41 79 000 00 01')
            ->assertDontSee('Modifier la page');

        $moniteur->update(['afficher_mobile' => true]);
        $this->get(route('groupes.show', $groupe->slug))
            ->assertSee('+41 79 000 00 01')
            ->assertDontSee('tel:', false)
            // La remarque (COMPLET) est à côté des horaires.
            // Plusieurs sessions : la remarque est dans l'en-tête, à côté du nombre d'entraînements.
            ->assertSeeInOrder(['2 entraînements par semaine', 'COMPLET pour 2026-2027', 'Session 1', 'Mardi 18:00–20:00']);
    }

    public function test_responsables_separes_des_autres_moniteurs(): void
    {
        $aide = User::factory()->avecRole(Role::Moniteur)->create(['prenom' => 'Aline', 'nom' => 'Aide']);
        $responsable = User::factory()->avecRole(Role::Moniteur)->create(['prenom' => 'Rita', 'nom' => 'Responsable']);
        $groupe = Groupe::factory()->create();
        Cours::factory()->for($groupe)->create(['moniteurs' => [$aide->id, $responsable->id], 'moniteurs_principaux' => [$responsable->id]]);

        $this->get(route('groupes.show', $groupe->slug))
            ->assertSeeInOrder(['Moniteur·trice responsable', 'Rita Responsable', 'Moniteur·trice', 'Aline Aide']);

        // Personne n'est coché « Principal » : un seul titre.
        $sansResponsable = Groupe::factory()->create();
        Cours::factory()->for($sansResponsable)->create(['moniteurs' => [$aide->id, $responsable->id], 'moniteurs_principaux' => []]);

        $this->get(route('groupes.show', $sansResponsable->slug))
            ->assertSeeInOrder(['Moniteurs', 'Aline Aide', 'Rita Responsable'])
            ->assertDontSee('responsable</p>', false);
    }

    public function test_un_groupe_masque_n_est_visible_que_par_le_comite(): void
    {
        $groupe = Groupe::factory()->create(['visible' => false]);

        $this->get(route('groupes.show', $groupe->slug))->assertNotFound();
        $this->actingAs(User::factory()->avecRole(Role::Moniteur)->create())->get(route('groupes.show', $groupe->slug))->assertNotFound();

        $this->actingAs(User::factory()->avecRole(Role::Comite)->create())
            ->get(route('groupes.show', $groupe->slug))
            ->assertOk()
            ->assertSee('Groupe masqué')
            ->assertSee('Modifier la page');

        $this->get(route('groupes.show', 'inconnu'))->assertNotFound();
    }

    public function test_les_tarifs_sont_sur_la_page_des_groupes(): void
    {
        Groupe::factory()->create(['nom' => 'Baby test', 'categorie' => 'parents-enfants', 'prix' => 180]);
        Groupe::factory()->create(['nom' => 'Zumba test', 'categorie' => 'adulte', 'prix' => 350]);

        $this->get(route('groupes.index'))
            ->assertOk()
            ->assertSeeInOrder(['Parents-enfants', 'Baby test', 'CHF 180.–', 'Adulte', 'Zumba test', 'CHF 350.–', 'Tarifs et conditions', 'Membre passif', 'Conditions'])
            ->assertSee('id="tarifs"', false);

        // L'ancienne adresse renvoie vers la section des tarifs.
        $this->get('/groupes/tarifs')->assertRedirect('/groupes#tarifs');
    }
}
