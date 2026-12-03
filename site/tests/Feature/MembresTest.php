<?php

namespace Tests\Feature;

use App\Enums\Civilite;
use App\Enums\Role;
use App\Livewire\Membres\FicheMembre;
use App\Livewire\Membres\ListeMembres;
use App\Models\Cours;
use App\Models\Groupe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class MembresTest extends TestCase
{
    use RefreshDatabase;

    private User $administrateur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->administrateur = User::factory()->avecRole(Role::Administrateur)->create([
            'prenom' => 'Web', 'nom' => 'Admin', 'localite' => 'Nulle-part',
        ]);
        $this->actingAs($this->administrateur);
    }

    /**
     * Formulaire de création rempli avec les champs obligatoires.
     */
    private function nouveauMembre(): Testable
    {
        return Livewire::test(FicheMembre::class)
            ->set('civilite', 'madame')
            ->set('prenom', 'Julie')
            ->set('nom', 'Exemple')
            ->set('mobile', '079 123 45 67')
            ->set('email_prive', 'julie@example.net')
            ->set('role', 'moniteur');
    }

    public function test_la_liste_affiche_les_membres_actifs_seulement(): void
    {
        User::factory()->create(['prenom' => 'Alice', 'nom' => 'Actuelle']);
        User::factory()->create(['prenom' => 'Bernard', 'nom' => 'Parti', 'date_sortie' => now()->subYear()]);

        $this->get(route('membres.index'))
            ->assertOk()
            ->assertSee('Actuelle')
            ->assertDontSee('Parti');

        Livewire::test(ListeMembres::class)
            ->set('inclureAnciens', true)
            ->assertSee('Parti');
    }

    public function test_la_recherche_filtre_les_membres(): void
    {
        User::factory()->create(['nom' => 'Rochat', 'localite' => 'Echallens']);
        User::factory()->create(['nom' => 'Dupont', 'localite' => 'Bercher']);

        Livewire::test(ListeMembres::class)
            ->set('recherche', 'Bercher')
            ->assertSee('Dupont')
            ->assertDontSee('Rochat');
    }

    public function test_filtre_de_la_liste_par_autorisation(): void
    {
        User::factory()->avecRole(Role::Comite)->create(['nom' => 'Presidente']);
        User::factory()->avecRole(Role::Moniteur)->create(['nom' => 'Entraineur']);

        Livewire::test(ListeMembres::class)
            ->set('role', 'comite')
            ->assertSee('Presidente')
            ->assertDontSee('Entraineur');
    }

    public function test_creation_d_un_membre(): void
    {
        $this->get(route('membres.create'))->assertOk();

        $this->nouveauMembre()
            ->assertSet('enEdition', true)
            ->set('npa', '1040')
            ->set('localite', 'Echallens')
            ->set('login', 'Julie.Exemple')->set('email_societe', true)
            ->set('avs', '7561234567897')
            ->set('date_naissance', '1990-05-12')
            ->set('afficher_mobile', true)
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertRedirect(route('membres.index'));

        $membre = User::where('nom', 'Exemple')->firstOrFail();

        $this->assertSame(Civilite::Madame, $membre->civilite);
        $this->assertSame(Role::Moniteur, $membre->role);
        $this->assertSame('julie.exemple@gymechallens.ch', $membre->email);
        $this->assertSame('756.1234.5678.97', $membre->avs);
        $this->assertTrue($membre->afficher_mobile);
        $this->assertNull($membre->password);
        $this->assertNull($membre->rue, 'Les champs vides sont enregistrés comme NULL.');
    }

    public function test_champs_obligatoires(): void
    {
        Livewire::test(FicheMembre::class)
            ->set('role', '')
            ->call('enregistrer')
            ->assertHasErrors(['civilite', 'prenom', 'nom', 'mobile', 'email_prive', 'role']);

        $this->assertSame(1, User::count());
    }

    public function test_le_numero_avs_est_chiffre_dans_la_base(): void
    {
        $membre = User::factory()->create(['avs' => '756.1234.5678.97']);

        $brut = DB::table('users')->where('id', $membre->id)->value('avs');

        $this->assertNotSame('756.1234.5678.97', $brut);
        $this->assertStringNotContainsString('1234', $brut);
        $this->assertSame('756.1234.5678.97', $membre->fresh()->avs);
    }

    public function test_validation_des_champs(): void
    {
        $this->nouveauMembre()
            ->set('npa', '12')
            ->set('avs', '756.1234.5678.98')
            ->set('date_entree', '2025-01-01')
            ->set('date_sortie', '2024-01-01')
            ->set('role', 'pirate')
            ->call('enregistrer')
            ->assertHasErrors(['npa', 'avs', 'date_sortie', 'role']);
    }

    public function test_une_fiche_ouverte_depuis_la_liste_est_directement_en_modification(): void
    {
        $membre = User::factory()->create(['localite' => 'Bercher']);

        $this->get(route('membres.edit', $membre))
            ->assertOk()
            ->assertSee('Bercher')
            ->assertDontSee('Fiche verrouillée')
            ->assertSee('x-data="protectionModifications"', false);

        Livewire::test(FicheMembre::class, ['membre' => $membre])
            ->assertSet('enEdition', true)
            ->assertDontSee('wire:click="modifier"', false)
            ->set('localite', 'Echallens')
            ->call('enregistrer')
            ->assertRedirect(route('membres.index'));

        $this->assertSame('Echallens', $membre->fresh()->localite);

        // Annuler : retour à la liste, sans enregistrer.
        Livewire::test(FicheMembre::class, ['membre' => $membre])->set('localite', 'Autre')->call('annuler')->assertRedirect(route('membres.index'));
        $this->assertSame('Echallens', $membre->fresh()->localite);
    }

    public function test_le_titre_enregistre_est_preselectionne(): void
    {
        $membre = User::factory()->create(['civilite' => Civilite::Madame]);

        $this->get(route('membres.edit', $membre))
            ->assertSee('<option value="madame" selected>', false)
            ->assertDontSee('— choisir —');

        $this->get(route('membres.create'))->assertSee('— choisir —');
    }

    public function test_modification_d_un_membre(): void
    {
        $membre = User::factory()->create(['localite' => 'Bercher']);

        Livewire::test(FicheMembre::class, ['membre' => $membre])
            ->assertSet('enEdition', true)
            ->set('localite', 'Echallens')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame('Echallens', $membre->fresh()->localite);
    }

    public function test_changement_d_autorisation(): void
    {
        $membre = User::factory()->avecRole(Role::Moniteur)->create();

        Livewire::test(FicheMembre::class, ['membre' => $membre])
            ->assertSet('role', 'moniteur')
            ->set('role', 'comite')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $membre->refresh();
        $this->assertSame(Role::Comite, $membre->role);
        $this->assertTrue($membre->aAuMoins(Role::Moniteur), 'Le comité a aussi les droits de moniteur.');
        $this->assertFalse($membre->aAuMoins(Role::Administrateur));
    }

    public function test_un_membre_peut_garder_son_propre_e_mail(): void
    {
        $membre = User::factory()->create(['email' => 'moi@gymechallens.ch']);

        Livewire::test(FicheMembre::class, ['membre' => $membre])
            ->set('nom', 'Nouveau nom')
            ->call('enregistrer')
            ->assertHasNoErrors();
    }

    public function test_e_mail_societe_saisi_sans_le_domaine(): void
    {
        $this->nouveauMembre()
            ->set('login', 'Anne.Rochat@autre-domaine.ch')->set('email_societe', true)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertNotNull(User::firstWhere('email', 'anne.rochat@gymechallens.ch'), 'Seule la partie avant le @ est gardée.');
    }

    public function test_e_mail_societe_deja_utilise_ou_invalide(): void
    {
        User::factory()->create(['email' => 'pris@gymechallens.ch']);

        $this->nouveauMembre()
            ->set('login', 'pris')->set('email_societe', true)
            ->call('enregistrer')
            ->assertHasErrors('login');

        $this->nouveauMembre()
            ->set('login', 'éric durand')
            ->call('enregistrer')
            ->assertHasErrors(['login' => 'regex']);
    }

    public function test_une_fiche_affiche_seulement_l_identifiant(): void
    {
        $membre = User::factory()->create(['email' => 'aline.rochat@gymechallens.ch']);

        Livewire::test(FicheMembre::class, ['membre' => $membre])
            ->assertSet('login', 'aline.rochat')
            ->assertSet('email_societe', true)
            ->assertSee('@gymechallens.ch');
    }

    public function test_une_ancienne_adresse_hors_domaine_est_conservee(): void
    {
        $membre = User::factory()->create(['email' => 'jennifer@gmail.com']);

        Livewire::test(FicheMembre::class, ['membre' => $membre])
            ->assertSet('email_societe', false)
            ->assertSee('jennifer@gmail.com')
            ->set('localite', 'Echallens')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame('jennifer@gmail.com', $membre->fresh()->email);

        Livewire::test(FicheMembre::class, ['membre' => $membre->fresh()])
            ->set('login', 'jennifer.elese')->set('email_societe', true)
            ->call('enregistrer')
            ->assertHasNoErrors();

        $this->assertSame('jennifer.elese@gymechallens.ch', $membre->fresh()->email);
    }

    public function test_photo_importee_traitee_et_nommee(): void
    {
        Storage::fake('local');

        $this->nouveauMembre()
            ->set('nom', 'Müller')
            ->set('prenom', 'Anne-Sophie')
            ->set('photo', UploadedFile::fake()->image('vacances.jpg', 1200, 800))
            ->call('enregistrer')
            ->assertHasNoErrors();

        $membre = User::where('nom', 'Müller')->firstOrFail();

        $this->assertSame('FSG-Echallens_Muller_Anne-Sophie.jpg', $membre->photo);
        Storage::disk('local')->assertExists('photos-membres/FSG-Echallens_Muller_Anne-Sophie.jpg');

        [$largeur, $hauteur] = getimagesize(Storage::disk('local')->path('photos-membres/'.$membre->photo));
        $this->assertSame([600, 600], [$largeur, $hauteur], 'La photo est recadrée en carré et réduite.');
    }

    public function test_un_fichier_qui_n_est_pas_une_image_est_refuse(): void
    {
        Storage::fake('local');

        $this->nouveauMembre()
            ->set('photo', UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'))
            ->call('enregistrer')
            ->assertHasErrors('photo');
    }

    public function test_photo_renommee_si_le_nom_change_et_supprimable(): void
    {
        Storage::fake('local');
        $membre = User::factory()->create(['nom' => 'Avant', 'prenom' => 'Lea']);

        Livewire::test(FicheMembre::class, ['membre' => $membre])
            ->set('photo', UploadedFile::fake()->image('a.png', 300, 300))
            ->call('enregistrer');

        Livewire::test(FicheMembre::class, ['membre' => $membre->fresh()])
            ->set('nom', 'Apres')
            ->call('enregistrer');

        $this->assertSame('FSG-Echallens_Apres_Lea.jpg', $membre->fresh()->photo);
        Storage::disk('local')->assertExists('photos-membres/FSG-Echallens_Apres_Lea.jpg');
        Storage::disk('local')->assertMissing('photos-membres/FSG-Echallens_Avant_Lea.jpg');

        Livewire::test(FicheMembre::class, ['membre' => $membre->fresh()])
            ->call('retirerPhoto')
            ->call('enregistrer');

        $this->assertNull($membre->fresh()->photo);
        Storage::disk('local')->assertMissing('photos-membres/FSG-Echallens_Apres_Lea.jpg');
    }

    public function test_un_envoi_de_photo_rate_affiche_un_message_en_francais(): void
    {
        $membre = User::factory()->create();

        Livewire::test(FicheMembre::class, ['membre' => $membre])
            ->call('_uploadErrored', 'photo', null, false)
            ->assertHasErrors('photo')
            ->assertSee('n’a pas pu être envoyé au serveur')
            ->assertDontSee('failed to upload');
    }

    public function test_le_recadrage_de_l_avatar_est_propose(): void
    {
        $membre = User::factory()->create();

        $this->get(route('membres.edit', $membre))->assertSee('recadrageAvatar', false);

        Livewire::test(FicheMembre::class, ['membre' => $membre])
            ->assertSee('Cadrer la photo')
            ->assertSee('avatar-rond', false);
    }

    public function test_image_par_defaut_selon_le_titre(): void
    {
        $femme = User::factory()->create(['civilite' => Civilite::Madame]);
        $homme = User::factory()->create(['civilite' => Civilite::Monsieur]);

        $this->assertStringEndsWith('images/avatars/femme.png', $femme->urlPhoto());
        $this->assertStringEndsWith('images/avatars/homme.png', $homme->urlPhoto());
    }

    public function test_l_administrateur_supprime_un_doublon_sans_donnees_liees(): void
    {
        $admin = User::factory()->avecRole(Role::Administrateur)->create();
        $doublon = User::factory()->create(['prenom' => 'Laurianne', 'nom' => 'Exemple']);
        $vraie = User::factory()->create(['prenom' => 'Lauriane', 'nom' => 'Exemple']);
        Cours::factory()->create(['moniteurs' => [$vraie->id]]);

        // Le comité ne voit pas le bouton.
        Livewire::actingAs(User::factory()->avecRole(Role::Comite)->create())->test(FicheMembre::class, ['membre' => $doublon])
            ->assertDontSee('Supprimer ce membre')->call('supprimerMembre')->assertForbidden();

        // Liée à un cours : refusé.
        Livewire::actingAs($admin)->test(FicheMembre::class, ['membre' => $vraie])
            ->call('supprimerMembre')->assertHasErrors('suppression')->assertSee('moniteur de 1 cours');
        $this->assertModelExists($vraie);

        // Doublon sans rien : supprimé.
        Livewire::actingAs($admin)->test(FicheMembre::class, ['membre' => $doublon])
            ->assertSee('Supprimer ce membre')->call('supprimerMembre')->assertRedirect(route('membres.index'));
        $this->assertModelMissing($doublon);
    }

    public function test_la_fiche_liste_les_cours_donnes_par_le_moniteur(): void
    {
        $admin = User::factory()->avecRole(Role::Administrateur)->create();
        $moniteur = User::factory()->avecRole(Role::AideMoniteur)->create();
        $groupe = Groupe::factory()->create(['nom' => 'Agrès test']);
        Cours::factory()->create(['groupe_id' => $groupe->id, 'nom' => 'Débutants', 'moniteurs' => [$moniteur->id], 'moniteurs_principaux' => [$moniteur->id]]);
        Cours::factory()->create(['groupe_id' => $groupe->id, 'nom' => 'Ancien', 'moniteurs' => [$moniteur->id], 'actif' => false]);

        Livewire::actingAs($admin)->test(FicheMembre::class, ['membre' => $moniteur])
            ->assertSee('Cours donnés')->assertSee('Débutants')->assertSee('Responsable')->assertDontSee('Ancien');

        // Un simple membre sans cours n'a pas la rubrique.
        Livewire::actingAs($admin)->test(FicheMembre::class, ['membre' => User::factory()->avecRole(Role::Membre)->create()])
            ->assertDontSee('Cours donnés');
    }
}
