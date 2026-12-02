<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Membres\FicheMembre;
use App\Livewire\Membres\ListeMembres;
use App\Livewire\Societe\GestionFonctions;
use App\Models\AffectationFonction;
use App\Models\Fonction;
use App\Models\JournalModification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ComiteTest extends TestCase
{
    use RefreshDatabase;

    private function fonction(string $cle): Fonction
    {
        return Fonction::where('cle', $cle)->firstOrFail();
    }

    private function affecter(Fonction $fonction, User $membre, int $ordre = 1): void
    {
        AffectationFonction::create(['fonction_id' => $fonction->id, 'user_id' => $membre->id, 'ordre' => $ordre]);
    }

    public function test_les_5_fonctions_officielles_existent(): void
    {
        $this->assertSame(
            ['Président-e', 'Vice-président-e', 'Caissier-ère', 'Secrétaire', 'Responsable technique'],
            Fonction::duComite()->pluck('nom')->all(),
        );
        $this->assertSame('vice_presidence', Fonction::cleOfficielle('Vice-Présidente'));
        $this->assertSame('caisse', Fonction::cleOfficielle('Trésorier'));
        $this->assertNull(Fonction::cleOfficielle('Journalisme'));
    }

    public function test_la_page_affiche_le_comite_puis_les_commissions(): void
    {
        $presidente = User::factory()->create(['prenom' => 'Anna', 'nom' => 'Présidente', 'email' => 'anna@gymechallens.ch', 'afficher_mobile' => true, 'mobile' => '+41 79 000 00 01']);
        $secretaire = User::factory()->create(['prenom' => 'Bruno', 'nom' => 'Secrétaire', 'email' => 'bruno@gymechallens.ch', 'mobile' => '+41 79 000 00 02']);
        $journaliste = User::factory()->create(['prenom' => 'Chloé', 'nom' => 'Plume']);
        $this->fonction('presidence')->update(['email' => 'presidence@gymechallens.ch']);
        $this->affecter($this->fonction('presidence'), $presidente);
        $this->affecter($this->fonction('secretariat'), $secretaire);
        $journalisme = Fonction::create(['type' => 'commission', 'nom' => 'Journalisme', 'ordre' => 1]);
        $this->affecter($journalisme, $journaliste);
        Fonction::create(['type' => 'commission', 'nom' => 'Commission vide', 'ordre' => 2]);

        $this->get(route('societe.comite'))->assertOk()
            ->assertSeeInOrder(['Président-e', 'Anna Présidente', 'presidence@gymechallens.ch', 'Secrétaire', 'Bruno Secrétaire', 'bruno@gymechallens.ch',
                'Les commissions', 'Journalisme', 'Chloé Plume'])
            ->assertDontSee('anna@gymechallens.ch')     // e-mail de fonction à la place
            ->assertSee('+41 79 000 00 01')              // mobile affiché (choisi)
            ->assertDontSee('+41 79 000 00 02')          // mobile non affiché
            ->assertDontSee('Commission vide')
            ->assertDontSee('Gérer le comité');
    }

    public function test_le_comite_affecte_ordonne_et_retire_des_membres(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $anna = User::factory()->create(['prenom' => 'Anna', 'nom' => 'Une']);
        $bruno = User::factory()->create(['prenom' => 'Bruno', 'nom' => 'Deux']);
        $caisse = $this->fonction('caisse');

        $page = Livewire::actingAs($comite)->test(GestionFonctions::class)
            ->assertSee('Caissier-ère')->assertDontSee('+ Nouvelle commission')
            ->call('ajouterMembre', $caisse->id)->assertHasErrors('aAjouter.'.$caisse->id)
            ->set('aAjouter.'.$caisse->id, (string) $anna->id)->call('ajouterMembre', $caisse->id)
            ->set('aAjouter.'.$caisse->id, (string) $bruno->id)->call('ajouterMembre', $caisse->id);
        $this->assertSame([$anna->id, $bruno->id], $caisse->membres()->pluck('users.id')->all());
        $this->assertTrue(JournalModification::where('sujet_type', AffectationFonction::class)->where('libelle', 'like', 'Anna Une%')->exists());

        $page->call('deplacerMembre', $caisse->id, $bruno->id, -1);
        $this->assertSame([$bruno->id, $anna->id], $caisse->membres()->pluck('users.id')->all());

        $page->call('retirerMembre', $caisse->id, $anna->id);
        $this->assertSame([$bruno->id], $caisse->membres()->pluck('users.id')->all());

        // Créer une commission : réservé à l'administrateur.
        $page->call('nouvelleCommission')->assertForbidden();
    }

    public function test_l_administrateur_gere_les_commissions_et_les_e_mails(): void
    {
        $admin = User::factory()->avecRole(Role::Administrateur)->create();

        $page = Livewire::actingAs($admin)->test(GestionFonctions::class)
            ->call('nouvelleCommission')
            ->set('nom', 'Journalisme')->set('identifiantEmail', 'Journalisme@gymechallens.ch')
            ->call('enregistrerFonction')->assertHasNoErrors();
        $journalisme = Fonction::where('nom', 'Journalisme')->sole();
        $this->assertSame(['commission', 'journalisme@gymechallens.ch'], [$journalisme->type, $journalisme->email]);

        // Nom en double refusé ; renommer.
        $page->call('nouvelleCommission')->set('nom', 'Journalisme')->call('enregistrerFonction')->assertHasErrors('nom')
            ->call('modifierFonction', $journalisme->id)->set('nom', 'Communication')->call('enregistrerFonction')->assertHasNoErrors();
        $this->assertSame('Communication', $journalisme->fresh()->nom);

        // Fonction officielle : seul l'e-mail change, elle ne se supprime pas.
        $presidence = $this->fonction('presidence');
        $page->call('modifierFonction', $presidence->id)->set('nom', 'Autre')->set('identifiantEmail', 'presidence')->call('enregistrerFonction');
        $this->assertSame(['Président-e', 'presidence@gymechallens.ch'], [$presidence->fresh()->nom, $presidence->fresh()->email]);
        $page->call('supprimerCommission', $presidence->id)->assertNotFound();

        // Une commission qui a encore des personnes ne se supprime pas ; vide, oui.
        $this->affecter($journalisme, $personne = User::factory()->create());
        Livewire::actingAs($admin)->test(GestionFonctions::class)->call('supprimerCommission', $journalisme->id)->assertSee('retirez-les d’abord');
        $this->assertModelExists($journalisme);
        Livewire::actingAs($admin)->test(GestionFonctions::class)->call('retirerMembre', $journalisme->id, $personne->id)->call('supprimerCommission', $journalisme->id);
        $this->assertModelMissing($journalisme);
    }

    public function test_acces_reserve_au_comite(): void
    {
        $this->actingAs(User::factory()->avecRole(Role::Moniteur)->create())->get(route('fonctions.gestion'))->assertForbidden();
        $this->actingAs(User::factory()->avecRole(Role::Comite)->create())->get(route('fonctions.gestion'))->assertOk();
    }

    public function test_fonctions_dans_la_fiche_et_la_liste_des_membres(): void
    {
        $admin = User::factory()->avecRole(Role::Administrateur)->create();
        $anna = User::factory()->create(['prenom' => 'Anna', 'nom' => 'Exemple']);
        $this->affecter($this->fonction('presidence'), $anna);

        Livewire::actingAs($admin)->test(FicheMembre::class, ['membre' => $anna])
            ->assertSee('Comité et commissions')->assertSee('Président-e');
        Livewire::actingAs($admin)->test(ListeMembres::class)
            ->assertSee('★ Comité')->assertSee('data-infobulle="Président-e"', false);
    }

    public function test_ordre_des_commissions_par_glisser_deposer(): void
    {
        $admin = User::factory()->avecRole(Role::Administrateur)->create();
        $a = Fonction::create(['type' => 'commission', 'nom' => 'A', 'ordre' => 1]);
        $b = Fonction::create(['type' => 'commission', 'nom' => 'B', 'ordre' => 2]);
        $c = Fonction::create(['type' => 'commission', 'nom' => 'C', 'ordre' => 3]);

        Livewire::actingAs($admin)->test(GestionFonctions::class)
            ->assertDontSee('title="Monter"', false)
            ->call('trierCommissions', $c->id, 0);
        $this->assertSame(['C', 'A', 'B'], Fonction::commissions()->pluck('nom')->all());

        Livewire::actingAs(User::factory()->avecRole(Role::Comite)->create())->test(GestionFonctions::class)
            ->call('trierCommissions', $a->id, 0)->assertForbidden();
    }
}
