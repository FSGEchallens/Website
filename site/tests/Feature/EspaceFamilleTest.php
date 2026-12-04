<?php

namespace Tests\Feature;

use App\Livewire\Inscriptions\EspaceFamille;
use App\Mail\CodeFamille;
use App\Models\Inscription;
use App\Models\Participant;
use App\Models\Payeur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class EspaceFamilleTest extends TestCase
{
    use RefreshDatabase;

    private Payeur $payeur;

    private Participant $enfant;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        // Personnes inventées.
        $this->payeur = Payeur::factory()->create(['prenom' => 'Paula', 'nom' => 'Fictive', 'email' => 'paula@exemple.ch', 'mobile' => '+41 79 000 00 01',
            'rue' => 'Rue du Test', 'numero' => '3', 'npa' => '1040', 'localite' => 'Echallens']);
        $this->enfant = Participant::factory()->create(['payeur_id' => $this->payeur->id, 'prenom' => 'Léo', 'nom' => 'Fictif', 'sexe' => null]);
        Inscription::factory()->create(['participant_id' => $this->enfant->id]);
    }

    /**
     * Demande un code pour l'adresse et renvoie la page et le code reçu par e-mail (ou null).
     *
     * @return array{0: Testable, 1: string|null}
     */
    private function demander(string $email): array
    {
        $page = Livewire::test(EspaceFamille::class)->set('email', $email)->set('altcha', AltchaTest::resoudre())
            ->call('demanderCode')->assertHasNoErrors()->assertSee('nous venons de lui envoyer un code');
        $code = null;
        Mail::assertSent(CodeFamille::class, function (CodeFamille $mail) use (&$code, $email) {
            $code = $mail->hasTo(mb_strtolower(trim($email))) ? $mail->code : $code;

            return true;
        });

        return [$page, $code];
    }

    public function test_menu_et_page_publique(): void
    {
        $this->get(route('accueil'))->assertSee('Modifier mes inscriptions');
        $this->get(route('inscription.famille'))->assertOk()->assertSee('Recevoir un code');
    }

    public function test_code_par_e_mail_puis_liste_et_modification_de_l_enfant(): void
    {
        [$page, $code] = $this->demander('Paula@Exemple.ch ');
        $this->assertNotNull($code);

        $page->set('code', $code === '000000' ? '111111' : '000000')->call('verifierCode')->assertHasErrors('code');
        $page->set('code', $code)->call('verifierCode')->assertHasNoErrors()
            ->assertSee('Représentant légal : Paula Fictive')->assertSee('Léo Fictif')->assertSee('Il manque des informations');

        $page->call('modifierParticipant', $this->enfant->id)
            ->set('donnees.date_naissance', '2016-02-03')->set('donnees.sexe', 'h')->set('donnees.nationalite', 'CH')->set('donnees.langue_maternelle', 'FR')
            ->call('enregistrer')->assertHasNoErrors()->assertSee('Les informations de Léo ont été enregistrées.');
        $this->assertSame(['2016-02-03', 'h'], [$this->enfant->fresh()->date_naissance->toDateString(), $this->enfant->fresh()->sexe]);

        $page->call('modifierPayeur', $this->payeur->id)->set('donnees.rue', 'Chemin Neuf')->set('donnees.localite', 'Lausanne')
            ->call('enregistrer')->assertHasNoErrors();
        $this->assertSame(['Chemin Neuf', 'Lausanne', '+41 79 000 00 01'], [$this->payeur->fresh()->rue, $this->payeur->fresh()->localite, $this->payeur->fresh()->mobile]);

        $page->call('terminer')->assertSee('Recevoir un code');
    }

    public function test_adresse_inconnue_meme_reponse_sans_e_mail(): void
    {
        Livewire::test(EspaceFamille::class)->set('email', 'inconnu@exemple.ch')->set('altcha', AltchaTest::resoudre())
            ->call('demanderCode')->assertHasNoErrors()->assertSee('nous venons de lui envoyer un code');
        Mail::assertNothingSent();
    }

    public function test_on_ne_peut_pas_modifier_la_famille_d_un_autre(): void
    {
        $autre = Participant::factory()->create(['prenom' => 'Zoé']);
        Inscription::factory()->create(['participant_id' => $autre->id]);

        [$page, $code] = $this->demander('paula@exemple.ch');
        $page->set('code', $code)->call('verifierCode')->assertDontSee('Zoé')
            ->call('modifierParticipant', $autre->id)->assertForbidden();
    }

    public function test_code_bloque_apres_cinq_erreurs_et_altcha_obligatoire(): void
    {
        Livewire::test(EspaceFamille::class)->set('email', 'paula@exemple.ch')->call('demanderCode')->assertHasErrors('altcha');

        [$page, $code] = $this->demander('paula@exemple.ch');
        $faux = $code === '123456' ? '654321' : '123456';
        for ($i = 0; $i < EspaceFamille::ESSAIS_MAX; $i++) {
            $page->set('code', $faux)->call('verifierCode');
        }
        $page->set('code', $code)->call('verifierCode')->assertHasErrors('code')->assertDontSee('Léo Fictif');
    }

    public function test_adulte_inscrit_lui_meme_un_seul_nom_et_date_alignee(): void
    {
        $anna = Payeur::factory()->create(['prenom' => 'Anna', 'nom' => 'Adulte', 'email' => 'anna@exemple.ch', 'date_naissance' => '1892-01-01']);
        $soi = Participant::factory()->create(['payeur_id' => $anna->id, 'est_le_payeur' => true, 'prenom' => 'Anna', 'nom' => 'Adulte', 'date_naissance' => '1892-01-01']);
        Inscription::factory()->create(['participant_id' => $soi->id]);

        [$page, $code] = $this->demander('anna@exemple.ch');
        $page->set('code', $code)->call('verifierCode')->assertSee('Vos coordonnées')
            ->call('modifierParticipant', $soi->id)->set('donnees.date_naissance', '1992-01-01')->set('donnees.nom', 'Mariée')
            ->set('donnees.sexe', 'f')->set('donnees.nationalite', 'CH')->set('donnees.langue_maternelle', 'FR')
            ->call('enregistrer')->assertHasNoErrors();

        $this->assertSame(['Mariée', '1992-01-01'], [$anna->fresh()->nom, $anna->fresh()->date_naissance->toDateString()]);
    }
}
