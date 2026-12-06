# Refonte — architecture de l'information et navigation

Audit de la version 1.72.26. Sources : `web/public/app.html`, `web/public/app.js`, `web/public/app.css`,
`web/public/i18n/fr.js`, `docs/design/pilotage.md`, `docs/ROADMAP.md` (Interface, U17 et U30-U36), captures
`docs/design/redesign/current/*.png`. Les références `fichier:ligne` portent sur cette version.

Règle commune : on ne touche **ni à l'API, ni aux hashes**. Chaque ancien hash (`#tasks`, `#jobs`, `#activity`,
`#memory`, `#privacy`, `#notifications`, `#mail`, `#settings/<alias>`) reste valide et redirige vers son nouvel
emplacement dans `route()` (`app.js:7517`).

---

## 1. Inventaire

### 1.1 Coquille (shell)

| Élément | Où | Contenu / actions |
|---|---|---|
| Rail (desktop, 220 px, repliable en icônes) | `app.html:39-90`, `app.css:67`, repli auto < 1100 px `app.js:7688` | Marque + sélecteur d'assistant, sélecteur d'espace, 8 entrées, « Plus », pied (installer, état du worker, compte) |
| Entrées du rail | `app.html:52-59` | Chat, Tâches (`#board`), Fichiers (`#library`), Apps\*, Notifications (badge), Mails\*, Contacts\*, Pilotage (badge). \* = classe `.secondary`, masquée sur mobile (`app.css:696`) |
| Menu « Plus » | `app.html:60-75`, `app.js:8087-8098` | Desktop : Automatisations (`#tasks`), Activité et coûts (`#activity`). Mobile en plus : assistants, Apps, Mails à traiter, Contacts, Mémoire, Confidentialité, Réglages, Installer, Se déconnecter, version |
| Menu compte (pied du rail) | `app.html:81-86`, `app.js:7616-7642` | Réglages, Utilisation (`#activity`), Confidentialité, Données masquées, Mémoire · Langue (sous-menu), Thème (cycle) · Installer · Obtenir de l'aide (`#library`), Se déconnecter |
| Sélecteur d'assistant | `app.html:40-42`, `app.js:7551-7579` | Marque (pastille) + chevron ; liste des autres assistants liés ; désactivé s'il n'y en a pas |
| Sélecteur d'espace ×2 | rail `app.html:44-51`, en-tête du chat `app.html:97-103`, constructeur commun `buildSpaceMenu` `app.js:426` | Espaces actifs (+ non-lus), Modifier l'espace, **niveau de modèle et compte IA de Général**, + Nouvel espace, Importer, Archivés |
| État du worker | `app.html:79` | « Processus d'arrière-plan arrêté » en permanence dans le rail |
| Barre mobile (≤ 760 px) | `app.css:690-747` | Chat, Tâches, Fichiers, Notifications, Pilotage, « … » (6 éléments) |
| Dialogues globaux | `app.html:933-1083` | Capture rapide (tâche/note), Corbeille, Changements récents, Connecteur, Déplacer/Nouvel espace, Fiche tâche, Partage, Liens partagés, Installer, Visionneuse |

### 1.2 Sections (14 vues, `VIEWS` `app.js:7516`)

