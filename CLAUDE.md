# Projet : nouveau site FSG Echallens (gymechallens.ch)

## Qui travaille sur ce projet
- Le webmaster de la FSG Echallens, qui **n'est pas informaticien**.
- Toujours répondre **en français**, expliquer simplement et faire soi-même la partie technique.
- Donner les instructions pour les interfaces web (GitHub, VTX) **clic par clic**.
- Auteur des commits : `FSG Echallens <webmaster@gymechallens.ch>`. À configurer dans ce dépôt sur chaque nouvelle machine :
  `git config user.name "FSG Echallens"` et `git config user.email "webmaster@gymechallens.ch"`

## Objectif
Refaire tout le site gymechallens.ch (actuellement sous WordPress) **pas à pas**, sous la forme d'une application dynamique hébergée chez **VTX**.

### Fonctionnalités voulues
- Comptes membres avec connexion **2FA**. D'abord par code e-mail ou application d'authentification ; le SMS (payant) en option plus tard.
- Page profil, avec des coordonnées privées jamais affichées publiquement. Le surnom a été abandonné à la demande du webmaster.
- **Autorisation unique** par personne, avec une hiérarchie : Membre (= **Aide-moniteur**, mêmes droits, ajouté le 03.12.2026 pour la liste aide@) < Moniteur < Comité < Administrateur (le webmaster). Chaque niveau a les droits des niveaux inférieurs. Elle est attribuée par le webmaster et le comité. Le lien moniteur ↔ cours (principal ou secondaire) sera géré avec les cours. L'affichage du site s'adapte à l'autorisation.
- **Cours** : saisons, groupes, horaires, salles, moniteurs. Le comité les gère sans passer par le webmaster.
- **Inscriptions en ligne**, avec les statuts : nouvelle, à l'essai, inscrit, démission, annulé.
  - E-mail de confirmation aux parents et information aux moniteurs.
  - Le moniteur accepte ou refuse depuis un **lien dans l'e-mail**, sans se connecter. Ce lien est signé, expire, ne sert qu'une fois et ouvre une page de confirmation avec un bouton (POST), car les scanners d'e-mails comme Outlook Safe Links ouvrent automatiquement les liens.
  - Chaque moniteur consulte et modifie les inscriptions de ses cours.
- **Facturation** par **année scolaire** : tarifs, rabais (fratrie, plusieurs cours…) et QR-facture suisse.
- **Exports** : Excel et CSV, y compris un CSV pour les subventions J+S et cantonales (pas encore d'accès à la plateforme J+S).
- **Blog et résultats de concours** publiés par les moniteurs, avec éditeur de texte et photos.
- Formulaires de contact qui transmettent les messages aux adresses privées des moniteurs, sans jamais les afficher.
- Site responsive jusqu'au mobile, rapide, et avec le moins de bibliothèques externes possible.

## Architecture décidée
- **PHP 8.3+ avec Laravel**, pour bénéficier de sa sécurité intégrée : CSRF, requêtes préparées, échappement, liens signés, limitation des tentatives, file d'attente des e-mails, tâches planifiées.
- Pages générées par le serveur (Blade), avec **Livewire** pour l'interactivité. Pas d'application JavaScript séparée.
- **Une seule base de données** MariaDB/MySQL. La structure est gérée par les migrations Laravel. Accès limités selon les rôles. Journal de qui a modifié quoi. Sauvegardes quotidiennes.
- **Sécurité** :
  - valider toutes les saisies côté serveur ;
  - nettoyer le HTML de l'éditeur avec une liste blanche de balises ;
  - redimensionner les photos et supprimer leurs données EXIF/GPS ;
  - garder les secrets dans `.env`, **jamais dans Git** ;
  - respecter la nLPD, car on gère des données d'enfants : page de confidentialité, consentement pour les photos, collecter le minimum.
- **Environnements** (voir aussi « Plan de mise en production » plus bas) :
  - **local** (Laragon sur Windows, données **fictives** uniquement) ;
  - **test** (sous-domaine VTX avec sa propre base) ;
  - **production** (gymechallens.ch).
  - Le code passe par GitHub. **Toujours demander l'accord du webmaster avant toute action sur la production.**

## Règle : jamais de données orphelines (décidée le 02.12.2026)
- On ne supprime jamais une valeur liée à d'autres données. On la rend **inactive** : un membre qui part reçoit une **date de sortie** (seul l'administrateur peut supprimer une fiche créée par erreur, ex. un doublon, et seulement sans données liées : `User::donneesLiees()`, bouton « Supprimer ce membre » en bas de la fiche ; ses tâches e-mail en attente sont annulées), un groupe se **masque** (« Affiché »), un cours devient **inactif**.
- Un groupe cité dans des notes de frais, un cours qui a des inscriptions (même anciennes), une commission qui a encore des personnes, une salle utilisée ou un bâtiment qui a des salles : suppression refusée avec un message.
- La base le garantit aussi (`restrictOnDelete`, migration `proteger_les_donnees_liees`) : fonctions, salaires, décomptes (auteur, validation, paiement), notes de frais → groupe, inscriptions → cours.
- À appliquer à chaque nouvelle fonctionnalité.

## Ce que l'on sait de l'hébergement VTX
- Disponible : PHP 8.3 minimum, création d'au moins une nouvelle base, sous-domaine, envoi SMTP depuis PHP (déjà utilisé par l'ancien site).
- Le panneau d'hébergement est **Plesk**. Le sous-domaine de test est **test.gymechallens.ch** (renommé depuis NEW.gymechallens.ch le 26.11.2026, dossier compris).
  - Il est actif et tourne en PHP 8.3.37.
  - Il propose les outils « PHP Composer », « Git » et « Tâches planifiées » (cron).
  - Le 26.11.2026, le SSL n'était pas encore activé dessus (« Domaine non protégé »).
- L'hébergement est rempli à 86 % (13,2 Go sur 15 Go), surtout par l'ancien site. Il faut surveiller la place restante.
- **SSH** : le 26.11.2026, Plesk l'affichait comme « Interdit », sans pouvoir le modifier. C'est donc bloqué par VTX.
  - Un message demandant son activation a été rédigé pour le support VTX.
  - Sans SSH, le plan est le suivant : l'outil Git de Plesk tire le code depuis GitHub, l'outil Composer de Plesk installe les bibliothèques, et les tâches planifiées lancent les scripts PHP (`artisan schedule:run`, et `artisan migrate --force` via « Exécuter maintenant »).
