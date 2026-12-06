# Fichiers, Contacts, Apps : maquettes

Direction A « Sobre ». Ces pages s'appuient sur le socle (`../../socle/tokens.css`, `ui.css`, `icons.js`, et `demo.js`/`demo.css` pour la barre de démo) et ne redéfinissent aucun jeton. Elles ne font aucune requête hors de `maquettes/`.

| Fichier | Rôle |
|---|---|
| `fichiers.html` | `#library` : arbre, liste ou grille, aperçu dans l'inspecteur, visionneuse |
| `contacts.html` | `#people` : liste, fiche dans l'inspecteur (plein écran sur mobile), nouveau contact |
| `apps.html` | `#apps` : cartes, app ouverte, app en attente d'accord, état vide |
| `pages.js` / `pages.css` | Barre latérale et barre du bas communes, sélecteur d'état. Préfixes `p-` (commun), `f-`, `c-`, `a-` |
| `shots.mjs`, `reduce.py` | Captures. Lancer `node shots.mjs [filtre]`, puis `python3 reduce.py` |

Chaque page accepte `?state=…` (il y a aussi un sélecteur « État » dans la barre de démo), ainsi que `?theme=dark`, `?inspector=open|closed` et `?tech=1`.

- **Fichiers** : `list`, `grid`, `select`, `search`, `new` (menu + Nouveau), `display` (panneau Afficher), `viewer`, `empty`, `loading`.
- **Contacts** : `list`, `new`, `search`, `empty`, `loading`.
- **Apps** : `list`, `open`, `pending`, `empty`.

## Décisions

- **Barre du haut de Fichiers réduite** à : fil d'Ariane, liste/grille, Afficher, ⋯, + Nouveau (ux-audit §1.3). « Afficher » réunit en un panneau le tri, le groupement, les filtres (type, date, état) et la densité. Ils étaient auparavant dispersés dans la page.
- **Filtrer et chercher sont séparés.** Le champ au-dessus de la liste filtre le dossier courant. La recherche « Partout » montre d'abord les résultats par le nom, puis ceux par le sens, qui se chargent avec un `steps-live`. ⌘K reste la recherche globale.
- **L'aperçu vit dans l'inspecteur** : vignette, Demander (action principale), Ouvrir, Télécharger, métadonnées et extrait. Avec une sélection multiple, l'inspecteur devient un récapitulatif et ses actions (déplacer, zip, supprimer) sont empilées.
- **La visionneuse est une surcouche** avec « Demander » en premier. Sur mobile, elle passe en plein écran avec une barre Demander en bas.
- **Points de rupture** : l'arbre est masqué sous 1024 px (un bouton panneau le rappelle) et la colonne « Par » sous 1600 px. Sur mobile, le tableau devient une liste de deux lignes de 56 px (taille · date en sous-ligne), et la barre du haut devient la barre d'actions de la sélection.
- **Les suggestions de rangement** restent sous la ligne du fichier : « Ranger dans Devis ? » avec Ranger, Changer… et ✕.
- **La fiche contact** reprend les champs et les sections de l'application. « Ce que vous savez » indique ce que l'assistant a complété et d'où cela vient.
- **Apps** : les cartes disent ce que l'app *lit*. Une app nouvelle ou modifiée n'est pas lancée avant votre accord ; elle est présentée comme une validation du socle (`card approval`), avec ses sources, le code dépliable et le choix Supprimer, Modifier dans la discussion ou Approuver. L'app ouverte occupe la zone principale, et l'inspecteur « À propos » rappelle ses sources et la discussion d'origine.
- **L'entrée Apps disparaît de la barre latérale** tant qu'aucune app n'existe (architecture §3.2, état `empty`). Sur mobile, Contacts et Apps passent par « Plus », qui s'allume alors.

## Écarts avec l'application actuelle

- Les icônes d'app sont des tuiles Lucide, plus des emojis.
- Le « Proposer au catalogue » est dans le menu ⋯ ; sur un assistant individuel, une phrase explique qu'il n'y a pas de catalogue.
- Liste compacte et Vignettes : la bascule visible est un `seg` liste/grille, et la densité compacte passe dans Afficher.
- Le menu ⋯ du dossier (épingler, espace, partages, corbeille…) n'est pas détaillé. Ses entrées sont celles de l'application.

## Propositions pour le socle

- **Icônes manquantes** : `folder-plus`, `phone`, `building-2`, `file-archive`, `app-window`. Pour l'instant, `folder`, `mail`, `users` et `layout-grid` les remplacent.
- **Composants à promouvoir** depuis `pages.css` :
  - `.tree-item` (arbre de dossiers, niveaux `l1`/`l2`) ;
  - la barre de sélection (`.f-selbar`) ;
  - la visionneuse (`.f-viewer`) ;
  - la ligne squelette (`.p-skel-row`) ;
  - l'en-tête mobile à deux lignes (`.p-mob-head`) ;
  - le fil d'Ariane (`.p-crumbs`).
- **Petits ajouts** :
  - un avatar de l'assistant en 20 px (`.p-logo-xs`) ;
  - une variante danger du bouton discret (`.p-danger`) ;
  - le retour/fermer de l'inspecteur qui bascule selon la taille d'écran (`.p-back`/`.p-close`).
- **Piège dans le socle** : `.scrim` a un `z-index: 30`. Placé dans une surcouche qui crée son propre contexte, il passe au-dessus du contenu. La visionneuse le ramène à `z-index: 0`.
- **Largeurs de colonnes et de panneaux sans jeton** : arbre 232 px, filtre 280 px, colonnes 40 à 96 px. Elles sont écrites en dur ; des jetons `--tree-w` et `--col-*` les remplaceraient.