| Vue (hash) | Libellé FR | Sous-onglets / modes | Actions principales | Profondeur desktop / mobile |
|---|---|---|---|---|
| Chat (`#chat[/slug]`) | Chat | — ; recherche dans la conversation, enregistreur, validations en ligne, barre « directives » | Envoyer, joindre, micro (note vocale / réunion), dictée, capture rapide « + », badge de confidentialité, activer les notifications (`app.html:93-145`) | 1 / 1 |
| Tâches (`#board`) | Tâches | Aujourd'hui · Tableau · Liste · Semaine · Mois · Ordre global (`app.html:347`) ; **sélecteur d'espace propre** (`app.html:346`) | + Nouvelle tâche, Modifications, Corbeille, Filtres (recherche, étiquette, priorité, tri) | 1 / 1 (+1 par mode) |
| Fichiers (`#library/…`) | Fichiers / « Bibliothèque » | Arbre, 3 affichages, aperçu, panneau « Afficher » | + Nouveau (menu), recherche (+ dossier, regex), sélection (déplacer, zip, supprimer), visionneuse (« Demander ») (`app.html:293-341`) | 1 / 1 |
| Apps (`#apps[/id]`) | Apps | Liste / app ouverte | Ouvrir une app (créées depuis le chat) | 1 / 2 |
| Notifications (`#notifications`) | Notifications | — (journal) | Tout marquer lu, Effacer (`app.html:900-905`) | 1 / 1 |
| Mails (`#mail`) | Mails / « Mails à traiter » | Groupes à répondre / à faire / à lire | Vérifier maintenant, afficher traités (`app.html:416-421`) | 1 / 2 |
| Contacts (`#people`) | Contacts | Liste + fiche | Nouveau contact, recherche (`app.html:423-428`) | 1 / 2 |
| Pilotage (`#pilotage`) | Pilotage | Base de connaissance · Agents · Rôles · **Missions** (= Worksites) (`app.html:153-158`) ; Agents : Nouvelle session, Objectifs, Connecter une machine, Autonomie, Ce que je sais, Me notifier, Autorisations | Piloter agents, répondre aux questions, cycle de vie des rôles, directives | 1 (+1 onglet, +1 outil) / 1 |
| Automatisations (`#tasks`) | Automatisations | Routines · Missions (`app.html:370`) | Briefing du matin, Revue de la semaine, Veille et brouillon, liste des routines | 2 / 2 |
| Travaux (`#jobs`) | « Missions » | Routines · Missions (`app.html:438`) | Recherche, filtre espace, filtre état, directives + sous-agents | 3 / 3 |
| Mémoire (`#memory`) | Mémoire | Caractère et valeurs · Savoir-faire · Scripts · Condensé · Fichiers de mémoire (`MEM_SECTIONS` `app.js:5198`) ; recherche « dans vos échanges » | Réfléchir maintenant, éditer/supprimer | 2 / 2 |
| Réglages (`#settings/…`) | Réglages | 9 sections (`SET_SECTIONS` `app.js:3338`) : Essentiel, Modèle et budget (Modèles/Fournisseurs/Budget), Canaux, Comptes connectés, Autres assistants, Bibliothèque et mémoire, Apprentissage, Sécurité, Système ; puces internes (Assistant/Tâches/Apparence/App…) | Rechercher un réglage, Lancer les vérifications, Enregistrer | 2 (+1 section, +1 puce) = **jusqu'à 4** / 2-4 |
| Confidentialité (`#privacy[/masked]`) | Confidentialité | Page unique sans sous-navigation : Niveau, Espaces, Données masquées, Où vont vos données, Sécurité, Journal (`app.html:881-898`) | Changer niveau par espace, masquage, export CSV, registre RGPD | 2 / 2 |
| Activité (`#activity`) | « Activité et coûts » **et** « Utilisation » | — : budget, étalonnage factures, usage, par niveau/source, Vérifications périodiques, Problèmes de modèle, Appels d'outils (`app.html:906-930`) | Enregistrer une facture, Vérifier maintenant | 2 / 2 |

### 1.3 Doublons et chevauchements

