<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Defraiements\ControleDecomptes;
use App\Livewire\Defraiements\FicheDecompte;
use App\Livewire\Defraiements\MesDecomptes;
use App\Livewire\Defraiements\ParametresDefraiements;
use App\Mail\AvisDecompte;
use App\Mail\DecompteAValider;
use App\Models\AffectationFonction;
use App\Models\Decompte;
use App\Models\Fonction;
use App\Models\Groupe;
use App\Models\LigneDecompte;
use App\Models\Parametre;
use App\Models\SalaireHoraire;
use App\Models\User;
use App\Rules\Iban;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use setasign\Fpdi\Fpdi;
use Tests\TestCase;

class DefraiementsTest extends TestCase
{
    use RefreshDatabase;

    private const IBAN = 'CH93 0076 2011 6238 5295 7';

    private function moniteur(?float $salaire = 30.0): User
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create(['prenom' => 'Léa', 'nom' => 'Monitrice']);
        if ($salaire !== null) {
            SalaireHoraire::create(['user_id' => $moniteur->id, 'valable_des' => '2020-01-01', 'montant' => $salaire, 'motif' => 'Test']);
        }

        return $moniteur;
    }

    private function decompte(User $auteur): Decompte
    {
        return Decompte::create(['user_id' => $auteur->id, 'titre' => 'Défraiements test', 'statut' => 'ouvert']);
    }

    public function test_iban(): void
    {
        $this->assertTrue(Iban::valide(self::IBAN));
        $this->assertFalse(Iban::valide('CH93 0076 2011 6238 5295 8'));
        $this->assertFalse(Iban::valide('CH93 0076'));
        $this->assertSame(self::IBAN, Iban::formater('ch9300762011623852957'));
    }

    public function test_creer_un_decompte_et_ajouter_toutes_les_sortes_de_lignes(): void
    {
        Storage::fake('local');
        $moniteur = $this->moniteur(30.0);

        Livewire::actingAs($moniteur)->test(MesDecomptes::class)->set('titre', 'Automne 2026')->call('creer');
        $decompte = Decompte::sole();
        $this->assertSame(['ouvert', $moniteur->id], [$decompte->statut, $decompte->user_id]);

        $page = Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->assertSee('conservez tous les justificatifs originaux')
            // Cours donné : 90 min × 30.– / h = 45.– ; groupe à titre informatif ; salaire affiché.
            ->call('ouvrirAjout')->assertSee('Que voulez-vous ajouter ?')
            ->call('choisirType', 'cours')->assertSet('fenetre', 'saisie')->assertSee('CHF 30.00')
            ->set('date', '2026-11-03')->set('minutes', '1,5')->call('ajouter')->assertHasErrors('minutes')
            ->set('minutes', '90')->set('groupe_id', (string) Groupe::factory()->create(['nom' => 'Agrès kids'])->id)
            ->call('ajouter')->assertHasNoErrors()->assertSet('fenetre', null)->assertSee('Agrès kids')->assertSee('90 min')
            // Forfaits et kilomètres
            ->set('type', 'forfait_cours')->set('date', '2026-11-07')->call('ajouter')->assertHasNoErrors()
            ->set('type', 'forfait_arbitrage')->set('date', '2026-11-08')->call('ajouter')->assertHasNoErrors()
            ->call('ouvrirAjout')->call('choisirType', 'km')->assertSee('Prix par km')->assertSee('CHF 0.70')
            ->set('date', '2026-11-08')->set('km', '42')->set('description', 'Echallens – Yverdon et retour')->call('ajouter')->assertHasNoErrors()
            // Frais avec justificatif : obligatoire
            ->set('type', 'frais_justifie')->set('date', '2026-11-09')->set('montant', '18.60')->set('description', 'Billet de train')
            ->call('ajouter')->assertHasErrors('justificatif')
            ->set('justificatif', UploadedFile::fake()->createWithContent('billet.pdf', '%PDF-1.4 billet'))
            ->call('ajouter')->assertHasNoErrors()
            // Frais sans justificatif
            ->set('type', 'frais_simple')->set('date', '2026-11-10')->set('montant', '4,50')->set('description', 'Photocopies')->call('ajouter')->assertHasNoErrors()
            ->assertSee('Sous-total cours donnés')
            ->assertSee('CHF 45.00');

        $decompte->refresh()->load('lignes');
        $this->assertSame(6, $decompte->lignes->count());
        $this->assertSame(['45.00', '20.00', '30.00', '29.40', '18.60', '4.50'], $decompte->lignes->pluck('montant')->all());
        $this->assertEqualsWithDelta(147.5, $decompte->total(), 0.001);
        Storage::disk('local')->assertExists($decompte->lignes->firstWhere('type', 'frais_justifie')->justificatif);

        // Supprimer une ligne.
        $page->call('supprimerLigne', $decompte->lignes->firstWhere('type', 'frais_simple')->id);
        $this->assertSame(5, $decompte->lignes()->count());
    }

    public function test_sans_salaire_horaire_un_cours_est_refuse(): void
    {
        $moniteur = $this->moniteur(null);

        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $this->decompte($moniteur)->id])
            ->call('ouvrirAjout')->call('choisirType', 'cours')->assertSee('Pas de salaire à cette date')->set('minutes', '60')->call('ajouter')
            ->assertHasErrors('minutes');
    }

    public function test_envoi_avec_iban_et_certification_puis_plus_modifiable(): void
    {
        $moniteur = $this->moniteur();
        $decompte = $this->decompte($moniteur);

        $page = Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->call('envoyer')->assertHasErrors('envoi')
            ->set('type', 'forfait_cours')->call('ajouter')
            ->set('iban', 'CH93 0076 2011 6238 5295 8')->call('envoyer')->assertHasErrors(['iban', 'certifie'])
            ->set('iban', self::IBAN)->set('certifie', true)->call('envoyer')->assertHasNoErrors();

        $decompte->refresh();
        $this->assertSame('envoye', $decompte->statut);
        $this->assertSame('CH9300762011623852957', $decompte->iban);
        $this->assertNotSame('CH9300762011623852957', \DB::table('decomptes')->value('iban'));

        $page->set('type', 'forfait_cours')->call('ajouter')->assertForbidden();

        // Le décompte suivant reprend l'IBAN.
        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $this->decompte($moniteur)->id])
            ->assertSet('iban', self::IBAN);
    }

    public function test_une_validation_du_comite_puis_paiement_par_la_caissiere(): void
    {
        $moniteur = $this->moniteur();
        $comite = User::factory()->avecRole(Role::Comite)->create(['prenom' => 'Carla', 'nom' => 'Contrôle']);
        $caissiere = User::factory()->avecRole(Role::Membre)->create();
        // La caissière : affectée à la fonction « Caissier-ère » du comité.
        AffectationFonction::create(['fonction_id' => Fonction::where('cle', 'caisse')->value('id'), 'user_id' => $caissiere->id, 'ordre' => 1]);
        $decompte = $this->decompte($moniteur);
        LigneDecompte::create(['decompte_id' => $decompte->id, 'type' => 'forfait_cours', 'date' => '2026-11-07', 'quantite' => 1, 'taux' => 20, 'montant' => 20]);
        $decompte->update(['statut' => 'envoye', 'envoye_le' => now(), 'iban' => 'CH9300762011623852957', 'titulaire_compte' => 'Léa Monitrice']);

        // L'auteur ne valide pas son propre décompte (même s'il est au comité).
        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])->assertDontSee('✔ Valider');

        // La caissière ne peut pas payer avant la validation.
        Livewire::actingAs($caissiere)->test(FicheDecompte::class, ['decompte' => $decompte->id])->call('payer')->assertForbidden();

        Livewire::actingAs($comite)->test(ControleDecomptes::class)->assertSee('Défraiements test');
        Livewire::actingAs($comite)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->assertSee(self::IBAN)
            ->call('valider')->assertSee('Décompte validé : il peut être payé.')->assertSee('Carla Contrôle');
        $this->assertSame('valide', $decompte->fresh()->statut);

        // Une seule validation : pas une deuxième fois.
        Livewire::actingAs(User::factory()->avecRole(Role::Comite)->create())->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->assertDontSee('✔ Valider')->call('valider')->assertForbidden();

        Livewire::actingAs($caissiere)->test(FicheDecompte::class, ['decompte' => $decompte->id])->call('payer');
        $decompte->refresh();
        $this->assertSame(['paye', $caissiere->id], [$decompte->statut, $decompte->paye_par]);

        // Un membre du comité ne peut pas payer s'il n'est pas à la caisse.
        $this->assertFalse($comite->can('payer-defraiements'));
    }

    public function test_renvoi_pour_correction(): void
    {
        $moniteur = $this->moniteur();
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $decompte = $this->decompte($moniteur);
        $decompte->update(['statut' => 'envoye', 'envoye_le' => now()]);
        $decompte->validateurs()->attach($comite->id);

        Livewire::actingAs($comite)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->call('renvoyer')->assertHasErrors('note')
            ->set('note', 'Il manque le ticket du 7 novembre.')->call('renvoyer');

        $decompte->refresh();
        $this->assertSame('ouvert', $decompte->statut);
        $this->assertSame(0, $decompte->validateurs()->count());
        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])->assertSee('Il manque le ticket du 7 novembre.');
    }

    public function test_acces_et_tarifs(): void
    {
        $auteur = $this->moniteur();
        $autre = User::factory()->create();
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $decompte = $this->decompte($auteur);

        $this->actingAs($autre)->get(route('defraiements.fiche', $decompte))->assertForbidden();
        $this->actingAs($autre)->get(route('defraiements.pdf', $decompte))->assertForbidden();
        $this->actingAs($autre)->get(route('defraiements.controle'))->assertForbidden();
        $this->assertStringStartsWith('%PDF-', $this->actingAs($auteur)->get(route('defraiements.pdf', $decompte))->assertOk()->getContent());

        Livewire::actingAs($comite)->test(ParametresDefraiements::class)
            ->assertSet('prix_km', '0.70')
            ->set('prix_km', '0,75')->set('forfait_cours', '25')->call('enregistrer')->assertHasNoErrors();
        $this->assertSame('0.75', Parametre::valeur('defraiement.prix_km'));
        $this->assertSame('25.00', Parametre::valeur('defraiement.forfait_cours'));
    }

    public function test_archivage_dix_ans_apres_le_paiement(): void
    {
        Storage::fake('local');
        $ancien = $this->decompte($this->moniteur());
        $ancien->update(['statut' => 'paye', 'paye_le' => now()->subYears(10)->subDay()]);
        Storage::disk('local')->put($ancien->dossier().'/ticket.jpg', 'x');
        $recent = $this->decompte(User::factory()->create());
        $recent->update(['statut' => 'paye', 'paye_le' => now()->subYears(9)]);

        $this->artisan('model:prune', ['--model' => [Decompte::class]])->assertSuccessful();

        $this->assertModelMissing($ancien);
        $this->assertModelExists($recent);
        Storage::disk('local')->assertMissing($ancien->dossier().'/ticket.jpg');
    }

    public function test_pdf_pour_la_comptabilite_avec_justificatifs_integres(): void
    {
        Storage::fake('local');
        $moniteur = $this->moniteur();
        $decompte = $this->decompte($moniteur);
        $decompte->update(['statut' => 'envoye', 'envoye_le' => now(), 'iban' => 'CH9300762011623852957', 'titulaire_compte' => 'Léa Monitrice']);

        // Image (JPEG), vrai PDF de 2 pages, et PDF illisible.
        $image = imagecreatetruecolor(300, 200);
        ob_start();
        imagejpeg($image);
        Storage::disk('local')->put($decompte->dossier().'/ticket.jpg', (string) ob_get_clean());
        $pdf = new Fpdi;
        $pdf->AddPage();
        $pdf->AddPage();
        Storage::disk('local')->put($decompte->dossier().'/facture.pdf', $pdf->Output('S'));
        Storage::disk('local')->put($decompte->dossier().'/abime.pdf', '%PDF-1.7 pas lisible');

        foreach (['ticket.jpg' => 'Billet de train', 'facture.pdf' => 'Matériel', 'abime.pdf' => 'Autre'] as $fichier => $description) {
            LigneDecompte::create(['decompte_id' => $decompte->id, 'type' => 'frais_justifie', 'date' => '2026-11-09', 'description' => $description,
                'quantite' => 1, 'taux' => 10, 'montant' => 10, 'justificatif' => $decompte->dossier().'/'.$fichier, 'justificatif_nom' => $fichier]);
        }

        $contenu = $this->actingAs($moniteur)->get(route('defraiements.pdf', $decompte))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="'.now()->format('Y-m-d').' - Defraiement - Lea Monitrice - Defraiements test.pdf"; filename*=utf-8\'\''.rawurlencode(now()->format('Y-m-d').' - Défraiement - Léa Monitrice - Défraiements test.pdf'))
            ->getContent();

        $this->assertStringStartsWith('%PDF-', $contenu);
        $chemin = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($chemin, $contenu);
        // Récapitulatif + image + 2 pages du PDF + page d'avis pour le PDF illisible = 5 pages.
        $this->assertSame(5, (new Fpdi)->setSourceFile($chemin));
        unlink($chemin);
    }

    public function test_supprimer_un_decompte_tant_qu_il_n_est_pas_envoye(): void
    {
        Storage::fake('local');
        $moniteur = $this->moniteur();
        $ouvert = $this->decompte($moniteur);
        LigneDecompte::create(['decompte_id' => $ouvert->id, 'type' => 'forfait_cours', 'date' => '2026-11-07', 'quantite' => 1, 'taux' => 20, 'montant' => 20]);
        Storage::disk('local')->put($ouvert->dossier().'/ticket.jpg', 'x');

        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $ouvert->id])
            ->assertSee('Supprimer le décompte')
            ->call('supprimerDecompte')
            ->assertRedirect(route('defraiements.index'));
        $this->assertModelMissing($ouvert);
        $this->assertSame(0, LigneDecompte::count());
        Storage::disk('local')->assertMissing($ouvert->dossier().'/ticket.jpg');

        // Envoyé : plus supprimable, ni par l'auteur ni par un autre.
        $envoye = $this->decompte($moniteur);
        $envoye->update(['statut' => 'envoye', 'envoye_le' => now()]);
        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $envoye->id])
            ->assertDontSee('Supprimer le décompte')
            ->call('supprimerDecompte')->assertForbidden();
        $this->assertModelExists($envoye);
    }

    public function test_iban_controle_des_la_saisie(): void
    {
        $moniteur = $this->moniteur();

        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $this->decompte($moniteur)->id])
            ->set('iban', 'ch93 0076 2011 6238 5295 8')->assertHasErrors('iban')->assertDontSee('✔ IBAN valable.')
            ->set('iban', 'ch9300762011623852957')->assertHasNoErrors()->assertSet('iban', self::IBAN)->assertSee('✔ IBAN valable.');
    }

    public function test_l_iban_est_enregistre_des_la_saisie_et_figure_apres_rechargement(): void
    {
        $moniteur = $this->moniteur();
        $decompte = $this->decompte($moniteur);

        // Livewire 4 : « .live.blur » est nécessaire pour envoyer la valeur au serveur en quittant le champ.
        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->assertSeeHtml('wire:model.live.blur="iban"')->assertSeeHtml('wire:model.live.blur="titulaire"')
            ->set('iban', 'ch9300762011623852957')
            ->set('titulaire', 'Léa Monitrice');

        $decompte->refresh();
        $this->assertSame(['CH9300762011623852957', 'Léa Monitrice', 'ouvert'], [$decompte->iban, $decompte->titulaire_compte, $decompte->statut]);

        // Page rechargée : l'IBAN est toujours là.
        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])->assertSet('iban', self::IBAN);

        // Un IBAN faux n'est pas enregistré.
        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])->set('iban', 'CH93 0076 2011 6238 5295 8');
        $this->assertSame('CH9300762011623852957', $decompte->fresh()->iban);
    }

    public function test_modifier_le_titre_tant_que_le_decompte_n_est_pas_envoye(): void
    {
        $moniteur = $this->moniteur();
        $decompte = $this->decompte($moniteur);

        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->call('modifierTitre')->assertSet('titre', 'Défraiements test')
            ->set('titre', '')->call('enregistrerTitre')->assertHasErrors('titre')
            ->set('titre', 'Défraiements automne 2026')->call('enregistrerTitre')->assertHasNoErrors()->assertSet('editionTitre', false);
        $this->assertSame('Défraiements automne 2026', $decompte->fresh()->titre);

        $decompte->update(['statut' => 'envoye', 'envoye_le' => now()]);
        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->assertDontSee('✎ Modifier')->call('modifierTitre')->assertForbidden();
    }

    public function test_modifier_une_ligne_garde_son_tarif_et_son_justificatif(): void
    {
        Storage::fake('local');
        $moniteur = $this->moniteur(30.0);
        $decompte = $this->decompte($moniteur);

        $page = Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->call('ouvrirAjout')->call('choisirType', 'cours')->set('date', '2026-11-03')->set('minutes', '60')->call('ajouter')
            ->call('ouvrirAjout')->call('choisirType', 'frais_justifie')->set('date', '2026-11-04')->set('montant', '10')->set('description', 'Ticket')
            ->set('justificatif', UploadedFile::fake()->createWithContent('ticket.pdf', '%PDF-1.4 a'))->call('ajouter')->assertHasNoErrors();
        [$cours, $frais] = $decompte->lignes()->get()->all();

        // Nouveau salaire dès le 01.12.2026 : le cours du 03.11.2026 garde 30.– / h, même modifié.
        SalaireHoraire::create(['user_id' => $moniteur->id, 'valable_des' => '2026-12-01', 'montant' => 40, 'motif' => 'Hausse']);
        $page->call('modifierLigne', $cours->id)
            ->assertSet('fenetre', 'saisie')->assertSet('minutes', '60')->assertSee('Modifier : Cours donné')->assertSee('Enregistrer')
            ->set('minutes', '90')->call('ajouter')->assertHasNoErrors()->assertSet('ligneEditee', null);
        $cours->refresh();
        $this->assertSame(['90.00', '30.00', '45.00'], [$cours->quantite, $cours->taux, $cours->montant]);

        // Déplacé au 05.12.2026 : nouveau salaire (40.– / h).
        $page->call('modifierLigne', $cours->id)->set('date', '2026-12-05')->call('ajouter')->assertHasNoErrors();
        $this->assertSame(['40.00', '60.00'], [$cours->fresh()->taux, $cours->fresh()->montant]);

        // Frais : justificatif gardé si on n'en choisit pas d'autre, remplacé sinon.
        $ancien = $frais->justificatif;
        $page->call('modifierLigne', $frais->id)->set('montant', '12,50')->call('ajouter')->assertHasNoErrors();
        $this->assertSame([$ancien, '12.50'], [$frais->fresh()->justificatif, $frais->fresh()->montant]);
        $page->call('modifierLigne', $frais->id)->set('justificatif', UploadedFile::fake()->createWithContent('nouveau.pdf', '%PDF-1.4 b'))->call('ajouter');
        $this->assertNotSame($ancien, $frais->fresh()->justificatif);
        Storage::disk('local')->assertMissing($ancien);
        $this->assertSame(2, $decompte->lignes()->count());

        // Plus modifiable une fois envoyé.
        $decompte->update(['statut' => 'envoye', 'envoye_le' => now()]);
        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])->call('modifierLigne', $cours->id)->assertForbidden();
    }

    public function test_apercu_et_telechargement_du_pdf(): void
    {
        $moniteur = $this->moniteur();
        $decompte = $this->decompte($moniteur);

        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->assertSee('Aperçu du PDF')->assertSee(route('defraiements.pdf', $decompte).'?telecharger=1', false);

        $this->actingAs($moniteur);
        $this->assertStringStartsWith('inline', $this->get(route('defraiements.pdf', $decompte))->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', $this->get(route('defraiements.pdf', ['decompte' => $decompte, 'telecharger' => 1]))->headers->get('Content-Disposition'));
    }

    public function test_l_envoi_previent_le_comite_par_e_mail_avec_le_lien(): void
    {
        Mail::fake();
        $moniteur = $this->moniteur();
        $comite = User::factory()->avecRole(Role::Comite)->create(['email' => 'comite@gymechallens.ch']);
        $admin = User::factory()->avecRole(Role::Administrateur)->create(['email' => 'admin@gymechallens.ch']);
        User::factory()->avecRole(Role::Comite)->create(['email' => 'ancien@gymechallens.ch', 'date_sortie' => '2025-06-30']);
        User::factory()->avecRole(Role::Moniteur)->create(['email' => 'autre.moniteur@gymechallens.ch']);
        $decompte = $this->decompte($moniteur);

        Livewire::actingAs($moniteur)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->call('ouvrirAjout')->call('choisirType', 'forfait_cours')->call('ajouter')
            ->set('iban', self::IBAN)->set('certifie', true)->call('envoyer')->assertHasNoErrors();

        Mail::assertSent(DecompteAValider::class, 2);
        Mail::assertSent(DecompteAValider::class, fn ($mail) => $mail->hasTo('comite@gymechallens.ch'));
        Mail::assertSent(DecompteAValider::class, fn ($mail) => $mail->hasTo('admin@gymechallens.ch'));

        $texte = (new DecompteAValider($decompte->fresh()))->render();
        $this->assertStringContainsString(route('defraiements.fiche', $decompte), $texte);
        $this->assertStringContainsString('Léa Monitrice', $texte);
        $this->assertStringNotContainsString('CH93', $texte);
        $this->assertTrue($admin->exists && $comite->exists);
    }

    public function test_l_administrateur_supprime_un_decompte_meme_paye(): void
    {
        Storage::fake('local');
        $moniteur = $this->moniteur();
        $admin = User::factory()->avecRole(Role::Administrateur)->create();
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $decompte = $this->decompte($moniteur);
        LigneDecompte::create(['decompte_id' => $decompte->id, 'type' => 'forfait_cours', 'date' => '2026-11-07', 'quantite' => 1, 'taux' => 20, 'montant' => 20]);
        $decompte->update(['statut' => 'paye', 'envoye_le' => now(), 'paye_le' => now()]);

        // Ni l'auteur ni le comité ne peuvent supprimer un décompte envoyé.
        Livewire::actingAs($comite)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->assertDontSee('Supprimer le décompte')->call('supprimerDecompte')->assertForbidden();

        Livewire::actingAs($admin)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->assertSee('Supprimer le décompte')
            ->call('supprimerDecompte')
            ->assertRedirect(route('defraiements.controle'));
        $this->assertModelMissing($decompte);
        $this->assertSame(0, LigneDecompte::count());
    }

    public function test_croix_de_suppression_dans_les_listes(): void
    {
        $moniteur = $this->moniteur();
        $admin = User::factory()->avecRole(Role::Administrateur)->create();
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $valide = $this->decompte($moniteur);
        $valide->update(['statut' => 'valide', 'envoye_le' => now()]);
        $ouvert = $this->decompte($moniteur);

        // Contrôle : la croix seulement pour l'administrateur.
        Livewire::actingAs($comite)->test(ControleDecomptes::class)->assertDontSee('title="Supprimer"', false)
            ->call('supprimer', $valide->id)->assertForbidden();
        Livewire::actingAs($admin)->test(ControleDecomptes::class)->assertSee('title="Supprimer"', false)
            ->call('supprimer', $valide->id)->assertSee('a été supprimé');
        $this->assertModelMissing($valide);

        // Mes défraiements : l'auteur supprime un décompte encore ouvert.
        Livewire::actingAs($moniteur)->test(MesDecomptes::class)->call('supprimer', $ouvert->id);
        $this->assertModelMissing($ouvert);
    }

    public function test_confirmation_si_un_decompte_est_deja_ouvert(): void
    {
        $moniteur = $this->moniteur();

        Livewire::actingAs($moniteur)->test(MesDecomptes::class)->assertDontSeeHtml('wire:confirm');
        $this->decompte($moniteur);
        Livewire::actingAs($moniteur)->test(MesDecomptes::class)->assertSeeHtml('wire:confirm="Vous avez déjà un décompte ouvert');
    }

    public function test_e_mails_a_la_validation_au_renvoi_et_au_paiement(): void
    {
        Mail::fake();
        $moniteur = $this->moniteur();
        $moniteur->update(['email' => 'lea@gymechallens.ch']);
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $caissiere = User::factory()->create(['email' => 'caisse@gymechallens.ch']);
        AffectationFonction::create(['fonction_id' => Fonction::where('cle', 'caisse')->value('id'), 'user_id' => $caissiere->id, 'ordre' => 1]);
        $decompte = $this->decompte($moniteur);
        LigneDecompte::create(['decompte_id' => $decompte->id, 'type' => 'forfait_cours', 'date' => '2026-11-07', 'quantite' => 1, 'taux' => 20, 'montant' => 20]);
        $decompte->update(['statut' => 'envoye', 'envoye_le' => now(), 'iban' => 'CH9300762011623852957']);

        // Renvoi : l'auteur est prévenu, avec la note.
        Livewire::actingAs($comite)->test(FicheDecompte::class, ['decompte' => $decompte->id])->set('note', 'Ticket manquant')->call('renvoyer');
        Mail::assertSent(AvisDecompte::class, fn ($mail) => $mail->avis === 'renvoye' && $mail->hasTo('lea@gymechallens.ch'));
        $this->assertStringContainsString('Ticket manquant', (new AvisDecompte($decompte->fresh(), 'renvoye'))->render());

        // Validation : la caissière est prévenue.
        $decompte->refresh()->update(['statut' => 'envoye', 'envoye_le' => now()]);
        Livewire::actingAs($comite)->test(FicheDecompte::class, ['decompte' => $decompte->id])->call('valider');
        Mail::assertSent(AvisDecompte::class, fn ($mail) => $mail->avis === 'valide' && $mail->hasTo('caisse@gymechallens.ch'));

        // Paiement : l'auteur est prévenu (IBAN jamais en entier).
        Livewire::actingAs($caissiere)->test(FicheDecompte::class, ['decompte' => $decompte->id])->call('payer');
        Mail::assertSent(AvisDecompte::class, fn ($mail) => $mail->avis === 'paye' && $mail->hasTo('lea@gymechallens.ch'));
        $texte = (new AvisDecompte($decompte->fresh(), 'paye'))->render();
        $this->assertStringContainsString('2957', $texte);
        $this->assertStringNotContainsString('CH9300762011623852957', $texte);
        $this->assertStringContainsString(route('defraiements.fiche', $decompte), $texte);
    }

    public function test_un_decompte_valide_ne_peut_plus_etre_renvoye(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $decompte = $this->decompte($this->moniteur());
        $decompte->update(['statut' => 'valide', 'envoye_le' => now(), 'valide_le' => now()]);

        Livewire::actingAs($comite)->test(FicheDecompte::class, ['decompte' => $decompte->id])
            ->assertDontSee('Renvoyer pour correction')
            ->set('note', 'Trop tard')->call('renvoyer')->assertForbidden();
        $this->assertSame('valide', $decompte->fresh()->statut);
    }
}
