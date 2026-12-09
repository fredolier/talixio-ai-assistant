# Audit UX/UI de Talixio (1.72.26)

Préparé pour la refonte « pro, très belle, vendable ». Base : les captures de `current/` (bureau 1440×900, iPhone 14,
chat sombre), celles de `../screens-1.69.0/`, `web/public/app.{html,js,css}` et la FAQ (`docs/faq/Français`).
Les API et les pages restent. Seules leur disposition et leur présentation changent.

Notation des captures : `D-xxx` = `current/desktop-xxx.png`, `P-xxx` = `current/phone-xxx.png`.
Attention aux noms : `D-tasks` montre les **Routines/Automatisations** (route `#tasks`) et `D-board` les **Tâches**.
Cette confusion se retrouve dans le produit (voir §1.4).

---

## 0. En une phrase

Les fonctions sont riches et fiables, mais l'interface ressemble à un **outil d'admin** plutôt qu'à un produit. Chaque
page s'explique dans un paragraphe au lieu de se montrer. Il y a cinq styles d'onglets, des `<select>` natifs, une
couleur d'accent posée sur tout, des titres en serif système, et le mobile déborde. Le chat, cœur du produit, est le
moins travaillé.

---

## 1. Les 5 parcours clés

### 1.1 Demander quelque chose à l'assistant et agir sur la réponse

| | |
|---|---|
| **Étapes actuelles** | Chat → taper (ou 📎 / micro / 🎙️) → Entrée → points de chargement, puis texte en flux → la réponse arrive dans une carte bordée → lire les puces de métadonnées → pour agir (créer une tâche, ranger un fichier, envoyer un mail) : le redemander par écrit. |
| **Frictions** | 1. Sur téléphone, le **bouton Envoyer sort de l'écran** (`P-chat`, bord droit coupé). 2. Trois icônes à gauche du champ (📎, micro, emoji 🎙️) prennent 40 % de la largeur sur mobile. L'emoji 🎙️ jure à côté des icônes au trait (`D-chat`, `P-chat`). 3. Aucune action sur une réponse à part copier, régénérer et modifier, cachées au survol : pas de « Créer une tâche », « Enregistrer dans Fichiers » ou « Envoyer par mail ». 4. Chaque réponse porte deux puces vertes, « Resté sur le serveur » et « 1 en local », avec la même icône. Elles disent deux fois la même chose, d'une voix forte (`D-chat`). 5. L'en-tête affiche « standard · Web », du jargon (palier du modèle, canal). 6. Pendant le flux, seule une ligne d'« activité » décrit les outils utilisés. Il n'y a pas d'étapes repliables façon « Réflexion / Recherche web / 3 sources ». |
| **Cible** | Un composer unique façon Claude/ChatGPT : un champ multi-ligne arrondi, avec **+** (fichier, enregistrement, dictée dans un menu) et Envoyer/Arrêter *dans* le champ. Les réponses sans carte (texte sur le fond, largeur de lecture ~68 ch). Une barre d'actions discrète sous chaque réponse : copier, régénérer, 👍/👎, **Faire…** (créer une tâche, ranger, envoyer). Les étapes d'outils sont repliées en une ligne (« A cherché sur le web · 3 sources ▸ »). La confidentialité tient en une icône bouclier dans la barre d'actions, avec le détail dans un popover. |

### 1.2 Valider ce que l'assistant veut faire (approbations)

