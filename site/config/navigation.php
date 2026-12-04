<?php

/*
 * Menus du site.
 *
 * - « site » : menu du haut (navigation publique). Les liens pointent encore vers l'ancien
 *   site WordPress, en attendant que les pages publiques soient recréées.
 * - « espace_membre » : menu de gauche une fois connecté. Chaque lien indique le niveau
 *   d'autorisation minimal (membre, moniteur, comite, administrateur).
 */

return [

    'site' => [
        ['libelle' => 'Accueil', 'route' => 'accueil'],
        ['libelle' => 'La société', 'sous_menu' => [
            ['libelle' => 'Historique', 'route' => 'societe.historique'],
            ['libelle' => 'Le comité', 'route' => 'societe.comite'],
            ['libelle' => 'Statuts', 'route' => 'societe.statuts'],
            ['libelle' => 'Résultats', 'route' => 'resultats.index'],
        ]],
        // Sous-menu construit à partir des groupes de la base (App\Support\MenuGroupes), par catégorie.
        ['libelle' => 'Les groupes', 'groupes' => true],
        ['libelle' => 'Galerie', 'route' => 'galerie.index'],
        ['libelle' => 'Inscription', 'sous_menu' => [
            ['libelle' => 'S’inscrire à un cours', 'route' => 'inscription'],
            ['libelle' => 'Modifier mes inscriptions', 'route' => 'inscription.famille'],
        ]],
        ['libelle' => 'Contact', 'route' => 'contact'],
    ],

    'espace_membre' => [
        ['titre' => 'Mon compte', 'liens' => [
            ['libelle' => 'Mon profil', 'route' => 'profil', 'actif' => 'profil', 'role' => 'membre'],
            ['libelle' => 'Mes défraiements', 'route' => 'defraiements.index', 'actif' => 'defraiements.index', 'role' => 'membre'],
            ['libelle' => 'Informations à télécharger', 'route' => 'documents.index', 'actif' => 'documents.*', 'role' => 'membre'],
        ]],
        ['titre' => 'Gestion du site', 'liens' => [
            ['libelle' => 'Membres', 'route' => 'membres.index', 'actif' => 'membres.*', 'role' => 'comite'],
            ['libelle' => 'Comité et commissions', 'route' => 'fonctions.gestion', 'actif' => 'fonctions.*', 'role' => 'comite'],
            ['libelle' => 'Groupes', 'route' => 'cours.gestion', 'actif' => 'cours.*', 'role' => 'comite'],
            ['libelle' => 'Plan horaire', 'route' => 'plan-horaire', 'actif' => 'plan-horaire', 'role' => 'moniteur'],
            ['libelle' => 'Bâtiments et salles', 'route' => 'salles.gestion', 'actif' => 'salles.*', 'role' => 'comite'],
            ['libelle' => 'Annonces', 'route' => 'annonces.index', 'actif' => 'annonces.*', 'role' => 'comite'],
            ['libelle' => 'Partenaires', 'route' => 'partenaires.index', 'actif' => 'partenaires.*', 'role' => 'comite'],
            ['libelle' => 'Ventes en ligne', 'route' => 'ventes.gestion', 'actif' => 'ventes.*', 'role' => 'comite'],
        ]],
        ['titre' => 'Mes cours', 'liens' => [
            ['libelle' => 'Inscriptions', 'route' => 'inscriptions.gestion', 'actif' => 'inscriptions.*', 'role' => 'moniteur'],
            ['libelle' => 'Mes groupes', 'route' => 'groupes.mes-groupes', 'actif' => 'groupes.mes-groupes', 'role' => 'moniteur'],
        ]],
        ['titre' => 'Concours et photos', 'liens' => [
            ['libelle' => 'Résultats', 'route' => 'resultats.gestion', 'actif' => 'resultats.gestion', 'role' => 'moniteur'],
            ['libelle' => 'Galerie', 'route' => 'galerie.index', 'actif' => 'galerie.*', 'role' => 'moniteur'],
        ]],
        ['titre' => 'Administration', 'liens' => [
            ['libelle' => 'Contrôle des défraiements', 'route' => 'defraiements.controle', 'actif' => 'defraiements.controle', 'role' => 'comite'],
            ['libelle' => 'E-mails', 'route' => 'messagerie.index', 'actif' => 'messagerie.*', 'role' => 'administrateur'],
            ['libelle' => 'Journal des modifications', 'route' => 'journal.index', 'actif' => 'journal.*', 'role' => 'administrateur'],
        ]],
        ['titre' => 'Aide', 'liens' => [
            ['libelle' => 'Guides de formation', 'route' => 'aide.index', 'actif' => 'aide.*', 'role' => 'membre'],
        ]],
    ],

];
