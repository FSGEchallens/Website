<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Inscriptions\FicheInscription;
use App\Livewire\Inscriptions\GestionInscriptions;
use App\Models\Cours;
use App\Models\Groupe;
use App\Models\Inscription;
use App\Models\Participant;
use App\Models\Payeur;
use App\Models\User;
use App\Services\ListeInscriptions;
use App\Support\EcrivainXlsx;
use App\Support\LecteurTableur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class InscriptionsTest extends TestCase
{
    use RefreshDatabase;

    private const ENTETES = [
        "Date GMT d'inscription", 'Statut', 'Cours', 'Prénom adulte', 'Nom adulte', 'Mobile adulte', 'Téléphone', 'E-Mail adulte',
        'Rue', 'N°', 'Code postal', 'Localité', 'Date de naissance adulte', "Droit d'image adulte", 'Etudiant',
        'Nom enfant', 'Prénom enfant', 'Date de naissance enfant', 'Mobile enfant', 'E-mail enfant', "Droit d'image enfant",
        'Autorisation soins enfant', 'No FSG', 'no_avs',
    ];

    /**
     * @param  array<string, string>  $valeurs
     * @return array<int, string>
     */
    private function ligne(array $valeurs): array
    {
        return array_map(fn ($entete) => $valeurs[$entete] ?? '', self::ENTETES);
    }

    /**
     * Fichier d'import (personnes inventées) déposé dans le stockage privé.
     */
    private function deposerFichier(): void
    {
        $parent = ['Prénom adulte' => 'Paula', 'Nom adulte' => 'Fictive', 'Mobile adulte' => '079 000 00 01', 'E-Mail adulte' => 'Paula@Exemple.ch',
            'Rue' => 'Rue du Test', 'N°' => '3', 'Code postal' => '1040', 'Localité' => 'Echallens'];

        $chemin = EcrivainXlsx::ecrire(self::ENTETES, [
            // 2 enfants du même parent, au 2e cours du mardi
            $this->ligne($parent + ["Date GMT d'inscription" => '01/09/2025 18:30', 'Statut' => 'Inscrit', 'Cours' => 'Enfantine - Mardi 2 (Echallens)',
                'Prénom enfant' => 'Léo', 'Nom enfant' => 'Fictive', 'Date de naissance enfant' => '15/03/2019', 'no_avs' => '7561234567897',
                "Droit d'image enfant" => 'Oui', 'Autorisation soins enfant' => 'Non']),
            $this->ligne($parent + ["Date GMT d'inscription" => '02/09/2025 08:00', 'Statut' => 'Inscrit (à facturer)', 'Cours' => 'Enfantine - Mardi 1 (Echallens)',
                'Prénom enfant' => 'Mia', 'Nom enfant' => 'Fictive', 'Date de naissance enfant' => '01/01/2021', 'no_avs' => 'pas un numéro']),
            // un adulte inscrit lui-même, cours inconnu
            $this->ligne(['Prénom adulte' => 'Albert', 'Nom adulte' => 'Exemple', 'E-Mail adulte' => 'albert@exemple.ch', "Date GMT d'inscription" => '03/09/2025 10:00',
                'Statut' => 'Démission', 'Cours' => 'Cours disparu - Lundi', 'Date de naissance adulte' => '10/10/1980', 'Etudiant' => 'Non', 'No FSG' => '12345']),
        ], 'Inscriptions');

        Storage::disk('local')->put('import/inscriptions.xlsx', (string) file_get_contents($chemin));
        unlink($chemin);
    }

    public function test_l_ecrivain_xlsx_est_relu_par_le_lecteur(): void
    {
        $chemin = EcrivainXlsx::ecrire(['Nom', 'Texte'], [['Anna', 'é & <b>'], ['Bruno', '']]);
        $chemin2 = $chemin.'.xlsx';
        rename($chemin, $chemin2);

        $this->assertSame([['Nom' => 'Anna', 'Texte' => 'é & <b>'], ['Nom' => 'Bruno', 'Texte' => '']], LecteurTableur::lire($chemin2));
        unlink($chemin2);
    }

    public function test_import_des_inscriptions_de_l_ancien_site(): void
    {
        Storage::fake('local');
        $groupe = Groupe::factory()->create(['nom' => 'Enfantine']);
        $mardiTot = Cours::factory()->create(['groupe_id' => $groupe->id, 'jour' => 2, 'heure_debut' => '16:00']);
        $mardiTard = Cours::factory()->create(['groupe_id' => $groupe->id, 'jour' => 2, 'heure_debut' => '17:00']);
        $this->deposerFichier();

        $this->artisan('inscriptions:importer')
            ->expectsOutputToContain('3 inscription(s) importée(s) sur 3 ligne(s).')
            ->expectsOutputToContain('1 n° AVS non reconnu(s)')
            ->expectsOutputToContain('Cours disparu - Lundi')
            ->assertSuccessful();

        $this->artisan('inscriptions:bilan')
            ->expectsOutputToContain('3 inscription(s) dans la base.')
            ->expectsOutputToContain('Enfantine - Mardi 2 (Echallens) => Enfantine / Mardi 17:00')
            ->expectsOutputToContain('Cours disparu - Lundi => NON RELIÉ (1)')
            ->assertSuccessful();

        $this->artisan('inscriptions:bilan', ['--non-relies' => true])
            ->expectsOutputToContain('1 inscription(s) sans cours relié :')
            ->expectsOutputToContain('Cours disparu - Lundi (1)')
            ->doesntExpectOutputToContain('Enfantine')
            ->assertSuccessful();

        $this->assertSame(2, Payeur::count());
        $this->assertSame(3, Participant::count());
        $this->assertSame(3, Inscription::count());
        Storage::disk('local')->assertMissing('import/inscriptions.xlsx');

        $leo = Participant::where('prenom', 'Léo')->firstOrFail();
        $this->assertSame('756.1234.5678.97', $leo->avs);
        $this->assertTrue($leo->droit_image);
        $this->assertFalse($leo->autorisation_soins);
        $this->assertFalse($leo->est_le_payeur);
        $this->assertSame('paula@exemple.ch', $leo->payeur->email);
        $this->assertSame('+41 79 000 00 01', $leo->payeur->mobile);
        $this->assertSame($mardiTard->id, $leo->inscriptions->first()->cours_id);

        $mia = Participant::where('prenom', 'Mia')->firstOrFail();
        $this->assertNull($mia->avs);
        $this->assertSame($leo->payeur_id, $mia->payeur_id);
        $inscriptionMia = $mia->inscriptions->first();
        $this->assertSame($mardiTot->id, $inscriptionMia->cours_id);
        $this->assertSame('inscrit', $inscriptionMia->statut);
        $this->assertSame('oui_normal', $inscriptionMia->a_facturer);

        $albert = Participant::where('prenom', 'Albert')->firstOrFail();
        $this->assertTrue($albert->est_le_payeur);
        $this->assertSame('12345', $albert->no_fsg);
        $this->assertSame('demission', $albert->inscriptions->first()->statut);
        $this->assertNull($albert->inscriptions->first()->cours_id);
        $this->assertSame('Cours disparu - Lundi', $albert->inscriptions->first()->cours_origine);

        // Relancée : aucun doublon.
        $this->deposerFichier();
        $this->artisan('inscriptions:importer')->assertSuccessful();
        $this->assertSame(3, Inscription::count());
        $this->assertSame(3, Participant::count());
    }

    private function inscription(Cours $cours, string $prenom, string $statut = 'nouvelle'): Inscription
    {
        return Inscription::factory()->create([
            'cours_id' => $cours->id,
            'statut' => $statut,
            'participant_id' => Participant::factory()->create(['prenom' => $prenom, 'nom' => 'Fictif'])->id,
        ]);
    }

    public function test_le_moniteur_responsable_ne_voit_que_ses_cours_et_le_comite_tout(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $secondaire = User::factory()->avecRole(Role::Moniteur)->create();
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $sonCours = Cours::factory()->create(['moniteurs' => [$moniteur->id, $secondaire->id], 'moniteurs_principaux' => [$moniteur->id]]);
        $autreCours = Cours::factory()->create();
        $this->inscription($sonCours, 'Zoé');
        $this->inscription($autreCours, 'Hugo');

        Livewire::actingAs($moniteur)->test(GestionInscriptions::class)->assertSee('Zoé')->assertDontSee('Hugo');
        Livewire::actingAs($secondaire)->test(GestionInscriptions::class)->assertDontSee('Zoé');
        Livewire::actingAs($comite)->test(GestionInscriptions::class)->assertSee('Zoé')->assertSee('Hugo')->assertSeeHtml('wire:click="$refresh"')->call('$refresh')->assertSee('Zoé')
            ->assertDontSee('(9 ans)');

        $this->actingAs(User::factory()->create())->get(route('inscriptions.gestion'))->assertForbidden();
    }

    public function test_filtres_statuts_colonnes_et_changement_de_statut(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $cours = Cours::factory()->create();
        $zoe = $this->inscription($cours, 'Zoé');
        $this->inscription($cours, 'Hugo');
        $this->inscription($cours, 'Ancien', 'inscrit');

        $page = Livewire::actingAs($comite)->test(GestionInscriptions::class)
            ->assertSee('Zoé')->assertSee('Hugo')->assertDontSee('Ancien')
            ->set('filtres.prenom', 'zoe')
            ->assertSee('Zoé')->assertDontSee('Hugo')
            ->set('filtres', [])->set('choix', [])
            ->assertSee('Ancien')
            ->call('effacerFiltres')
            ->assertSet('choix', [])
            ->call('trierColonnes', 'nom', 1)
            ->call('basculerColonne', 'avs');

        $this->assertSame('nom', $page->get('colonnes')[1]);
        $this->assertNotContains('avs', $page->get('colonnes'));

        // Une colonne ajoutée reprend sa place habituelle (« À facturer » juste après « Statut »).
        $page->call('basculerColonne', 'a_facturer')->call('basculerColonne', 'a_facturer');
        $colonnes = $page->get('colonnes');
        $this->assertSame('a_facturer', $colonnes[array_search('statut', $colonnes, true) + 1]);

        $page->set('selection', [$zoe->id])->set('modificationEnMasse', 'statut:annule')->call('modifierEnMasse');
        $this->assertSame('annule', $zoe->fresh()->statut);
    }

    public function test_un_moniteur_ne_peut_pas_modifier_une_inscription_d_un_autre_cours(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        Cours::factory()->create(['moniteurs' => [$moniteur->id], 'moniteurs_principaux' => [$moniteur->id]]);
        $autre = $this->inscription(Cours::factory()->create(), 'Hugo');

        Livewire::actingAs($moniteur)->test(GestionInscriptions::class)
            ->set('selection', [$autre->id])->set('modificationEnMasse', 'statut:annule')->call('modifierEnMasse')
            ->assertSee('0 inscription modifiée');
        $this->assertSame('nouvelle', $autre->fresh()->statut);
    }

    public function test_exports(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $this->inscription(Cours::factory()->create(['moniteurs' => [$moniteur->id], 'moniteurs_principaux' => [$moniteur->id]]), '=Zoé');

        $this->actingAs($comite);
        session([ListeInscriptions::CLE_SESSION => ['colonnes' => ['prenom', 'avs'], 'choix' => ['statut' => ['Nouvelle']]]]);

        $csv = $this->get(route('inscriptions.export', 'csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Prénom (G)";"N° AVS (G)"', $csv);
        $this->assertStringContainsString("'=Zoé;756.1234.5678.97", $csv);

        $this->get(route('inscriptions.export', 'subsides'))->assertOk();
        $this->get(route('inscriptions.export', 'xlsx'))->assertOk()->assertDownload('inscriptions-'.now()->format('Y-m-d').'.xlsx');
        $this->get(route('inscriptions.export', 'pdf'))->assertOk()->assertSee('=Zoé');

        // Le moniteur exporte ses élèves, mais pas le fichier des subsides.
        $this->actingAs($moniteur);
        $this->assertStringContainsString('756.1234.5678.97', $this->get(route('inscriptions.export', 'csv'))->streamedContent());
        $this->get(route('inscriptions.export', 'subsides'))->assertForbidden();
    }

    public function test_fichier_jeunesse_et_sport_une_ligne_par_gymnaste_aux_longueurs_j_s(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $payeur = Payeur::factory()->create(['rue' => str_repeat('Chemin ', 12), 'numero' => '12a', 'npa' => '1040',
            'localite' => 'Echallens', 'pays' => 'CH']);
        $zoe = Participant::factory()->create(['payeur_id' => $payeur->id, 'prenom' => 'Zoé', 'nom' => 'Fictive',
            'date_naissance' => '2015-03-07', 'sexe' => 'f', 'nationalite' => 'CH', 'langue_maternelle' => 'FR']);
        // Zoé suit deux cours : une seule ligne dans le fichier J+S.
        Inscription::factory()->create(['participant_id' => $zoe->id]);
        Inscription::factory()->create(['participant_id' => $zoe->id]);

        $this->actingAs($comite);
        session([ListeInscriptions::CLE_SESSION => ['choix' => ['statut' => ['Inscrit']]]]);
        $reponse = $this->get(route('inscriptions.export', 'subsides'))->assertOk()
            ->assertDownload('JS-personnes-'.now()->format('Y-m-d').'.csv');
        $lignes = explode("\n", trim(str_replace("\xEF\xBB\xBF", '', $reponse->streamedContent())));

        $this->assertSame('"N° PERSONNEL";NOM;PRENOM;"DATE DE NAISSANCE";SEXE;N_AVS;PEID;NATIONALITE;"LANGUE MATERNELLE";RUE;NUMERO;NPA;LOCALITE;PAYS', $lignes[0]);
        $this->assertCount(2, $lignes);
        $this->assertSame(';Fictive;Zoé;07.03.2015;f;756.1234.5678.97;;CH;FR;"'.mb_substr(trim(str_repeat('Chemin ', 12)), 0, 60).'";12a;1040;Echallens;CH', $lignes[1]);
    }

    public function test_export_facturation_par_famille_avec_total(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $jeunesse = Cours::factory()->create(['groupe_id' => Groupe::factory()->create(['nom' => 'Agrès', 'prix' => 200])->id]);
        $adulte = Cours::factory()->create(['groupe_id' => Groupe::factory()->create(['nom' => 'Adultes', 'prix' => 250])->id]);

        // Famille inventée : l'adulte inscrit lui-même et deux enfants, plus une démission (exclue).
        $famille = Payeur::factory()->create(['prenom' => 'Paula', 'nom' => 'Zfamille']);
        $paula = Participant::factory()->create(['payeur_id' => $famille->id, 'est_le_payeur' => true, 'prenom' => 'Paula', 'nom' => 'Zfamille', 'date_naissance' => '1985-01-01']);
        $leo = Participant::factory()->create(['payeur_id' => $famille->id, 'prenom' => 'Léo', 'nom' => 'Zfamille', 'date_naissance' => '2016-01-01']);
        $mia = Participant::factory()->create(['payeur_id' => $famille->id, 'prenom' => 'Mia', 'nom' => 'Zfamille', 'date_naissance' => '2018-01-01']);
        $cochees = [
            Inscription::factory()->create(['participant_id' => $paula->id, 'cours_id' => $adulte->id, 'a_facturer' => 'oui_normal'])->id,
            Inscription::factory()->create(['participant_id' => $leo->id, 'cours_id' => $jeunesse->id, 'a_facturer' => 'oui_special', 'info_facturation' => 'Rabais -40 %'])->id,
            Inscription::factory()->create(['participant_id' => $mia->id, 'cours_id' => $jeunesse->id, 'statut' => 'essai', 'a_facturer' => 'non'])->id,
        ];
        // Pas cochées : pas exportées.
        Inscription::factory()->create(['participant_id' => $mia->id, 'cours_id' => $adulte->id, 'statut' => 'demission', 'a_facturer' => 'oui_normal']);
        Inscription::factory()->create(['participant_id' => Participant::factory()->create(['nom' => 'Autre'])->id, 'cours_id' => $jeunesse->id, 'a_facturer' => 'oui_normal']);

        $this->actingAs($comite);

        // Personne à exporter : retour à la liste avec un message (comme pour tous les exports).
        session([ListeInscriptions::CLE_SESSION => ['choix' => ['statut' => ['Annulée']]]]);
        $this->get(route('inscriptions.export', 'facturation'))->assertRedirect(route('inscriptions.gestion'))->assertSessionHas('erreur');
        $this->get(route('inscriptions.export', 'xlsx'))->assertRedirect(route('inscriptions.gestion'));

        // Comme les autres exports : seulement les lignes cochées.
        session([ListeInscriptions::CLE_SESSION => ['choix' => [], 'selection' => $cochees]]);
        $reponse = $this->get(route('inscriptions.export', 'facturation'))->assertOk()->assertDownload('facturation-'.now()->format('Y-m-d').'.xlsx');
        $lignes = collect(LecteurTableur::lire($reponse->getFile()->getPathname()));

        // La famille d'abord (ligne en gras avec les coordonnées et le total), puis son détail regroupé (plan Excel).
        $index = $lignes->search(fn ($ligne) => $ligne['Représentant légal'] === 'Zfamille Paula');
        $famille = $lignes[$index];
        $this->assertSame(['3 inscription(s), 2 à facturer', '450'], [$famille['Gymnaste'], (string) $famille['Tarif (CHF)']]);
        $detail = $lignes->slice($index + 1, 3)->values();
        $this->assertSame(['Zfamille Paula', 'Zfamille Léo', 'Zfamille Mia'], $detail->pluck('Gymnaste')->all());
        $this->assertSame(['Oui - normal', 'Oui - spécial', 'Non'], $detail->pluck('À facturer')->all());
        $this->assertSame('Rabais -40 %', $detail[1]['Info facturation']);
        $this->assertFalse($lignes->contains(fn ($ligne) => str_starts_with((string) $ligne['Gymnaste'], 'Autre ')));

        $zip = new \ZipArchive;
        $zip->open($reponse->getFile()->getPathname());
        $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('<outlinePr summaryBelow="0"/>', $xml);
        $this->assertSame(3, substr_count($xml, 'outlineLevel="1"'));

        // Réservé au comité.
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $this->actingAs($moniteur)->get(route('inscriptions.export', 'facturation'))->assertForbidden();
    }

    public function test_fichier_jeunesse_et_sport_de_plus_de_200_personnes_en_zip(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        Inscription::factory()->count(201)->create(['cours_id' => Cours::factory()->create()->id]);

        $this->actingAs($comite);
        session([ListeInscriptions::CLE_SESSION => ['choix' => ['statut' => ['Inscrit']]]]);
        $this->get(route('inscriptions.export', 'subsides'))->assertOk()
            ->assertDownload('JS-personnes-'.now()->format('Y-m-d').'.zip');
    }

    public function test_selection_tout_selectionner_et_export_des_lignes_cochees(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $cours = Cours::factory()->create();
        $zoe = $this->inscription($cours, 'Zoé');
        $hugo = $this->inscription($cours, 'Hugo');

        $page = Livewire::actingAs($comite)->test(GestionInscriptions::class)
            ->call('basculerSelection')
            ->assertSee('2 lignes sélectionnées');
        $this->assertEqualsCanonicalizing([$zoe->id, $hugo->id], $page->get('selection'));

        $page->call('basculerSelection')->assertSet('selection', [])
            ->set('selection', [$zoe->id])
            ->assertSee('1 ligne sélectionnée');

        $csv = $this->actingAs($comite)->get(route('inscriptions.export', 'csv'))->streamedContent();
        $this->assertStringContainsString('Zoé', $csv);
        $this->assertStringNotContainsString('Hugo', $csv);
    }

    public function test_fiche_d_une_inscription(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $sonCours = Cours::factory()->create(['moniteurs' => [$moniteur->id], 'moniteurs_principaux' => [$moniteur->id]]);
        $zoe = $this->inscription($sonCours, 'Zoé');
        $soeur = Inscription::factory()->create([
            'cours_id' => $sonCours->id,
            'participant_id' => Participant::factory()->create(['prenom' => 'Lou', 'payeur_id' => $zoe->participant->payeur_id])->id,
        ]);
        $autre = $this->inscription(Cours::factory()->create(), 'Hugo');

        $this->actingAs($moniteur)->get(route('inscriptions.fiche', $zoe->id))
            ->assertOk()->assertSee('Zoé Fictif')->assertSee('756.1234.5678.97')->assertSee('Lou')
            ->assertSee($zoe->participant->payeur->prenom)->assertSee($zoe->participant->payeur->nom);
        $this->assertNotNull($soeur);
        $this->get(route('inscriptions.fiche', $autre->id))->assertNotFound();
    }

    public function test_liste_de_valeurs_a_cocher_dans_le_filtre_d_une_colonne(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $cours = Cours::factory()->create();
        $this->inscription($cours, 'Zoé');
        $this->inscription($cours, 'Zoé');
        $this->inscription($cours, 'Hugo');
        $this->inscription($cours, 'Inès');
        $this->inscription($cours, 'Ancien', 'demission');

        $page = Livewire::actingAs($comite)->test(GestionInscriptions::class)
            ->call('ouvrirFiltre', 'prenom')
            ->assertSee('Tout cocher')
            ->assertSet('choix.prenom', []);

        // Une valeur oui/non (cases liées à une seule valeur) est écartée : pas de faux « 1 choisi ».
        $page->set('choix.nom', true)->assertSet('choix.nom', null);
        $this->assertSame(['Hugo' => 1, 'Inès' => 1, 'Zoé' => 2], $page->viewData('proposees'));

        // La liste s'adapte au texte tapé ; « Tout cocher » coche les valeurs proposées.
        $page->set('filtres.prenom', 'o');
        $this->assertSame(['Hugo' => 1, 'Zoé' => 2], $page->viewData('proposees'));
        $page->call('toutCocher', 'prenom')->assertSet('choix.prenom', ['Hugo', 'Zoé']);

        // Valeurs cochées : le texte ne filtre plus les lignes, il sert à chercher dans la liste.
        $page->set('filtres.prenom', 'in');
        $this->assertSame(3, $page->viewData('total'));
        $this->assertSame(['Inès' => 1], $page->viewData('proposees'));

        // Liste du statut : selon les autres filtres, dans l'ordre des statuts ; fermeture propre à chaque colonne.
        $page->call('viderFiltre', 'prenom')->call('ouvrirFiltre', 'statut')->call('fermerFiltre', 'prenom')
            ->assertSet('filtreOuvert', 'statut')
            ->set('choix', []);
        $this->assertSame(['Nouvelle' => 4], $page->viewData('proposees'));
        $page->set('avecTermines', true);
        $this->assertSame(['Nouvelle' => 4, 'Démission' => 1], $page->viewData('proposees'));
        $page->call('fermerFiltre', 'statut')->assertSet('filtreOuvert', null);

        // Filtre sur une colonne masquée : signalé.
        $page->set('choix', ['statut' => ['Nouvelle']])->call('basculerColonne', 'statut')
            ->assertSee('Filtre actif sur une colonne masquée');
    }

    public function test_colonne_groupe_et_cours_fusionnee(): void
    {
        $seul = Cours::factory()->create(['groupe_id' => Groupe::factory()->create(['nom' => 'Mini'])->id]);
        $deux = Groupe::factory()->create(['nom' => 'Enfantine']);
        $mardi = Cours::factory()->create(['groupe_id' => $deux->id, 'jour' => 2, 'heure_debut' => '17:00', 'heure_fin' => '18:00']);
        $sessions = Cours::factory()->create(['groupe_id' => $deux->id, 'jour' => null, 'heure_debut' => null, 'heure_fin' => null]);
        $sessions->sessions()->create(['jour' => 1, 'heure_debut' => '18:00', 'heure_fin' => '19:00']);
        $sessions->sessions()->create(['jour' => 4, 'heure_debut' => '18:00', 'heure_fin' => '19:30']);

        $this->inscription($seul, 'Alice');
        $this->inscription($mardi, 'Bruno');
        $this->inscription($sessions, 'Chloé');

        $libelles = app(ListeInscriptions::class)->lignes(User::factory()->avecRole(Role::Comite)->create())
            ->mapWithKeys(fn ($ligne) => [$ligne['valeurs']['prenom'] => $ligne['valeurs']['cours']])->all();

        $this->assertSame('Mini', $libelles['Alice']);
        $this->assertSame('Enfantine – Mardi 17:00–18:00', $libelles['Bruno']);
        $this->assertSame('Enfantine – Lundi 18:00–19:00 + Jeudi 18:00–19:30', $libelles['Chloé']);
    }

    public function test_seul_l_administrateur_supprime_une_inscription(): void
    {
        $admin = User::factory()->avecRole(Role::Administrateur)->create();
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $cours = Cours::factory()->create();
        $zoe = $this->inscription($cours, 'Zoé');
        $soeur = Inscription::factory()->create([
            'cours_id' => $cours->id,
            'participant_id' => Participant::factory()->create(['prenom' => 'Lou', 'payeur_id' => $zoe->participant->payeur_id])->id,
        ]);

        Livewire::actingAs($comite)->test(FicheInscription::class, ['inscription' => $zoe->id])
            ->assertDontSee('Supprimer définitivement')->call('supprimer')->assertForbidden();
        $this->assertModelExists($zoe);

        // Le représentant légal est gardé tant qu'il a un autre enfant inscrit.
        Livewire::actingAs($admin)->test(FicheInscription::class, ['inscription' => $zoe->id])
            ->assertSee('Supprimer définitivement')->call('supprimer')->assertRedirect(route('inscriptions.gestion'));
        $this->assertModelMissing($zoe);
        $this->assertModelMissing($zoe->participant);
        $this->assertModelExists($zoe->participant->payeur);

        Livewire::actingAs($admin)->test(FicheInscription::class, ['inscription' => $soeur->id])->call('supprimer');
        $this->assertSame(0, Payeur::count());
        $this->assertSame(0, Participant::count());
    }

    public function test_demissions_et_annulations_chargees_seulement_sur_demande(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $cours = Cours::factory()->create();
        $this->inscription($cours, 'Active', 'inscrit');
        $this->inscription($cours, 'Partie', 'demission');
        $this->inscription($cours, 'Annulee', 'annule');

        $page = Livewire::actingAs($comite)->test(GestionInscriptions::class)->set('choix', [])
            ->assertSee('Active')->assertDontSee('Partie')->assertDontSee('Annulee')
            ->assertSee('Afficher aussi les démissions et annulations')
            ->assertSeeHtml('<span class="discret">(2)</span>');
        $this->assertSame(1, $page->viewData('total'));

        $page->set('avecTermines', true)->assertSee('Partie')->assertSee('Annulee');
        $this->assertSame(3, $page->viewData('total'));

        // Les exports suivent le même choix.
        $this->actingAs($comite);
        session([ListeInscriptions::CLE_SESSION => ['colonnes' => ['prenom']]]);
        $this->assertStringNotContainsString('Partie', $this->get(route('inscriptions.export', 'csv'))->streamedContent());
        session([ListeInscriptions::CLE_SESSION => ['colonnes' => ['prenom'], 'avec_termines' => true]]);
        $this->assertStringContainsString('Partie', $this->get(route('inscriptions.export', 'csv'))->streamedContent());
    }

    public function test_parametres_du_tableau_noms_et_adresse(): void
    {
        $comite = User::factory()->avecRole(Role::Comite)->create();
        $payeur = Payeur::factory()->create(['prenom' => 'Paula', 'nom' => 'Fictive', 'rue' => 'Rue du Test', 'numero' => '3', 'npa' => '1040', 'localite' => 'Echallens']);
        Inscription::factory()->create([
            'statut' => 'nouvelle',
            'participant_id' => Participant::factory()->create(['prenom' => 'Léo', 'nom' => 'Fictif', 'payeur_id' => $payeur->id])->id,
        ]);

        $page = Livewire::actingAs($comite)->test(GestionInscriptions::class)
            ->assertSee('Paramètres du tableau')->assertSee('Prénom (R)')->assertSee('Rue (R)')->assertSee('Localité (R)');
        $colonnes = $page->get('colonnes');
        $this->assertSame(['prenom', 'nom'], array_slice($colonnes, array_search('prenom', $colonnes, true), 2));

        // « Nom Prénom » dans une colonne : remplacé à la même place, pour le gymnaste et le représentant.
        $page->set('modeNom', 'nom_prenom');
        $colonnes = $page->get('colonnes');
        $this->assertSame(array_search('prenom', $page->instance()->colonnes, true), false);
        $this->assertContains('nom_prenom', $colonnes);
        $this->assertContains('nom_prenom_r', $colonnes);
        $this->assertNotContains('nom_r', $colonnes);
        $page->assertSee('Fictif Léo')->assertSee('Fictive Paula');

        // Adresse en deux colonnes.
        $page->set('modeAdresse', 'deux')->assertSee('Rue du Test 3')->assertSee('1040 Echallens');
        $this->assertNotContains('rue_r', $page->get('colonnes'));
        $this->assertContains('npa_localite_r', $page->get('colonnes'));

        // Adresse dans une colonne.
        $page->set('modeAdresse', 'une')->assertSee('Rue du Test 3, 1040 Echallens');
        $this->assertContains('adresse_r', $page->get('colonnes'));
        $this->assertNotContains('npa_localite_r', $page->get('colonnes'));

        // Retour aux colonnes séparées.
        $page->set('modeNom', 'separe')->set('modeAdresse', 'separe');
        $this->assertContains('prenom_r', $page->get('colonnes'));
        $this->assertContains('localite_r', $page->get('colonnes'));
        $this->assertNotContains('nom_prenom', $page->get('colonnes'));

        // Valeur inconnue : ignorée.
        $page->set('modeNom', 'nimporte')->assertSet('modeNom', 'separe');
    }

    public function test_changement_de_statut_en_masse_des_lignes_cochees(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create();
        $sonCours = Cours::factory()->create(['moniteurs' => [$moniteur->id], 'moniteurs_principaux' => [$moniteur->id]]);
        $zoe = $this->inscription($sonCours, 'Zoé', 'essai');
        $hugo = $this->inscription($sonCours, 'Hugo', 'essai');
        $nouvelle = $this->inscription($sonCours, 'Noé');
        $autre = $this->inscription($sonCours, 'Lou');
        $ailleurs = $this->inscription(Cours::factory()->create(), 'Inconnu', 'essai');
        Inscription::whereKey([$zoe->id, $hugo->id, $nouvelle->id])->update(['a_facturer' => 'non']);

        // Un moniteur ne peut pas modifier une inscription d'un autre cours, même en trichant sur la sélection.
        // « Nouvelle » ne peut pas passer directement à « Inscrit » : cette ligne n'est pas modifiée.
        Livewire::actingAs($moniteur)->test(GestionInscriptions::class)
            ->set('selection', [$zoe->id, $hugo->id, $nouvelle->id, $ailleurs->id])
            ->assertSee('Appliquer')
            ->call('modifierEnMasse')
            ->assertHasErrors('modificationEnMasse')
            ->set('modificationEnMasse', 'statut:inscrit')
            ->call('modifierEnMasse')
            ->assertHasNoErrors()
            ->assertSee('2 inscriptions modifiées : au statut « Inscrit ». 1 non modifiée')
            ->assertSet('modificationEnMasse', '')
            ->set('modificationEnMasse', 'a_facturer:non')
            ->call('modifierEnMasse')
            ->assertSee('2 inscriptions modifiées : « À facturer : Non ».')
            // « Oui - spécial » ne se fait pas en masse (seulement dans la fiche, avec son info de facturation).
            ->assertDontSee('À facturer : Oui - spécial')
            ->set('modificationEnMasse', 'a_facturer:oui_special')
            ->call('modifierEnMasse')
            ->assertHasErrors('modificationEnMasse');
        $this->assertSame('non', $zoe->fresh()->a_facturer);
        $this->assertSame('nouvelle', $nouvelle->fresh()->statut);

        // « À facturer » est indépendant du statut, et a sa propre colonne.
        Livewire::actingAs($moniteur)->test(GestionInscriptions::class)
            ->set('choix', [])->set('selection', [$zoe->id])->set('modificationEnMasse', 'statut:demission')->call('modifierEnMasse');
        $this->assertSame('non', $zoe->fresh()->a_facturer);
        $this->assertSame('Démission', $zoe->fresh()->libelleStatut());
        $valeurs = app(ListeInscriptions::class)->valeurs($hugo->fresh());
        $this->assertSame('Non', $valeurs['a_facturer']);
        $this->assertSame('Inscrit', $valeurs['statut']);

        $this->assertSame('demission', $zoe->fresh()->statut);
        $this->assertSame('inscrit', $hugo->fresh()->statut);
        $this->assertSame('nouvelle', $autre->fresh()->statut);
        $this->assertSame('essai', $ailleurs->fresh()->statut);
    }

    public function test_statut_et_facturation_modifiables_dans_la_liste_avec_historique(): void
    {
        $moniteur = User::factory()->avecRole(Role::Moniteur)->create(['prenom' => 'Paula', 'nom' => 'Monitrice']);
        $cours = Cours::factory()->create(['moniteurs' => [$moniteur->id], 'moniteurs_principaux' => [$moniteur->id]]);
        $zoe = $this->inscription($cours, 'Zoé');
        $zoe->update(['a_facturer' => 'non']);
        $ailleurs = $this->inscription(Cours::factory()->create(), 'Inconnu');

        // Seuls les changements permis sont proposés : Nouvelle => En attente, À l'essai, Annulée.
        $this->assertSame(['nouvelle', 'en_attente', 'essai', 'annule'], array_keys($zoe->statutsPossibles()));
        $this->assertSame(['inscrit', 'en_arret', 'demission'], array_keys(Inscription::factory()->make(['statut' => 'en_arret'])->statutsPossibles()));

        $page = Livewire::actingAs($moniteur)->test(GestionInscriptions::class)
            ->set('choix', [])
            ->assertSeeHtml('wire:change="changerStatut('.$zoe->id.', $event.target.value)"')
            ->call('changerStatut', $zoe->id, 'inscrit')
            ->assertHasErrors('liste');
        $this->assertSame('nouvelle', $zoe->fresh()->statut);

        $page->call('changerStatut', $zoe->id, 'essai')->assertHasNoErrors()->assertSee('Nouvelle → À l’essai')
            // Passer à « Inscrit » met « À facturer » à « Oui - normal ».
            ->call('changerStatut', $zoe->id, 'inscrit')->assertSee('À facturer : Oui - normal')
            // « Non » : l'info de facturation n'est pas modifiable.
            ->call('changerFacturation', $zoe->id, 'non')
            ->call('changerInfoFacturation', $zoe->id, 'refusé')
            // « Oui - spécial » : la colonne « Info facturation » apparaît et devient modifiable.
            ->call('basculerColonne', 'info_facturation')
            ->call('changerFacturation', $zoe->id, 'oui_special')
            ->assertSeeHtml('wire:change="changerInfoFacturation('.$zoe->id.', $event.target.value)"')
            ->call('changerInfoFacturation', $zoe->id, '  2 jumeaux, -40 % ');
        $this->assertContains('info_facturation', $page->get('colonnes'));
        $this->assertSame(['oui_special', '2 jumeaux, -40 %'], [$zoe->fresh()->a_facturer, $zoe->fresh()->info_facturation]);

        // Retour à « Non » : l'info est vidée et n'est plus modifiable.
        $page->call('changerFacturation', $zoe->id, 'non')
            ->assertDontSeeHtml('wire:change="changerInfoFacturation('.$zoe->id.', $event.target.value)"');
        $this->assertSame('inscrit', $zoe->fresh()->statut);
        $this->assertSame(['non', null], [$zoe->fresh()->a_facturer, $zoe->fresh()->info_facturation]);

        // Pas d'accès aux inscriptions d'un autre cours.
        try {
            $page->call('changerStatut', $ailleurs->id, 'annule');
        } catch (\Throwable) {
        }
        $this->assertSame('nouvelle', $ailleurs->fresh()->statut);

        // Historique dans la fiche : auteur, de → à, pour le statut et la facturation.
        $this->assertSame(6, $zoe->historique()->count());
        $this->assertSame('Paula Monitrice', $zoe->historique()->first()->auteur);
        Livewire::actingAs($moniteur)->test(FicheInscription::class, ['inscription' => $zoe->id])
            ->assertSee('Historique du statut et de la facturation')
            ->assertSee('Paula Monitrice')
            ->assertSeeInOrder(['À facturer', 'Oui - normal', 'Non'])
            // Fiche : statuts limités, et « Inscrit » remet « Oui - normal ».
            ->call('modifier')
            ->assertDontSee('<option value="nouvelle"', false)
            ->set('inscriptionForm.statut', 'en_arret')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->call('modifier')
            ->set('inscriptionForm.statut', 'inscrit')
            ->assertSet('inscriptionForm.a_facturer', 'oui_normal')
            ->call('enregistrer');
        $this->assertSame('oui_normal', $zoe->fresh()->a_facturer);

        Livewire::actingAs($moniteur)->test(FicheInscription::class, ['inscription' => $zoe->id])
            ->call('modifier')->set('inscriptionForm.statut', 'nouvelle')->call('enregistrer')
            ->assertHasErrors('inscriptionForm.statut');
    }

    public function test_un_moniteur_non_principal_ne_voit_pas_les_inscriptions_meme_par_une_session(): void
    {
        $principal = User::factory()->avecRole(Role::Moniteur)->create();
        $secondaire = User::factory()->avecRole(Role::Moniteur)->create();
        $cours = Cours::factory()->create(['jour' => null, 'heure_debut' => null, 'heure_fin' => null,
            'moniteurs' => [$principal->id, $secondaire->id], 'moniteurs_principaux' => [$principal->id]]);
        $cours->sessions()->create(['jour' => 2, 'heure_debut' => '18:00', 'heure_fin' => '19:00',
            'moniteurs' => [$secondaire->id], 'moniteurs_principaux' => []]);
        $cours->sessions()->create(['jour' => 4, 'heure_debut' => '18:00', 'heure_fin' => '19:00']);
        $zoe = $this->inscription($cours, 'Zoé');

        Livewire::actingAs($secondaire)->test(GestionInscriptions::class)->assertDontSee('Zoé');
        $this->actingAs($secondaire)->get(route('inscriptions.fiche', $zoe->id))->assertNotFound();
        Livewire::actingAs($principal)->test(GestionInscriptions::class)->assertSee('Zoé');
    }
}