| | |
|---|---|
| **Étapes actuelles** | Notification (téléphone ou app) → ouvrir la conversation → la pile `#approvals` apparaît **entre le fil et le composer** (bordure orange, label en capitales « NEEDS YOUR APPROVAL · #42 ») → Refuser / Toujours autoriser… / Approuver → toast. |
| **Frictions** | 1. La validation est hors du fil : on ne voit pas *quelle* phrase l'a déclenchée, et la pile monte jusqu'à 45 vh et pousse le composer. 2. Les arguments s'affichent en JSON brut (`<details>` « Afficher le détail »). 3. Trois boutons de même taille, et « Toujours autoriser » au milieu, entre Refuser et Approuver : risque de mauvais clic. 4. Aucune vue globale « en attente de moi » : le badge Pilotage, les notifications et la colonne « À VOUS » de Pilotage (`D-pilotage`) sont trois portes différentes. 5. Rien n'indique combien de temps une demande attend, ni ce qui arrive si on ne répond pas. |
| **Cible** | La **carte d'action dans le fil**, à l'endroit de la demande : verbe + objet en titre (« Envoyer un e-mail à Paul »), aperçu lisible (destinataire, objet, corps rendu), puis *Approuver* (primaire) et *Refuser*, et « Toujours autoriser » dans un menu ⋯. Une **boîte de réception unique « À valider »** (notifications + agents + routines), avec un compteur dans la barre latérale et un raccourci clavier. Sur mobile, une feuille du bas. |

### 1.3 Retrouver un fichier ou une information

| | |
|---|---|
| **Étapes actuelles** | Trois recherches séparées : Fichiers (champ + bouton loupe, `D-library`), loupe du chat (recherche dans la conversation de l'espace), Mémoire (« Rechercher dans vos échanges… », `D-memory`). Plus Contacts et Réglages, qui ont chacun leur champ. Ou bien demander au chat. |
| **Frictions** | 1. Il faut savoir *où* chercher avant de chercher. 2. Dans Fichiers, deux loupes côte à côte (icône + bouton) et dix contrôles dans la barre d'outils (`D-library`). 3. Pied de tableau avec trois textes qui ne vont pas ensemble, dont un tronqué : « Tout est consulta… » (`D-library`). 4. Sur mobile, la liste et le bouton **+** débordent à droite (`P-library`). 5. Aucun raccourci clavier global. |
| **Cible** | Une **palette de commandes ⌘K** : chercher partout (messages, fichiers, tâches, contacts, réglages), aller à une page, lancer une action (« Nouvelle tâche », « Nouvel espace »), avec des résultats groupés par type, puis une seconde passe « par le sens » (la sémantique existe déjà côté API). Fichiers garde son explorateur, avec une barre d'outils réduite à : fil d'Ariane · recherche · vue · **Nouveau**. |

### 1.4 Gérer ses tâches

| | |
|---|---|
| **Étapes actuelles** | Tâches → choisir l'espace (select natif) → choisir une vue parmi 6 (Aujourd'hui, Tableau, Liste, Semaine, Mois, Ordre global) → filtres (recherche, # étiquette, priorité, ordre) → « + Nouvelle tâche » ou « + Ajouter une tâche » dans une colonne. |
| **Frictions** | 1. **Nommage** : le menu « Tâches » ouvre le tableau, mais la route `#tasks` mène aux *Routines/Automatisations* (dans « Plus »), dont l'intro renvoie vers « Tâches » (`D-tasks`). Les Missions existent à la fois sous Routines (`D-jobs`) et dans Pilotage. 2. En-tête sur deux lignes avec 12 contrôles (`D-board`). Le select d'espace double le sélecteur d'espace de la barre latérale. 3. Tableau vide : 5 colonnes qui disent « Rien ici », plus un paragraphe d'aide au-dessus. 4. « Bloquée » est en rouge même vide. 5. Mobile : les 6 vues passent sur 2 rangées, les 4 boutons sur une 3e, et le tableau ne commence qu'à mi-écran (`P-board`). |
| **Cible** | Une barre unique : titre · onglets de vue (3 visibles + « Plus ») · filtres dans un popover « Filtrer » avec des puces actives · **Nouvelle tâche**. Capture rapide en ligne (« Appeler Alex demain 9h #ventes ») en haut de chaque vue. Un panneau latéral de détail plutôt qu'une boîte de dialogue. Sur mobile, la vue Aujourd'hui par défaut, une liste, et un FAB. Renommer : **Tâches** (à faire), **Automatisations** (routines + missions), et Pilotage pour les agents. |

### 1.5 Voir ce qu'ont fait les agents et les routines

| | |
|---|---|
| **Étapes actuelles** | Au choix : Notifications (liste), Plus → Automatisations → Missions, Pilotage → Agents / Rôles / Missions, Plus → Activité (coûts). Chaque page commence par 2 à 5 lignes d'explication. |
| **Frictions** | 1. **Quatre endroits** pour une seule question : « qu'est-ce qui s'est passé pendant mon absence ? ». 2. Missions vide : **deux états vides empilés** qui disent la même chose (« 🎬 Aucune mission… » puis « Pas encore de missions… », `D-jobs`). 3. Pilotage : 4 onglets pilules, 6 boutons pilules, 2 selects natifs dont un tronqué (« L'assistant apprend de vo », `D-pilotage`), et un panneau d'installation verbeux ouvert par défaut. 4. Activité : des montants en **$**, un graphique vide de 30 jours, et une ligne finale **non traduite** (« No backup yet (the worker makes one every night). Skills: 1… », `D-activity`). 5. Le statut « Processus d'arrière-plan arrêté » (point rouge) reste en permanence dans la navigation, sans action possible. |
| **Cible** | Une page **Accueil / Aujourd'hui** (ou le haut de Notifications) : « À valider » (n), « Terminé depuis votre dernière visite » (routines, missions, agents) sous forme de cartes compactes avec résultat et lien, puis « Planifié ensuite ». Activité devient un onglet *Usage* des Réglages. L'état du worker devient une bannière seulement quand il y a un problème, avec une action (« Relancer » ou « Voir comment »). |

---

## 2. Audit par page

### 2.1 Chat (en profondeur)

| Zone | Constat (capture) | Recommandation |
|---|---|---|
| **En-tête** | Le nom de l'assistant est en serif gras, la ligne secondaire « standard · Web » est du jargon. Un chevron isolé à 40 px du titre. À droite : bouclier dans un cercle, bouton pilule « Activer les notifications » permanent, **+** et loupe, sans libellé ni info-bulle visible (`D-chat`). Bordure basse sur toute la largeur alors que le contenu est centré sur 760 px. | Titre = nom de la conversation ou de l'espace en sans-serif 600, avec un menu (renommer, exporter, confidentialité). « Activer les notifications » passe dans une bannière ponctuelle, ou dans Réglages après un premier refus. Icônes à 32 px avec info-bulles. Pas de bordure : une ombre seulement au défilement. |
| **Liste des conversations** | Il n'y en a pas : un fil continu par espace. **+** démarre une nouvelle conversation, mais l'historique n'est pas navigable. | Une section « Récents » dans la barre latérale, sous l'espace (comme Claude/ChatGPT), même s'il s'agit de segments d'un fil unique côté API. |
| **Bulles utilisateur** | Pilule teal pleine, texte blanc, coin bas-droit 5 px (`D-chat`). En sombre : teal fluo `#3dc9a7` sur texte foncé, très saturé (`D-chat-dark`). | Une bulle neutre (`--surface-2`, texte encre), à 70 % de largeur maximum. L'accent est réservé aux actions. |
| **Réponses** | Carte blanche bordée de 1 px, 88 % de largeur, radius 12 avec un coin à 5 px. L'ensemble ressemble à un formulaire plutôt qu'à du texte (`D-chat`). | Pas de conteneur : texte sur le fond, avatar/marque 24 px à gauche, interligne 1,6, `--fs-4` 16 px. Les tableaux et le code gardent leur carte (déjà en largeur étendue, 1.62.0). |
| **Métadonnées** | L'heure (« dim. 07:46 ») apparaît sous **chaque** message. Deux puces vertes de même icône. Sur téléphone, l'heure passe sur deux lignes et les puces aussi (`P-chat`). Les actions (copier, régénérer, modifier) sont visibles en permanence sur mobile et étalées sur toute la largeur. | L'heure seulement au survol, plus un séparateur de jour (« Aujourd'hui »). Une icône bouclier unique, colorée seulement si quelque chose est sorti. Les actions dans une rangée d'icônes 28 px alignée à gauche sous la réponse. |
| **Composer** | Trois icônes hors du champ, dont un emoji 🎙️. Le champ a une bordure accent au repos (focus permanent, `D-chat`) et le bouton Envoyer carré est séparé du champ. Sur iPhone, **le bouton Envoyer dépasse de l'écran** (`P-chat`). | Un conteneur unique, radius 20, ombre légère. Dedans : textarea, puis une rangée [+] [sélecteur de modèle ou d'effort] … [micro] [Envoyer]. Envoyer est rond, désactivé tant que le champ est vide, et devient ■ Arrêter. Largeur `min(100%, 760px)` avec `padding-inline: env(safe-area-inset-*)`. |
| **État vide** | Marque, « Hi, I'm … », un paragraphe, et des suggestions en boutons (`app.js:262`). Aucune capture actuelle ne le montre : à capturer. | Un salut centré (« Bonjour Fred »), le composer **au centre** de l'écran avec 4 cartes de suggestions (icône + titre + une ligne) liées aux connecteurs actifs (« Résumer mes mails », « Ma journée »). |
| **Approbations** | Pile au-dessus du composer, bordure `--warn`, label en capitales, JSON brut (voir §1.2). | Carte d'action dans le fil. Le composer est grisé avec « En attente de votre validation » tant qu'une demande bloque. |
| **Flux (streaming)** | Points `typing`, puis le texte s'ajoute avec un curseur. Les outils apparaissent sur une ligne d'activité. La file d'attente (`outbox`) est une boîte en pointillés au-dessus du champ. | Shimmer « Réflexion… » sur le libellé de l'étape en cours. Étapes repliables. File d'attente sous forme de puces compactes *dans* le composer. |
| **Pièces jointes** | `.fchip` rectangulaires avec seulement le nom et « · uploading… ». Pas de vignette ni de progression. Glisser-déposer : un contour en pointillés sur le composer. | Des tuiles de 56 px (vignette image ou icône du type, nom tronqué, taille), avec un anneau de progression et un ✕ au survol. Une zone de dépôt plein écran avec un voile. |
| **Enregistreur** | Une bande `accent-soft` sur toute la largeur avec trois boutons de styles différents. | Le composer devient un enregistreur (onde, minuteur, Annuler / Note vocale / Résumer la réunion), comme dans iMessage. |
| **Bandeau directeur** | `#dir-bar` « 🎬 n directives · … Ouvrir ▸ » : emoji et flèche texte. | Une puce d'état discrète dans l'en-tête (icône agents + nombre), qui ouvre un panneau latéral. |
| **Mobile** | En-tête de 120 px à cause du titre serif (`P-chat`). La barre d'onglets du bas est surélevée, avec une **bande grise vide dessous** (à vérifier : `100vh` au lieu de `100dvh`, ou safe area, sur `P-board`, `P-library`, `P-notifications`, `P-settings`). | En-tête de 52 px (☰ · titre · ⋯). `100dvh` + `env(safe-area-inset-bottom)`. La barre d'onglets se masque quand le clavier est ouvert. |
| **Sombre** | Correct dans l'ensemble (`D-chat-dark`), mais l'accent menthe est trop lumineux sur les bulles et le bouton, et les puces de métadonnées sont plus visibles que le texte. | Accent sombre désaturé (~`#2fb394`) réservé aux boutons primaires. Surfaces élevées avec +4 % de luminosité, pas de bordure. |

### 2.2 Autres pages

| Page | Hiérarchie / densité | Cohérence / contrôles | État vide | Priorité |
|---|---|---|---|---|
| **Tâches** (`D-board`, `P-board`) | 12 contrôles sur 2 lignes. Le titre serif est collé au select d'espace. | Contrôle segmenté (fond `accent-soft`), selects natifs, champ « # Étiquette » séparé. Boutons « Modifications » et « Corbeille » en pilules au même niveau que l'action primaire. | Paragraphe + 5 × « Rien ici » + « Ajouter une tâche » en pointillés. | Haute |
| **Automatisations / Routines** (`D-tasks`) | Onglets pilules *au-dessus* du titre de page. L'intro fait 4 lignes avec des exemples en italique. | Champs heure natifs (« 07:30 AM » en format US dans une UI française), select natif « jours de semaine », bouton « Configurer » en pilule teal plus petit que les champs. | Des cartes d'exemple + une boîte pointillée en bas, peu lisibles. | Haute |
| **Missions** (`D-jobs`) | Intro de 5 lignes avec des montants en $. | Recherche + 2 selects natifs. | **Deux états vides redondants**, dont un avec 🎬. | Haute |
| **Fichiers** (`D-library`, `P-library`) | La page la plus « pro » : arbre + tableau. | Barre de 10 contrôles, double loupe, case à cocher native dans l'en-tête, pied de page tronqué. Mobile : débordement à droite, bouton + rogné. | Aucun pour un dossier vide (« 0 fichiers » en colonne Taille). | Moyenne |
| **Apps** (`D-apps`) | Titre, intro, puis un paragraphe centré flottant au milieu, sans conteneur. | Puces d'exemple avec emojis 📈 ✅. Deux tailles de boutons pilules sur deux lignes. Section « Depuis le catalogue » qui explique pourquoi elle est vide. | Texte seul, aucune illustration ni aperçu d'app. | Moyenne |
| **Notifications** (`D-notifications`, `P-notifications`) | « Aucune notification » perdu au milieu de 700 px vides. | « Tout marquer comme lu » affiché alors qu'il n'y a rien. Sur mobile, ce bouton déborde à droite. | Pas d'icône ni de lien vers les réglages de canaux. | Haute (c'est le futur hub, §1.5) |
| **Mails** (`D-mail`) | Correct mais vide. | Bouton pilule + case native « afficher les traités ». | Un chemin textuel « Réglages → Comptes connectés → … » au lieu d'un **bouton « Connecter ma boîte mail »**. | Moyenne |
| **Contacts** (`D-people`) | Le bouton « Nouveau contact » est placé *sous* le titre, à gauche, avant la recherche. | Recherche pleine largeur, l'état vide fait une demi-largeur : grille cassée. | Texte seul, centré dans une carte. | Basse |
| **Pilotage** (`D-pilotage`) | La page la plus dense : intro, 4 onglets, sous-titre, 6 boutons, 2 selects, puis un split « À VOUS / AU TRAVAIL / AU CALME » sur fond gris. Le panneau « Connecter une machine » est ouvert d'emblée, avec 3 cases à cocher à longues phrases. | « Base de connaissance · General » non traduit. Select tronqué. Les boutons de bascule (« Connecter une machine » actif) ressemblent aux onglets. | « Rien ne vous attend. / Rien ici. » × 3. | Haute |
| **Mémoire** (`D-memory`) | Navigation à gauche + contenu, comme Réglages : bon modèle. L'intro de section fait 4 lignes. | Recherche en pilule dans l'en-tête (≠ recherche rectangulaire ailleurs). | « Pas encore de portrait… » dans une carte. Correct. | Basse |
| **Confidentialité** (`D-privacy`) | Jauge de niveau à 3 segments + « Niveau : Local » en serif gras dans une carte sans-serif. | **26 boutons A–Z** pour filtrer, selects natifs minuscules (« Tous les types », « Plus récentes d'abord »), case native « Activé » au lieu d'un interrupteur. Six statistiques « 0 » sur une rangée. | Tout est à 0 et affiché quand même. | Moyenne |
| **Réglages** (`D-settings`, `P-settings`) | Bon schéma (alerte en tête, nav à gauche, sous-onglets, formulaire). L'intro cite `/etc/talixio/talixio.env`. | Sous-onglets en pilule **noire** (le seul endroit avec ce style). Les champs à fond `--sunk` gris **ont l'air désactivés**. Select natif pleine largeur. Mobile : catégories en défilement horizontal coupé sans indice, sous-onglets sur 2 lignes, titre rogné en haut. | - | Haute (crédibilité) |
| **Activité** (`D-activity`) | Bonne structure de tableau de bord (KPI → graphique → tableaux). | En-têtes de tableau en capitales, montants en $, ligne finale en anglais. Les cartes KPI ont des largeurs différentes (2 larges + 4 étroites qui ne remplissent pas la rangée). | Graphique plat sur 30 jours au lieu d'un état « pas encore de données ». | Moyenne |
| **Barre latérale** (toutes) | 9 entrées + Plus. Memory, Privacy et Settings sont dans le menu du compte sur ordinateur mais dans Plus sur mobile. Aucune entrée active sur Mémoire, Confidentialité ou Réglages (`D-memory`, `D-privacy`). Le pied mélange état système et compte ; la version s'affiche sous le nom de l'utilisateur. | Sélecteur d'espace avec chevron, séparateur, puis la liste. Actif = `accent-soft` + gras. | - | Haute |

**Largeur et alignement des pages** : le contenu commence à x=236 (Tâches), 270 (Contacts, Pilotage, Confidentialité,
Fichiers), 290 (Mémoire, Réglages), 400 (Routines, Apps, Activité, Notifications, Mails) et 450 (Chat), avec cinq
largeurs maximales différentes. Le titre est à y=41, 46 ou 50 selon la page. Les intros sont limitées à ~620 px alors
que le contenu fait 860 à 1120 px : le bord droit est irrégulier sur chaque page.

---

## 3. Pourquoi ça ne fait pas « pro » aujourd'hui

1. **Typographie** : `h1/h2` sont en serif système (`--serif`: Iowan/Charter/Palatino → **Georgia/Times** sur Linux et
   Windows). Le rendu est daté et irrégulier (« Talixio » de l'en-tête, titres de page), et il cohabite avec une pile
   système sans-serif. Il n'y a pas de police de marque. L'échelle `--fs-1…5` (11,5 / 13,3 / 14,7 / 16 / 23 px) n'a
   pas de palier entre 16 et 23 px, d'où **~20 tailles en dur** (`1.6rem`, `1.3rem`, `1.25rem`, `1.2rem`, `1.15rem`,
   `.92em`…). Le corps de texte est à 15 px alors que les champs sont à 16 px.
2. **Rythme d'espacement** : les tokens `--sp-1…6` (4–24 px) s'arrêtent à 24 px, si bien que les sections sont
   séparées par des marges improvisées (`28px`, `14px`, `10px` en dur). Il manque `--sp-8/10/12` (32/40/48) pour
   l'aération entre blocs, qui fait l'effet « premium ».
3. **Palette** : 74 hex distincts dans `app.css`. Le fond `#f2f5f4` est **vert-gris** partout : l'app paraît teintée, pas
   neutre. L'accent teal sert à tout (actif de nav, bulles utilisateur, puces de métadonnées, liens, jauges, boutons
   primaires, sous-onglets), donc il ne signale plus rien. En sombre, l'accent `#3dc9a7` est fluo.
4. **Surfaces** : tout est délimité par des **bordures 1 px `--line`** (cartes, bulles, champs, tableaux, pilules) et
   les ombres sont quasi absentes (34 `box-shadow`, surtout des anneaux de focus). Il n'y a pas d'élévation : la page
   est un quadrillage de rectangles, sans premier plan.
5. **Champs** : un fond `--sunk` gris + une bordure donnent l'air **désactivé** (`D-settings`, `D-tasks`). On compte
   ~60 `<select>` natifs, des `input[type=time]` natifs au format US, des cases à cocher natives au lieu
   d'interrupteurs, et des `<details>` avec le triangle par défaut.
6. **Pilules partout** : `--r-pill` sert aux boutons secondaires, aux onglets, aux puces, aux recherches et aux badges.
   À côté, les boutons « normaux » ont un radius de 12, les cartes 12 et les champs 12. Le résultat est un mélange
   pilule/rectangle sans règle. Le pattern d'onglets est implémenté **au moins 5 fois** : pilules teal (Routines),
   pilules blanches avec compteur (Pilotage), pilule noire (Réglages), contrôle segmenté (Tâches), liste latérale
   (Réglages, Mémoire).
7. **Icônes** : un jeu au trait maison de 20 px (trait 1,8) correct, mais mélangé à des **emojis** (🎙️ dans le
   composer, 🎬, 📈, ✅) et à des glyphes texte (▸, ×, ✎, ✕, →). Les tailles varient (15, 18, 20 px) et les cercles
   autour des icônes ne sont pas homogènes (bouclier encerclé, + nu).
8. **Hiérarchie par le texte** : chaque page commence par 2 à 5 lignes de mode d'emploi, avec des exemples entre
   guillemets italiques. Les produits de référence montrent un état vide illustré et une action. Ici, le texte gris
   occupe le premier écran.
9. **Boutons** : quatre tailles visibles (36, 28, pilules small, icône 40). L'action primaire n'est pas toujours
   distincte : « Configurer » teal small à côté de champs de 40 px. Plusieurs boutons secondaires sont au même niveau
   visuel que le primaire (« Modifications », « Corbeille »).
10. **Mobile** : des débordements horizontaux (Envoyer, +, « Tout marquer comme lu », catégories de Réglages), des
    titres rognés, une barre d'onglets mal calée et des contrôles qui se replient sur 2 ou 3 lignes. On voit un
    bureau rétréci, pas une app native.
11. **Langue** : chaînes anglaises qui fuient (« General », la ligne d'Activité, les heures « AM/PM »), montants en $,
    jargon technique (`standard · Web`, `install-stack.sh`, chemins `/etc/...`) dans des pages destinées à
    l'utilisateur final.

---

## 4. Principes de la refonte

1. **Le contenu d'abord, le chrome ensuite.** Pas de carte autour d'une réponse, pas de bordure si l'espacement
   suffit. L'élévation (ombre douce) est réservée à ce qui flotte : menus, dialogues, composer.
2. **Un seul accent, pour l'action.** Le teal sert au bouton primaire, au focus et à la sélection. Tout le reste est
   en neutres. Le fond neutre est vraiment gris (`#fafafa` / `#0b0b0c`), pas vert.
3. **Une police, une échelle.** Une sans-serif de marque embarquée (Inter ou Geist, auto-hébergée pour rester hors
   ligne), sans serif système. Échelle 12/13/14/16/20/24/32, 3 graisses (400/500/600), interlignes fixés par palier.
4. **Rythme de 4 px, respiration de 32+ px.** Ajouter `--sp-8/10/12`. 24 px dans un bloc, 32 à 48 px entre deux blocs.
5. **Un composant par besoin.** Un seul pattern d'onglets, un seul select stylé, un seul bouton (3 variantes ×
   2 tailles). Aucun contrôle natif visible sauf les champs texte.
6. **Une page = un gabarit.** En-tête de page fixe (titre 24 px, une ligne de description au maximum, actions à
   droite), puis contenu à la même largeur et au même alignement partout (`--page-max: 1040px`, ou plein écran pour
   les vues de travail).
7. **Montrer, ne pas expliquer.** Les intros deviennent un « ? » ou un lien vers la FAQ. Les états vides suivent tous
   le même schéma : icône, titre court, une phrase, **un bouton**, et un exemple de prompt cliquable qui ouvre le chat.
8. **Chaque réponse est actionnable.** Ce que propose l'assistant (tâche, mail, fichier, événement) apparaît sous
   forme de carte avec un bouton, pas comme une phrase à recopier dans une autre page.
9. **Un endroit pour « ce qui m'attend ».** Les validations, les résultats d'agents et de routines et les
   notifications convergent dans une boîte de réception. Partout ailleurs, seulement un badge.
10. **La confiance en silence.** Les signaux de confidentialité restent présents mais calmes : une icône, avec une
    couleur seulement en cas d'écart. Les alertes système n'apparaissent que si elles demandent une action.
11. **Clavier et vitesse.** ⌘K partout, raccourcis affichés dans les info-bulles, transitions de 120 à 180 ms, des
    skeletons plutôt que des pages vides au chargement.
12. **Mobile natif, pas rétréci.** `100dvh`, safe areas, cibles de 44 px, feuilles du bas plutôt que des dialogues,
    aucun défilement horizontal non voulu, barre d'onglets à 4 entrées + « Plus ».

---

## 5. Composants du design system

| Composant | Variantes | Utilisé aujourd'hui (et à remplacer) |
|---|---|---|
| **Button** | primary · secondary · ghost · danger · icon ; tailles sm 28 / md 36 (/ lg 44 mobile) ; état loading | `.btn`, `.btn-primary`, `.btn-quiet`, `.btn.small`, `.btn.icon`, `.link`, pilules ad hoc (« Configurer », « Vérifier maintenant », « Nouveau contact ») |
| **Icon** | jeu unique de 16/20 px au trait de 1,5, de type Lucide | SVG inline + emojis 🎙️ 🎬 📈 ✅ + glyphes ▸ × ✎ ✕ |
| **Input / Textarea** | défaut · erreur · avec icône · avec suffixe | `input, textarea` sur fond `--sunk` (aspect désactivé) dans Réglages, Routines, recherches |
| **Search field** | inline · dans l'en-tête | Fichiers (double loupe), Tâches, Missions, Contacts, Mémoire (pilule), Réglages (pilule) |
| **Select / Combobox** | simple · recherche · multi | ~60 `<select>` natifs : espace (Tâches), priorité, ordre, espaces/statut (Missions), « Me notifier », « Autorisations » (Pilotage), types/tri (Confidentialité), langue (Réglages) |
| **Time / Date picker** | heure 24 h · date · récurrence | `input[type=time]` natif « 07:30 AM » (Routines), échéances (Tâches) |
| **Checkbox / Switch / Radio** | switch pour les réglages, checkbox pour les sélections | Cases natives : « Activé » (masquage), « afficher les traités » (Mails), options de Pilotage, en-tête du tableau Fichiers |
| **Tabs** | underline (pages) · segmented (vues) | 5 styles : `.ptab` (Pilotage), pilules Routines/Missions, sous-onglets noirs (Réglages), segmentés (Tâches), vue Fichiers |
| **Sidebar nav / Nav list** | barre latérale de l'app · nav de section | `.rail`, navs gauches de Réglages et Mémoire, arbre de Fichiers |
| **Tab bar (mobile)** | 4 + Plus, badge | Barre du bas actuelle (6 entrées, bande vide dessous) |
| **Dropdown menu** | actions · sélection · sous-menus | `.space-menu`, `.account-menu`, `.more-menu`, `.assistant-menu`, ⋮ de Fichiers |
| **Popover** | info · filtres · confidentialité d'une réponse | Puces « Resté sur le serveur » (détail), filtres des Tâches, `<details>` d'Activité |
| **Dialog** | confirmation · formulaire · plein écran mobile | 12 `<dialog>` (espaces, tâches, import…) |
| **Sheet / Side panel** | droite (détail) · bas (mobile) | Panneau « Connecter une machine » (Pilotage), détail d'une personne, aperçu de fichier (`.viewer`), menu Plus mobile |
| **Toast** | succès · erreur · avec action (Annuler) | `#toast` texte seul, 3,5 s, sans action ni icône |
| **Banner / Alert** | info · avertissement · erreur, avec action | « 2 points à vérifier » (Réglages), « Processus d'arrière-plan arrêté » (barre latérale), « Activer les notifications » |
| **Badge / Chip / Tag** | statut · compteur · étiquette · filtre amovible | `.chip`, puces de confidentialité, `#tag`, `.rail-badge`, `.ptab-n`, priorités P1–P5, « Interne » (Confidentialité) |
| **Avatar** | utilisateur · assistant · contact · agent | Carré « T » du compte, marque `.mark`, rien sur les messages ni les contacts |
| **Card** | simple · interactive · KPI | Routines, Activité (KPI), Missions, Contacts, cartes du tableau de Tâches |
| **Table / Data grid** | triable · sélection · densité · responsive | Fichiers, Liste des tâches, Activité, `.mcp-table`, données masquées (Confidentialité) |
| **Kanban column / Task card** | colonne · carte · ajout rapide | Tableau des Tâches |
| **Calendar** | mois · semaine · agenda | Vues Semaine et Mois des Tâches (`before-calendar.jpg`) |
| **Message** | user · assistant · système/trigger · étape d'outil | `.msg`, `.bubble`, `.trigger`, `.typing` |
| **Action card (approval)** | en attente · validée · refusée · expirée | `.approval` hors du fil |
| **Composer** | repos · focus · envoi/arrêt · enregistrement · file d'attente · pièces jointes | `.composer`, `.recorder`, `.outbox`, `.fchip` |
| **Attachment tile** | image · document · audio · upload en cours | `.fchip`, `.suggest-file` |
| **Command palette (⌘K)** | recherche globale · navigation · actions | **Absente.** Recherches séparées dans le Chat, Fichiers, Mémoire, Contacts et Réglages |
| **Tooltip** | libellé · raccourci clavier | Attributs `title` natifs uniquement |
| **Skeleton** | ligne · carte · tableau · message | **Absent.** Pages vides ou « Chargement… » |
| **Empty state** | icône + titre + phrase + action + exemple de prompt | 15+ variantes : `.empty`, `.placeholder`, boîtes pointillées, paragraphes centrés |
| **Progress / Meter** | barre · jauge à segments · anneau | Budget (Activité), niveau (Confidentialité), masquage, upload |
| **Stat / KPI** | valeur · libellé · tendance | Activité, Confidentialité (6 × « 0 »), `.pkb-stat` |
| **Chart** | barres/aires, palette dédiée | Tokens par jour (Activité) |
| **Page header** | titre · description d'une ligne · actions · onglets | `.page-head`, implémenté différemment sur chaque page |
| **Stepper / Segmented level** | 3 niveaux | Jauge Local / Business / Personnel (Confidentialité) |
| **Kbd** | raccourci | Glyphes en texte dans la FAQ uniquement |

---

### Captures à ajouter pour la suite

Le chat vide, une réponse avec tableau ou code, une validation en attente, une réponse en cours de flux, l'enregistreur,
les menus (espace, compte, Plus), une boîte de dialogue de tâche, le tableau de Tâches rempli, Fichiers rempli avec
aperçu, et le sombre des pages autres que le chat.
