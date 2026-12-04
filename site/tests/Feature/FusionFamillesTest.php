<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Inscriptions\EspaceFamille;
use App\Livewire\Inscriptions\FicheInscription;
use App\Mail\CodeFamille;
use App\Models\Cours;
use App\Models\Inscription;
use App\Models\Participant;
use App\Models\Payeur;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Personnes inventées. La même mère enregistrée deux fois (faute de frappe dans l'e-mail), avec le même enfant
 * inscrit dans les deux familles.
 */
class FusionFamillesTest extends TestCase
{
    use RefreshDatabase;

    private Payeur $bonne;

    private Payeur $faute;

    private Inscription $inscriptionFaute;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $cours = Cours::factory()->create();

        $this->bonne = Payeur::factory()->create(['prenom' => 'Tania', 'nom' => 'Fictive', 'email' => 'tania@exemple.ch', 'numero' => null]);
        $this->faute = Payeur::factory()->create(['prenom' => 'Tania', 'nom' => 'Fictive', 'email' => 'tania@exempel.ch', 'numero' => '43c']);

        $ayana = Participant::factory()->create(['payeur_id' => $this->bonne->id, 'prenom' => 'Ayana', 'nom' => 'Fictif', 'date_naissance' => '2023-09-13', 'avs' => null]);
        Participant::factory()->create(['payeur_id' => $this->bonne->id, 'prenom' => 'Saori', 'nom' => 'Fictif', 'date_naissance' => '2021-05-08']);
        $ayanaBis = Participant::factory()->create(['payeur_id' => $this->faute->id, 'prenom' => 'ayana', 'nom' => 'Fictif', 'date_naissance' => '2023-09-13', 'avs' => '756.1234.5678.97']);

        Inscription::factory()->create(['participant_id' => $ayana->id, 'cours_id' => $cours->id, 'statut' => 'annule']);
        $this->inscriptionFaute = Inscription::factory()->create(['participant_id' => $ayanaBis->id, 'cours_id' => $cours->id, 'statut' => 'inscrit']);
    }

    private function verifierFusion(Payeur $garde): void
    {
        $this->assertSame(1, Payeur::count());
        $this->assertSame($garde->id, Payeur::sole()->id);
        // Ayana n'existe plus qu'une fois, avec ses 2 inscriptions ; le n° AVS manquant est complété.
        $ayana = Participant::where('prenom', 'Ayana')->sole();
        $this->assertSame(2, $ayana->inscriptions()->count());
        $this->assertSame('756.1234.5678.97', $ayana->avs);
        $this->assertSame(2, Participant::count());
        $this->assertSame('43c', Payeur::sole()->numero);
    }

    public function test_le_comite_corrige_l_e_mail_dans_la_fiche_et_les_familles_sont_fusionnees(): void
    {
        Livewire::actingAs(User::factory()->avecRole(Role::Comite)->create())
            ->test(FicheInscription::class, ['inscription' => $this->inscriptionFaute->id])
            ->call('modifier')->set('representant.email', 'Tania@Exemple.ch')->call('enregistrer')
            ->assertHasNoErrors()->assertSee('les fiches ont été regroupées');

        $this->verifierFusion($this->faute);
    }

    public function test_la_famille_corrige_son_e_mail_et_doit_se_reconnecter(): void
    {
        $page = Livewire::test(EspaceFamille::class)->set('email', 'tania@exempel.ch')->set('altcha', AltchaTest::resoudre())->call('demanderCode');
        $code = null;
        Mail::assertSent(CodeFamille::class, function (CodeFamille $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });
        $page->set('code', $code)->call('verifierCode')->assertDontSee('Saori');

        $page->call('modifierPayeur', $this->faute->id)->set('donnees.email', 'tania@exemple.ch')->call('enregistrer')
            ->assertHasNoErrors()->assertSee('elles ont été regroupées')
            // Pas d'accès automatique aux autres enfants : nouveau code à demander.
            ->assertSee('Recevoir un code')->assertDontSee('Saori');

        $this->verifierFusion($this->bonne);
    }

    public function test_commande_qui_fusionne_les_doublons_existants(): void
    {
        $this->faute->update(['email' => 'TANIA@exemple.ch ']);
        $this->artisan('familles:fusionner')->expectsOutputToContain('Familles fusionnées : 1. Gymnastes fusionnés : 1.')->assertSuccessful();
        $this->verifierFusion($this->faute);

        $this->artisan('familles:fusionner')->expectsOutputToContain('Familles fusionnées : 0. Gymnastes fusionnés : 0.');
    }
}
