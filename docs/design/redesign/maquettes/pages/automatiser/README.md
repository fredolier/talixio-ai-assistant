# Maquettes — groupe « Automatiser »

Quatre planches HTML sur le socle (`../../socle/tokens.css`, `ui.css`, `icons.js`, plus `demo.css`/`demo.js` pour
la barre de démo). Aucune ressource réseau, aucun jeton redéfini. Les pages s'ouvrent en `file://`.

| Fichier | Vue | Ce qu'elle montre |
|---|---|---|
| `automatisations.html` | `#tasks` | Onglets **Programmées** (3 modèles prêts à l'emploi, 6 automatisations, détail du « Briefing du matin ») et **Vérifications périodiques** (fréquence, « Vérifier maintenant », 6 dernières vérifications, liste de vérification en lecture). |
| `travaux.html` | `#jobs` | Actifs / Archivés, recherche, espaces, étiquettes, lien vers le chantier en cours. 7 travaux dans tous les états (terminé, en cours, arrêté au plafond avec « Continuer », en file, annulé). Le détail montre le rapport, puis Relancer (modèle, effort, plafond), Programmer…, Archiver et Supprimer. |
| `pilotage.html` | `#pilotage` | **Agents** : « Parler au pilote », les sessions en 3 groupes (À vous, Au travail, Au calme) et la session `facturation-api` ouverte, avec sa question « À vous », la réponse en un geste, la proposition de l'assistant et le journal (dont « Était-ce le bon choix ? »). **Chantiers** : budget, P1 avec ses 4 ouvriers, P2, P3 à noter. **Rôles** : chevauchement, spécialités, anneaux, détail de `chercheur-web`. **Base de connaissance** : un coup d'œil. |
| `plus.html` | feuille « Plus » | La feuille ouverte au-dessus de Pilotage : assistant, espaces, puis Contacts, Apps, Automatisations, Travaux, Pilotage (marqué « Ouvert »), Mémoire, Confidentialité, Utilisation, Réglages, Installer et Se déconnecter. L'onglet Plus est allumé. |

Paramètres d'URL : `?theme=light|dark`, `?state=empty|loading` (une bascule « Rempli / Vide / Chargement » s'ajoute à
la barre de démo), `?tab=` (`sched`, `checks`, `active`, `archived`, `agents`, `chantiers`, `roles`, `kb`),
`?inspector=open` (tablette) et `?agent=open` (téléphone : le fil remplace la liste).

`automatiser.js` injecte la barre latérale et la barre du bas, copies de `socle/shell.html`. L'entrée courante vient
de `<body data-current>`. Le script gère aussi les états et les onglets. `automatiser.css` ne contient que des
classes `au-*`, plus la proposition `.rtable`.

Captures : `node shots.mjs [filtre…]`, puis `python3 reduce.py`. Le script vérifie trois choses : aucune requête hors
de `maquettes/`, aucune erreur JS ni console, aucun débordement horizontal. Il produit 31 captures : bureau 1440,
tablette 900 et téléphone 390, en clair et en sombre, avec les états vide et chargement. `reduce.py` réduit la
palette (median cut, qui garde les gris proches du sombre) et ramène le téléphone à ×1,5. Le dossier reste sous 2 Mo.

## Décisions

- **Statut = icône + libellé, toujours**. On prend les variantes du socle : en cours, à vous, fait, échec. Les états
  neutres utilisent `.status` avec une icône parlante : Programmée (horloge), En pause, En file (sablier), Annulé,
  Machine hors ligne, Ignorée.
- **€ et 24 h partout** : l'audit relevait des « $ » dans Travaux et Chantiers.
- **Un seul état vide par page**, qui propose une action : « Demander dans la discussion », « Connecter une machine »
  ou « Parler au pilote ». Les modèles prêts à l'emploi restent visibles au-dessus de l'état vide, puisqu'ils servent
  justement à démarrer.
- **Pilotage n'a pas de badge dans la barre latérale** : ses questions rejoignent À traiter (5), comme le prévoit
  ux-architecture §3.3. Le badge n'apparaît que sur l'onglet Agents (2).