| Thème | Endroits | Constat |
|---|---|---|
| « Ce qui est à faire » | Tâches (`#board`) vs Automatisations/Routines (`#tasks`) | Le hash `#tasks` ouvre **les routines**, pas les tâches ; la page doit s'en excuser (« Les choses à faire sont sur le tableau Tâches », `app.html:374`). |
| « Ce que l'assistant fait seul » | Travaux `#jobs` (directives + sous-agents, `app.js:1569`), Pilotage → Missions/Chantiers (mêmes directives, `pilotage.md` §2), Activité (vérifications périodiques, appels d'outils), barre `#dir-bar` du chat | Une même directive est visible à 2 endroits ; la barre du chat dit « Ouvrir la vue Activité » (`app.html:132`) mais ouvre `#jobs` (`app.js:1630`). |
| « Ce qui m'attend » | Validations en ligne dans le chat (`app.html:123`), Pilotage → Agents « À vous », Mails à traiter, Notifications (journal) | 4 boîtes de réception, 2 badges dans le rail (`notif-count`, `pilot-rail-badge`). |
| Coûts | Activité (dépenses) vs Réglages → Modèle et budget → Budget (plafonds) | Voir et régler le budget sont à deux endroits sans lien direct. |
| Mémoire / apprentissage | Page Mémoire vs Réglages → « Bibliothèque et mémoire » + « Apprentissage » vs Pilotage → Rôles (même registre `Skills` que Mémoire → Savoir-faire) | 3 entrées pour le même domaine. |
| Sécurité | Réglages → Sécurité vs Confidentialité → Sécurité | Deux rubriques homonymes. |
| Espaces | Sélecteur du rail, sélecteur du chat, select du tableau (`app.js:1956`, préférence propre + « Tous les espaces »), filtre « Tous les espaces » des Travaux, Confidentialité → Espaces | Le contexte « espace courant » n'est pas global. |
| Recherche | Conversation (`#chat-search`), Mémoire (échanges), Fichiers, Contacts, Tâches, Travaux, Réglages, Données masquées | 8 champs, aucune recherche globale alors que `/api/search` (`src/Web.php:267`), `/api/library/search` (`:580`) et `/api/messages/search` (`:213`) existent. |
| Identité | Marque (assistant), puce de compte (même identité, `app.js:7586`) | Deux contrôles pour la même personne. |

---

## 2. Problèmes

Gravité : **H** haute (bloque ou trompe), **M** moyenne (ralentit), **B** basse (finition).

| # | Problème | Preuve | Gravité |
|---|---|---|---|
| P1 | « Missions » désigne deux choses : les travaux en arrière-plan et les chantiers du directeur. | `fr.js:356` (« Background jobs » → « Missions ») et `fr.js:3224` (« Worksites » → « Missions ») ; `desktop-pilotage.png` (onglet Missions) et `desktop-jobs.png` (Missions). `pilotage.md` slice 6 prévoyait « Travaux en arrière-plan ». | H |
| P2 | Pas de boîte « à traiter » unique : validations, questions d'agents, mails et notifications sont séparés. | `app.html:123`, Pilotage « À vous » (`desktop-pilotage.png`), `#mail`, `#notifications` (journal seulement, `desktop-notifications.png`). | H |
| P3 | Pas de recherche globale ni de palette ⌘K ; les raccourcis clavier n'existent que par page (Fichiers `app.js:5965`). | Voir 1.3 « Recherche ». | H |
| P4 | Le travail autonome est éclaté entre Travaux, Pilotage, Activité et le chat ; libellés et liens incohérents. | `app.html:132` vs `app.js:1630` ; renvois croisés `app.html:281` / `:908`. | H |
| P5 | Les pages « système » (Mémoire, Confidentialité, Activité, Réglages) ne sont accessibles qu'à 2 clics, par 2 menus différents, sous 2 noms (« Utilisation » / « Activité et coûts »). | `app.js:7620-7624`, `app.html:64-65`, `fr.js:270/272`. ROADMAP U17. | M |
| P6 | La règle du rail est illisible : Apps entre Fichiers et Notifications ; « Plus » ne contient que 2 entrées sur desktop ; la classe `.secondary` décide de ce qui disparaît sur mobile. | `app.html:52-66`, `desktop-chat.png`. | M |
| P7 | Barre mobile à 6 éléments : « … » sans libellé, coupé au bord ; « Notifications » trop long ; aucune entrée active sur Réglages/Mémoire/Confidentialité. | `phone-chat.png`, `phone-settings.png`. | M |
| P8 | Le contexte d'espace n'est pas global : le tableau a son propre sélecteur et sa propre préférence, et peut afficher un autre espace que celui du rail. | `app.html:346`, `app.js:1956-1960`. | M |
| P9 | Le menu d'espace mélange navigation et configuration (niveau de modèle et compte IA de Général). | `app.js:432-434`. | M |
| P10 | Noms instables pour une même page : Fichiers / Bibliothèque, Mails / Mails à traiter, Contacts / People, Activité / Utilisation, Routines / Automatisations. | `desktop-library.png` (fil d'Ariane « Bibliothèque » sous l'entrée Fichiers) ; ROADMAP U17. | M |
| P11 | « + » dans l'en-tête du chat ouvre une capture rapide (tâche/note), pas une nouvelle conversation, et n'existe que sur le chat. | `app.html:107`, `app.js:8263`. | M |
| P12 | Six composants d'onglets différents : `.subtabs`, `.pilot-tabs`, `.seg` (tableau), `.mb-tabs`, `#set-chips`, `#mem-tabs`. | `app.html:153, 347, 370, 561, 536, 510` ; ROADMAP U30. | M |
| P13 | Gabarits de page incohérents : chat centré, Automatisations/Travaux/Notifications/Activité centrés et décalés, Réglages/Mémoire avec sous-navigation, Confidentialité en long défilement sans sous-navigation, Tâches pleine largeur. | `desktop-tasks.png`, `desktop-settings.png`, `desktop-privacy.png`, `desktop-board.png`. | M |
| P14 | Mémoire répartie sur trois endroits (page Mémoire, Réglages → Bibliothèque et mémoire, Réglages → Apprentissage) ; Sécurité répartie sur deux. | `SET_SECTIONS` `app.js:3338`, `app.html:893`. | M |
| P15 | Les en-têtes de page portent de longs paragraphes d'explication (5 lignes sur Travaux, chemin `talixio.env` sur Réglages) et des états vides en double (Travaux). | `desktop-jobs.png`, `desktop-settings.png`. | B |
| P16 | Deux boutons micro côte à côte, dont un emoji 🎙️. | `app.html:140-141`, `desktop-chat.png` ; ROADMAP U30-U36. | B |
| P17 | L'état du worker occupe le rail en permanence (2 lignes rouges), et apparaît aussi dans les vérifications des Réglages. | `app.html:79`, `desktop-settings.png`. | B |
| P18 | « Obtenir de l'aide » ouvre la racine de la bibliothèque, pas la FAQ ; « Activer les notifications » ouvre `#settings` et non la section Canaux. | `app.js:7630`, `app.html:106`. | B |
| P19 | Sur desktop, « Plus » s'allume pour 3 vues sans dire laquelle est ouverte. | `app.js:7529`. | B |
| P20 | Réglages : jusqu'à 4 niveaux (page → section → puce → onglet, par exemple Modèle et budget → Budget). | `app.html:561-565`. | M |

