<?php

/*
 * Contenus généraux du site public.
 * Les partenaires sont dans la base de données (gérés par le comité : Gestion → Partenaires).
 */

return [

    // Adresse publique du site, affichée dans les textes (ex. e-mails du formulaire de contact).
    'adresse_publique' => 'www.gymechallens.ch',

    'facebook' => 'https://www.facebook.com/fsgechallens',

    // Listes de distribution remplies d'après le rôle (membres actuels) : rôle => partie avant le @ (domaine ajouté).
    'listes_par_role' => [
        'comite' => 'comite',
        'moniteur' => 'moniteurs',
        'aide_moniteur' => 'aide',
    ],

    // Adresse qui reçoit les messages du formulaire de contact.
    'email_contact' => env('CONTACT_EMAIL', 'contact@gymechallens.ch'),

];
