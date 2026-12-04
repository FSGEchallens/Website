// Contenu des trois guides de formation, imprimés en PDF par Edge (pdf.js).
// Usage : node guides.js  (PDF écrits dans site/resources/guides, puis publiés sur la page Aide par « guides:publier »)
const path = require('path');
const { construire, arreter } = require('./pdf');

const sortie = process.argv[2] || path.join(__dirname, '..', '..', 'site', 'resources', 'guides');
const captures = process.argv[3] || path.join(__dirname, 'captures');

const connexion = [
  { h1: 'Se connecter' },
  { etapes: [
    'Ouvrez le site **gymechallens.ch** et cliquez sur **« Connexion »** en haut de la page.',
    'Saisissez votre **login** (par exemple prenom.nom) et votre **mot de passe**, puis cliquez sur **« Continuer »**. Votre e-mail société complet fonctionne aussi à la place du login.',
    'Un **code à 6 chiffres** vous est envoyé par e-mail (à votre e-mail société, sinon à votre e-mail privé). Saisissez-le (le champ n’accepte que 6 chiffres) : il est valable 10 minutes.',
    'Le **menu de gauche** s’ouvre : il ne montre que les fonctions auxquelles vous avez droit.',
  ] },
  { capture: 'connexion', legende: 'La page de connexion' },
  { astuce: 'Mot de passe oublié ? Cliquez sur « Mot de passe oublié ? » sous le formulaire, indiquez votre login : vous recevez un lien valable 60 minutes.' },
];