---

## 3. Architecture proposée

### 3.1 Principes

1. **Trois familles** dans la navigation : *Travailler* (contenus), *À traiter* (ce qui attend une décision), *Assistant* (configuration, mémoire, confidentialité, coûts).
2. **Un seul contexte** (assistant puis espace), placé en tête de la barre latérale et respecté par toutes les pages. Chaque page qui sait agréger propose un interrupteur local « Tous les espaces ».
3. **Un mot par concept** (corrige U17) : Discussion, Tâches, Fichiers, Contacts, Automatisations, Travaux, Chantiers, Utilisation.
4. **Chercher et créer depuis partout** : ⌘K et « + Nouveau » globaux.
5. **Rien ne disparaît** : chaque capacité garde sa vue, son chargeur et son hash, accessibles par la barre latérale, ⌘K ou une redirection.

### 3.2 Plan du site

```
[Contexte]  Assistant ▾  ›  Espace ▾            (un seul sélecteur, + ⌘K, + Nouveau)
Travailler
  Discussion            #chat[/slug]      (liste des espaces = conversations, non-lus)
  Tâches                #board            Aujourd'hui · Tableau · Liste · Semaine · Mois · Ordre global
  Fichiers              #library          (titre unique « Fichiers »)
  Contacts              #people
  Apps                  #apps             (masqué tant qu'aucune app n'existe ; reste dans ⌘K)
À traiter  (badge unique)  #inbox (nouveau), alias #notifications, #mail
  Tout · Validations · Questions des agents · Mails · Historique (= Notifications actuelles)
Automatiser
  Automatisations       #tasks            Programmées · Vérifications périodiques (déplacées depuis Activité)
  Travaux               #jobs             (FR : « Travaux en arrière-plan »)
  Pilotage              #pilotage         Agents · Chantiers · Rôles · Base de connaissance
Assistant  (pied de barre, un seul espace de travail « Réglages » avec sous-navigation)
  Réglages              #settings/…       Essentiel · Modèle · Canaux · Comptes · Autres assistants · Système
  Mémoire               #memory           + sections Réglages « Bibliothèque et mémoire » et « Apprentissage »
  Confidentialité       #privacy          Niveau · Espaces · Données masquées · Flux · Sécurité (fusion) · Journal
  Utilisation           #activity         Dépenses · Usage · Problèmes de modèle · Appels d'outils · Budget (plafonds)
Compte (menu de la puce) : Thème, Langue, Installer, Aide (FAQ), Se déconnecter
```

