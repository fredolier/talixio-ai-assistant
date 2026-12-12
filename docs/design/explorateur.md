# Explorateur de fichiers — plan et suivi

Objectif : faire de « Fichiers » un vrai explorateur, où l'on ouvre, modifie et annote ses fichiers sans quitter Talixio.
Il y a 4 étapes. Choix retenu le 2026-12-12 : **Collabora Online (WOPI)** pour Word, Excel et PowerPoint (étape 3),
plutôt qu'OnlyOffice ou une réécriture en HTML.

- Maquette de l'étape 1 : `explorateur-maquette.html`. Elle est statique et s'ouvre dans un navigateur depuis le dépôt.
- Burndown : `explorateur-burndown.html`. Ses données sont en tête du fichier et sont mises à jour à chaque livraison.

## Unité de mesure

On compte en **points**. 1 point vaut environ une demi-journée de travail, tests compris. Le total est de
**111 points**. Une tâche n'est « faite » que lorsqu'elle est livrée : version publiée, deux suites de tests vertes,
FAQ mise à jour dans les deux langues.

## Découpage

### Étape 1 — Explorateur et plein écran (33 pts)

Cette étape réutilise les éditeurs qui existent déjà : Milkdown pour le Markdown, la grille CSV et le texte brut.

| # | Tâche | Pts | Livraison | État |
|---|---|---|---|---|
| 1.1 | Onglets des fichiers ouverts : restaurés au rechargement, point « non enregistré », garde à la fermeture | 5 | 1.92.0 | fait (2026-12-12) |
| 1.2 | Coque plein écran (F / Échap) : barre d'outils de l'éditeur, état d'enregistrement, barre d'état, plan du Markdown | 5 | 1.92.0 | fait (2026-12-12) |
| 1.3 | Volet d'aperçu à la place du panneau latéral (miniature, informations, actions) ; double-clic ouvre un onglet | 3 | 1.92.0 | fait (2026-12-12) |
| 1.9a | Tests, FAQ, i18n et version pour 1.1 à 1.3 | 1 | 1.92.0 | fait (2026-12-12) |
| 1.4 | Menu contextuel complété (modifier, plein écran, nouvel onglet, versions, favoris, dupliquer) ; raccourcis F2 / Suppr | 3 | 1.93.0 | fait (2026-12-12) |
| 1.5 | Ouverture rapide Ctrl P : par nom, récents en tête, résultats dans le contenu, action « créer » | 5 | 1.93.0 | fait (2026-12-12) |
| 1.6 | Dialogue « Nouveau » : note, tableau CSV, texte, rédigé par l'assistant ; le fichier s'ouvre en plein écran | 3 | 1.93.0 | fait (2026-12-12) |
| 1.7 | Panneau assistant sur le document ouvert : il lit et répond, avec « Copier » et « Insérer à la fin » | 3 | 1.93.0 | fait (2026-12-12) |
| 1.8 | Favoris et récents dans l'arborescence (stockés côté serveur, par utilisateur) | 3 | 1.93.0 | fait (2026-12-12) |
| 1.9b | Tests, FAQ, i18n et version pour 1.4 à 1.8 | 2 | 1.93.0 | fait (2026-12-12) |

### Étape 2 — PDF : lecture, annotations, pages (29 pts)

| # | Tâche | Pts | Livraison | État |
|---|---|---|---|---|
| 2.1 | PDF.js embarqué dans un onglet : pages, zoom, recherche, miniatures | 5 | 1.94.0 | fait (2026-12-12) |
| 2.2 | Annotations (surligner, note, dessin) stockées à part du fichier, pour chaque version | 8 | 1.94.0 | fait (2026-12-12) |
| 2.3 | Commentaires : un fil par annotation et la liste des commentaires dans un panneau | 3 | 1.94.0 | fait (2026-12-12) |
| 2.4 | Enregistrer un PDF annoté comme nouvelle version (pdf-lib) | 5 | 1.95.0 | fait (2026-12-12) |
| 2.5 | Opérations sur les pages : pivoter, supprimer, réordonner, fusionner | 5 | 1.95.0 | fait (2026-12-12) |
| 2.6 | Réindexation et re-masquage après enregistrement ; tests, FAQ, version | 3 | 1.95.0 | fait (2026-12-12) |

### Étape 3 — Word, Excel et PowerPoint avec Collabora (33 pts)