// ---------------------------------------------------------------- 1. Notes de frais
const notesDeFrais = {
  titre: 'Guide des notes de frais',
  sousTitre: 'Défraiements : saisir un décompte, le faire valider et être payé',
  public: 'tous les membres (moniteurs, aides, comité) ; chapitres 7 et 8 : comité et caissier·ère',
  fichier: 'Guide 1 - Notes de frais.pdf',
  blocs: [
    { h1: 'À quoi ça sert' },
    { p: 'Les **défraiements** remplacent les anciennes notes de frais papier. Chaque personne saisit elle-même ses heures de cours, ses forfaits, ses déplacements et ses frais dans un **décompte**, puis l’envoie au comité. Le décompte suit ensuite quatre étapes :' },
    { tableau: [
      ['Statut', 'Ce que cela veut dire'],
      ['Ouvert', 'Vous êtes en train de le remplir. Vous pouvez tout modifier.'],
      ['Envoyé – en contrôle', 'Vous l’avez envoyé au comité. Il n’est plus modifiable.'],
      ['Validé – à payer', 'Un membre du comité l’a contrôlé et accepté. Le ou la caissier·ère est prévenu·e.'],
      ['Payé', 'Le montant a été versé sur votre compte. Vous recevez un e-mail de confirmation.'],
    ] },
    ...connexion,

    { h1: 'Créer un décompte' },
    { etapes: [
      'Dans le menu de gauche, rubrique **Mon compte**, cliquez sur **« Mes défraiements »**.',
      'Sous **« Nouveau décompte »**, donnez-lui un **titre** (par exemple « Septembre 2026 » ou « Concours de Lausanne »).',
      'Cliquez sur **« + Créer le décompte »** : sa fiche s’ouvre.',
    ] },
    { capture: 'defraiements-liste', legende: 'Mes défraiements : créer un décompte et retrouver les précédents' },
    { astuce: 'Un décompte par mois (ou par événement) suffit. Si vous avez déjà un décompte ouvert, le site vous le rappelle avant d’en créer un autre.' },

    { h1: 'Ajouter des lignes' },
    { p: 'Dans la fiche du décompte, cliquez sur **« + Ajouter »**. La fenêtre « Que voulez-vous ajouter ? » propose six sortes de lignes :' },
    { tableau: [
      ['Sorte de ligne', 'Ce qu’il faut indiquer'],
      ['Cours donné', 'La **date** et la **durée en minutes** (par exemple 90). Le groupe est facultatif. Le montant est calculé avec **votre salaire horaire valable à la date du cours**, fixé par le comité.'],
      ['Forfait cours', 'La **date** (un forfait par jour, montant fixé par le comité).'],
      ['Forfait arbitrage', 'La **date** (un forfait par jour d’arbitrage).'],
      ['Déplacement', 'La **date**, le **trajet** et le **nombre total de kilomètres**. Le prix du kilomètre est fixé par le comité.'],
      ['Frais avec justificatif', 'La **date**, une **description**, le **montant** et le **justificatif** (PDF ou photo du ticket), obligatoire.'],
      ['Frais sans justificatif', 'La **date**, une **description** et le **montant** (petits frais sans quittance).'],
    ] },
    { etapes: [
      'Choisissez la sorte de ligne, remplissez les champs, puis cliquez sur **« Ajouter »**.',
      'Pour corriger une ligne, cliquez sur le **crayon** ; pour la supprimer, sur la **croix**.',
      'Le décompte affiche un **sous-total** par partie (cours, forfaits, déplacements, frais) et le **total**.',
    ] },
    { capture: 'defraiements-fiche', legende: 'La fiche d’un décompte avec ses lignes et le total' },
    { attention: 'Sans salaire horaire valable à la date du cours, une ligne « Cours donné » est refusée. Demandez au comité de saisir votre salaire horaire.' },
    { astuce: 'Pour un justificatif, une photo prise avec le téléphone suffit : elle est réduite automatiquement. Gardez l’original jusqu’au paiement.' },

    { h1: 'Envoyer le décompte au comité' },
    { etapes: [
      'Quand toutes les lignes sont saisies, descendez à **« Envoyer le décompte »**.',
      'Indiquez l’**IBAN** du compte et le **titulaire du compte**. L’IBAN est vérifié tout de suite ; il est repris automatiquement la fois suivante.',
      'Cochez la case de **certification** (heures et frais exacts, engagés pour la FSG Echallens et pas remboursés par ailleurs).',
      'Cliquez sur **« Envoyer au comité »** et confirmez. Le décompte passe au statut **« Envoyé – en contrôle »** et n’est plus modifiable.',
    ] },
    { capture: 'defraiements-envoi', legende: 'Envoyer le décompte : IBAN, titulaire et certification' },
    { p: 'Les membres du comité reçoivent un e-mail avec un lien vers votre décompte. Votre IBAN est enregistré **chiffré** et n’apparaît jamais en entier dans les e-mails.' },

    { h1: 'Suivre son décompte' },
    { puces: [
      'La liste **« Mes décomptes »** montre le statut de chacun.',
      '**Renvoyé pour correction** : un membre du comité vous a renvoyé le décompte avec une note qui explique quoi corriger. Vous recevez un e-mail. Corrigez les lignes, puis renvoyez-le.',
      '**Payé** : vous recevez un e-mail avec le montant et les 4 derniers caractères de l’IBAN utilisé.',
      'Un décompte **pas encore envoyé** peut être supprimé avec la croix.',
    ] },

    { h1: 'Pour le comité : contrôler et valider', nouvellePage: true },
    { etapes: [
      'Ouvrez le lien de l’e-mail reçu, ou le menu **Administration → « Contrôle des défraiements »**.',
      'Ouvrez le décompte : vérifiez les lignes et les justificatifs (cliquez sur un justificatif pour l’afficher).',
      'Si tout est juste, cliquez sur **« ✔ Valider »**. Une seule validation suffit. Vous ne pouvez jamais valider votre propre décompte.',
      'Sinon, cliquez sur **« Renvoyer pour correction »** et expliquez ce qu’il faut corriger (la note est obligatoire). C’est possible tant que le décompte n’est pas validé.',
    ] },
    { capture: 'defraiements-controle', legende: 'Contrôle des défraiements (comité)' },
    { p: 'Les tarifs (forfait par jour de cours, forfait par jour d’arbitrage, prix du kilomètre) se règlent avec le bouton **« Tarifs »** de la page de contrôle. Les salaires horaires se saisissent dans la fiche de chaque membre (voir le guide du comité).' },

    { h1: 'Pour le ou la caissier·ère : payer' },
    { etapes: [
      'Après la validation, les personnes de la fonction **Caissier·ère** du comité reçoivent un e-mail.',
      'Ouvrez le décompte. Le bouton **PDF** produit un document pour la comptabilité : récapitulatif, IBAN, validations, lignes, puis chaque justificatif sur sa page.',
      'Faites le virement depuis l’e-banking.',
      'Cliquez sur **« Marquer comme payé »** et confirmez. L’auteur reçoit un e-mail.',
    ] },
    { astuce: 'Les décomptes payés et leurs justificatifs sont conservés 10 ans, puis effacés automatiquement.' },
  ],
};