### 3.3 Ce qui fusionne, bouge ou se cache

| Changement | Avant | Après | Justification |
|---|---|---|---|
| Nouvelle boîte **À traiter** | Notifications, Mails, validations du chat, « À vous » de Pilotage | Une page à onglets, un seul badge ; les validations restent aussi dans le chat | P2 ; réutilise `api/notifications`, `api/mail`, `loadApprovals`, les questions du Conductor |
| **Renommage** des Missions | Travaux = « Missions », Chantiers = « Missions » | « Travaux » et « Chantiers » | P1 |
| **Vérifications périodiques** | Activité | Automatisations | Ce sont des tâches programmées |
| **Budget (plafonds)** | Réglages → Modèle et budget → Budget | Utilisation (voir et régler au même endroit) ; Réglages → Modèle garde un lien | P5, P20 |
| **Mémoire** | Page + 2 sections Réglages | Un groupe « Mémoire » : Caractère, Savoir-faire, Scripts, Condensé, Fichiers, Recherche, Apprentissage | P14 |
| **Sécurité** | Réglages + Confidentialité | Confidentialité → Sécurité (mot de passe, double validation, permissions) ; Réglages renvoie vers cette section | P14 |
| **Réglages, Mémoire, Confidentialité, Utilisation** | 4 pages, 3 gabarits | Un seul espace de travail « Assistant » avec sous-navigation à gauche ; chaque page garde son hash | P5, P13 |
| **Sélecteurs d'espace** | Rail + chat + tableau | Un seul sélecteur, en tête de barre ; filtre local « Tous les espaces » dans Tâches, Travaux, À traiter | P8 |
| **Niveau et compte IA de Général** | Menu d'espace | Dialogue « Modifier l'espace » (comme les autres espaces) | P9 |
| **Capture rapide** | « + » du chat | « + Nouveau » global : message, tâche, note, fichier, enregistrement, routine | P11 |
| **État du worker** | Ligne permanente dans le rail | Pastille sur la puce de compte ; détail dans Réglages → Système ; bandeau seulement en cas de panne | P17 |
| **Apps** | Toujours dans le rail | Visible dès qu'une app existe | P6 |
| **Pilotage** | Entrée principale, en mobile aussi | Groupe Automatiser ; dans « Plus » sur mobile ; son badge rejoint À traiter | P6, P7 |

### 3.4 Recherche globale et palette ⌘K

- **Déclencheurs** : ⌘K / Ctrl K, `/` hors champ de saisie, champ « Rechercher » en tête de barre, icône loupe dans la barre du haut sur mobile (plein écran).
- **Sections de résultats** (dans cet ordre, 5 par section, « Voir tout » vers la page) :
  1. **Aller à** : pages, onglets, sections de réglages (`SET_SECTIONS` + `SET_ALIAS`), espaces, assistants.
  2. **Actions** : Nouvelle tâche, Nouvelle note, Importer un fichier, Enregistrer une réunion, Nouvel espace, Thème, Langue, Lancer les vérifications.
  3. **Conversations et mémoire** : `/api/search`.
  4. **Fichiers** : `/api/library/search?mode=quick`.
  5. **Tâches, Contacts, Routines** : filtrage côté client des données déjà chargées, ou des listes existantes.
- La recherche dans la conversation (`#chat-search`) reste locale (⌘F dans le chat). Les champs de recherche des pages restent, mais comme **filtres** de la page.
- Aucune requête externe : on n'appelle que les routes existantes, et le niveau de confidentialité s'applique.