| # | Tâche | Pts | Livraison | État |
|---|---|---|---|---|
| 3.1 | Service Collabora optionnel (compose et `TALIXIO_COLLABORA_URL`), lecture de sa discovery | 3 | 1.96.0 | fait (2026-12-12) |
| 3.2 | Points WOPI (CheckFileInfo, GetFile, PutFile, Lock), jeton court propre à chaque fichier, contrôle des niveaux | 8 | 1.96.0 | fait (2026-12-12) |
| 3.3 | Confidentialité : Collabora reste sur le serveur, passe par `Http::check` et le journal, avec le verrou Europe | 5 | 1.96.0 | fait (2026-12-12) |
| 3.4 | Ouverture dans un onglet (iframe), plein écran, repli sur l'aperçu en lecture seule actuel | 5 | 1.96.0 | fait (2026-12-12) |
| 3.5 | Une version par PutFile, réindexation et re-masquage, verrou contre les écritures concurrentes | 5 | 1.97.0 | fait (2026-12-12) |
| 3.6 | Nouveau Word, Excel ou PowerPoint depuis le dialogue « Nouveau » | 2 | 1.97.0 | fait (2026-12-12) |
| 3.7 | Tests de sécurité (rejeu de jeton, autre fichier, jeton expiré), FAQ, guide d'installation, version | 5 | 1.97.0 | fait (2026-12-12) |

### Étape 4 — Assistant éditeur et co-édition (16 pts)

| # | Tâche | Pts | Livraison | État |
|---|---|---|---|---|
| 4.1 | L'assistant modifie le document ouvert : il propose un diff, l'utilisateur accepte ou refuse | 8 | 1.98.0 | fait (2026-12-12) |
| 4.2 | Co-édition : plusieurs personnes dans Collabora, présence sur le Markdown | 8 | 1.99.0 | fait (2026-12-12) |

## Livraisons prévues (jalons du burndown)

| Jalon | Contenu | Pts | Reste après |
|---|---|---|---|
| départ | — | — | 111 |
| 1.92.0 | 1.1, 1.2, 1.3, 1.9a | 14 | 97 |
| 1.93.0 | 1.4 à 1.8, 1.9b | 19 | 78 |
| 1.94.0 | 2.1 à 2.3 | 16 | 62 |
| 1.95.0 | 2.4 à 2.6 | 13 | 49 |
| 1.96.0 | 3.1 à 3.4 | 21 | 28 |
| 1.97.0 | 3.5 à 3.7 | 12 | 16 |
| 1.98.0 | 4.1 | 8 | 8 |
| 1.99.0 | 4.2 | 8 | 0 |

## Risques et points à vérifier

- **Documents stockés masqués.** Un fichier modifié doit être démasqué pour l'utilisateur, puis masqué à nouveau à
  l'enregistrement. Il faut vérifier comment les éditeurs actuels s'en chargent (étape 1), puis appliquer la même règle
  à PutFile (étape 3). Ce point est le plus risqué de l'étape 3.
- **Poids de Collabora.** L'image fait plus de 1 Go et demande environ 2 Go de mémoire vive. Elle reste donc
  optionnelle, et sans elle on garde l'aperçu actuel.
- **Taille de PDF.js** (environ 2 Mo) : à charger seulement à l'ouverture d'un PDF.
- **Onglets et URL.** Il faut décider si un onglet ouvert doit pouvoir se partager par lien (proposé : oui, `#files/<id>`).

## Journal

- 2026-12-12 — Plan et maquette de l'étape 1. Aucun point consommé.
- 2026-12-12 — **1.92.0 livrée** : 14 points (1.1, 1.2, 1.3, 1.9a), 97 restants. Écarts : le volet d'aperçu reste
  optionnel (bouton à côté des affichages) au lieu de remplacer le panneau latéral, pour ne pas changer la page de
  ceux qui ne l'utilisent pas ; il gagne un bouton Plein écran. Les brouillons restent en mémoire (jamais dans le
  stockage du navigateur) ; pas d'alerte à la fermeture de l'onglet du navigateur pour l'instant.
- 2026-12-12 — **1.93.0 livrée** : 19 points (1.4 à 1.8, 1.9b), 33 faits sur 111, 78 restants. Écarts : F2 et Suppr
  existaient déjà, rien à ajouter ; « Ouvrir dans un nouvel onglet » ouvre l'aperçu du fichier dans un onglet du
  navigateur ; le panneau assistant passe par la conversation de l'espace (l'échange y reste, le fichier joint) et
  ne garde son fil que tant que la page est ouverte ; « Insérer à la fin » ne vaut pas pour un tableau CSV ; la
  « Nouvelle note » rapide reste à côté du nouveau dialogue.
