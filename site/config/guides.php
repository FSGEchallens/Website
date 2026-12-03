<?php

/*
 * Guides de formation publiés automatiquement sur la page « Aide » (commande guides:publier).
 * Les PDF sont dans resources/guides ; ils sont générés à partir de guides/source (à la racine du dépôt).
 * Fichier => [titre sur la page, descriptif, niveau minimal pour le voir].
 */

return [
    'Guide 1 - Notes de frais.pdf' => [
        'titre' => 'Guide des notes de frais',
        'description' => 'Saisir un décompte de défraiements (cours, forfaits, déplacements, frais), l’envoyer, le faire valider et être payé.',
        'role_minimal' => 'membre',
    ],
    'Guide 2 - Moniteurs.pdf' => [
        'titre' => 'Guide des moniteurs',
        'description' => 'Mes groupes, page du groupe, inscriptions de ses cours, plan horaire, résultats et galerie.',
        'role_minimal' => 'moniteur',
    ],
    'Guide 3 - Comité.pdf' => [
        'titre' => 'Guide du comité',
        'description' => 'Membres, comité et commissions, groupes et cours, salles, inscriptions, textes du site, annonces, partenaires, ventes et défraiements.',
        'role_minimal' => 'comite',
    ],
];