- **Barre d'outils des agents réduite**. On trouve d'abord « Parler au pilote », en tête de page comme le demande
  pilotage.md. Viennent ensuite Nouvelle session, Objectifs et Connecter une machine. Un menu réglages regroupe
  Autonomie, Notifications, Autorisations et Ce que je sais. L'app affiche ces sept commandes à plat.
- **Le détail d'un agent vit dans le tableau**, en colonne liste | fil, et non dans l'inspecteur. Cela reprend
  l'AgentHub, qui a besoin de largeur pour le journal et le compositeur. Au téléphone, le fil remplace la liste, avec
  un bouton « Retour ».
- **La question « À vous » passe avant le journal**. Elle porte les réponses en un geste et la proposition de
  l'assistant (type, confiance, raison du non-envoi), puis Envoyer ou Modifier. Le journal raconte la suite
  chronologique.
- **Programmées : 4 colonnes**. L'espace et la prochaine exécution passent en sous-ligne, sinon le tableau déborde à
  848 px avec l'inspecteur ouvert. Au téléphone, `.rtable` devient une liste de cartes : titre, puis méta et statut.
- **Feuille Plus** : groupes identiques à la barre latérale. La vue ouverte est surlignée et marquée « Ouvert ».
  Travaux affiche « 2 en cours » comme dans la barre latérale.

## Écarts

- **Ordre des onglets de Pilotage** : Agents, Chantiers, Rôles, Base. L'app suit l'ordre kb, agents, roles,
  chantiers. On ouvre sur ce qui demande une action.
- L'onglet « Base de connaissance » devient « **Savoir** » au téléphone, pour que les 4 onglets tiennent en 390 px.
- Pas de « + Nouveau chantier » : c'est voulu, d'après pilotage.md.
- « Rapports de la flotte » (pilotage.md §1) n'est pas dessiné à part. Son réglage va dans le menu réglages, sous
  Notifications.
- Le budget du jour figure dans Chantiers (burn-down du Director), pas dans Travaux : l'app n'a pas de budget
  quotidien pour les travaux, seulement un plafond par travail.

## Propositions pour le socle

1. **`.topbar` avec onglets au téléphone** (`.au-topbar`). En dessous de 760 px, les onglets de page passent sur une
   2e rangée pleine largeur sous le titre. Sans cette règle, `.topbar-title { flex: 1 }` (base 0) laisse les onglets
   chevaucher le titre.
2. **`.rtable`** : un `.table` qui devient une liste de cartes au téléphone. Il repose sur les classes de cellule
   `m-main`, `m-meta`, `m-end` et `m-hide`, avec des sous-lignes tronquées. Les trois listes l'utilisent.
3. **`.sr-only` dans un tableau qui défile** : sa position absolue sort du `.table-wrap` et élargit la page (tablette).
   Il faut un masquage sans position absolue (`.au-vh` ici) ou `position: relative` sur `.table-wrap`.
4. **Anneau de taux** (`.au-ring`, taille par `--au-s`) et **mini-histogramme** (`.au-spark`) : il manque ces deux
   petits composants de mesure pour Rôles et Utilisation.
5. **Bouton discret destructif** : `.btn-quiet` en couleur `--destructive`, pour Supprimer, Annuler un chantier ou
   Archiver un rôle (ici `.btn[data-danger]`). `.menu-item.danger` existe déjà, pas son équivalent en bouton.
6. **Select compact** (`.select.small`) à hauteur `--h-btn-sm`, pour les valeurs éditables dans un `.kv` de
   l'inspecteur (ici `.au-sel-sm`).
7. **Icônes manquantes** : `terminal` (commande à autoriser), `laptop`/`server` (machines), `thumbs-up`/`thumbs-down`
   (avis sur un message). Les maquettes s'en passent avec `monitor` et des boutons texte.
8. **`.chip[aria-pressed="true"]`** : il manque l'état sélectionné d'une puce-filtre (étiquettes, espaces de la
   feuille Plus).
