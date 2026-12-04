<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Inscriptions\FicheInscription;
use App\Livewire\Inscriptions\FormulaireInscription;
use App\Mail\ConfirmationInscription;
use App\Mail\NouvelleInscription;
use App\Models\Batiment;
use App\Models\Cours;
use App\Models\Groupe;
use App\Models\Inscription;
use App\Models\Participant;
use App\Models\Payeur;
use App\Models\Salle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class FormulaireInscriptionTest extends TestCase
{
    use RefreshDatabase;

    private User $moniteur;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->moniteur = User::factory()->avecRole(Role::Moniteur)->create(['email_prive' => 'moniteur.prive@exemple.ch']);
    }

    private function cours(string $categorie): Cours
    {
        $groupe = Groupe::factory()->create(['nom' => 'Groupe '.$categorie, 'categorie' => $categorie, 'visible' => true]);

        return Cours::factory()->create(['groupe_id' => $groupe->id, 'moniteurs' => [$this->moniteur->id], 'moniteurs_principaux' => [$this->moniteur->id]]);
    }

    /**
     * Formulaire rempli pour un enfant (personnes inventées).
     */
    private function enfant(Cours $cours, string $naissance = '2017-05-10'): Testable
    {
        $page = Livewire::test(FormulaireInscription::class)
            ->set('groupe_id', (string) $cours->groupe_id)
            ->assertSet('cours_id', (string) $cours->id)
            ->set('g_prenom', 'léo')->set('g_nom', 'Fictif')->set('g_naissance', $naissance)
            ->set('g_sexe', 'h')->set('g_droit_image', 'oui')->set('g_soins', 'oui')
            ->set('r_prenom', 'Paula')->set('r_nom', 'Fictive')->set('r_email', 'Paula@Exemple.ch')->set('r_email_confirmation', 'paula@exemple.ch ')->set('r_mobile', '079 000 00 01')
            ->set('r_rue', 'Rue du Test')->set('r_numero', '3')->set('r_npa', '1040')->set('r_localite', 'Echallens')
            ->set('conditions', true)->set('benevolat', true)
            ->set('altcha', AltchaTest::resoudre());
        $this->travel(5)->seconds();

        return $page;
    }

    private function encoreUnEnfant(Testable $page, Cours $cours): Testable
    {
        $page->call('nouvelleInscription')->set('groupe_id', (string) $cours->groupe_id)
            ->set('g_prenom', 'Mia')->set('g_naissance', '2019-01-01')->set('g_avs', '7561234567897')->set('g_sexe', 'f')
            ->set('g_droit_image', 'non')->set('g_soins', 'oui')->set('conditions', true)->set('benevolat', true)
            ->set('altcha', AltchaTest::resoudre());
        $this->travel(5)->seconds();

        return $page;
    }

    public function test_la_page_est_publique_et_le_groupe_peut_etre_preselectionne(): void
    {
        $cours = $this->cours('jeunesse');

        $this->get(route('inscription'))->assertOk()->assertSee('Inscription à un cours');
        Livewire::withQueryParams(['groupe' => $cours->groupe->slug])->test(FormulaireInscription::class)
            ->assertSet('groupe_id', (string) $cours->groupe_id)
            ->assertSet('cours_id', (string) $cours->id)
            ->assertSee('N° AVS');
    }

    public function test_inscription_jeunesse_avec_avs_obligatoire_et_e_mails(): void
    {
        $cours = $this->cours('jeunesse');

        $page = $this->enfant($cours)->set('g_sexe', '')->set('g_nationalite', 'XX')->call('envoyer')->assertHasErrors(['g_avs', 'g_sexe', 'g_nationalite']);
        $page->set('g_sexe', 'h')->set('g_nationalite', 'CH');
        $page->set('g_avs', '7561234567897')->call('envoyer')->assertHasNoErrors()->assertSee('est enregistrée');

        $inscription = Inscription::with('participant.payeur')->sole();
        $this->assertSame(['nouvelle', $cours->id], [$inscription->statut, $inscription->cours_id]);
        $this->assertTrue($inscription->conditions_acceptees && $inscription->benevolat_accepte);
        $this->assertSame('Léo', $inscription->participant->prenom);
        $this->assertSame('756.1234.5678.97', $inscription->participant->avs);
        // Champs J+S : nationalité et langue présélectionnées (Suisse, français), pays de l'adresse : Suisse.
        $this->assertSame(['h', 'CH', 'FR', 'CH'], [$inscription->participant->sexe, $inscription->participant->nationalite,
            $inscription->participant->langue_maternelle, $inscription->participant->payeur->pays]);
        $this->assertFalse($inscription->participant->est_le_payeur);
        $this->assertSame(['paula@exemple.ch', '+41 79 000 00 01'], [$inscription->participant->payeur->email, $inscription->participant->payeur->mobile]);

        Mail::assertSent(ConfirmationInscription::class, fn ($mail) => $mail->hasTo('paula@exemple.ch'));
        Mail::assertSent(NouvelleInscription::class, fn ($mail) => $mail->hasTo('moniteur.prive@exemple.ch'));
        $mailMoniteur = (new NouvelleInscription($inscription, 'Mardi'))->render();
        $this->assertStringNotContainsString('756.1234', $mailMoniteur);
        $this->assertStringContainsString('Adresse : Rue du Test 3, 1040 Echallens
Mobile :', $mailMoniteur);
        $this->assertStringNotContainsString('756.1234', (new ConfirmationInscription($inscription, 'Mardi'))->render());

        // Un frère ou une sœur : coordonnées gardées, même représentant légal réutilisé.
        $page->call('nouvelleInscription')->assertSet('r_email', 'Paula@Exemple.ch')->assertSet('g_prenom', '');
        $this->encoreUnEnfant($page, $cours)->call('envoyer')->assertHasNoErrors();
        $this->assertSame(1, Payeur::count());
        $this->assertSame(2, Participant::count());

        // Même enfant, même cours : refusé.
        $this->encoreUnEnfant($page, $cours)->call('envoyer')->assertHasErrors('cours_id');
        $this->assertSame(2, Inscription::count());
    }

    public function test_choix_du_cours_jour_horaire_et_salle_sans_remarque(): void
    {
        $batiment = Batiment::factory()->create(['nom' => 'Echallens, Court-Champ 3-4']);
        $cc4 = Salle::factory()->for($batiment)->create(['nom' => 'Salle 4', 'acronyme' => 'CC4']);
        $cours = $this->cours('jeunesse');
        $cours->update(['jour' => 2, 'heure_debut' => '17:45', 'heure_fin' => '18:45', 'salles' => [$cc4->id], 'remarque' => '<p>COMPLET</p>']);

        Livewire::test(FormulaireInscription::class)
            ->set('groupe_id', (string) $cours->groupe_id)
            ->assertSee('Mardi 17:45–18:45 (Echallens, Court-Champ 3-4)')->assertDontSee('Salle 4')->assertDontSee('CC4')
            ->assertDontSee('COMPLET');
    }

    public function test_parents_enfants_sans_avs(): void
    {
        $cours = $this->cours('parents-enfants');

        $this->enfant($cours, now()->subYears(3)->toDateString())
            ->assertDontSee('N° AVS')
            ->set('g_avs', '123')
            ->call('envoyer')
            ->assertHasNoErrors();

        $this->assertNull(Participant::sole()->avs);
    }

    public function test_cours_adulte_majeur_seul_ou_mineur_avec_representant(): void
    {
        Storage::fake('local');
        $cours = $this->cours('adulte');

        // 30 ans : la personne s'inscrit elle-même, sans représentant légal.
        $page = Livewire::test(FormulaireInscription::class)
            ->set('groupe_id', (string) $cours->groupe_id)
            ->set('g_naissance', now()->subYears(30)->toDateString())
            ->assertSee('Vos coordonnées')->assertDontSee('Représentant légal')
            ->set('g_prenom', 'Anna')->set('g_nom', 'Adulte')->set('g_sexe', 'f')->set('g_droit_image', 'non')->set('g_etudiant', true)
            ->set('r_email', 'anna@exemple.ch')->set('r_email_confirmation', 'anna@exemple.ch')->set('r_mobile', '078 222 33 44')
            ->set('r_rue', 'Chemin Vert')->set('r_npa', '1040')->set('r_localite', 'Echallens')
            ->set('conditions', true)->set('benevolat', true)->set('altcha', AltchaTest::resoudre());
        $this->travel(5)->seconds();
        // Apprentie / étudiante : la photo de la carte est obligatoire.
        // E-mail confirmé : une faute de frappe est signalée sous le 2e champ.
        $page->set('r_email_confirmation', 'anna@exempel.ch')->call('envoyer')->assertHasErrors('r_email_confirmation')->assertHasNoErrors('r_email')
            ->assertSee('Les deux adresses e-mail ne sont pas identiques.')->set('r_email_confirmation', 'Anna@exemple.ch');
        $page->assertSee('Photo de votre carte')->call('envoyer')->assertHasErrors(['g_carte' => 'required']);
        $page->set('g_carte', UploadedFile::fake()->image('carte.jpg', 3000, 2000))->call('envoyer')->assertHasNoErrors();

        $anna = Participant::sole();
        $this->assertTrue($anna->est_le_payeur);
        $this->assertTrue($anna->etudiant);
        Storage::disk('local')->assertExists($anna->carte_etudiant);
        $this->assertSame([2000, 1333], array_slice(getimagesizefromstring(Storage::disk('local')->get($anna->carte_etudiant)), 0, 2));

        // Carte visible par le comité depuis la fiche, pas par un moniteur d'un autre cours.
        $inscription = $anna->inscriptions()->sole();
        $this->actingAs(User::factory()->avecRole(Role::Comite)->create())
            ->get(route('inscriptions.carte', $inscription->id))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        Livewire::test(FicheInscription::class, ['inscription' => $inscription->id])->assertSee('Voir la carte');
        $this->actingAs(User::factory()->avecRole(Role::Moniteur)->create())
            ->get(route('inscriptions.carte', $inscription->id))->assertNotFound();
        $this->assertSame(['Anna', 'Adulte'], [$anna->payeur->prenom, $anna->payeur->nom]);

        // 16 ans dans un cours adulte : représentant légal obligatoire.
        Livewire::test(FormulaireInscription::class)
            ->set('groupe_id', (string) $cours->groupe_id)
            ->set('g_naissance', now()->subYears(16)->toDateString())
            ->assertSee('Moins de 18 ans')->assertSee('Représentant légal')
            ->call('envoyer')
            ->assertHasErrors(['r_prenom', 'r_nom', 'g_soins']);
    }

    public function test_anti_spam_champ_piege_et_captcha(): void
    {
        $cours = $this->cours('jeunesse');

        $this->enfant($cours)->set('g_avs', '7561234567897')->set('altcha', '')->call('envoyer')->assertHasErrors('altcha');
        $this->enfant($cours)->set('g_avs', '7561234567897')->set('site_web', 'http://spam')->call('envoyer')->assertSee('est enregistrée');

        $this->assertSame(0, Inscription::count());
        Mail::assertNothingSent();
    }
}
