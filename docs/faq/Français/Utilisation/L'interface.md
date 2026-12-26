# L'interface

Depuis la 1.87.0, Talixio s'ouvre dans sa nouvelle interface : le texte en Geist, la nouvelle palette, un menu latéral
par groupes, « À traiter », la recherche partout (⌘K) et toutes les pages redessinées, comme décrit ci-dessous.
Depuis la 1.88.0, c'est la seule : il n'y a plus d'autre interface à choisir, ni dans les réglages ni dans l'adresse.

- Un navigateur qui avait gardé un autre choix l'oublie à sa visite suivante, et une ancienne adresse ou un favori qui
  choisissait une interface s'ouvre normalement.
- L'app installée s'ouvre aussi dans cette interface.

## L'apparence

- Le texte est en **Geist**, et les couleurs sont la nouvelle palette (gris neutres, la sarcelle du logo), en
  clair et en sombre, avec la couleur de chaque espace conservée.
- Un contour de focus plus net quand on se déplace au clavier, et les flèches se déplacent dans les menus, les rangées
  d'onglets et les listes.
- **Les contrôles sont redessinés (1.74.0) :** boutons (coins plus droits, l'action principale en sarcelle, les
  actions discrètes sans contour), champs de texte et listes avec un contour plus net, cases à cocher, sélecteurs de vue
  (Aujourd'hui, Tableau, Liste…), onglets (soulignés), cartes, compteurs et pastilles d'état, tableaux, menus (compte,
  espaces, Plus), dialogues sur un fond plus sombre, et les messages qui confirment une action, désormais en bas à
  droite avec une icône.
- Le texte est un peu plus petit (14 px au lieu de 15 px), sur l'échelle de la nouvelle interface.
- **Échap** ferme un menu ou un dialogue ouvert, et le clavier revient sur le bouton qui l'avait ouvert.
- Rien n'est chargé hors de votre serveur : la police et les icônes font partie de l'app.

## Aujourd'hui (1.236.0)

La page *Aujourd'hui*, en tête du menu (dans *Plus* sur un téléphone), dit où en sont les choses d'un coup d'œil :

- **En attente de vous** : les trois demandes les plus anciennes, que vous validez ou refusez sur place, et le nombre des autres.
- **Vos agents en direct** : tous les agents au travail (sessions de code, missions de l'assistant, mon équipe d'agents)
  et ce qu'ils font. Touchez-en un pour l'ouvrir. La page se relit toutes les 20 secondes.
- **Votre journée** : les tâches en retard, les rendez-vous et les tâches du jour. Un rond coche la tâche ; *Annuler* la remet.
- **Les chiffres du jour** : tâches faites, agents au travail, part du forfait Claude, dépense du jour, fichiers modifiés
  par d'autres que vous n'avez pas ouverts. Chaque chiffre ouvre sa page.
- Cochez *Ouvrir l'assistant sur cette page* en bas pour arriver dessus à chaque ouverture, sur cet appareil seulement.

## Le menu de gauche et la barre du bas (1.75.0)

- **Sur un ordinateur**, le menu de gauche liste toutes les pages par groupes : *Aujourd'hui*, *À traiter* et *Notifications* en
  tête, puis *Travailler* (Chat, Tâches, Fichiers, Contacts, Mails, Apps), *Déléguer* (Projets, Automatisations, Pilotage) et
  *Assistant* (Mémoire, Confidentialité, Utilisation, Réglages). Le choix de l'espace se trouve sous le nom de
  l'assistant ; votre compte reste en bas. Le bouton à côté du nom replie toujours le menu sur ses icônes, et ce choix
  est retenu.
- **Sur une tablette ou une fenêtre étroite** (de 761 à 1279 pixels de large), le menu n'affiche que ses icônes ;
  survolez-en une pour voir son nom.
- **Sur un téléphone**, une barre en bas réunit cinq entrées : Chat, Projets, À traiter, Fichiers et **Plus**. Plus
  ouvre tout le reste (Rechercher, Nouveau, Tâches, Automatisations, Activité et coûts, Pilotage, Apps, Mails à traiter,
  Notifications, Contacts, Mémoire, Confidentialité, Réglages, Se déconnecter).

## Nouveau aussi pour tout le monde

- Le logo est une **bulle de dialogue avec un T** sur un carré sarcelle (depuis la 1.101.0 ; avant, un « T. »). C'est
  l'icône de l'app, celle de l'onglet du navigateur, le badge des notifications, la marque en haut du menu et dans une
  discussion vide. Une app déjà installée peut garder l'ancienne icône tant que le téléphone ne l'a pas rafraîchie :
  dans ce cas, supprimez l'app et réinstallez-la.

## Rechercher partout (⌘K) et « + Nouveau »

- **Rechercher :** appuyez sur **⌘K** (Mac) ou **Ctrl+K** (Windows, Linux), ou cliquez sur **Rechercher** en haut du
  menu de gauche. Tapez quelques lettres pour trouver une page, la discussion d'un espace, une section des réglages ou
  quelque chose à créer ; les flèches se déplacent, **Entrée** ouvre, **Échap** ferme. Sur un téléphone,
  **Plus → Rechercher** l'ouvre en plein écran. Les travaux de fond y figurent sous le nom de leur page, **Travaux**
  (taper « missions » les trouve toujours).
- **« + Nouveau »**, juste au-dessus, crée un message, une tâche, une note, un contact ou un espace, ou importe des
  fichiers. Il ouvre le formulaire habituel, qui n'enregistre rien avant que vous ne validiez ; une nouvelle note,
  comme dans Fichiers, est créée vide dans le dossier *Notes* et ouverte pour que vous l'écriviez. Sur un téléphone,
  c'est **Plus → Nouveau**.

## La discussion

- La conversation se lit en une colonne au milieu de l'écran. Vos messages sont sur un fond gris clair ; les réponses
  de l'assistant sont du texte simple, sans cadre, et s'affichent pendant qu'elles s'écrivent. Une conversation s'ouvre sur
  ses 60 derniers messages ; le bouton en haut du fil affiche les précédents.
- La zone où vous écrivez est une carte en bas : vous tapez en haut, et les boutons sont dessous : le trombone (joindre
  un fichier) à gauche ; Dicter, Enregistrer une note vocale ou une réunion, et Envoyer à droite.
- Une action qui attend votre accord affiche « En attente de validation », ce que l'assistant veut faire, et **Voir le
  détail** pour tout lire avant de choisir. **Valider** est le bouton en couleur ; sur un téléphone, il vient en premier
  et prend toute la largeur de la carte.
- Les détails techniques (le modèle et la taille d'une réponse, le numéro de la demande) sont masqués dans cette vue.
- Sur un téléphone, les suggestions de l'écran d'accueil tiennent dans l'écran, et chaque bouton est assez grand pour
  un doigt.

## La page Tâches

- **Une seule barre :** le titre, les vues en onglets (Aujourd'hui, Tableau, Liste, Semaine, Mois, Ordre global), puis
  Modifications, Corbeille et **Nouvelle tâche** à droite. En dessous : l'espace, la recherche et **Filtres**, qui
  affiche les filtres par étiquette et par priorité quand vous en avez besoin.
- **Tableau :** les cartes sont sobres, P1 en rouge et P2 en ambre ; « Bloquée » n'est plus en rouge. Quand les colonnes
  ne tiennent pas (fenêtre étroite, tablette), tout le tableau glisse d'un bloc sur le côté et chaque colonne se cale ;
  sur un téléphone, vous voyez une colonne à la fois, la suivante dépassant un peu.
- **Aujourd'hui :** des sections sans cadre, une case ronde pour marquer une tâche faite, et l'agenda dans une carte à
  droite (sous la liste sur un écran plus étroit).
- **Sur un téléphone**, chaque bouton, case et champ de la page, de l'éditeur de tâche et du panneau Déplacer fait au
  moins 44 pixels, et le détail d'une tâche ne commence jamais une ligne par un « · ».

## Fichiers

- **Fichiers** prend le nouveau style : une barre en haut avec le chemin du dossier, la recherche, le choix de
  disposition, **Afficher** et **Nouveau** ; l'arborescence des dossiers dans une colonne à gauche (le bouton tout à
  gauche l'affiche ou la masque) ; chaque fichier avec une pastille colorée pour son type (PDF, DOC, XLS, IMG…), sa
  taille, sa date et un menu **⋯** toujours visible. **Télécharger** se trouve désormais dans ce menu.
- Un fichier s'ouvre au milieu de la fenêtre, sur la page assombrie (tout l'écran sur un téléphone) ; **Échap**, la
  croix ou un clic sur la page assombrie le ferme (ce clic ne fait rien d'autre sur la page derrière). Une note Markdown s'ouvre comme une page à une largeur de lecture confortable, dans la nouvelle
  police, et **Modifier** la modifie comme avant.
- Ajouter, renommer, déplacer et supprimer fonctionnent comme avant, avec les mêmes confirmations.

## Apps, l'écran de connexion et la marque de l'assistant

- **Apps** présente vos apps en cartes : une icône, le nom, ce que fait l'app, **ce qu'elle lit** (un site, un dossier,
  vos tâches, votre agenda…) et son espace. Une app qui attend votre validation l'indique par une main et une icône
  grisée. **Ajouter une app depuis un fichier** et **Demander des idées d'apps à l'assistant** sont dans la barre du
  haut ; les exemples sont des cartes avec un bouton **Essayer**.
- Une app ouverte occupe toute la page, sous une barre avec la flèche de retour, son nom et son espace, et ses actions :
  **Modifier dans la discussion**, **Partager**, **Proposer au catalogue** et **Supprimer** (en icônes seules sur un
  écran plus étroit). Une app qui attend votre validation affiche une carte avec ce qu'elle lira, son code (replié) et
  **Valider** ; la valider la lance désormais aussitôt.
- L'**écran de connexion** a le logo et le nouveau style dès qu'il s'affiche.
- Dans la discussion, le logo se place à côté de chaque réponse de l'assistant, sur un ordinateur ou une
  tablette.

## Contacts et Mails

- **Contacts** devient une liste avec une fiche à côté. La barre du haut indique le nombre de personnes et propose
  **Nouveau contact**. Chaque personne est une ligne avec ses initiales, son nom, son adresse, son entreprise et le
  dernier échange. Cliquez sur une ligne et sa fiche s'ouvre à droite : **Demander** (une question sur elle dans la
  discussion), **Modifier**, **Écrire un e-mail**, ses coordonnées, ce que l'assistant sait d'elle, et ses e-mails,
  documents et conversations récents. Le formulaire n'apparaît que lorsque vous appuyez sur **Modifier** ou
  **Nouveau contact**. Sur un grand écran, la première personne s'ouvre d'elle-même.
- **Mails** fonctionne de la même façon : les e-mails triés en groupes (À répondre, À faire, À lire, Priorité faible),
  chacun sur une ligne avec l'expéditeur, l'heure, l'objet et le résumé. Cliquez sur l'un d'eux pour le voir à
  droite, changer son groupe, et **Préparer une réponse**, le marquer **Terminé** ou **En faire une tâche**.
  **Vérifier maintenant** est en haut à droite ; **afficher les traités** fait revenir les e-mails déjà réglés.
- Quand il n'y a rien à montrer (pas de boîte mail, tri désactivé, rien en attente, personne de trouvé), la page le dit
  et propose l'étape suivante, par exemple **Connecter une boîte mail**.
- Sur un téléphone, la fiche ou l'e-mail occupe tout l'écran ; la flèche en haut à gauche ramène à la liste.

## Réglages, Mémoire, Confidentialité et Utilisation

- **Un seul menu pour les quatre pages :** Réglages, Mémoire, Confidentialité et Utilisation partagent le même menu, à
  côté de la page sur un grand écran et en barre au-dessus sur un écran plus étroit. Il liste les quatre pages ; celle
  où vous êtes est ouverte sur ses sections, chacune avec un mot sur son état (« 2 points à vérifier », « 4 fichiers »…).
  La barre du haut indique où vous êtes (« Réglages › Essentiel »).
- **Ce qui a changé de place dans le menu :** *Recherche et documents* (Réglages › Bibliothèque et mémoire) et
  *Apprentissage* apparaissent désormais sous **Mémoire** ; *Connexion et autorisations* (Réglages › Sécurité) sous
  **Confidentialité** ; *Limites du budget* (Réglages › Modèle et budget) sous **Utilisation**. Ils ouvrent les mêmes
  réglages qu'avant : rien n'est perdu ni remis à zéro.
- **Confidentialité et Utilisation** gardent tous leurs blocs sur une seule page ; une section du menu vous y emmène,
  et le menu suit quand vous faites défiler.
- **Réglages :** chaque réglage est une ligne, son nom et son aide à gauche, sa case à droite. **Enregistrer** flotte
  en bas dès qu'une modification est en cours, comme avant.
- **Réglages › Essentiel › Apparence** propose désormais :
  - **Afficher les détails techniques :** noms des modèles, des réglages et marqueurs, pour qui administre le serveur.
    Mémorisé sur cet appareil.

## Automatisations et Travaux

- **Routines** s'appelle **Automatisations**, et **Missions** s'appelle **Travaux** ; les pages et leurs adresses ne
  changent pas. Depuis la 1.279.0, les travaux se suivent dans **Projets** ; leur historique s'ouvre sous son tableau.
- **Automatisations** a deux onglets. **Programmées** (avec le nombre d'automatisations) montre les modèles prêts à
  l'emploi (Briefing du matin, Revue hebdomadaire, Veille et brouillon) sur trois colonnes, puis **Vos
  automatisations**, une par ligne avec son état, **Prévue** ou **En pause**, et ses boutons. **Vérifications
  périodiques**, jusqu'ici sous Utilisation, devient le second onglet : ses réglages, **Vérifier maintenant** et les
  dernières vérifications. **Demander dans la discussion**, dans la barre, ouvre la discussion, prête à écrire.
- **Travaux** : une phrase courte dit combien de travaux tournent à la fois et leur plafond de coût. **Archiver les
  terminés** est dans la barre ; la recherche a son icône. Chaque travail montre son état avec une icône et son coût
  face à son plafond, avec une barre qui passe au rouge quand le plafond est atteint ; un travail arrêté par son
  plafond propose **Continuer** sur sa ligne. Relancer, Archiver et Supprimer sont dans le détail du travail.
- Quand une page est vide, un seul message dit à quoi elle sert et propose **Demander dans la discussion**.
- Sur un téléphone, les onglets passent sur une seconde ligne de la barre, et chaque bouton et champ fait au moins
  44 pixels.

## À traiter

- **À traiter** est une nouvelle page, en tête de la barre latérale et troisième onglet de la barre du bas sur un
  téléphone. Elle rassemble ce qui vous attend, dans tous les espaces : les validations que demande l'assistant, les
  questions des agents (un agent qui demande une permission ou attend votre réponse), les mails à répondre ou à faire,
  et vos notifications non lues. Sa pastille en fait le total.
- **Plusieurs à la fois** (1.235.0) : à partir de deux demandes, *Les valider ensemble…* montre la liste de ce qui va être fait,
  puis ne valide que celles-là, dans l'ordre, et s'arrête au premier échec. Les commandes, l'argent et les installations se
  valident une par une.
- Des onglets les trient : **Tout**, **Validations**, **Questions des agents**, **Mails** et **Notifications**, chacun
  avec son nombre. Les flèches du clavier passent d'un onglet à l'autre.
- Chaque ligne a les mêmes boutons que là d'où elle vient : **Valider**, **Refuser** ou **Toujours autoriser** pour
  une validation ; **Autoriser**, **Refuser** ou **Répondre** pour un agent ; **Terminé**, **→ Tâche** ou **Préparer une
  réponse** pour un mail ; **Marquer comme lu** pour une notification. Un clic sur son titre l'ouvre là d'où elle
  vient : la discussion, la session dans Pilotage, la page Mails ou le lien de la notification.
- **La question d'un agent** (1.238.0) se règle sur place, et dans *Aujourd'hui* : quand l'agent propose des choix, chacun est
  un bouton et celui qu'il recommande est signalé ; un toucher l'envoie. **Autre réponse** ou **Répondre** ouvre un champ dans
  la ligne même. Si l'agent a avancé depuis la lecture de la page, rien n'est envoyé et la page le dit.
- Les pages Notifications et Mails ne changent pas ; les liens en bas de la page les ouvrent, avec Pilotage. Sur un
  écran, Notifications reste dans la barre latérale sous À traiter (sa pastille compte dans celle d'À traiter) ; sur
  un téléphone, elle passe dans **Plus**.
- Quand rien n'attend, la page le dit, avec un lien vers toutes vos notifications.

## Pilotage

- **Une seule barre :** le titre et les onglets côte à côte, dans un nouvel ordre : **Agents**, **Objectifs**,
  **Rôles**, **Base de connaissance** (« Connaissances » sur un téléphone). L'onglet affiché est souligné.
- **Agents :** la barre d'outils garde **Nouvelle session**, **Objectifs** et **Connecter une machine** ;
  **Autonomie**, **Ce que je sais**, **Me notifier** et **Autorisations** se trouvent désormais dans le menu de réglages,
  derrière le bouton à curseurs à droite (**Échap** ou un clic ailleurs le ferme). Les sessions sont listées à gauche,
  regroupées comme avant (vous attendent, au travail, calmes), et celle que vous ouvrez s'affiche à côté de la liste ;
  sur un téléphone elle couvre l'écran, et la flèche vous ramène à la liste.
- **Objectifs** (« Missions » avant la 1.165.0) : ceux sur un dépôt d'abord, puis ceux sans dépôt ; chacun de ces
  derniers est une carte avec sa priorité (P1 à P3), son avancement et son coût ; les agents qui y travaillent sont
  listés dessous, chacun avec son état. La flèche les replie ou les déplie.
- **Rôles :** les spécialités sont des cartes, deux par deux ; le rôle choisi est mis en évidence et son détail
  s'affiche à droite sur un grand écran (sous les cartes sinon).
- **Base de connaissance :** une carte avec les trois compteurs.
- Tout fonctionne comme avant : les mêmes boutons, réglages et confirmations.

## Clavier, lecteurs d'écran et petits écrans

- **Aller au contenu :** le premier appui sur **Tab** dans une page affiche **Aller au contenu** ; **Entrée** passe le
  menu et vous emmène directement dans la page.
- Le menu signale aux lecteurs d'écran la page où vous êtes, et la page elle-même porte son nom (« Tâches »,
  « Pilotage »…), avec un titre principal de ce nom que les lecteurs d'écran trouvent en premier (rien ne change à
  l'écran). Sur un téléphone, quand la page se trouve dans **Plus**, Plus est mis en évidence.
- Chaque bouton, lien et champ affiche un contour quand le clavier l'atteint, y compris le champ de recherche de ⌘K.
- Un fichier ouvert dans **Fichiers** prend le clavier : **Tab** fait le tour de ses boutons sans en sortir, et
  **Échap** le ferme et vous ramène sur le fichier dans la liste.
- La page de connexion place le clavier dans le champ du mot de passe : vous pouvez le taper tout de suite.
- Le texte et le contour des champs se lisent bien en clair et en sombre (y compris les étiquettes et les lettres de
  Confidentialité), et sur un téléphone les boutons et champs de Notifications, Mémoire, Confidentialité, Utilisation et
  Réglages font au moins 44 pixels de haut, onglets des sections des Réglages compris.
- Avec un zoom à 200 % sur un ordinateur portable, le chat garde de la place pour la conversation quand une validation
  attend : la validation occupe un cinquième de la fenêtre et défile d'elle-même.
- Les dates sous le graphique d'Utilisation restent dans le graphique ; une date trop longue pour sa place se termine
  par « … », et la survoler affiche la date entière.
- Quand votre système demande de réduire les animations, rien ne glisse ni ne s'estompe dans la nouvelle interface.
