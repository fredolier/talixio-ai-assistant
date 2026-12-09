# Socle de la refonte Talixio

Base commune de toutes les maquettes de la refonte : jetons, composants, icônes, polices, logo, et deux écrans de
référence (Discussion, gabarit liste + détail). Point de départ : proposition A « Sobre », avec les emprunts à B et C
retenus dans `../../revue-direction-artistique.md`. Aucun fichier hors de ce dossier n'est touché ; rien ne part sur le
réseau (pas de CDN, pas de script en ligne : compatible `script-src 'self'`).

## Contenu

| Fichier | Rôle |
|---|---|
| `tokens.css` | Jetons clair + sombre (vocabulaire shadcn/ui), tailles, rayons, hauteurs, ombres, mise en page. |
| `ui.css` | Tous les composants et la coquille (barre latérale, barre du haut, inspecteur, barre du bas, fil). |
| `icons.js` | Sous-ensemble Lucide (110 icônes + alias + 3 symboles de logo), injecté en sprite SVG. |
| `build-icons.mjs` | Générateur de `icons.js` depuis `lucide-static/icon-nodes.json`. |
| `fonts/` | Geist et Geist Mono (woff2 latin, axe de graisse), licence OFL. |
| `logo/` | Logo « T. » : icônes, favicons, verrouillages, variantes, PNG, planche `logos.html`. |
| `discussion.html` | Écran Discussion complet (bureau, tablette, mobile ; clair et sombre). |
| `shell.html` | Gabarit liste + détail (« À traiter » : onglets, tableau, détail dans l'inspecteur). |
| `components.html` | Planche de tous les composants de `ui.css`. |
| `demo.js`, `demo.css` | Bascules et habillage des planches uniquement : **à ne pas reprendre dans l'appli**. |
| `contrast.mjs` | Calcule les contrastes depuis `tokens.css` (tableau ci-dessous). |
| `shots.mjs`, `reduce.py`, `shots/` | Captures Playwright et leur réduction (dossier < 2 Mo). |
| `LICENSE-lucide.txt` | Licence ISC des icônes. |

## Utilisation

```html
<link rel="stylesheet" href="…/socle/tokens.css">
<link rel="stylesheet" href="…/socle/ui.css">
…
<script src="…/socle/icons.js"></script>   <!-- en fin de <body> -->
```

Règles :

- **Ne jamais redéfinir un jeton** dans une maquette. Un besoin nouveau = un jeton ajouté ici, dans les deux thèmes,
  puis `node contrast.mjs` (code de sortie 1 si une paire échoue ou si le bloc système diverge du bloc `.dark`).
- Tailles uniquement depuis l'échelle : texte `--fs-1…7` = 12 / 13 / 14 / 16 / 20 / 24 / 32 (ni 11 ni 15) ; espaces
  `--sp-*` par pas de 4 px ; rayons `--r-sm` 6, `--r` 12, `--r-pill` ; boutons 36 / 28 / 44.
- `--accent` est le **gris de survol** (sens shadcn) ; la marque est `--brand` (sarcelle).
- Thème : `.dark` ou `[data-theme="dark"]` sur n'importe quel ancêtre ; sans classe, `prefers-color-scheme` décide.
- Icônes : `<svg class="i" aria-hidden="true"><use href="#i-inbox"/></svg>` (`.i-sm` 14, `.i-lg` 20). Icône seule
  dans un bouton : `aria-label` sur le bouton. Statut seul : `role="img"` + `aria-label`.
- Logo : `<svg class="logo"><use href="#logo-mark"/></svg>` (couleurs par `--logo-*`, suit le thème).
- Captures : `node shots.mjs [nom…]` puis `python3 reduce.py`. `shots.mjs` échoue sur toute requête hors du dossier,
  toute erreur JS ou console, tout débordement horizontal.
- Planches : `?theme=dark`, `?tech=1` (détails techniques), `?inspector=open|closed`, `?shot=1` (sans barre de démo).

## Les cinq questions au propriétaire : une bascule chacune

Les réglages par défaut suivent les recommandations de la revue ; chacun se change à un seul endroit.

| Question | Par défaut | Où basculer |
|---|---|---|
| 1. Bouton primaire | sarcelle | `tokens.css` : `--primary`, `--primary-hover`, `--primary-foreground` (repli noir en commentaire) |
| 2. Logo « T. », icône d'app | carré sarcelle | `--logo-tile` / `--logo-glyph` / `--logo-dot` ; variante noire : `logo/talixio-mark-neutral.svg` |
| 3. Détails techniques | masqués | classe `show-tech` sur `<html>` (tout élément `.tech` apparaît) |
| 4. Contour des contrôles ≥ 3:1 | oui | `--input` (clair `#85858d`, sombre `#6b6b74`) |
| 5. Inspecteur | ouvert d'office ≥ 1600 px | `.inspector-open` / `.inspector-closed` / `.inspector-always` sur `.app` |

## Référence des classes (`ui.css`)

**Base** — `.sr-only`, `.grow`, `.truncate`, `.i` `.i-sm` `.i-lg`, `.spin`, `.logo`, `.tech` (+ `html.show-tech`),
`.kbd`, `.desktop-only`, `.mobile-only`. Focus clavier : anneau `--ring` 2 px sur tout `:focus-visible`.

**Boutons** — `.btn` (contour `--input`), `.btn-primary` (un seul par zone), `.btn-secondary`, `.btn-quiet`,
`.btn-destructive`, `.btn-link` ; tailles `.small` 28, `.large` 44 ; `.btn-icon` carré ; `.btn-group` (`.stack` en
colonne). `aria-pressed="true"` = état enfoncé.

**Champs** — `.field` > `.label` (`.opt`), `.input` / `.textarea` / `.select > select + .i`, `.hint`, `.error-text` ;
`.input-group` (icône à gauche, `.kbd` à droite) ; `aria-invalid="true"` ; `.check`, `.radio`, `.switch`
(`input role="switch"`, `.between` pour une ligne pleine largeur).

**Petits éléments** — `.badge` (+ `-brand` `-success` `-warning` `-danger`), `.count` (`.strong`), `.dot`,
`.space-dot` (`.s2…s6`), `.avatar` (`.xs` `.lg`, `.presence`), `.chip-person`, `.chip`, `.ft` (`.pdf` `.doc` `.xls`
`.md` `.img`, `.sm`), `.tile`, `.space-inline`.

**Statuts d'agents** — toujours icône + libellé : `.status` + `.status-running` (loader-circle `.spin`),
`.status-waiting` (hand), `.status-done` (circle-check-big), `.status-failed` (circle-alert), sans variante = « En
attente » (circle-dashed) ; `.plain` sans fond ; `.status-icon` + `.running|.waiting|.done|.failed` pour l'icône seule.

**Cartes** — `.card` (`-head` `-title` `-desc` `-body` `-foot`, `.on-muted`, `.interactive`), `.result-card`
(`.body .kicker .ttl .path`), `.kv` (`.k` `.v`).

**Carte de validation** — `.card.approval` : `.approval-head` (statut, `.approval-age`, `.tech`), `.approval-title`
(question), `dl.approval-fields` (À avec `.chip-person` + `.addr`, Objet, De), `.approval-doc` (document en entier ;
`.is-folded` + `.approval-more` au-delà de ~12 lignes), `ins`/`.ins` (modification demandée), `.approval-foot` >
`.approval-actions` (⋯, Modifier, Refuser, verbe exact en primaire ; destructif pour une suppression).

**Étapes** — `.steps-live` (pendant le flux, avec `.shimmer`), `details.steps-card` > `summary` + `ol.steps-list`
(`.what` `.res`, `.tech` pour l'identifiant d'outil).

**Navigation locale** — `.tabs` > `.tab[role=tab]` (`.bare`), `.seg` > `button[aria-pressed]` (`.full`).

**Surcouches** — `.menu` (`.menu-label` `.menu-item` `.menu-sep` `.check-mark` `.danger`, `[data-active]`),
`.popover` (`-title` `-text`), `.tooltip`, `.dialog` (`-head` `-title` `-desc` `-body` `-foot` ; sur `<dialog>`),
`.sheet` + `.sheet-grip`, `.scrim`, `.toaster` > `.toast` (`.success` `.error`, `-body` `-title` `-text`).

**États** — `.skeleton` (`.line` `.title` `.circle`), `.empty` (`-title` `-text`), `.progress > span`, `.banner`
(`.warning` `.danger`).

**Tableau** — `.table-wrap > .table` (`.num`, `.cell-main`, `.cell-sub`, `tr[aria-selected]`).

**Coquille** — `.app` (grille `side list main insp`) ; `.sidebar` : `.ctx` (`-text` `-name` `-space`),
`.side-actions` (`.new-btn`, `.search-trigger`), `.nav` > `.nav-item` (`.label` `.meta`, `.primary-entry`,
`aria-current="page"`) dans `.nav-group` + `.nav-label`, `.side-sep`, `.account` ; `.convlist` (`-head` `-filter`
`-foot`, `.conv-items` > `.conv` : `.conv-name` `.conv-time` `.conv-sub`, `.unread`) ; `.main` > `.topbar`
(`.topbar-title` `.line` `.topbar-sub`, `.spacer`, `.vsep`, `.privacy-btn`) ; `.page` > `.page-inner`
(`.page-form`, `.page-title`, `.section-title`, `.list-head` `.list-intro` `.list-foot`) ; `.inspector`
(`.insp-head` `.insp-body` `.insp-sec` `.insp-sec-head` `.insp-text`, `.job` `-title` `-meta`, `.row-link`) ;
`.tabbar` > `.tabbar-item` (mobile).

**Fil** — `.thread > .thread-inner`, `.day`, `.msg-user > .bubble + .msg-time`, `.msg-ai` (`.ai-head` `.ai-body`),
`.prose`, `.caret`, `.ai-actions` ; `.composer-wrap > .composer-col > .composer` (`.composer-notice` : rappel de
validation DANS le compositeur, affiché seulement quand la carte est hors écran ; `.composer-field`, `.composer-row`),
`.composer-note`.

**Points de rupture** — ≥ 1600 inspecteur ouvert ; 1280-1599 sur demande ; 761-1279 barre en icônes, pas de colonne
des discussions, inspecteur en surcouche ; ≤ 760 barre du bas à 5, cibles 44 px, primaire de la carte de validation
en pleine largeur et en premier.

## Contrastes (`node contrast.mjs --md`)

Formule WCAG 2.x, calculée depuis les valeurs de `tokens.css`. Texte ≥ 4,5:1, limites de contrôles ≥ 3:1.

| Premier plan / fond | Usage | Seuil | Clair | Sombre |
|---|---|---:|---:|---:|
| `--foreground` / `--background` | texte | 4,5 | 19,90 | 18,96 |
| `--foreground` / `--muted` | texte sur bulle utilisateur | 4,5 | 18,10 | 16,46 |
| `--card-foreground` / `--card` | texte de carte | 4,5 | 19,90 | 18,07 |
| `--popover-foreground` / `--popover` | texte de menu / dialogue | 4,5 | 19,90 | 17,31 |
| `--muted-foreground` / `--background` | texte secondaire | 4,5 | 5,95 | 7,72 |
| `--muted-foreground` / `--card` | texte secondaire sur carte | 4,5 | 5,95 | 7,36 |
| `--muted-foreground` / `--muted` | texte secondaire sur --muted | 4,5 | 5,42 | 6,70 |
| `--muted-foreground` / `--accent` | texte secondaire sur survol | 4,5 | 5,42 | 6,41 |
| `--muted-foreground` / `--popover` | texte secondaire de menu | 4,5 | 5,95 | 7,05 |
| `--muted-foreground` / `--sidebar` | libellés de groupe | 4,5 | 5,70 | 7,47 |
| `--sidebar-foreground` / `--sidebar` | navigation | 4,5 | 10,01 | 11,05 |
| `--sidebar-accent-foreground` / `--sidebar-accent` | navigation survolée | 4,5 | 17,32 | 16,29 |
| `--accent-foreground` / `--accent` | élément actif | 4,5 | 18,10 | 15,74 |
| `--primary-foreground` / `--primary` | bouton primaire | 4,5 | 5,47 | 7,77 |
| `--primary-foreground` / `--primary-hover` | bouton primaire survolé | 4,5 | 7,58 | 9,78 |
| `--secondary-foreground` / `--secondary` | bouton secondaire plein | 4,5 | 16,12 | 15,74 |
| `--destructive-foreground` / `--destructive` | bouton destructif | 4,5 | 5,63 | 7,75 |
| `--destructive` / `--background` | texte destructif | 4,5 | 5,63 | 7,84 |
| `--brand` / `--background` | lien, « En cours » | 4,5 | 5,47 | 10,63 |
| `--brand` / `--card` | lien sur carte | 4,5 | 5,47 | 10,13 |
| `--foreground` / `--brand-soft` | texte surligné (modification) | 4,5 | 18,91 | 14,60 |
| `--status-running` / `--status-running-bg` | statut En cours | 4,5 | 5,20 | 8,19 |
| `--status-waiting` / `--status-waiting-bg` | statut À vous | 4,5 | 5,44 | 8,82 |
| `--status-done` / `--status-done-bg` | statut Terminé | 4,5 | 4,90 | 8,16 |
| `--status-failed` / `--status-failed-bg` | statut Échec | 4,5 | 5,07 | 6,76 |
| `--status-idle` / `--status-idle-bg` | statut En attente | 4,5 | 5,42 | 6,70 |
| `--status-waiting` / `--card` | statut À vous sur carte | 4,5 | 5,80 | 10,40 |
| `--status-done` / `--card` | statut Terminé sur carte | 4,5 | 5,38 | 9,64 |
| `--status-failed` / `--card` | statut Échec sur carte | 4,5 | 5,63 | 7,47 |
| `--status-failed` / `--sidebar` | statut Échec dans la colonne | 4,5 | 5,40 | 7,58 |
| `--status-waiting` / `--sidebar` | statut À vous dans la colonne | 4,5 | 5,55 | 10,55 |
| `#ffffff` / `--ft-pdf` | vignette PDF | 4,5 | 6,57 | 5,44 |
| `#ffffff` / `--ft-doc` | vignette DOC | 4,5 | 6,87 | 5,63 |
| `#ffffff` / `--ft-xls` | vignette XLS | 4,5 | 5,41 | 4,99 |
| `#ffffff` / `--ft-md` | vignette MD | 4,5 | 7,73 | 7,73 |
| `#ffffff` / `--ft-img` | vignette IMG | 4,5 | 5,81 | 5,54 |
| `--input` / `--background` | contour de champ | 3 | 3,66 | 3,75 |
| `--input` / `--input-bg` | contour de champ (fond du champ) | 3 | 3,66 | 3,66 |
| `--input` / `--card` | contour de champ sur carte | 3 | 3,66 | 3,57 |
| `--input` / `--muted` | contour de champ sur --muted | 3 | 3,33 | 3,26 |
| `--input` / `--popover` | contour de champ dans un dialogue | 3 | 3,66 | 3,43 |
| `--input` / `--sidebar` | contour de champ dans la barre | 3 | 3,51 | 3,63 |
| `--ring` / `--background` | anneau de focus | 3 | 5,47 | 10,63 |
| `--ring` / `--card` | anneau de focus sur carte | 3 | 5,47 | 10,13 |
| `--ring` / `--sidebar` | anneau de focus dans la barre | 3 | 5,24 | 10,29 |
| `--primary` / `--background` | limite du bouton primaire, case cochée, interrupteur | 3 | 5,47 | 10,63 |
| `--primary` / `--card` | idem, sur carte | 3 | 5,47 | 10,13 |
| `--destructive` / `--card` | limite du bouton destructif | 3 | 5,63 | 7,47 |
| `--logo-dot` / `--logo-tile` | point du logo sur le carré | 3 | 4,34 | 4,34 |
| `--logo-glyph` / `--logo-tile` | T du logo sur le carré | 3 | 5,47 | 5,47 |

## Décisions prises au-delà du brief

- Point du logo agrandi (r 34 au lieu de 30) et écarté de la jambe ; favicon 16 dessiné au pixel (point carré) ;
  approche du mot resserrée (« Ta », « xi »). Monochrome en tracé pair-impair (aucun masque, `currentColor`).
- Le rappel « 1 validation en attente » vit dans le compositeur et n'apparaît que si la carte est hors écran.
- L'expéditeur passe dans les champs (« De ») au lieu du pied de carte, où il était tronqué.
- « À traiter » est une entrée autonome en tête de navigation, avec compteur plein.
- Une suppression prend `.btn-destructive` comme verbe final, à la place du primaire.
- Le gabarit liste + détail garde l'inspecteur ouvert dès 1280 px (`.inspector-always`) : le détail est le contenu.

## Points ouverts

- Les cinq questions au propriétaire (tableau plus haut) restent à trancher.
- Essai « point du i en sarcelle » (`logo/talixio-lockup-point-test.svg`) : à montrer, non retenu par défaut.
- Mode `forced-colors` : règles posées, non vérifiées à l'écran.
- Boutons discrets (`.btn-quiet`) : pas de contour ; leur repérage repose sur l'icône et le texte (≥ 4,5:1), pas sur
  une limite à 3:1. À confirmer avec l'audit d'accessibilité.
- Couleurs d'espace (`--space-*`) : décoratives (toujours doublées du nom), non soumises au 3:1.
- Écrans à décliner sur ce socle : Tâches, Fichiers, Pilotage, Réglages, recherche ⌘K, menus ouverts réels.
