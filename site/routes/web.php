<?php

use App\Enums\Role;
use App\Http\Controllers\BoutiqueController;
use App\Http\Controllers\CarteEtudiantController;
use App\Http\Controllers\ConditionsGeneralesController;
use App\Http\Controllers\DefraiementController;
use App\Http\Controllers\DocumentMembreController;
use App\Http\Controllers\ExportCommandesController;
use App\Http\Controllers\ExportInscriptionsController;
use App\Http\Controllers\FichierAnnonceController;
use App\Http\Controllers\FichierArchiveController;
use App\Http\Controllers\GroupeController;
use App\Http\Controllers\LogoPartenaireController;
use App\Http\Controllers\MediaGroupeController;
use App\Http\Controllers\PhotoBatimentController;
use App\Http\Controllers\PhotoGalerieController;
use App\Http\Controllers\PhotoMembreController;
use App\Http\Controllers\PhotoResultatController;
use App\Http\Controllers\PlanHoraireController;
use App\Http\Controllers\QrCodeVenteController;
use App\Http\Controllers\StatutsController;
use App\Livewire\Administration\JournalModifications;
use App\Livewire\Administration\Messagerie;
use App\Livewire\Auth\Connexion;
use App\Livewire\Auth\MotDePasseOublie;
use App\Livewire\Auth\NouveauMotDePasse;
use App\Livewire\Auth\SaisieCode;
use App\Livewire\Cours\EditionPageGroupe;
use App\Livewire\Cours\GestionCours;
use App\Livewire\Cours\GestionSalles;
use App\Livewire\Cours\MesGroupes;
use App\Livewire\Defraiements\ControleDecomptes;
use App\Livewire\Defraiements\FicheDecompte;
use App\Livewire\Defraiements\MesDecomptes;
use App\Livewire\Defraiements\ParametresDefraiements;
use App\Livewire\Espace\Aide;
use App\Livewire\Espace\InformationsATelecharger;
use App\Livewire\Galerie\GestionAlbum;
use App\Livewire\Inscriptions\EspaceFamille;
use App\Livewire\Inscriptions\FicheInscription;
use App\Livewire\Inscriptions\FormulaireInscription;
use App\Livewire\Inscriptions\GestionInscriptions;
use App\Livewire\Membres\FicheMembre;
use App\Livewire\Membres\ListeMembres;
use App\Livewire\Profil\MonProfil;
use App\Livewire\Site\GestionAnnonces;
use App\Livewire\Site\GestionPartenaires;
use App\Livewire\Site\GestionResultats;
use App\Livewire\Societe\GestionFonctions;
use App\Livewire\Ventes\GestionVentes;
use App\Models\Album;
use App\Models\Annonce;
use App\Models\BlocContenu;
use App\Models\Fonction;
use App\Models\Partenaire;
use App\Models\Resultat;
use App\Services\Altcha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('accueil', [
    'partenaires' => Partenaire::visibles()->dansLOrdre()->get(),
    'blocs' => BlocContenu::parCles(['accueil.texte', 'accueil.encart', 'accueil.recrute']),
    'annonces' => Annonce::actives()->dansLOrdre()->get(),
]))->name('accueil');

// La société : pages de texte modifiables par le comité.
Route::get('/la-societe/historique', fn () => view('pages.contenu', [
    'titre' => 'Historique',
    'cle' => 'societe.historique',
    'bloc' => BlocContenu::where('cle', 'societe.historique')->firstOrFail(),
    'image' => 'images/societe/Gym-Bruyere_logo.png',
    'texteImage' => 'Logo historique de la Gym de la Bruyère',
]))->name('societe.historique');

// Défi du captcha ALTCHA (formulaire de contact), sans service externe.
Route::get('/altcha/defi', fn (Altcha $altcha) => response()->json($altcha->creerDefi())->header('Cache-Control', 'no-store'))
    ->middleware('throttle:30,1')->name('altcha.defi');

