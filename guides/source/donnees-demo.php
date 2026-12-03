<?php
// Données de démonstration FICTIVES pour les captures d'écran (base locale uniquement).
use App\Models\{Annonce, Cours, Decompte, Inscription, LigneDecompte, Participant, Payeur, SalaireHoraire, User};

abort_unless(app()->environment('local'), 500, 'Local uniquement');

$prenomsEnfants = ['Léa', 'Noah', 'Emma', 'Liam', 'Chloé', 'Gabriel', 'Zoé', 'Louis', 'Mia', 'Arthur', 'Jade', 'Hugo', 'Alice', 'Jules'];
$familles = ['Exemple', 'Démo', 'Fictif', 'Modèle', 'Essai', 'Test', 'Bidon'];
$statuts = ['nouvelle', 'nouvelle', 'nouvelle', 'essai', 'inscrit', 'inscrit', 'inscrit', 'en_attente', 'nouvelle', 'inscrit', 'essai', 'nouvelle', 'inscrit', 'demission'];
$cours = Cours::where('actif', true)->orderBy('id')->take(7)->get();

if (Inscription::count() === 0) {
    foreach ($prenomsEnfants as $i => $prenom) {
        $nom = $familles[$i % count($familles)];
        $payeur = Payeur::firstOrCreate(['email' => strtolower($nom).'@exemple.ch'], [
            'prenom' => ['Anne', 'Marc', 'Sophie', 'Paul', 'Julie', 'Luc', 'Claire'][$i % 7], 'nom' => $nom,
            'mobile' => '+41 79 000 00 '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'rue' => 'Rue de l’Exemple', 'numero' => (string) ($i + 1),
            'npa' => '1040', 'localite' => 'Echallens',
        ]);
        $participant = Participant::create([
            'payeur_id' => $payeur->id, 'est_le_payeur' => false, 'prenom' => $prenom, 'nom' => $nom,
            'date_naissance' => now()->subYears(6 + $i % 8)->subDays($i * 23)->toDateString(), 'avs' => '756.0000.0000.'.str_pad((string) (10 + $i), 2, '0'),
            'droit_image' => $i % 3 !== 0, 'autorisation_soins' => true,
        ]);
        $facturation = in_array($statuts[$i], ['inscrit'], true) ? ($i === 6 ? 'oui_special' : 'oui_normal') : 'non';
        Inscription::create([
            'participant_id' => $participant->id, 'cours_id' => $cours[$i % $cours->count()]->id, 'statut' => $statuts[$i],
            'a_facturer' => $facturation, 'info_facturation' => $facturation === 'oui_special' ? '1 adulte avec ses 2 jumeaux, -40 %' : null,
            'date_inscription' => now()->subDays(30 - $i * 2)->setTime(18, 10 + $i), 'conditions_acceptees' => true, 'benevolat_accepte' => true,
        ]);
    }
}

$admin = User::where('email', 'webmaster@gymechallens.ch')->firstOrFail();
$autre = User::whereKeyNot($admin->id)->whereNotNull('email')->orderBy('id')->firstOrFail();

foreach ([$admin, $autre] as $u) {
    SalaireHoraire::firstOrCreate(['user_id' => $u->id, 'valable_des' => '2026-08-01'], ['montant' => 30, 'motif' => 'Salaire de la saison 2026-2027']);
}

if (Decompte::count() === 0) {
    $groupe = $cours->first()->groupe_id;
    $ouvert = Decompte::create(['user_id' => $admin->id, 'titre' => 'Novembre 2026', 'statut' => 'ouvert']);
    $envoye = Decompte::create(['user_id' => $autre->id, 'titre' => 'Octobre 2026', 'statut' => 'envoye', 'iban' => 'CH9300762011623852957',
        'titulaire_compte' => $autre->nomComplet(), 'envoye_le' => now()->subDays(2)]);

    foreach ([$ouvert, $envoye] as $d) {
        foreach ([['cours', '2026-11-04', 90, 30, null], ['cours', '2026-11-11', 90, 30, null], ['forfait_arbitrage', '2026-11-15', 1, 30, 'Concours régional'],
                  ['km', '2026-11-15', 46, 0.7, 'Echallens – Lausanne et retour'], ['frais_simple', '2026-11-18', 1, 12.5, 'Craies et bande adhésive']] as [$type, $date, $q, $taux, $desc]) {
            LigneDecompte::create(['decompte_id' => $d->id, 'type' => $type, 'groupe_id' => $type === 'cours' ? $groupe : null, 'date' => $date,
                'description' => $desc, 'quantite' => $q, 'taux' => $taux, 'montant' => round($type === 'cours' ? $q / 60 * $taux : $q * $taux, 2)]);
        }
    }
}

if (Annonce::count() === 0) {
    Annonce::create(['titre' => 'Spectacle de fin d’année', 'contenu' => '<p>Rendez-vous le <strong>samedi 13 juin</strong> à la salle de Court-Champ !</p>', 'position_image' => 'gauche', 'visible' => true]);
}

echo 'Inscriptions '.Inscription::count().', décomptes '.Decompte::count().', annonces '.Annonce::count()."\n";