// ---------------------------------------------------------------- 2. Moniteurs
const moniteurs = {
  titre: 'Guide des moniteurs',
  sousTitre: 'Inscriptions, page du groupe, plan horaire, résultats et photos',
  public: 'moniteurs et moniteurs responsables',
  fichier: 'Guide 2 - Moniteurs.pdf',
  blocs: [
    { h1: 'Ce que vous trouvez dans le site' },
    { tableau: [
      ['Menu de gauche', 'À quoi ça sert'],
      ['Mon compte → Mon profil', 'Vos coordonnées, votre photo, vos cours donnés.'],
      ['Mon compte → Mes défraiements', 'Vos notes de frais (voir le guide des notes de frais).'],
      ['Gestion du site → Plan horaire', 'Tous les cours de la semaine, à imprimer.'],
      ['Mes cours → Inscriptions', 'Les inscriptions des cours dont vous êtes responsable.'],
      ['Mes cours → Mes groupes', 'Modifier la page publique de vos groupes.'],
      ['Concours et photos → Résultats', 'Publier les résultats des concours.'],
      ['Concours et photos → Galerie', 'Créer des albums photo.'],
      ['Aide → Guides de formation', 'Ces guides en PDF.'],
    ] },
    ...connexion,

    { h1: 'Mon profil' },
    { puces: [
      'Cliquez sur **« Modifier »** pour changer vos coordonnées, puis sur **« Enregistrer »**.',
      'Votre **photo** apparaît sur la page publique des groupes : cliquez sur **« Importer une photo »**, cadrez-la dans le rond, enregistrez.',
      'Votre **mobile** n’est affiché sur le site que si vous cochez **« Afficher le mobile »**. Votre adresse et votre e-mail privé ne sont **jamais** affichés.',
      'La rubrique **« Cours donnés »** liste vos cours actifs, avec l’horaire, le lieu et votre rôle (responsable, moniteur·trice ou aide-moniteur·trice).',
    ] },
    { capture: 'profil', legende: 'Mon profil' },

    { h1: 'Les inscriptions' },
    { h2: 'Quand une inscription arrive' },
    { p: 'Les parents inscrivent leur enfant avec le formulaire public du site. Chaque **moniteur responsable** du cours reçoit un e-mail « Nouvelle inscription » avec un lien vers la fiche. L’inscription arrive au statut **« Nouvelle »**.' },
    { tableau: [
      ['Statut', 'Utilisation'],
      ['Nouvelle', 'Vient d’arriver par le formulaire.'],
      ['En attente', 'Pas encore de place, ou en attente d’une réponse.'],
      ['À l’essai', 'L’enfant fait ses cours d’essai.'],
      ['Inscrit', 'L’enfant fait partie du groupe.'],
      ['En arrêt', 'Pause (blessure, absence prolongée).'],
      ['Démission', 'L’enfant quitte le groupe.'],
      ['Annulée', 'Inscription faite par erreur ou retirée.'],
    ] },
    { p: 'Les familles peuvent aussi, sur la page publique **Inscription → « Modifier mes inscriptions »**, **demander l’annulation** d’une inscription (Nouvelle, En attente, À l’essai) ou **annoncer une démission** (Inscrit, En arrêt). Le statut change tout de suite, vous recevez un e-mail « Annulation » ou « Démission », et l’historique de la fiche indique le prénom et le nom de la personne qui l’a fait.' },
    { p: 'On ne peut pas passer de n’importe quel statut à n’importe quel autre. Le site ne propose que les changements permis :' },
    { tableau: [
      ['Statut actuel', 'Peut passer à'],
      ['Nouvelle', 'En attente, À l’essai, Annulée'],
      ['En attente', 'À l’essai, Annulée'],
      ['À l’essai', 'Inscrit, Annulée'],
      ['Inscrit', 'En arrêt, Démission'],
      ['En arrêt', 'Inscrit, Démission'],
      ['Démission', 'Inscrit'],
      ['Annulée', 'Nouvelle'],
    ] },
    { p: 'La colonne **« À facturer »** indique au comité qui doit recevoir une facture. Chaque passage à **« Inscrit »** la met automatiquement à **« Oui - normal »** ; ensuite, vous pouvez encore la changer.' },
    { tableau: [
      ['À facturer', 'Utilisation'],
      ['Non', 'Pas de facture (pas encore inscrit, essai, démission…).'],
      ['Oui - normal', 'Facture au tarif habituel du groupe.'],
      ['Oui - spécial', 'Cas particulier : remplissez la colonne **« Info facturation »** dans la fiche (par exemple « 1 adulte avec ses 2 jumeaux, -40 % »).'],
    ] },

    { h2: 'La liste des inscriptions' },
    { p: 'Menu **Mes cours → « Inscriptions »**. Vous voyez les inscriptions des cours dont vous êtes **moniteur responsable** (case « Principal » cochée par le comité). Par défaut, la liste ne montre que les inscriptions **« Nouvelle »**.' },
    { puces: [
      '**Rechercher** : tapez un nom, une localité… dans le champ de recherche.',
      '**Filtrer une colonne** comme dans Excel : cliquez sur **▾** dans l’en-tête, cochez les valeurs voulues. **« Effacer les filtres »** enlève tous les filtres, statut compris.',
      '**Trier** : cliquez sur le titre d’une colonne.',
      '**Déplacer une colonne** : glissez son titre. **Masquer** des colonnes et choisir l’affichage des noms et adresses : roue dentée **« Paramètres du tableau »**, en haut à droite.',
      '(G) = gymnaste, (R) = représentant légal.',
      'Les démissions et annulations sont cachées : cochez **« Afficher aussi les démissions et annulations »** sous le tableau pour les voir.',
    ] },
    { capture: 'inscriptions-liste', legende: 'La liste des inscriptions, avec ses filtres' },

    { h2: 'Changer le statut directement dans la liste' },
    { p: 'Dans les colonnes **« Statut »** et **« À facturer »**, choisissez la nouvelle valeur dans la liste déroulante de la ligne : c’est enregistré tout de suite, et un message vert le confirme. Avec **« Oui - spécial »**, la case **« Info facturation »** de la ligne devient modifiable : écrivez le cas particulier, puis appuyez sur Entrée (ou cliquez ailleurs). Si vous revenez à « Non » ou « Oui - normal », l’info est effacée.' },

    { h2: 'Changer le statut de plusieurs inscriptions' },
    { etapes: [
      'Cochez les lignes voulues (la case de l’en-tête coche toute la liste filtrée).',
      'Dans le bandeau qui apparaît, choisissez le nouveau **statut** ou **« À facturer »** (Non ou Oui - normal), puis cliquez sur **« Appliquer »**. Les lignes pour lesquelles ce changement de statut n’est pas permis ne sont pas modifiées (le message vous dit combien).',
    ] },

    { h2: 'Ouvrir et modifier une inscription' },
    { etapes: [
      '**Double-cliquez** sur une ligne (ou cliquez sur **›**) : la fiche s’ouvre avec l’inscription, le gymnaste, le représentant légal et les autres inscriptions de la famille.',
      'Cliquez sur **« ✎ Modifier »** pour changer le statut, « À facturer » (avec **« Info facturation »** si vous choisissez « Oui - spécial »), les coordonnées, ou déplacer l’enfant vers un **autre cours du même groupe**.',
      'Sous la fiche, **« Historique du statut et de la facturation »** montre chaque changement : date, auteur, ancienne et nouvelle valeur.',
      '**« ← Retour à la liste des inscriptions »** ramène à la liste avec vos filtres.',
    ] },
    { capture: 'inscriptions-fiche', legende: 'La fiche d’une inscription' },

    { h2: 'Exporter' },
    { p: 'Le bouton **« ⭳ Exporter ▾ »** propose **Excel**, **CSV** et une **liste à imprimer / PDF**. L’export reprend la liste affichée (filtres compris) ; si des lignes sont cochées, seules celles-ci sont exportées.' },
    { attention: 'Les listes contiennent des données d’enfants (dates de naissance, n° AVS, adresses). Ne les envoyez pas par e-mail sans nécessité, ne les laissez pas traîner et effacez-les quand vous n’en avez plus besoin (protection des données, nLPD).' },

    { h1: 'Le plan horaire' },
    { p: 'Menu **Gestion du site → « Plan horaire »** : une colonne par jour, avec l’horaire, la salle, le groupe, les moniteurs (responsables d’abord), les aides (en italique) et les remarques en rouge.' },
    { puces: [
      '**Imprimer** : version A4 paysage, réduite pour tenir sur une page.',
      '**Word** : le même tableau en document Word, à modifier si besoin.',
    ] },
    { capture: 'plan-horaire', legende: 'Le plan horaire' },

    { h1: 'La page de vos groupes' },
    { etapes: [
      'Menu **Mes cours → « Mes groupes »** : la liste des groupes où vous donnez un cours actif.',
      'Cliquez sur **« ✎ Modifier la page »** (le même lien apparaît en haut de la page publique du groupe).',
      'Vous pouvez modifier le **sous-titre** (âge), la **présentation**, les **prérequis**, les **concours**, les **logos** sous la présentation (5 au maximum) et les **photos qui défilent** (20 au maximum ; l’ordre se change en glissant les photos).',
      'Cliquez sur **« Enregistrer »**.',
    ] },
    { capture: 'page-groupe', legende: 'Modifier la page d’un groupe' },
    { p: 'Le nom du groupe, le prix, la catégorie, les horaires, les salles et les moniteurs sont gérés par le comité.' },

    { h1: 'Publier des résultats de concours' },
    { etapes: [
      'Menu **Concours et photos → « Résultats »**, puis **« + Ajouter un résultat »**.',
      'Indiquez la **date** (et la date de fin pour un concours sur plusieurs jours), le **titre** et le **texte** (l’éditeur permet le gras, les listes, les liens…).',
      'Ajoutez **1 à 10 photos** : elles sont réduites automatiquement et leurs données de localisation sont effacées.',
      'Enregistrez : le résultat apparaît dans **La société → Résultats** sur le site public.',
    ] },
    { capture: 'resultats', legende: 'Ajouter un résultat' },

    { h1: 'La galerie photo' },
    { etapes: [
      'Menu **Concours et photos → « Galerie »**, puis **« + Nouvel album »** : titre et date.',
      'Ajoutez les photos (jusqu’à 999 par album) : elles sont réduites dans le navigateur puis envoyées une à une.',
      'Changez l’**ordre** en glissant les photos ; choisissez la **photo de couverture** avec l’étoile **☆ Couverture**.',
      'Pour retirer une photo, cliquez sur **✕**. Un album supprimé va dans la corbeille et peut être restauré par le webmaster.',
    ] },
    { capture: 'galerie', legende: 'La galerie : « + Nouvel album » en haut à droite' },
    { attention: 'Ne publiez que des photos d’enfants dont les parents ont donné leur accord. En cas de doute, demandez au comité.' },
  ],
};