### 3.5 Desktop et mobile

| | Desktop (≥ 1024 px) | Tablette (761-1023 px) | Mobile (≤ 760 px) |
|---|---|---|---|
| Navigation principale | Barre latérale 248 px, groupée, repliable à 64 px | Barre en icônes (64 px), libellés en info-bulle | **Barre du bas à 5 éléments** : Discussion · Tâches · À traiter (badge) · Fichiers · Plus |
| Contexte | Tête de barre : Assistant › Espace | Idem en icône (pastille de couleur) | Titre de la barre du haut = espace, touche pour changer |
| Recherche | Champ + ⌘K | ⌘K | Loupe dans la barre du haut → palette plein écran |
| Création | « + Nouveau » sous le contexte | Icône « + » | Bouton « + » dans la barre du haut (ou bouton flottant sur Tâches et Fichiers) |
| Plus | — | — | Feuille : contexte (assistants, espaces), Contacts, Automatisations, Travaux, Pilotage, Apps, Mémoire, Confidentialité, Utilisation, Réglages, Installer, Se déconnecter |

Limite de la barre du bas : 5 éléments, libellés de 12 caractères au plus (« À traiter », « Fichiers »). L'onglet « Plus » s'allume quand la vue ouverte vient de sa feuille, et la feuille indique laquelle.

---

## 4. Coquille (layout shell)

### 4.1 Régions

```
┌──────────┬───────────────────────────────────────────┬──────────────┐
│ Barre    │ Barre du haut : titre · onglets · actions │              │
│ latérale ├───────────────────────────────────────────┤  Inspecteur  │
│          │                                           │  (droite,    │
│          │ Contenu                                    │  360 px,     │
│          │                                           │  facultatif) │
└──────────┴───────────────────────────────────────────┴──────────────┘
```