- 2026-12-12 — **1.94.0 livrée** : 16 points (2.1 à 2.3), 49 faits sur 111, 62 restants. Écarts : PDF.js en version
  « legacy » (navigateurs un peu anciens), embarqué dans le dépôt (5 Mo) plutôt que téléchargé ; les annotations sont
  liées au contenu (empreinte) de la version, pas à son numéro ; un surlignage sur deux pages reste sur la première ;
  les annotations propres au PDF sont affichées mais pas modifiables.
- 2026-12-12 — **1.95.0 livrée** : 13 points (2.4 à 2.6), 62 faits sur 111, 49 restants. Écarts : l'enregistrement
  passe par « Pages » (organiser puis enregistrer comme nouvelle version), qui sert aussi à inscrire les annotations
  dans le PDF ; sans cette case, les annotations restent à côté du fichier et suivent leurs pages (copiées, tournées),
  celles d'une page retirée restent sur l'ancienne version. Les annotations résolues ne sont pas inscrites ; les pages
  ajoutées d'un autre PDF n'apportent pas ses annotations ; pas de duplication de page ; un PDF chiffré est refusé.
- 2026-12-12 — **1.96.0 livrée** : 21 points (3.1 à 3.4), 83 faits sur 111, 28 restants. Écarts : une partie de 3.5
  est déjà là (chaque PutFile est une version, relue, indexée et masquée à nouveau, avec les verrous WOPI), il restera
  en 1.97.0 la vérification sur un vrai Collabora ; le fichier est envoyé là où le serveur joint Collabora (adresse
  interne), si bien que celui de la pile n'est pas une requête sortante ; l'adresse de Collabora est autorisée par la
  politique de sécurité de la page au chargement, une adresse nouvelle demande donc de recharger la page ; si Collabora
  ne répond pas, aucun onglet Modifier (l'aperçu habituel) plutôt qu'un onglet en erreur ; pas d'« enregistrer sous ».
- 2026-12-12 — **1.97.0 livrée** : 12 points (3.5 à 3.7), 95 faits sur 111, 16 restants (l'étape 4, non planifiée).
  Écarts : la passe de sécurité a trouvé une faille de la 1.96.0, corrigée avec son test (un fichier du dossier d'un
  espace secret, ouvert depuis Général, pouvait partir vers un Collabora extérieur) ; l'option Docker devient
  `--with-collabora`, `--with-office` d'install.sh désignant déjà LibreOffice ; les modèles vierges sont faits par
  LibreOffice et versionnés dans `src/templates/office/` ; toujours pas d'essai sur un vrai Collabora.
- 2026-12-12 — **1.98.0 livrée** : 8 points (4.1), 103 faits sur 111, 8 restants. Écarts : le modèle rend le document
  entier (pas un format de patch), d'où une limite de 100 000 caractères ; le diff est montré dans le panneau de
  l'assistant, pas dans l'éditeur ; notes, textes et tableaux seulement (pas Word/Excel/PowerPoint, dont le document vit
  dans Collabora, ni PDF) ; la demande n'est pas gardée dans la conversation.
- 2026-12-12 — **1.99.0 livrée** : 8 points (4.2), 111 faits sur 111, plan terminé. Écarts : Talixio n'a qu'une
  personne par instance (un mot de passe), donc « plusieurs personnes » devient une personne sur plusieurs fenêtres et
  appareils, plus l'assistant, Collabora et les partages qui changent un fichier entre-temps. Dans Collabora, chaque
  fenêtre a son nom d'appareil et son identifiant (la co-édition en direct est celle de Collabora). Sur le Markdown, pas
  d'édition en direct (pas de CRDT) : présence toutes les 20 secondes, enregistrement refusé si le fichier a changé
  (409), fusion à trois voies par lignes dans le navigateur, choix de la version là où les deux ont changé les mêmes
  lignes. Mis de côté pour une décision : de vrais comptes de personnes (co-édition à plusieurs personnes), l'édition
  en direct du Markdown.
- 2026-12-12 — **1.99.1** : revue fonctionnelle, interface et code de l'explorateur, corrections sans nouveau point
  (Collabora en lecture seule et fichiers effacés, nettoyage à l'effacement, enregistrements de note sous verrou, PDF
  enregistré avec sa version, copie de FAQ dans /Documents, fusion et lecteur). Mis de côté : verrou Collabora sans
  transaction, adresse WOPI tirée de l'en-tête Host sans `TALIXIO_PUBLIC_URL`.
