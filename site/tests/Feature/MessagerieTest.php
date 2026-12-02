<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Administration\Messagerie;
use App\Livewire\Societe\GestionFonctions;
use App\Models\AffectationFonction;
use App\Models\Fonction;
use App\Models\TacheMessagerie;
use App\Models\User;
use App\Services\TachesMessagerie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MessagerieTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->avecRole(Role::Administrateur)->create(['email' => 'webmaster@gymechallens.ch']);
    }

    public function test_page_reservee_a_l_administrateur(): void
    {
        $this->actingAs(User::factory()->avecRole(Role::Comite)->create())->get(route('messagerie.index'))->assertForbidden();
        $this->actingAs($this->admin())->get(route('messagerie.index'))->assertOk()->assertSee('À faire dans VTX');
    }

    public function test_nouvelle_boite_deviation_et_depart_d_un_membre(): void
    {
        TacheMessagerie::query()->delete();
        $membre = User::factory()->create(['email' => null, 'email_prive' => 'lea@exemple.ch']);
        $this->assertSame(0, TacheMessagerie::count());

        // E-mail société attribué : créer la boîte avec déviation vers l'e-mail privé.
        $membre->update(['email' => 'lea.fictive@gymechallens.ch']);
        $tache = TacheMessagerie::sole();
        $this->assertSame('creer_boite', $tache->type);
        $this->assertSame('Créer la boîte lea.fictive@gymechallens.ch avec déviation vers lea@exemple.ch', $tache->description());

        // E-mail privé changé : changer la déviation.
        $membre->update(['email_prive' => 'lea.nouveau@exemple.ch']);
        $this->assertTrue(TacheMessagerie::where('type', 'modifier_deviation')->where('cible', 'lea.nouveau@exemple.ch')->exists());

        // Départ : message d'absence maintenant, suppression de la boîte un mois plus tard.
        $membre->update(['date_sortie' => '2026-12-31']);
        $this->assertTrue(TacheMessagerie::where('type', 'message_absence')->exists());
        $this->assertSame('2027-01-31', TacheMessagerie::where('type', 'supprimer_boite')->sole()->a_faire_des->toDateString());

        // Retour du membre : les tâches de départ sont annulées.
        $membre->update(['date_sortie' => null]);
        $this->assertSame(0, TacheMessagerie::enAttente()->whereIn('type', ['message_absence', 'supprimer_boite'])->count());
    }

    public function test_listes_de_distribution_du_comite_et_des_commissions(): void
    {
        $presidence = Fonction::where('cle', 'presidence')->sole();
        $presidence->email = 'presidence@gymechallens.ch';
        $presidence->saveQuietly();
        $anna = User::factory()->create(['email' => 'anna@gymechallens.ch']);
        TacheMessagerie::query()->delete();

        $affectation = AffectationFonction::create(['fonction_id' => $presidence->id, 'user_id' => $anna->id, 'ordre' => 1]);
        $this->assertSame('Ajouter anna@gymechallens.ch ('.$anna->nomComplet().') à la liste presidence@gymechallens.ch – Président-e', TacheMessagerie::sole()->description());

        $affectation->delete();
        $this->assertTrue(TacheMessagerie::where('type', 'retirer_liste')->where('adresse', 'presidence@gymechallens.ch')->exists());

        // Nouvelle commission avec un e-mail : créer la liste ; sans e-mail : rien.
        Fonction::create(['type' => 'commission', 'nom' => 'Sans e-mail', 'ordre' => 1]);
        Fonction::create(['type' => 'commission', 'nom' => 'Journalisme', 'email' => 'journalisme@gymechallens.ch', 'ordre' => 2]);
        $this->assertSame(1, TacheMessagerie::where('type', 'creer_liste')->count());
    }

    public function test_en_rouge_jusqu_a_la_validation_du_webmaster(): void
    {
        $admin = $this->admin();
        $membre = User::factory()->create(['prenom' => 'Léa', 'nom' => 'Fictive', 'email' => null, 'email_prive' => 'lea@exemple.ch']);
        TacheMessagerie::query()->delete();
        $membre->update(['email' => 'lea.fictive@gymechallens.ch']);
        $tache = TacheMessagerie::sole();

        $page = Livewire::actingAs($admin)->test(Messagerie::class)
            ->assertSee('Créer la boîte lea.fictive@gymechallens.ch avec déviation vers lea@exemple.ch')
            ->assertSee('En attente de validation du Webmaster')
            ->assertSeeHtml('en-attente-vtx');

        $page->call('valider', $tache->id)->assertSee('Rien à faire pour le moment.')->assertDontSee('En attente de validation du Webmaster');
        $tache->refresh();
        $this->assertSame(['fait', $admin->id], [$tache->statut, $tache->fait_par]);

        $page->set('afficherFaites', true)->assertSee('faite le');
    }

    public function test_listes_par_role_comite_moniteurs_aide(): void
    {
        $membre = User::factory()->avecRole(Role::Membre)->create(['email' => 'zoe@gymechallens.ch', 'email_prive' => 'zoe@exemple.ch']);
        TacheMessagerie::query()->delete();

        // Devient aide-moniteur : ajoutée à aide@.
        $membre->forceFill(['role' => Role::AideMoniteur])->save();
        $this->assertSame('Ajouter zoe@gymechallens.ch ('.$membre->nomComplet().') à la liste aide@gymechallens.ch – liste du rôle Aide-moniteur', TacheMessagerie::sole()->description());

        // Devient monitrice : retirée d'aide@, ajoutée à moniteurs@.
        TacheMessagerie::query()->delete();
        $membre->forceFill(['role' => Role::Moniteur])->save();
        $this->assertSame(['retirer_liste:aide@gymechallens.ch', 'ajouter_liste:moniteurs@gymechallens.ch'],
            TacheMessagerie::orderBy('id')->get()->map(fn ($t) => $t->type.':'.$t->adresse)->all());

        // Nouvelle adresse : remplacée dans moniteurs@ (et dans les listes de ses fonctions).
        $presidence = Fonction::where('cle', 'presidence')->sole();
        $presidence->email = 'presidence@gymechallens.ch';
        $presidence->saveQuietly();
        AffectationFonction::create(['fonction_id' => $presidence->id, 'user_id' => $membre->id, 'ordre' => 1]);
        TacheMessagerie::query()->delete();
        $membre->update(['email' => 'zoe.nouvelle@gymechallens.ch']);
        $this->assertSame(2, TacheMessagerie::where('adresse', 'moniteurs@gymechallens.ch')->count());
        $this->assertSame(2, TacheMessagerie::where('adresse', 'presidence@gymechallens.ch')->count());

        // Départ : retirée de moniteurs@.
        TacheMessagerie::query()->delete();
        $membre->update(['date_sortie' => '2026-12-31']);
        $this->assertTrue(TacheMessagerie::where('type', 'retirer_liste')->where('adresse', 'moniteurs@gymechallens.ch')->exists());

        // Les listes s'affichent sur la page « Comité et commissions » (personnes actuelles seulement).
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create(['prenom' => 'Hugo', 'nom' => 'Actif']);
        Livewire::actingAs(User::factory()->avecRole(Role::Comite)->create())->test(GestionFonctions::class)
            ->assertSee('Listes de distribution par rôle')->assertSee('moniteurs@gymechallens.ch')->assertSee('aide@gymechallens.ch')
            ->assertSee('Hugo Actif');
        $this->assertFalse(TachesMessagerie::membresDuRole('moniteur')->contains('id', $membre->id), 'Une personne sortie n’est plus dans la liste.');
        $this->assertSame('Aide-moniteur', Role::AideMoniteur->libelle());
        $this->assertTrue($moniteur->aAuMoins(Role::Membre));
    }
}