| Région | Contient | Ne contient pas |
|---|---|---|
| **Barre latérale** | Contexte (assistant › espace), Rechercher ⌘K, + Nouveau, groupes de navigation avec badges, puce de compte (avec pastille d'état du worker) | Réglages de modèle, état détaillé, boutons d'installation |
| **Barre du haut** (56 px, une ligne) | Titre de page (+ puce d'espace si la page est filtrée), **un seul composant d'onglets**, filtres repliables, action principale à droite (une seule en `.btn-primary`), menu ⋯ pour les actions secondaires | Paragraphes d'aide : ils vont dans une info-bulle « ? » ou dans l'état vide |
| **Contenu** | 3 gabarits : **Plein écran** (Discussion, Tâches), **Liste + détail** (Fichiers, Contacts, À traiter, Travaux, Pilotage → Agents), **Formulaire** à sous-navigation, 960 px max (Réglages, Mémoire, Confidentialité, Utilisation, Automatisations) | Largeurs ad hoc par page |
| **Inspecteur** | Détail de l'élément sélectionné : aperçu de fichier (remplace `#lib-prev` et la visionneuse latérale), fiche contact, fiche tâche (au lieu du dialogue `#card-dialog` sur desktop), détail d'agent ou de chantier, et sur la Discussion le **contexte de l'espace** (travaux en cours, à la place de `#dir-bar`, validations en attente, fichiers joints, niveau de confidentialité, modèle) | La navigation |
| **Couche globale** | Palette ⌘K, toasts, dialogues, bandeaux système (worker arrêté, aucun modèle, mise à jour) | — |

### 4.2 Discussion (première page refondue)

- Barre du haut : nom de l'espace (pastille de couleur), sous-titre modèle · canal, badge de confidentialité, ⌘F (recherche dans la conversation), bouton d'ouverture de l'inspecteur.
- Colonne de conversations (≥ 1280 px, 260 px, repliable) : liste des espaces avec non-lus. Elle remplace le menu déroulant d'espace dans le chat ; les archivés sont en bas.
- Compositeur : joindre, **un seul micro** (appui = dictée, appui long ou menu = note vocale / réunion), envoyer. Les validations restent au-dessus du compositeur.
- Inspecteur : travaux en cours, validations, fichiers de l'espace, réglages de l'espace.

### 4.3 Points de rupture (à poser en tokens dans `:root`)

| Token | Largeur | Effet |
|---|---|---|
| `--bp-sm` | ≤ 640 | Feuilles plein écran, formulaires sur une colonne |
| `--bp-md` | ≤ 760 | Barre du bas, barre du haut compacte, inspecteur en feuille plein écran |
| `--bp-lg` | 761-1279 | Barre latérale en icônes, inspecteur en surcouche à droite |
| `--bp-xl` | ≥ 1280 | Barre latérale dépliée, inspecteur ancré, colonne de conversations |
| `--bp-2xl` | ≥ 1600 | Contenu « formulaire » centré à 960 px, listes plafonnées à 1400 px |

Ces 5 tokens remplacent les seuils dispersés d'aujourd'hui : 460, 520, 560, 600, 640, 760, 900, 1100 (repli JS) et 1280/1600 (`app.css`).

---

## 5. Ordre de refonte

Complexité selon le volume d'interface dans `app.js` + `app.html` : **S** < 250 lignes, **M** 250-700, **L** > 700.

| # | Page / chantier | Contenu | Code actuel (approx.) | Complexité |
|---|---|---|---|---|
| 0 | **Fondations** | Tokens de points de rupture, composant d'onglets unique, en-tête de page, gabarits Liste+détail et Formulaire, inspecteur | CSS + petits helpers | M |
| 1 | **Coquille** | Barre latérale groupée, contexte unique, barre du bas à 5, feuille Plus, menu compte allégé, alias de `route()` | `app.html:38-90`, `app.js:359-480`, `7516-7710`, `8087-8100` (~450) | M |
| 2 | **Palette ⌘K** | Navigation, actions, recherche fédérée | nouveau, branché sur les routes existantes | M |
| 3 | **Discussion** | Colonne de conversations, barre du haut, compositeur, inspecteur de contexte | `app.js:1-358`, `989-1430`, `1621-1632`, `7707-7780` (~900) + `app.html:93-145` | L |
| 4 | **À traiter** | Nouvelle page : Notifications + Mails + validations + questions d'agents | Notifications `app.js:8175-8245` (~70), Mails `6234-6277` (~45), validations `1201-1227` | M |
| 5 | **Tâches** | Barre du haut à onglets, filtre d'espace global, fiche dans l'inspecteur | `app.js:1931-3126` (~1200) + dialogues | L |
| 6 | **Fichiers** | Barre d'outils, aperçu dans l'inspecteur, titre unique | `app.js:5269-6234`, `7866-8086` (~1200) | L |
| 7 | **Espace Assistant : Réglages** | Sous-navigation commune, réduction à 2 niveaux, déplacement Sécurité/Budget | `app.js:3126-5081` (~1950) + `app.html:521-880` | L |
| 8 | **Assistant : Confidentialité** | Sous-navigation par section, Sécurité fusionnée | `app.js:642-962` (~320) | M |
| 9 | **Assistant : Mémoire** | Absorbe Bibliothèque et mémoire + Apprentissage | `app.js:5081-5269` (~190) + sections Réglages | M |
| 10 | **Assistant : Utilisation** | Dépenses + Budget ; Vérifications périodiques sorties | `app.js:6320-6420` (~100) + `app.html:906-930` | S |
| 11 | **Automatisations + Travaux** | Renommage, Vérifications périodiques, en-têtes courts, un seul état vide | `app.js:1430-1764` (~330) | M |
| 12 | **Pilotage** | Onglets unifiés, Chantiers renommés, détail dans l'inspecteur, badge vers À traiter | `app.js:6631-7516` (~885) + `app.html:148-292` | L |
| 13 | **Contacts** | Gabarit Liste+détail | `app.js:6277-6320` (~45) | S |
| 14 | **Apps** | Grille, app ouverte en plein écran | `app.js:6420-6631` (~210) | S |
| 15 | **Connexion** | Habillage | `app.html:22-36` | S |

Chaque livraison met à jour la FAQ concernée dans les deux langues (`docs/faq/English`, `docs/faq/Français`), comme le demande CLAUDE.md, puisque la navigation change ce que voit l'utilisateur.