// La société → Statuts : PDF affiché dans la page, remplaçable par le comité.
Route::get('/la-societe/statuts', [StatutsController::class, 'page'])->name('societe.statuts');
Route::get('/la-societe/statuts/FSG-Echallens-Statuts.pdf', [StatutsController::class, 'pdf'])->name('societe.statuts.pdf');

// Les groupes : vue d'ensemble avec les tarifs, et page de chaque groupe (construites à partir de la gestion des cours).
Route::get('/groupes', [GroupeController::class, 'index'])->name('groupes.index');
// Ancienne page des tarifs : fusionnée avec la vue d'ensemble des groupes.
Route::redirect('/groupes/tarifs', '/groupes#tarifs', 301);
Route::get('/groupes/{groupe}/photos/{index}', [MediaGroupeController::class, 'photo'])->whereNumber(['groupe', 'index'])->name('groupes.photo');
Route::get('/groupes/{groupe}/logo', [MediaGroupeController::class, 'logo'])->whereNumber('groupe')->name('groupes.logo');
Route::get('/groupes/{groupe}/logos/{index}', [MediaGroupeController::class, 'logoPresentation'])->whereNumber(['groupe', 'index'])->name('groupes.logo-presentation');
Route::get('/groupes/{slug}', [GroupeController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('groupes.show');

// Ventes en ligne (paiement d'avance par Stripe) : page de commande, retour après paiement, notifications de Stripe.
Route::get('/boutique/merci/{reference}', [BoutiqueController::class, 'merci'])->name('boutique.merci');
Route::get('/boutique/{vente}/photo', [BoutiqueController::class, 'photo'])->whereNumber('vente')->name('boutique.photo');
Route::get('/boutique/{slug}', [BoutiqueController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('boutique.vente');
Route::post('/stripe/webhook', [BoutiqueController::class, 'webhook'])->middleware('throttle:120,1')->name('stripe.webhook');

// La société → Le comité : le comité officiel (5 fonctions des statuts), puis les commissions.
Route::get('/la-societe/comite', fn () => view('comite', [
    'comite' => Fonction::duComite()->with('membres')->get(),
    'commissions' => Fonction::commissions()->with('membres')->get(),
]))->name('societe.comite');

// Contact : informations modifiables par le comité + formulaire (envoi à contact@gymechallens.ch).
// Inscription en ligne à un cours (public). « ?groupe=slug » présélectionne le groupe.
Route::livewire('/inscription', FormulaireInscription::class)->name('inscription');
Route::livewire('/inscription/mes-inscriptions', EspaceFamille::class)->name('inscription.famille');
Route::get('/inscription/FSG-Echallens-Conditions-generales.pdf', ConditionsGeneralesController::class)->name('inscription.conditions');

Route::get('/contact', fn () => view('contact', [
    'informations' => BlocContenu::where('cle', 'contact.informations')->firstOrFail(),
]))->name('contact');

// Résultats des concours (page publique, du plus récent au plus ancien).
Route::get('/la-societe/resultats', fn () => view('resultats', [
    'resultats' => Resultat::where('visible', true)->duPlusRecent()->paginate(10),
]))->name('resultats.index');
Route::get('/resultats/{resultat}/photos/{index}', PhotoResultatController::class)->whereNumber('index')->name('resultats.photo');

// Galerie photo : albums publiés (ceux en préparation sont visibles par ceux qui gèrent la galerie).
Route::get('/galerie', fn () => view('galerie.index', [
    'albums' => Album::query()
        ->when(! (auth()->user()?->can('gerer-galerie') ?? false), fn ($q) => $q->where('visible', true))
        ->withCount('photos')
        ->duPlusRecent()
        ->get(),
]))->name('galerie.index');
Route::get('/photos-galerie/{photo}', PhotoGalerieController::class)->whereNumber('photo')->name('galerie.photo');

// Image et fichiers joints des annonces.
Route::get('/annonces/{annonce}/image', [FichierAnnonceController::class, 'image'])->name('annonces.image');
Route::get('/annonces/{annonce}/fichiers/{index}', [FichierAnnonceController::class, 'fichier'])->whereNumber('index')->name('annonces.fichier');

// Logo importé d'un partenaire (public).
Route::get('/partenaires/{partenaire}/logo', LogoPartenaireController::class)->name('partenaires.logo');

// Connexion en deux étapes (mot de passe puis code par e-mail) et mots de passe.
Route::middleware('guest')->group(function () {
    Route::livewire('/connexion', Connexion::class)->name('login');
    Route::livewire('/connexion/code', SaisieCode::class)->name('connexion.code');
    Route::livewire('/mot-de-passe-oublie', MotDePasseOublie::class)->name('password.request');
    Route::livewire('/reinitialiser-mot-de-passe/{token}', NouveauMotDePasse::class)->name('password.reset');
    Route::livewire('/bienvenue/{token}', NouveauMotDePasse::class)->name('bienvenue');
});

Route::post('/deconnexion', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('accueil');
})->middleware('auth')->name('logout');

Route::livewire('/profil', MonProfil::class)->middleware('auth')->name('profil');

// Informations à télécharger : membres connectés (lecture) ; le comité ajoute, modifie, supprime.
Route::middleware('auth')->group(function () {
    Route::livewire('/informations', InformationsATelecharger::class)->name('documents.index');
    Route::livewire('/aide', Aide::class)->name('aide.index');
    Route::get('/informations/{document}/fichier', DocumentMembreController::class)->name('documents.fichier');
});

// « Voir le site comme… » : réservé au compte webmaster (administrateur), uniquement vers un niveau inférieur.
Route::post('/apercu-niveau', function (Request $request) {
    $utilisateur = $request->user();
    abort_unless($utilisateur->peutChangerDeNiveau(), 403);

    $niveau = Role::tryFrom((string) $request->input('niveau'));
    abort_if($niveau === null, 422);

    if ($niveau === $utilisateur->roleReel()) {
        $request->session()->forget('apercu_niveau');
    } else {
        $request->session()->put('apercu_niveau', $niveau->value);
    }

    return redirect()->back();
})->middleware('auth')->name('apercu-niveau');

// Photo d'un bâtiment (publique).
Route::get('/batiments/{batiment}/photos/{index}', PhotoBatimentController::class)->whereNumber('index')->name('batiments.photo');

// Photo d'un membre (toujours publique).
Route::get('/membres/{membre}/photo', PhotoMembreController::class)->name('membres.photo');

// Gestion des membres : comité et administrateur uniquement.
Route::middleware(['auth', 'can:gerer-membres'])->group(function () {
    Route::livewire('/membres', ListeMembres::class)->name('membres.index');
    Route::livewire('/membres/nouveau', FicheMembre::class)->name('membres.create');
    Route::livewire('/membres/{membre}/modifier', FicheMembre::class)->name('membres.edit');
});

// Journal des modifications : administrateur uniquement.
Route::middleware(['auth', 'can:consulter-journal'])->group(function () {
    Route::livewire('/administration/messagerie', Messagerie::class)->name('messagerie.index');
    Route::livewire('/administration/journal', JournalModifications::class)->name('journal.index');
    Route::get('/administration/journal/{entree}/fichier/{index}', FichierArchiveController::class)
        ->whereNumber('index')->name('journal.fichier');
});

// Galerie : gestion des albums et des photos (moniteurs, comité et administrateur).
Route::middleware(['auth', 'can:gerer-galerie'])->group(function () {
    Route::livewire('/gestion/galerie/nouvel-album', GestionAlbum::class)->name('galerie.nouvel-album');
    Route::livewire('/gestion/galerie/{album}', GestionAlbum::class)->name('galerie.gestion');
});

// Page publique d'un album (après les routes de gestion).
Route::get('/galerie/{album}', function (Album $album) {
    abort_unless($album->estPublie() || (auth()->user()?->can('gerer-galerie') ?? false), 404);

    return view('galerie.album', ['album' => $album, 'photos' => $album->photos()->get()]);
})->name('galerie.album');

// Résultats : moniteurs, comité et administrateur.
Route::middleware(['auth', 'can:publier-resultats'])->group(function () {
    Route::livewire('/gestion/resultats', GestionResultats::class)->name('resultats.gestion');
});

// Mes groupes (moniteurs) et page d'un groupe modifiable par ses moniteurs (droit vérifié dans le composant).
Route::middleware('auth')->group(function () {
    Route::livewire('/gestion/mes-groupes', MesGroupes::class)->name('groupes.mes-groupes');
    Route::livewire('/gestion/groupes/{groupe}/page', EditionPageGroupe::class)->whereNumber('groupe')->name('groupes.edition');
});

// Inscriptions : le comité voit tout, un moniteur responsable les inscriptions de ses cours (filtré par ListeInscriptions).
Route::middleware(['auth', 'can:consulter-inscriptions'])->group(function () {
    Route::livewire('/gestion/inscriptions', GestionInscriptions::class)->name('inscriptions.gestion');
    Route::get('/gestion/plan-horaire', PlanHoraireController::class)->name('plan-horaire');
    Route::livewire('/gestion/inscriptions/{inscription}', FicheInscription::class)->whereNumber('inscription')->name('inscriptions.fiche');
    Route::get('/gestion/inscriptions/{inscription}/carte-etudiant', CarteEtudiantController::class)->whereNumber('inscription')->name('inscriptions.carte');
    Route::get('/gestion/inscriptions/export/{format}', ExportInscriptionsController::class)
        ->whereIn('format', ['xlsx', 'csv', 'subsides', 'facturation', 'pdf'])->middleware('throttle:30,1')->name('inscriptions.export');
});

// Défraiements : chacun ses décomptes (droits vérifiés dans les composants) ; contrôle et tarifs pour le comité.
Route::middleware('auth')->group(function () {
    Route::livewire('/defraiements', MesDecomptes::class)->name('defraiements.index');
    Route::livewire('/defraiements/{decompte}', FicheDecompte::class)->whereNumber('decompte')->name('defraiements.fiche');
    Route::get('/defraiements/{decompte}/pdf', [DefraiementController::class, 'pdf'])->whereNumber('decompte')->name('defraiements.pdf');
    Route::get('/defraiements/justificatifs/{ligne}', [DefraiementController::class, 'justificatif'])->whereNumber('ligne')->name('defraiements.justificatif');
    Route::livewire('/gestion/defraiements', ControleDecomptes::class)->name('defraiements.controle');
    Route::livewire('/gestion/defraiements/tarifs', ParametresDefraiements::class)->name('defraiements.parametres');
});

// Comité et commissions : le comité affecte les membres ; l'administrateur crée les commissions (vérifié dans le composant).
Route::middleware(['auth', 'can:gerer-contenu'])->group(function () {
    Route::livewire('/gestion/comite', GestionFonctions::class)->name('fonctions.gestion');
});

// Ventes en ligne : comité et administrateur.
Route::middleware(['auth', 'can:gerer-contenu'])->group(function () {
    Route::livewire('/gestion/ventes', GestionVentes::class)->name('ventes.gestion');
    Route::get('/gestion/ventes/{vente}/commandes.csv', ExportCommandesController::class)->name('ventes.export');
    Route::get('/gestion/ventes/{vente}/qr-code.{format}', QrCodeVenteController::class)->whereIn('format', ['svg', 'png'])->name('ventes.qr');
});

// Groupes, cours et sessions : comité et administrateur.
Route::middleware(['auth', 'can:gerer-cours'])->group(function () {
    Route::livewire('/gestion/cours', GestionCours::class)->name('cours.gestion');
    Route::livewire('/gestion/salles', GestionSalles::class)->name('salles.gestion');
});

// Contenus du site public : comité et administrateur uniquement.
Route::middleware(['auth', 'can:gerer-contenu'])->group(function () {
    Route::livewire('/gestion/partenaires', GestionPartenaires::class)->name('partenaires.index');
    Route::livewire('/gestion/annonces', GestionAnnonces::class)->name('annonces.index');
});