// ---------------------------------------------------------------- 3. Comité
const comite = {
  titre: 'Guide du comité',
  sousTitre: 'Membres, groupes et cours, salles, textes du site, annonces, partenaires, ventes',
  public: 'membres du comité (et l’administrateur)',
  fichier: 'Guide 3 - Comité.pdf',
  blocs: [
    { h1: 'Les niveaux d’autorisation' },
    { p: 'Chaque personne a **une seule autorisation**. Chaque niveau a aussi les droits des niveaux inférieurs.' },
    { tableau: [
      ['Autorisation', 'Ce qu’elle permet'],
      ['Membre / Aide-moniteur', 'Son profil, ses défraiements, les informations à télécharger, l’aide.'],
      ['Moniteur', '+ les inscriptions de ses cours, la page de ses groupes, le plan horaire, les résultats et la galerie.'],
      ['Comité', '+ les membres, le comité, les groupes et cours, les salles, toutes les inscriptions, les textes du site, les annonces, les partenaires, les ventes, le contrôle des défraiements.'],
      ['Administrateur', 'Le webmaster : tous les droits, le journal des modifications, les e-mails VTX.'],
    ] },
    { p: 'Le menu de gauche s’adapte automatiquement à l’autorisation. Le comité ne peut pas modifier un administrateur.' },
    { attention: 'Règle du site : on ne supprime jamais quelque chose qui est lié à d’autres données. Un membre qui part reçoit une **date de sortie**, un groupe se **masque**, un cours devient **inactif**. Le site refuse les suppressions qui laisseraient des données orphelines.' },
    ...connexion,

    { h1: 'Les membres' },
    { h2: 'Ajouter un membre' },
    { etapes: [
      'Menu **Gestion du site → « Membres »**, puis **« + Nouveau membre »**.',
      'Remplissez les champs obligatoires : **titre, prénom, nom, mobile, e-mail privé, autorisation**.',
      'Indiquez le **login** (par exemple prenom.nom, en minuscules, sans accents). Cochez **« E-mail de société »** si la personne a une adresse login@gymechallens.ch : elle s’affiche sous la case.',
      'Cliquez sur **« Enregistrer »**. Si un login est indiqué, la personne reçoit un e-mail pour choisir son mot de passe (lien valable 7 jours).',
    ] },
    { capture: 'membre-fiche', legende: 'La fiche d’un membre' },
    { astuce: 'Si le lien d’invitation a expiré, ouvrez la fiche et cliquez sur « Envoyer un lien pour choisir le mot de passe », en bas de la page.' },
    { p: 'Quand une adresse @gymechallens.ch est attribuée, changée ou qu’un membre part, le webmaster reçoit une tâche à faire chez VTX (boîte e-mail, déviation, listes de distribution).' },

    { h2: 'Modifier, faire partir un membre' },
    { puces: [
      'Dans la liste, cliquez sur le **crayon** : la fiche s’ouvre directement en modification. **« Annuler »** ramène à la liste.',
      'Un membre qui quitte la société reçoit une **date de sortie** : il ne peut plus se connecter et disparaît des listes, mais son historique est gardé.',
      'Seul l’administrateur peut supprimer une fiche créée par erreur (doublon), et seulement si rien n’y est lié.',
    ] },

    { h2: 'Le salaire horaire' },
    { etapes: [
      'Dans la fiche du membre, tableau **« Salaire horaire »**, cliquez sur **« + Nouveau salaire »**.',
      'Indiquez la **date de début de validité**, le **montant** (CHF par heure) et le **motif** (obligatoire, par exemple « Brevet J+S obtenu »).',
      'Les défraiements prennent le salaire valable **à la date de chaque cours**. Ne modifiez pas un ancien salaire : ajoutez-en un nouveau avec sa date.',
    ] },

    { h1: 'Le comité et les commissions' },
    { p: 'Menu **Gestion du site → « Comité et commissions »** : les 5 fonctions officielles (Président·e, Vice-président·e, Caissier·ère, Secrétaire, Responsable technique), puis les commissions.' },
    { puces: [
      '**Ajouter** une personne à une fonction, la **retirer**, changer l’**ordre** avec ↑ ↓.',
      'Les personnes de la fonction **Caissier·ère** paient les défraiements validés.',
      'Créer, renommer ou supprimer une commission et régler les e-mails de fonction : réservé à l’administrateur.',
      'En bas de la page : les **listes de distribution par rôle** (comite@, moniteurs@, aide@), remplies automatiquement d’après l’autorisation des membres.',
    ] },
    { capture: 'comite', legende: 'Comité et commissions' },

    { h1: 'Les groupes et les cours' },
    { p: 'Menu **Gestion du site → « Groupes »**. La page se présente comme un arbre : **groupes** → **cours** → **sessions**. Le **+** / **−** déplie ou replie ; **↑ ↓** change l’ordre ; le **crayon** ouvre la fenêtre de saisie.' },
    { h2: 'Un groupe' },
    { puces: [
      '**« + Nouveau groupe »** : nom, catégorie du menu (Parents-enfants, Jeunesse, Adulte), description, âge, prérequis, concours, prix par année scolaire, informations du tarif (une par ligne), logo et photos qui défilent.',
      'Décochez **« Affiché »** pour masquer un groupe : il disparaît du site public et du menu, mais reste visible par le comité.',
    ] },
    { h2: 'Un cours' },
    { puces: [
      '**« + Cours »** sur la ligne du groupe : jour, heures, salle(s), moniteurs, aide-moniteurs, remarque (par exemple « COMPLET » en rouge) et case **« Actif »**.',
      '**Moniteurs** : ajoutez-les avec la liste déroulante ; cochez **« Principal »** pour les **moniteurs responsables** (ils reçoivent les inscriptions). L’ordre (glisser ou ↑ ↓) est celui de la page publique.',
      '**Aide-moniteurs** : liste à part, sous les moniteurs. Ils sont affichés sur la page publique, mais sans bouton « Écrire un message ».',
      'Un cours qui a **plusieurs entraînements par semaine** reçoit des **sessions** (**« + Session »**), chacune avec son jour et ses heures. Une session sans salle ou sans moniteurs reprend ceux du cours.',
      'Un cours terminé devient **inactif** (case « Actif ») : il n’est plus affiché mais ses inscriptions sont gardées.',
    ] },
    { capture: 'groupes', legende: 'L’arbre des groupes, cours et sessions' },

    { h1: 'Les bâtiments et les salles' },
    { etapes: [
      'Menu **Gestion du site → « Bâtiments et salles »**, puis **« + Nouveau bâtiment »** : nom, rue, NPA, localité, **coordonnées GPS** (par exemple « 46.636370, 6.633660 », copiées depuis Google Maps), informations pratiques et jusqu’à 3 photos.',
      'Sur la carte du bâtiment, **« + Salle »** : nom de la salle et **acronyme** (par exemple CC3), utilisé dans le plan horaire.',
      'Un cours peut utiliser plusieurs salles **du même bâtiment** (par exemple une salle double séparable).',
    ] },
    { capture: 'salles', legende: 'Bâtiments et salles' },

    { h1: 'Les inscriptions (vue du comité)' },
    { p: 'Le comité voit **toutes** les inscriptions, avec les mêmes outils que les moniteurs (voir le guide des moniteurs) : filtres, modification en masse, fiche, exports. En plus :' },
    { puces: [
      'le **Fichier J+S** : le fichier à importer tel quel sur la plateforme Jeunesse+Sport (une ligne par gymnaste, 200 au maximum par fichier ; au-delà, un ZIP de plusieurs fichiers). Cochez d’abord les gymnastes voulus ;',
      'la modification de toutes les inscriptions, quel que soit le cours ;',
      'le PDF des **conditions générales** (« Informations saison »), à remplacer chaque année en haut de la page **Inscription** du site public.',
    ] },

    { h1: 'Les textes du site' },
    { p: 'Connecté avec le niveau Comité, ouvrez la page publique à modifier : un bouton **« ✎ Modifier »** apparaît sur les textes modifiables (accueil, encadré « recrute », historique, informations de contact, tarifs et conditions…).' },
    { etapes: [
      'Cliquez sur **« ✎ Modifier »**, changez le texte avec l’éditeur (gras, italique, couleurs du club, listes, liens).',
      'Enregistrez : la modification est en ligne tout de suite et inscrite au journal.',
    ] },
    { p: 'Les **statuts** (PDF) se remplacent sur la page **La société → Statuts** ; l’ancienne version est archivée.' },
    { capture: 'texte-modifier', legende: 'Modifier un texte directement sur la page' },

    { h1: 'Les annonces' },
    { etapes: [
      'Menu **Gestion du site → « Annonces »**, puis **« + Nouvelle annonce »** (ou **« + Ajouter une annonce »** sur la page d’accueil).',
      'Indiquez le **titre**, le **texte**, une **image** (à gauche, à droite ou en fond) et jusqu’à **6 boutons** (lien web ou fichier PDF / image).',
      'Réglez l’affichage : dates **« du / au »** (facultatives), case **« active »** et ordre.',
    ] },
    { p: 'Les annonces s’affichent sous le bandeau de la page d’accueil.' },
    { capture: 'annonces', legende: 'Les annonces' },

    { h1: 'Les partenaires (sponsors)' },
    { etapes: [
      'Menu **Gestion du site → « Partenaires »** (ou le bouton **« Modifier les partenaires »** sur l’accueil).',
      '**« + Ajouter un partenaire »** : nom, lien vers son site, **logo** (PNG ou JPEG ; il est réduit automatiquement, les fichiers SVG sont refusés).',
      'Réglez l’**ordre** et la case **« visible »**.',
    ] },
    { capture: 'partenaires', legende: 'Les partenaires' },

    { h1: 'Les ventes en ligne' },
    { p: 'Pour vendre par exemple la vidéo du spectacle. Le paiement se fait **d’avance** par carte ou TWINT (Stripe).' },
    { etapes: [
      'Menu **Gestion du site → « Ventes en ligne »**, puis **« + Nouvelle vente »** : titre, description, photo du produit, prix, quantité maximale, date de fin, lien et message envoyés après l’achat.',
      'Cochez **« ouverte »** pour la mettre en vente. Une vente fermée n’est visible que par le comité (aperçu).',
      'Partagez le **lien de la page** ou le **QR code** (à télécharger pour une affiche).',
      'La liste des **commandes payées** se met à jour toute seule ; **« Envoyer le lien »** envoie le lien du produit à l’acheteur. Export **CSV** pour Excel.',
    ] },
    { capture: 'ventes', legende: 'Ventes en ligne' },

    { h1: 'Les défraiements' },
    { p: 'Le contrôle, la validation et le paiement sont expliqués dans le **guide des notes de frais** (chapitres « Pour le comité » et « Pour le ou la caissier·ère »). Les tarifs se règlent sur **Administration → Contrôle des défraiements → « Tarifs »**.' },

    { h1: 'Informations à télécharger et guides d’aide' },
    { puces: [
      '**Mon compte → « Informations à télécharger »** : documents pour tous les membres (règlements, formulaires…).',
      '**Aide → « Guides de formation »** : ces guides en PDF.',
      'Sur les deux pages : **« + Ajouter »**, titre, descriptif, lien et PDF facultatifs. Pour les guides, le champ **« Visible par »** choisit qui les voit (tous les membres, moniteurs, comité, administrateur).',
      'Les trois guides de formation sont **mis à jour automatiquement** avec le site : il n’y a rien à déposer à la main. Un guide ajouté à la main sur la page Aide reste modifiable avec le crayon.',
    ] },
  ],
};

(async () => {
  for (const guide of [notesDeFrais, moniteurs, comite]) {
    await construire({ ...guide, fichier: path.join(sortie, guide.fichier), dossierCaptures: captures });
    console.log('ok', guide.fichier);
  }
  arreter();
})();