- Utilisateur système du sous-domaine : `web388433elvu`.
- Le https est actif sur test.gymechallens.ch (Let's Encrypt, avec redirection HTTP → HTTPS).
- Base de test : `fsg_test` sur **MariaDB** (`localhost:3306`), avec l'utilisateur `fsg_test_user`. Le mot de passe est détenu par le webmaster et ne doit jamais être mis dans Git. Sur le serveur, il faudra régler `DB_CONNECTION=mariadb`.
- **Déploiement sur test.gymechallens.ch** (en place et fonctionnel depuis le 26.11.2026) :
  - **Git de Plesk** : le dépôt `Website.git` (branche main) est déployé automatiquement dans `/test.gymechallens.ch`. Pour récupérer les nouveautés depuis GitHub : Git → « Exécuter pull ». Un webhook GitHub reste possible pour automatiser.
  - **Racine du document** : `/test.gymechallens.ch/site/public`. Chemin complet : `/var/www/vhosts/gymechallens.ch/test.gymechallens.ch/`.
  - **PHP Composer de Plesk** : dossier `/test.gymechallens.ch/site`, mode **Production**. Après un changement de `composer.lock`, cliquer sur « Installer ».
  - **`.env` du serveur** : créé à la main dans `site/` via le gestionnaire de fichiers. Réglages : `APP_ENV=staging`, `APP_DEBUG=false`, `DB_CONNECTION=mariadb`, `MAIL_MAILER=log`.
  - **Tâche planifiée « Laravel - mise à jour de la base »** : script PHP `site/artisan`, arguments `migrate --force`. Elle est lancée à la main avec « Exécuter maintenant » après chaque nouvelle migration.
  - **E-mails** (fonctionnels depuis le 26.11.2026) :
    - Envoi par SMTP `smtp-pro.vtx.ch` avec le compte `ch.gymechallens.noreply` (l'identifiant VTX n'est pas l'adresse e-mail).
    - Expéditeur : noreply@gymechallens.ch.
    - Avec `MAIL_REDIRECT_TO=test@gymechallens.ch`, tous les e-mails du site de test arrivent dans cette boîte.
    - Les e-mails de la messagerie se gèrent dans l'espace client VTX, pas dans Plesk.
  - Le compte administrateur du webmaster a été créé sur le site de test le 26.11.2026 (commande `membre:admin`).
  - **Réglages PHP de Plesk** (26.11.2026) : `display_errors` est sur off ; `upload_max_filesize` et `post_max_size` sont à 128M.
  - **Reste à faire** : ajouter une tâche cron chaque minute avec `schedule:run` (nécessaire pour les tâches automatiques et la file d'attente des e-mails).
- Si SSH n'est pas disponible : déploiement par FTP, avec `vendor/` préparé en local. Si cron n'est pas disponible : un service externe appelle une URL protégée.

## Ancien site
- WordPress, avec l'extension **Simple WordPress Membership** (swpm) pour la connexion des membres.
- Il faut **reprendre la structure des membres de l'ancien site** et l'améliorer, pour faciliter la migration des membres.
- Le webmaster doit fournir un **export phpMyAdmin de la structure seule, sans les données**.
- **À demander** : comment se font aujourd'hui les inscriptions aux cours (extension, code PHP maison ou formulaire).

## État actuel
- `index.html`, `style.css` et `images/` contiennent une page d'accueil statique, recréée à partir de l'ancien site. Couleurs de l'ancien site : vert #81d742 et #5d9733, bleu #2ea3f2. Police : Open Sans. **Le nouveau site n'utilise qu'un seul vert : #5d9733** (choix du webmaster), y compris pour le pied de page.
- Cette page est publiée via GitHub Pages : https://fsgechallens.github.io/Website/. Le dépôt est probablement public, donc **ne jamais y mettre de secrets ni de données personnelles**.
- Les liens du menu pointent encore vers l'ancien site WordPress.
- `site/` contient l'application **Laravel 13** avec **Livewire 4**. Elle a été créée le 26.11.2026 et utilise PHP 8.3 et MySQL 8.4 de Laragon.
  - En local, la base s'appelle `fsg_echallens` (utilisateur root, sans mot de passe).
  - Les e-mails partent vers Mailpit de Laragon (port 1025, consultables sur http://localhost:8025).
  - **Page d'accueil** (`/`, vue `accueil.blade.php`) : elle reprend la page statique (bandeau, texte, encadré « recrute », partenaires). Les liens généraux sont dans `config/site.php`.
  - **Textes modifiables** (table `blocs_contenu`, clés `accueil.texte`, `accueil.encart`, `accueil.recrute`) : le comité et l'administrateur les modifient sur place, avec « ✎ Modifier » (composant Livewire `Site\BlocTexte`).
    - Le petit éditeur maison (`x-editeur-texte` + `editeurTexte` dans `app.js`) propose : gras, italique, souligné, barré, couleurs du club, listes et lien. Le texte collé arrive sans mise en forme.
    - Le HTML est nettoyé côté serveur par `App\Support\NettoyeurHtml` (liste blanche reconstruite avec DOMDocument, sans bibliothèque externe).
    - Le bloc « recrute » a un titre et peut être masqué.
    - Les visiteurs reçoivent du HTML simple, sans Livewire.
    - Chaque modification est inscrite au journal.
  - **Pages « La société »** : la vue générique `pages/contenu.blade.php` affiche un titre, une image facultative et un bloc `blocs_contenu` modifiable sur place par le comité.
    - Historique : `/la-societe/historique` (clé `societe.historique`), avec le logo Gym de la Bruyère.
    - Le comité : `/la-societe/comite` affiche d'abord le **comité officiel**, puis **les commissions** (seulement celles qui ont des membres). Une carte par personne et par fonction : photo, fonction, nom, e-mail de fonction (sinon e-mail société), mobile seulement si `afficher_mobile`.
      - Tables `fonctions` (type `comite` ou `commission`, `cle` fixe pour les 5 fonctions officielles des statuts : Président-e, Vice-président-e, Caissier-ère, Secrétaire, Responsable technique ; nom, e-mail de fonction, ordre) et `fonction_membre` (1 à n membres par fonction, ordre ; modèle `AffectationFonction` pour le journal). Modèle `Fonction` (`duComite()`, `commissions()`, `emailPour()`, `cleOfficielle()`), `User::fonctions()`.
      - Gestion `/gestion/comite` (menu « Comité et commissions », composant `Societe\GestionFonctions`, gate `gerer-contenu`) : le comité affecte, ordonne (↑ ↓, seulement s'il y a plusieurs personnes) et retire les membres ; l'**administrateur** seul crée (bouton sous le comité), renomme, ordonne (glisser-déposer des cartes, `trierCommissions`) et supprime les commissions et règle les e-mails de fonction (les 5 fonctions officielles ne se renomment ni ne se suppriment). Indépendant du niveau d'autorisation.
      - Fiche membre : section « Comité et commissions » en lecture (badges) avec un lien vers la gestion ; liste des membres : badge « ★ Comité » / « ★ Commission » avec infobulle.
      - Reprise (migration du 02.12.2026) : les anciennes colonnes `users.comite_*` ont été converties (fonction officielle reconnue d'après l'intitulé, sinon commission du même nom ; e-mail de fonction repris) puis supprimées.
      - **Import de l'ancien site** : commande `comite:importer` (page https://gymechallens.ch/le-comite/). Chaque personne est retrouvée par son prénom et son nom, ou créée sans e-mail de connexion, puis affectée à sa fonction officielle (sinon à une commission du même nom), avec l'e-mail de fonction s'il manque ; elle passe au niveau Comité (un administrateur le reste). Pas d'invitation ni de doublon. À lancer sur le serveur uniquement. Service partagé : `App\Services\MembresAncienSite`.
    - Statuts : `/la-societe/statuts` affiche le PDF dans la page, avec un bouton « Télécharger ». Le PDF est stocké dans `storage/app/private/documents/statuts.pdf` (jamais dans Git) et servi par `/la-societe/statuts/FSG-Echallens-Statuts.pdf`. Le comité le remplace sur la page (composant `Site\DocumentStatuts`, PDF de 10 Mo au maximum). L'ancienne version est archivée au journal (bloc `societe.statuts`).
    - L'Agenda (vide) et les PVs des assemblées générales ont été retirés du menu.
  - **Contact** (`/contact`) : la zone « Informations » est un bloc `contact.informations` modifiable par le comité (titre fixe).
    - Le formulaire Livewire `Site\FormulaireContact` envoie à `CONTACT_EMAIL` (par défaut contact@gymechallens.ch), avec Reply-To vers l'expéditeur.
    - Tous les champs sont obligatoires, sujet compris.
    - Anti-spam sans service externe :
      - captcha **ALTCHA** : widget 3.7.0 (MIT) hébergé dans `public/vendor/altcha`. Côté serveur, `App\Services\Altcha` crée les défis (protocole v1 SHA-256 + HMAC, valables 10 min) et les vérifie, chaque solution ne servant qu'une fois. Défis servis par `/altcha/defi` ;
      - en plus : champ piège, délai minimal de 3 s, 3 envois par 10 min et par IP, 2 liens au maximum (la question d'addition a été retirée le 02.12.2026).
    - Les messages ne sont pas stockés.
  - **Galerie** (tables `albums` et `photos_galerie`) :
    - Pages `/galerie` (albums, du plus récent au plus ancien) et `/galerie/{slug}` (grille de miniatures et visionneuse Alpine `visionneuse` : grande photo, flèches, clavier, glisser, plein écran, diaporama réglable de 2 à 10 s par un curseur, mémorisé par le navigateur).
    - Gestion sur `/gestion/galerie/…`, ouverte aux moniteurs, au comité et à l'administrateur (gate `gerer-galerie`). Jusqu'à 999 photos par album. Ordre des photos par glisser-déposer (`wire:sort`, méthode `trierPhotos`), enregistré tout de suite, sans entrée de journal par photo.
    - Les photos sont réduites par le navigateur (`reduireImage`), envoyées une par une (`envoiGalerie`), puis traitées par `App\Services\PhotosGalerie` : 1920 px et miniature 480 px. Elles sont stockées dans `storage/app/private/galerie/{album}` et servies par `/photos-galerie/{id}`.
    - Suppressions : corbeille (soft delete), restaurable depuis le journal (l'album revient avec ses photos). Effacement définitif par `model:prune` après `JOURNAL_CONSERVATION_JOURS`.
    - La page d'un album n'a pas de composant Livewire : elle charge `@livewireScripts` pour avoir Alpine.
    - Ancienne galerie (NextGEN) : 8 albums, 622 photos, pas encore importés.
  - **Résultats** (table `resultats`) : page publique `/la-societe/resultats`, du plus récent au plus ancien, 10 par page.
    - Gestion sur `/gestion/resultats`, ouverte aux moniteurs, au comité et à l'administrateur (gate `publier-resultats`).
    - Contenu : date (+ date de fin facultative), titre, texte (éditeur) et 1 à 10 photos.
    - Photos : version 1600 px et miniature 500 px en JPEG, dans `storage/app/private/resultats/photos`, servies par `/resultats/{id}/photos/{n}`.
    - **Import de l'ancien site** : commande `resultats:importer`. Elle lit la page WordPress au moment de l'import, car les noms d'enfants ne vont jamais dans le dépôt. À lancer sur le serveur, pas en local. Pas de doublons si on la relance.
  - **Annonces** (table `annonces`) : elles s'affichent sous le bandeau de l'accueil. Le comité les gère sur `/gestion/annonces` ; sur l'accueil, il dispose de « + Ajouter une annonce » et de « ✎ Modifier ».
    - Contenu : titre, texte (éditeur), image à gauche, à droite ou en fond, et jusqu'à 6 boutons (lien web ou fichier joint PDF/image).
    - Affichage : dates « du / au » facultatives, case « active », et ordre réglable.
    - Fichiers : `storage/app/private/annonces/{images,fichiers}`, servis par `/annonces/{id}/image` et `/annonces/{id}/fichiers/{n}`. Ils sont publics seulement si l'annonce est active (sinon réservés au comité).
    - ⚠️ Dans un modèle Eloquent, `$this->visible` désigne une propriété interne de Laravel : utiliser `getAttribute('visible')`.
  - **Partenaires** : table `partenaires` (nom, lien, logo, ordre, visible), gérée par le comité et l'administrateur sur `/gestion/partenaires` (gate `gerer-contenu`). Un bouton « Modifier les partenaires » apparaît sur l'accueil pour eux.
    - Les 9 logos d'origine restent dans `public/images/partenaires`.
    - Les logos importés sont réduits à 400 × 160 au maximum et réencodés en PNG. Ils sont stockés dans `storage/app/private/logos-partenaires` et servis par `/partenaires/{id}/logo`. Les fichiers SVG sont refusés.
  - **Groupes et cours** (tables `groupes`, `cours`, `sessions_cours`) :
    - Un groupe correspond à une page du site : nom, adresse de la page (slug), catégorie pour le menu, description (éditeur), âge, prérequis, concours, prix par année scolaire et informations du tarif (une par ligne).
    - Un cours a lieu en général une fois par semaine : jour, heures, salle, moniteurs, remarque (ex. « COMPLET »), actif. Un cours qui a plusieurs entraînements par semaine n'a pas d'horaire : il a des **sessions** (jour et heures obligatoires). Dès qu'un cours a une session, son jour et ses heures sont vidés et ne sont plus proposés dans sa fiche. La page publique affiche « Session 1 », « Session 2 »… et « N entraînements par semaine ». Sur une session, une salle ou des moniteurs vides reprennent ceux du cours.
    - Moniteurs : colonne JSON `moniteurs` (liste ordonnée d'identifiants de membres) et `moniteurs_principaux` (ceux cochés « Principal », **plusieurs possibles** ; le premier ajouté est coché d'office ; à l'import, les moniteurs indiqués sur le créneau sont principaux). L'ordre se règle par glisser-déposer ou ↑ ↓ (`trierMoniteurs`, `deplacerMoniteur`) et c'est celui de la page publique. La liste déroulante propose tous les membres actuels. Trait `App\Models\Concerns\AHoraire`.
    - **Aide-moniteurs** (colonne JSON `aides` sur `cours` et `sessions_cours`, `idsAides()`, `SessionCours::idsAidesEffectifs()` : vide = ceux du cours) : 3 niveaux par cours = moniteurs responsables (« Principal »), moniteurs, aide-moniteurs. Liste à part dans la fiche du cours (`ajouterAide`, `retirerAide` ; une personne ne peut pas être moniteur et aide du même cours). Affichés sur la page publique du groupe sous les moniteurs (« Aide-moniteur·trice / Aide-moniteurs », même carte : photo, nom, e-mail société, mais **sans** « Écrire un message », et ils ne peuvent pas être contactés par le formulaire) ; aussi dans l'arbre de gestion (« Aides : … »), le plan horaire (« (aide) », en italique, aussi dans le Word) et « Cours donnés » (rôle Aide-moniteur·trice).
    - **Bâtiments et salles** (2 niveaux, tables `batiments` et `salles`) :
      - Bâtiment : nom, rue, NPA, localité, coordonnées GPS (`latitude`, `longitude` ; saisies comme « 46.636370, 6.633660 », la carte et le lien Google pointent alors sur le bâtiment, sinon sur l'adresse ; le champ « lien Google Maps » a été retiré, colonne `lien_carte` inutilisée), informations pratiques et jusqu'à 3 photos (colonne JSON `photos`, la première étant la principale ; 1600 px + miniature 480 px, sans EXIF ni GPS, dans `storage/app/private/batiments`, servies par `/batiments/{id}/photos/{n}`).
      - Salle : `batiment_id`, nom (unique dans le bâtiment), **acronyme** (facultatif, unique, 10 lettres/chiffres en majuscules ; PLG, CC1 à CC4, CHA remplis par la migration), ordre. Saisi avec « + Salle » ou « Modifier » dans la gestion. Dans l'arbre de la gestion des groupes, les salles s'affichent par leurs acronymes (`Salle::acronymesPour`, libellé complet si pas d'acronyme) ; la fenêtre de saisie garde le libellé complet. `Salle::libellePour()` donne par ex. « Echallens, Court-Champ – Salle 3 + Salle 4 ».
      - Un cours ou une session peut utiliser **plusieurs salles d'un même bâtiment** : colonne JSON `salles`, choisie dans une liste déroulante à cases à cocher, groupées par bâtiment. Des salles de deux bâtiments sont refusées tout de suite (`updatedDonnees`) et à l'enregistrement. Exemple : la salle double séparable Court-Champ 3 / 4.
      - Court-Champ, ce sont 3 bâtiments : « Echallens, Court-Champ 1 » (Salle 1), « … 2 » (Salle 2) et « … 3-4 » (salle double séparable : Salle 3 et Salle 4). Les bâtiments connus et leurs coordonnées sont dans `config/batiments.php` (utilisé par l'import). La longitude de Court-Champ 2 a été corrigée en 6.632850 (le webmaster avait donné 6.32850) : à vérifier.
      - Reprise : « Echallens, Court-Champ 3 » → salle « Salle 3 » du bâtiment Court-Champ correspondant ; « Poliez-le-Grand (Grande salle) » → bâtiment « Poliez-le-Grand », salle « Grande salle » ; « … 3+4 » → salles 3 et 4 (migration et import).
      - Gestion sur `/gestion/salles` (menu « Bâtiments et salles », composant `Cours\GestionSalles`, gate `gerer-cours`) : une carte par bâtiment avec la liste de ses salles (+ Salle, Renommer, Supprimer). Une salle utilisée et un bâtiment qui a des salles ne peuvent pas être supprimés.
      - La carte Google est intégrée sans clé d'API (`maps.google.com/maps?q=…&output=embed`).
      - Les salles saisies en texte libre ont été reprises par la migration (rue et NPA à compléter).
    - Gestion sur `/gestion/cours` (menu « Groupes », composant `Cours\GestionCours`, gate `gerer-cours` = comité et administrateur). Elle se présente comme un arbre dépliable (+ / −), avec une fenêtre de saisie, ↑ ↓ pour l'ordre et le journal sur les 3 modèles. On ne peut supprimer un groupe ou un cours que s'il est vide.
    - **Import de l'ancien site** : commande `groupes:importer`. Elle lit les 20 pages « groupes » au moment de l'import (les noms des moniteurs ne vont jamais dans le dépôt) et relie les moniteurs aux fiches membres (même e-mail société ou même prénom et nom). Les moniteurs sans fiche reçoivent une fiche membre au niveau Moniteur (e-mail société et mobile de l'ancien site, sans invitation), sauf avec `--sans-membres`. Les personnes présentées sur la page sans créneau deviennent moniteurs secondaires. Elle crée aussi les salles. Relancée, elle ne recrée rien mais complète les moniteurs des cours qui n'en ont pas (créneau retrouvé par jour et heure de début). **À lancer sur le serveur uniquement** (elle crée des personnes réelles ; en local, données fictives uniquement). Quand plusieurs créneaux totalisent les heures hebdomadaires du tarif, ils forment un seul cours avec des sessions (cas d'Agrès kids concours). Pas de doublon si on la relance.
    - **Pages publiques** (`GroupeController`, vues `groupes/*`) :
      - `/groupes` : vue d'ensemble par catégorie (cartes) ;
      - `/groupes/tarifs` : prix par catégorie et bloc `groupes.tarifs` (tarifs particuliers et conditions) modifiable par le comité ;
      - `/groupes/{slug}` : logo facultatif, photos qui défilent (carrousel Alpine `carrousel` dans `app.js` ; photos affichées en entier sur un fond flouté ; délai réglable de 1 à 10 s, colonne `groupes.delai_diaporama`, 5 par défaut, curseur dans la gestion et dans « Modifier la page »), « Présentation », **une fiche par cours** (horaires avec la remarque à côté, lieu avec photo du bâtiment, adresse et carte, moniteurs séparés en « Moniteur·trice responsable / Moniteurs responsables » (cochés « Principal ») et « Moniteur·trice / Moniteurs », avec photo, nom, e-mail société (jamais l'e-mail privé), mobile s'ils ont coché « Afficher le mobile » et bouton « Écrire un message »), concours ; à droite, tarif et prérequis.
      - Logo et photos (20 au maximum, ordre par glisser-déposer `wire:sort` de Livewire 4 ou par les flèches) : saisis dans la fiche du groupe (gestion), service `App\Services\MediasGroupe`, stockés dans `storage/app/private/groupes`, servis par `/groupes/{id}/logo` et `/groupes/{id}/photos/{n}` (réservés au comité si le groupe est masqué).
      - « Écrire un message » : composant `Site\ContactMoniteur` (hérite de `FormulaireContact`, même anti-spam). Il envoie à l'e-mail privé du moniteur, sinon à son e-mail société, **sans jamais l'afficher**, et seulement aux moniteurs d'un cours actif de ce groupe visible.
      - **Moniteurs** : le menu « Mes cours → Mes groupes » (`/gestion/mes-groupes`, composant `Cours\MesGroupes`) liste les groupes où le membre est moniteur d'un cours actif ou d'une session. `/gestion/groupes/{id}/page` (composant `Cours\EditionPageGroupe`, gate `modifier-page-groupe`) permet de modifier le sous-titre (âge), la présentation, les logos sous la présentation (5 au maximum, colonne `logos_presentation`, PNG 400 px servis par `/groupes/{id}/logos/{n}`), les prérequis, les concours et les photos. Le nom, le prix, la catégorie et les cours restent au comité. Le lien « ✎ Modifier la page » apparaît sur la page publique.
      - À venir : des labels sur les cours (ex. « cours inclusif »).
      - Un groupe masqué n'est visible que par le comité (gate `gerer-cours`), et les cours inactifs ne sont pas affichés. Le bouton « S'inscrire » pointe encore vers `config('site.inscription')` (ancien site).
      - Icônes SVG maison : composant `x-icone`.
    - **Plan horaire** `/gestion/plan-horaire` (menu « Plan horaire », moniteur+ ; `PlanHoraireController`, service `App\Services\PlanHoraire`, vues `plan-horaire/*`) : une colonne par jour (lundi–vendredi, + samedi/dimanche s'il y a des cours), créneaux dans l'ordre des heures : horaire « 17h45 - 18h45 » + acronymes des salles, groupe (– nom du cours), moniteurs (responsables d'abord), remarque en rouge. Cours actifs des groupes affichés ; une session reprend salles/moniteurs/remarque du cours si vides. `?impression=1` : version seule A4 paysage, réduite automatiquement (`zoom`) pour tenir sur une page. `?format=docx` : document Word A4 paysage (`App\Support\EcrivainDocx`, sans bibliothèque, police 8 pt). `?format=docx` : document Word A4 paysage (`AppSupportcrivainDocx`, sans bibliothèque, police 8 pt).
    - **Menu « Les groupes »** : construit depuis la base (`App\Support\MenuGroupes`), avec une colonne par catégorie (Parents-enfants, Jeunesse, Adulte en gras) et les groupes visibles en dessous, plus « Tous les groupes » et « Tarifs et conditions ». Il est gardé en cache et vidé à chaque modification d'un groupe (`Groupe::booted`). Dans `config/navigation.php` : `'groupes' => true`.
    - Reste à faire : saisons et inscriptions.
  - **Inscriptions** (tables `payeurs`, `participants`, `inscriptions`) : sans durée, reconduites jusqu'à la démission. Pas de compte pour les payeurs pour le moment (idée à proposer au comité plus tard : compte payeur, membres de la famille, inscription, changement d'adresse et démission en libre-service).
    - Payeur = l'adulte inscrit lui-même ou le représentant légal (adresse de facturation ; pas de 2e téléphone, colonne `telephone` supprimée le 02.12.2026). Participant = l'enfant ou l'adulte (`est_le_payeur`), n° AVS chiffré (pas d'AVS pour le parents-enfants), `MAJORITE = 18` (cours adulte dès 16 ans : mineur jusqu'à 18).
    - Statuts (`Inscription::STATUTS`) : nouvelle, en attente, à l'essai, inscrit, en arrêt, démission, annulée ; `a_facturer` (colonne « À facturer » Oui / Non, indépendante du statut ; « Inscrit (à facturer) » de l'ancien site = inscrit + à facturer).
    - **Import** : commande `inscriptions:importer` (export Excel de l'ancien site déposé dans `site/storage/app/private/import/inscriptions.xlsx`, supprimé après l'import sauf `--garder`). Payeurs regroupés par e-mail + nom, participants par payeur + nom + naissance ; cours retrouvé d'après le libellé (« Enfantine - Mardi 2 » = 2e cours du mardi du groupe), libellé gardé dans `cours_origine` (« à relier » si non trouvé). Sans doublon si relancée. **À lancer sur le serveur uniquement.**
    - **Gestion** `/gestion/inscriptions` (composant `Inscriptions\GestionInscriptions`, gate `consulter-inscriptions` = moniteur+, service `App\Services\ListeInscriptions`) : le comité voit tout, un moniteur les cours dont il est **responsable** (« Principal », cours ou session). Recherche globale ; filtre par colonne comme dans Excel (composant Alpine `filtreColonne` : champ texte + liste de valeurs à cocher avec leur nombre, calculée par le serveur pour le filtre ouvert seulement (`filtreOuvert`, 200 valeurs au maximum), « Tout cocher », « Vider ce filtre » ; si des valeurs sont cochées, le texte ne sert plus qu'à chercher dans la liste) ; par défaut Statut = « Nouvelle » (« Effacer les filtres » enlève tous les filtres, statut compris) ; un filtre sur une colonne masquée est signalé ; les démissions et annulations (`Inscription::STATUTS_TERMINES`) ne sont pas lues dans la base, sauf si la case « Afficher aussi les démissions et annulations » (sous le tableau, avec leur nombre) est cochée (`avecTermines`, suivi aussi par les exports) ; tri par clic sur l'en-tête, colonnes déplaçables (`wire:sort` sur les en-têtes) et masquables, titres de colonnes suffixés (G) = gymnaste et (R) = représentant légal (mobile et e-mail séparés : (G) = ceux du participant, ou du représentant s'il s'agit de lui-même ; (R) = ceux du représentant, + téléphone (R)) ; chaque champ dans sa colonne (prénom, nom, rue, n°, NPA, localité) ; roue dentée « Paramètres du tableau » en haut à droite (`modeNom` : séparés, « Prénom Nom » ou « Nom Prénom » dans une colonne ; `modeAdresse` : 4 colonnes, « Rue n° » + « NPA localité », ou « Rue n°, NPA localité » dans une colonne ; `ListeInscriptions::MODES_NOM` / `MODES_ADRESSE` / `colonnesDisponibles`), les colonnes concernées sont remplacées à la même place ; colonne « Groupe / cours » fusionnée (`ListeInscriptions::libelleCours` : le groupe seul s'il n'a qu'un cours, sinon « Groupe – horaire », nom du cours ou horaires des sessions joints par « + »), statut affiché en texte (il se change par la modification en masse), date avec l'heure, n° AVS complet. Case à cocher par ligne + case générale dans l'en-tête (toute la liste filtrée) : les exports ne prennent alors que les lignes cochées ; le bandeau de la sélection permet de modifier en masse le statut ou « À facturer » (`modifierEnMasse`, valeurs « statut:… » / « a_facturer:1|0 », limité aux inscriptions visibles par la personne, journal par inscription). Double-clic sur une ligne (ou ›) : fiche `/gestion/inscriptions/{id}` (composant `Inscriptions\FicheInscription` : inscription, gymnaste, représentant légal, un champ par ligne, autres inscriptions de la famille ; « ✎ Modifier » pour le moniteur responsable et le comité : statut, à facturer, cours (moniteur : seulement un cours du même groupe ; s'il n'en est plus responsable, retour à la liste), tous les champs du gymnaste et du représentant (commun à la famille) ; n° AVS et mobiles vérifiés seulement s'ils sont modifiés ; bouton « Supprimer » pour l'administrateur seul (gate `supprimer-inscription`), qui supprime aussi le participant et le représentant légal restés sans inscription). Choix et sélection gardés en session (`inscriptions.vue`). Pour le glisser-déposer des en-têtes, Livewire donne la position parmi les seuls `wire:sort:item` (la colonne des cases n'est pas comptée).
    - **Exports** `/gestion/inscriptions/export/{xlsx|csv|subsides|pdf}` (`ExportInscriptionsController`) : reprennent la liste affichée. Excel écrit sans bibliothèque (`App\Support\EcrivainXlsx`), CSV pour Excel, CSV subsides (n° AVS complet, comité uniquement ; format à ajuster avec J+S), liste à imprimer / PDF par le navigateur.
    - **Formulaire public** `/inscription` (composant `Inscriptions\FormulaireInscription`, menu « Inscription » et boutons « S'inscrire » ; `?groupe=slug` présélectionne le groupe depuis sa page) : groupe et cours (cours actifs des groupes affichés ; présélectionné s'il n'y en a qu'un), gymnaste, représentant légal (ou « Vos coordonnées » pour un adulte), message au moniteur, conditions générales et bénévolat (obligatoires). Règles : parents-enfants sans n° AVS ; jeunesse n° AVS obligatoire ; adulte : seul si 18 ans ou plus, sinon avec représentant légal (n° AVS facultatif). Anti-spam : ALTCHA, champ piège, délai 3 s, 5 envois / 10 min / IP. Statut « Nouvelle ». Un représentant connu (même e-mail + prénom + nom) est réutilisé sans écraser ses coordonnées (seuls les champs vides sont complétés) ; même enfant déjà inscrit (statut actif) au cours : refusé. « Inscrire une autre personne » garde les coordonnées du représentant. E-mails (texte, sans n° AVS) : `ConfirmationInscription` au représentant (réponse vers `CONTACT_EMAIL`), `NouvelleInscription` à chaque moniteur responsable (e-mail privé, sinon société ; un e-mail par moniteur ; à défaut `CONTACT_EMAIL`), avec le lien vers la fiche.
    - **Conditions générales (PDF)** : la case « conditions générales » du formulaire renvoie vers le PDF (« Informations saison », mis à jour chaque année), servi par `/inscription/FSG-Echallens-Conditions-generales.pdf` (`ConditionsGeneralesController`) ; sans PDF, vers les tarifs. Le comité le remplace en haut de la page d'inscription (composant `Site\DocumentConditions`, gate `gerer-contenu`, 10 Mo, contrôle `%PDF-`, stocké dans `storage/app/private/documents/conditions-generales.pdf`, ancienne version archivée au journal, bloc `inscription.conditions`). Le lien figure aussi dans l'e-mail de confirmation.
    - Reste à faire : liens accepter/refuser pour les moniteurs, saisons et facturation.
  - **Informations à télécharger** (table `documents_membres`) : page `/informations` (composant `Espace\InformationsATelecharger`), dans le menu de gauche pour tous les membres connectés. Le comité et l'administrateur (gate `gerer-contenu`) ajoutent, modifient, suppriment et ordonnent (↑ ↓, colonne `ordre` ; une nouvelle information se place en haut) sur la même page : titre, descriptif (éditeur), lien facultatif, PDF facultatif (20 Mo, contrôle `%PDF-`). Le PDF est stocké dans `storage/app/private/documents-membres` et servi par `/informations/{id}/fichier` aux seuls membres connectés. Un fichier remplacé ou supprimé est archivé au journal.
  - **Ventes en ligne** (ex. vidéo du spectacle, tables `ventes` et `commandes`) : paiement **d'avance** par **Stripe Checkout** (choix du webmaster : pas d'abonnement, TWINT et cartes). L'intégration se fait **sans bibliothèque** : `App\Services\Stripe` appelle l'API avec le client HTTP de Laravel.
    - Page publique `/boutique/{slug}` (formulaire `Boutique\FormulaireCommande` : champ piège + 5 commandes par 10 min et par IP). La commande est créée « en attente », puis la personne est redirigée vers Stripe. Une vente fermée n'est visible que par le comité (aperçu).
    - Paiement confirmé au retour `/boutique/merci/{reference}?paiement=…` (surtout pas `session_id` : le pare-feu nginx/ModSecurity du serveur bloque ce nom de paramètre avec une erreur 403) (vérifié auprès de Stripe, seulement la session de cette commande) **et** par le webhook `POST /stripe/webhook` (signature `Stripe-Signature` vérifiée par HMAC, tolérance 5 min, exclu du CSRF dans `bootstrap/app.php`), pour les événements `checkout.session.completed` et `async_payment_succeeded`. `Commande::marquerPayee()` est idempotent et envoie l'e-mail `ConfirmationCommande` (quittance, réponse vers `CONTACT_EMAIL`).
    - Gestion `/gestion/ventes` (composant `Ventes\GestionVentes`, gate `gerer-contenu`, mise à jour automatique toutes les 30 s et bouton « Rafraîchir ») : ventes (titre, description, photo du produit sous la description (service `PhotoVente`, servie par `/boutique/{id}/photo`), prix, quantité maximale, ouverte, date de fin, lien et message), liste des commandes payées et totaux, export CSV pour Excel (`/gestion/ventes/{id}/commandes.csv`), QR code vers la page de commande (`/gestion/ventes/{id}/qr-code.svg|png`, bibliothèque **bacon/bacon-qr-code** ajoutée avec l'accord du webmaster, réutilisable pour les QR-factures), bouton « Envoyer le lien » (e-mail `LienAchat`, une seule fois par commande, « Renvoyer » possible).
    - Commandes jamais payées : effacées automatiquement après 2 jours (`Commande::prunable`, `model:prune` chaque nuit). La page de paiement Stripe expire après 24 h.
    - `.env` : `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` (`config/services.php`). Les clés de **test** sont dans le `.env` local. Le webhook se configure dans le tableau de bord Stripe (adresse `https://test.gymechallens.ch/stripe/webhook`). TWINT s'active dans Stripe (Paramètres → Moyens de paiement), car la session utilise les moyens de paiement activés dans le tableau de bord.
    - Vidéo : à héberger hors de VTX (place limitée) ; droits d'image (nLPD) et de la musique (SUISA) à vérifier avant la vente.
  - **Défraiements** (premier jet du 02.12.2026 ; tables `parametres`, `decomptes`, `lignes_decompte`, `validations_decompte`) :
    - « Mes défraiements » (`/defraiements`, tous les membres, composant `Defraiements\MesDecomptes`) : créer un décompte ; fiche `/defraiements/{id}` (`Defraiements\FicheDecompte`).
    - Lignes (taux copié dans la ligne) : cours donné = **minutes** / 60 × salaire horaire valable à la date du cours (`User::salaireHoraireAu`, affiché en lecture seule, groupe facultatif à titre informatif, colonne `lignes_decompte.groupe_id`) ; forfait cours / arbitrage (par jour) ; km × prix du km ; frais avec justificatif (PDF ou image obligatoire ; image réduite à 2000 px en JPEG sans EXIF ; stockés dans `storage/app/private/defraiements/{id}`, servis par `/defraiements/justificatifs/{ligne}`) ; frais sans justificatif. Sous-total par partie (`LigneDecompte::SECTIONS`) et total.
    - Cycle (`Decompte::STATUTS`) : ouvert → envoyé (IBAN vérifié par `App\Rules\Iban` (mod 97) et chiffré, titulaire du compte, case de certification ; pré-rempli depuis le décompte précédent ; plus modifiable) → validé par **un** membre du comité, jamais l'auteur (`Decompte::VALIDATIONS_REQUISES = 1` depuis le 02.12.2026 ; `validations_decompte`) → payé par une personne de la fonction **Caissier-ère** du comité (`fonctions.cle = caisse`, page « Comité et commissions »), ou l'administrateur. Le comité peut renvoyer pour correction tant que le décompte n'est pas validé (note obligatoire, validations effacées). À l'envoi, e-mail `DecompteAValider` (texte, sans IBAN, avec le lien vers la fiche) à chaque membre actuel de niveau Comité ou Administrateur, sauf l'auteur (e-mail société, sinon privé ; un e-mail par personne). E-mails `AvisDecompte` (texte, lien vers la fiche, jamais l'IBAN complet) : « valide » aux personnes de la fonction Caissier-ère (à défaut aux administrateurs), « renvoye » (avec la note) et « paye » (montant, 4 derniers caractères de l'IBAN) à l'auteur.
    - Contrôle `/gestion/defraiements` (`ControleDecomptes`, gates `controler-defraiements` / `gerer-defraiements` / `payer-defraiements` / `voir-decompte`) ; tarifs `/gestion/defraiements/tarifs` (`ParametresDefraiements` ; forfaits 20.– / 30.–, 0.70 le km par défaut ; modèle `Parametre`, clé => valeur).
    - **PDF pour la comptabilité** `/defraiements/{id}/pdf` (`App\Services\PdfDecompte`, bibliothèques **setasign/fpdf** et **setasign/fpdi**, ajoutées avec l'accord du webmaster le 02.12.2026) : récapitulatif (personne, IBAN, validations, lignes par partie avec sous-totaux, total, certification), puis chaque justificatif sur sa page (images intégrées, PDF insérés page par page avec un bandeau d'identification). Limite de FPDI gratuit : un PDF à « références compressées » ne s'insère pas ; une page d'avis le signale (le fichier reste téléchargeable depuis la fiche). Texte en Windows-1252 (polices de base de FPDF).
    - Archivage : décomptes payés effacés avec leurs justificatifs 10 ans après le paiement (`Decompte::prunable`, `model:prune`). IBAN masqué dans le journal (`config/journal.php`).
  - **Membres** : la table `users` sert de fiche membre, avec le **login** comme identifiant de connexion.
    - Le n° AVS est chiffré dans la base.
    - L'autorisation est stockée dans la colonne `users.role` (membre, moniteur, comité, administrateur ; une seule par personne).
    - Champs obligatoires : titre, prénom, nom, mobile, e-mail privé, autorisation.
    - Mobile : liste des pays avec drapeau (Suisse en premier et présélectionnée, puis ordre alphabétique ; `config/indicatifs.php`, `App\Support\Indicatifs`, composant `x-champ-mobile`). Le numéro est enregistré au format international (`App\Support\NumeroMobile`, règle `NumeroMobileValide`).
      - Suisse : mobiles 074 à 079 uniquement, au format `+41 79 123 45 67`.
      - Autres pays : de 6 à 12 chiffres.
      - Les drapeaux s'affichent sous Windows grâce à la police « Twemoji Country Flags » (MIT / CC-BY 4.0), dans `public/vendor/drapeaux`.
    - **Login** (depuis le 03.12.2026, colonne `users.login`, unique, minuscules, ex. prenom.nom) : sert à se connecter (`User::parLogin` : le login, ou l'e-mail société complet), modifiable par le comité dans la fiche. Case **« E-mail de société »** (`users.email_societe`) : cochée, l'e-mail société = login@`config('app.domaine_email')` (affiché, non modifiable) ; décochée, pas d'e-mail société (une ancienne adresse hors domaine est conservée). Reprise : login = partie avant le @ de l'e-mail société ; un membre créé sans login (imports, `membre:admin`) le reçoit de la même façon (`User::booted`). Les e-mails au membre (code de connexion, liens mot de passe / invitation, `routeNotificationForMail`) partent à l'e-mail société, sinon à l'e-mail privé. Les liens mot de passe sont rattachés au login (`getEmailForPasswordReset`, paramètre `login` ; les anciens liens avec `email` restent valables).
    - Une fiche ouverte depuis la liste des membres (crayon) est **directement en modification** ; « Annuler » ramène à la liste. Seul « Mon profil » garde le verrouillage avec le bouton « Modifier ». Le tableau du salaire horaire et le compte de connexion sont toujours affichés sous la fiche.
    - **Cours donnés** (fiche membre et « Mon profil », composant `x-cours-donnes`, `User::coursDonnes()`) : cours actifs dont la personne est moniteur (cours ou session), colonnes « Groupe – cours », horaire, lieu, rôle (Responsable si « Principal »). Affiché pour les aides-moniteurs, moniteurs et plus, ou dès qu'il y a un cours.
    - **Salaire horaire** (table `salaires_horaires`, modèle `SalaireHoraire`, depuis le 02.12.2026) : historique par membre avec **date de début de validité**, montant (CHF / h) et **motif obligatoire**. Le salaire d'un jour = la ligne la plus récente qui commence ce jour-là ou avant (`SalaireHoraire::pour()`, `User::salaireHoraireAu($date)`).
      - Fiche membre (consultation) : tableau « Salaire horaire » (composant `Membres\SalairesHoraires`, droit `modifier-membre` : comité et administrateur, le comité ne touche pas un administrateur) avec « + Nouveau salaire » (fenêtre : date, montant, motif) et suppression d'une ligne ; une date de début par ligne. Journalisé.
      - « Mon profil » : le même tableau en lecture seule, s'il y a au moins un salaire.
      - Défraiements : un cours donné prend le salaire valable **à la date du cours** (aussi quand la ligne est modifiée ou change de date) ; sans salaire à cette date, la ligne est refusée.
      - Reprise : l'ancienne colonne `users.salaire_horaire` est devenue une ligne valable depuis la date d'entrée (sinon 01.01.2000), motif « Salaire repris de la fiche membre », puis a été supprimée.
    - **Photo** : recadrée en carré, réduite à 600 × 600 et réencodée en JPEG (sans EXIF ni GPS). Elle est stockée dans `storage/app/private/photos-membres/FSG-Echallens_Nom_Prénom.jpg` et renommée si le nom change. Elle est servie publiquement par `/membres/{id}/photo`. La photo est **toujours** affichée (importée ou image par défaut) et l'adresse **jamais** ; seul le mobile a un choix d'affichage (`afficher_mobile`). Chaque membre peut changer sa propre photo dans « Mon profil ». Images par défaut : `public/images/avatars/{femme,homme}.png`.
    - Pages : `/membres` (liste) et la fiche membre en Livewire. Accès réservé au comité et à l'administrateur.
    - Règles : le comité ne peut pas modifier un administrateur, seul un administrateur peut donner le rôle Administrateur, et il doit toujours en rester au moins un.
  - **Connexion** : mot de passe, puis code à 6 chiffres envoyé par e-mail (haché en base, valable 10 min, 5 essais au maximum).
    - Mot de passe oublié : lien valable 1 h.
    - Invitation d'un nouveau membre : lien valable 7 jours, avec sa propre table `invitation_tokens`.
    - Les liens ouvrent un formulaire (POST), pour résister aux scanners d'e-mails.
  - **Mise en page** :
    - En haut : barre de connexion, logo et menu du site (`config/navigation.php`, clé `site`). Les liens pointent encore vers l'ancien WordPress.
    - Une fois connecté : menu de gauche avec les fonctions selon le niveau (`config/navigation.php`, clé `espace_membre`, champ `role` = niveau minimal).
    - Le menu de gauche est ouvert à chaque connexion. On peut le replier, et l'état est gardé dans le `localStorage` ; sur mobile, il s'ouvre comme un tiroir. Le JavaScript est dans `public/js/app.js`, sans bibliothèque externe.
  - **Journal des modifications** (table `journal_modifications`) :
    - Il enregistre qui a créé, modifié ou supprimé quoi (valeurs avant / après, adresse IP).
    - Il est activé par le trait `App\Models\Concerns\Journalise` sur `User` et `Partenaire` : à ajouter sur chaque nouveau modèle modifiable, avec `libelleJournal()` et `libellesChampsJournal()`.
    - Avant de remplacer ou supprimer un fichier, appeler `archiverFichier()`. L'ancien fichier est copié dans `storage/app/private/archives-journal`.
    - La restauration (`App\Services\Journal::restaurer`) remet les valeurs « avant » ou fait revenir un élément supprimé, fichiers compris.
    - Le mot de passe n'est jamais conservé, et le n° AVS est affiché masqué.
    - Conservation : `JOURNAL_CONSERVATION_JOURS` (365 par défaut). Nettoyage chaque nuit à 00:00 (heure suisse) par `model:prune` (planificateur).
    - Page `/administration/journal`, réservée à l'administrateur (gate `consulter-journal`).
  - **E-mails / VTX** (`/administration/messagerie`, menu Administration → « E-mails », composant `Administration\Messagerie`, gate `consulter-journal` = administrateur) : les boîtes e-mail et listes de distribution se gèrent **à la main dans l'espace client VTX**. Table `taches_messagerie` (modèle `TacheMessagerie`, phrases à suivre via `description()`), créées par `App\Services\TachesMessagerie` (événements `User::created/updated`, `AffectationFonction::created/deleted`, `Fonction::saved/deleted` dans `AppServiceProvider`) :
    - e-mail société attribué → créer la boîte avec déviation vers l'e-mail privé (changé → changer l'adresse) ; e-mail privé changé → changer la déviation ;
    - date de sortie → message d'absence tout de suite + suppression de la boîte un mois plus tard (`a_faire_des`) ; date de sortie retirée → ces tâches sont annulées ;
    - affectation à une fonction qui a un e-mail @domaine → ajouter / retirer de la liste ; commission avec e-mail → créer / supprimer la liste.
    - **Listes par rôle** (`config('site.listes_par_role')` : comite@ = rôle Comité, moniteurs@ = rôle Moniteur, aide@ = rôle Aide-moniteur ; membres actuels seulement, rôle exact) : rôle changé, sortie ou adresse changée → retirer / ajouter (`TachesMessagerie::listesParRole()`, `membresDuRole()`). Une adresse changée est aussi remplacée dans les listes du comité et des commissions. Affichées (lecture seule) sur « Comité et commissions » après les commissions, et sur « E-mails ».
    - Pas de tâche pour les commandes lancées sur le serveur (imports de boîtes existantes) ni pour les adresses hors domaine.
    - Page : tâches en attente en rouge « En attente de validation du Webmaster » jusqu'au clic sur « ✔ Fait » (date et auteur gardés, historique des 100 dernières) ; listes du comité et des commissions (personnes à ajouter / à retirer en rouge) ; membres avec e-mail société (boîte) et privé (déviation).
  - **Aperçu de niveau** (« voir le site comme… ») :
    - Réservé au compte `COMPTE_APERCU_NIVEAUX` (par défaut webmaster@gymechallens.ch), et seulement s'il est administrateur. On l'active en cliquant sur son badge, dans le menu de gauche.
    - Le niveau choisi est gardé en session (`apercu_niveau`), et on ne peut que descendre de niveau.
    - `User::roleEffectif()` est utilisé partout pour les droits ; `roleReel()` donne le niveau enregistré en base.
    - Un bandeau jaune s'affiche pendant l'aperçu. Pages d'erreur 403, 404 et 419 en français.
  - **Imports de fichiers** :
    - Chaque zone d'import vérifie le format et le poids dans le navigateur avant l'envoi (`controleFichiers` dans `app.js`) et affiche la raison d'un refus en rouge.
    - Limite d'envoi Livewire : 20 Mo (`config/livewire.php`). Le message « failed to upload » est traduit (`validation.uploaded`).
    - Avatar : recadrage dans un rond (déplacer, zoomer) avant l'envoi (`recadrageAvatar`). Il envoie une image de 600 × 600 px via `$wire.upload('photo', …)`.
  - **Compléter les fiches depuis une liste du personnel** : commande `membres:completer` (fichier Excel .xlsx ou CSV, lu sans bibliothèque par `App\Support\LecteurTableur`). Colonnes : Titre, Prénom, Nom, Rue, N°, Code postal, Localité, Mobile, E-Mail (privé).
    - Le fichier est déposé sur le serveur dans `site/storage/app/private/import/personnel.xlsx`, puis **supprimé après l'import** (sauf `--garder`).
    - Seuls les membres existants sont complétés (retrouvés par prénom et nom) : personne n'est ajouté, et les absents sont listés. Un champ déjà rempli n'est pas écrasé (sauf `--remplacer`). Le journal enregistre les modifications.
    - `.gitignore` (racine) exclut `*.xlsx`, `*.xls`, `*.csv` et `*.ods` : ces listes ne vont jamais dans Git.
  - **Majuscule initiale** : prénom, nom, rue et localité commencent toujours par une majuscule (représentants légaux, gymnastes, membres ; trait `App\Models\Concerns\MajusculeInitiale` + constante `CHAMPS_MAJUSCULE`, calcul `App\Support\Texte::majusculeInitiale`, seule la 1re lettre est changée). Les données existantes ont été corrigées par une migration.
  - **Commandes** utilisables depuis les tâches planifiées de Plesk :
    - `mail:test adresse` : envoie un e-mail de test ;
    - `membre:admin email Prénom Nom` : crée un administrateur et lui envoie une invitation.
  - **Site de test** : `MAIL_REDIRECT_TO` dans le `.env` envoie tous les e-mails à une seule adresse. Ce réglage n'est jamais actif en production.
  - **Données locales** (fictives) : `php artisan migrate:fresh --seed` crée l'administrateur webmaster@gymechallens.ch (mot de passe `password`). Le code de connexion arrive dans Mailpit (http://localhost:8025).
  - **Glisser-déposer** (`wire:sort` de Livewire 4) partout où il y a plusieurs photos ou logos : groupes (photos, logos sous la présentation, moniteurs d'un cours), bâtiments, résultats et albums de la galerie. Le calcul commun est dans le trait `App\Livewire\Concerns\TrieParGlisser`. Les flèches ← → restent pour le clavier et les petits écrans ; les boutons portent `wire:sort:ignore`.
  - **Livewire 4** : `wire:model.blur` ne fait que mettre à jour la valeur dans le navigateur, sans requête au serveur ; pour enregistrer ou recalculer en quittant un champ, utiliser `wire:model.live.blur` (x-champ : `modificateur=".live.blur"`).
  - **Blade** : dans une même vue, ne pas mélanger `@php(...)` (forme courte) et `@php … @endphp` (forme bloc). Blade avale alors tout le code entre les deux. Utiliser la forme bloc partout dans ce cas.
  - **Encodage** : ne pas modifier les fichiers avec `Get-Content`/`Set-Content` de PowerShell 5.1, qui abîme les accents UTF-8. Utiliser les outils d'édition ou `[IO.File]` avec UTF-8.
  - Pour lancer le site : `cd site` puis `php artisan serve`, et ouvrir http://localhost:8000.

## Plan de mise en production (décidé le 26.11.2026)
- La production sera préparée sur **prod.gymechallens.ch**, avec sa propre base et son propre `.env` (vrais e-mails, sans `MAIL_REDIRECT_TO`, `APP_ENV=production`). Elle sera reliée à une branche Git séparée (par exemple `production`), mise à jour uniquement avec l'accord du webmaster.
- Le jour du passage, on ne fera **pas de redirection** vers prod.gymechallens.ch. On fera pointer la racine du document de **gymechallens.ch** (et www) vers le dossier du nouveau site. L'ancien WordPress reste dans son dossier, ce qui permet un retour arrière en une minute.

## Plan par étapes
1. Fondations : Laravel en local, base de données, déploiement sur le sous-domaine de test. ✅ Terminé le 26.11.2026.
2. Pages publiques modifiables par le comité.
3. Comptes, 2FA, profils, rôles.
4. Cours (saisons, groupes, horaires, salles, moniteurs).
5. Inscriptions en ligne avec e-mails et liens d'action.
6. Blog et résultats.
7. Facturation annuelle.
8. Exports Excel et CSV (J+S, canton).

## Prochaines actions (côté webmaster)
- Attendre la réponse du support VTX concernant l'activation du SSH (message envoyé le 26.11.2026).
- Exporter la structure (sans données) de la base de l'ancien site.
