# Direction A — « Sobre »

Port shadcn/ui neutre : gris zinc, primaire presque noir, **un seul accent** (sarcelle profonde) réservé à l'envoi, au
focus, à la sélection et aux états « en cours ». Geist auto-hébergée, bordures 1 px nettes, ombres basses, rayon 8-10 px.
Densité d'outil pro (Linear, Vercel), mais le texte des réponses respire : 16 px, 26 px d'interligne, ~70 caractères.

## L'intention en 5 lignes

1. Le contenu porte la page : réponses sans carte, chrome en gris, une seule couleur pour dire « agir ici ».
2. La hiérarchie vient de la typographie (Geist 400/500/600) et de l'espacement, pas des couleurs ni des encadrés.
3. Ce que l'assistant propose devient un objet : carte d'outil, carte de validation avec un seul bouton primaire.
4. La confiance est silencieuse : bouclier vert discret, « Professionnel » en texte, rien de rouge sans raison.
5. Même grammaire du bureau au téléphone : mêmes composants, cibles 40-44 px, barre du bas à 5 entrées.

## Fichiers

| Fichier | Contenu |
|---|---|
| `tokens.css` | Jeu complet de tokens (clair + sombre via `.dark` **ou** `[data-theme=dark]`, repli `prefers-color-scheme`), échelle typo, espacements, rayons, ombres, anneau de focus, gabarit |
| `index.html` + `mockup.css` + `icons.js` + `mockup.js` | Coquille + Discussion (bureau ≥ 1280, tablette 761-1279 en barre d'icônes, mobile ≤ 760). Barre de démo en bas à droite : thème, aperçu mobile 390 px, palette. `⌘K`, `Ctrl K` ou `/` ouvrent la palette |
| `palette.html` | Palette ⌘K ouverte au-dessus de la Discussion (plein écran sur mobile) |
| `logos.html`, `logo/` | 3 pistes de logo (voir `logo/README.md`) |
| `fonts/` | Geist et Geist Mono variables, sous-ensemble latin (29 + 23 Ko, OFL-1.1, `@fontsource-variable/*` 5.3.0) |
| `shots/`, `shots.mjs` | Captures (×2). `node shots.mjs [nom…]` ; il signale tout débordement horizontal et toute requête hors `file:`. Les PNG ont ensuite été réduits à 256 couleurs (Pillow, écart RMS < 1) pour tenir le budget de poids |

Aucune URL externe : icônes en sprite SVG local (tracés style Lucide), polices locales, logo vectorisé.

## Palette

Contrastes WCAG 2.x calculés (formule de luminance relative). AA texte courant = 4,5:1 ; non-texte = 3:1.

### Clair

| Token | Hex | Usage | Contraste |
|---|---|---|---|
| `--background` | `#ffffff` | zone de travail | — |
| `--foreground` | `#09090b` | texte | **19,9:1** sur fond |
| `--muted-foreground` | `#63636b` | texte secondaire | **5,95:1** sur fond · 5,42 sur `--muted` · 5,70 sur `--sidebar` |
| `--sidebar` / `--sidebar-foreground` | `#fafafa` / `#3f3f46` | barre latérale | **10,0:1** |
| `--muted` / `--secondary` / `--accent` | `#f4f4f5` | bulle utilisateur, survol, bouton secondaire | — |
| `--border` / `--input` | `#e4e4e7` | traits 1 px | 1,27:1 (décoratif ; les champs ont aussi une ombre) |
| `--primary` / `--primary-foreground` | `#18181b` / `#fafafa` | bouton primaire (Approuver, Nouveau) | **17,0:1** ; primaire sur fond 17,7:1 |
| `--brand` (= `--ring`) | `#0f766e` | Envoyer, focus, liens, progression, non-lus | **5,47:1** sur fond ; blanc sur `--brand` 5,47:1 |
| `--warning` / `--warning-soft` | `#b45309` / `#fffbeb` | « En attente » | 4,84:1 |
| `--success` | `#15803d` | bouclier, worker actif | 5,02:1 |
| `--destructive` | `#dc2626` | suppression | 4,83:1 |

### Sombre

| Token | Hex | Contraste |
|---|---|---|
| `--background` / `--foreground` | `#0a0a0b` / `#fafafa` | **19,0:1** |
| `--muted-foreground` | `#a1a1aa` | **7,72:1** sur fond · 6,70 sur `--muted` (`#1b1b1e`) |
| `--sidebar` / `--sidebar-foreground` | `#0f0f11` / `#c4c4cc` | 11,1:1 |
| `--primary` / `--primary-foreground` | `#fafafa` / `#18181b` | 17,0:1 (le primaire s'inverse : bouton blanc) |
| `--brand` (= `--ring`) | `#2dd4bf` | 10,6:1 sur fond ; `--brand-foreground` `#042f2e` sur `--brand` 7,8:1 |
| `--warning` | `#fbbf24` | 11,9:1 |
| `--destructive` | `#f87171` | 7,2:1 |
| `--border` | `#27272a` | décoratif |

Couleurs d'espace (`--space-1…5`) : pastilles de 8 px seulement, jamais du texte ni un fond.

## Typographie

Geist variable (repli : pile système), 3 graisses : 400, 500, 600. Chiffres tabulaires pour heures, tailles, montants.

| Token | Taille / interligne | Usage |
|---|---|---|
| `--fs-1` | 12 / 16 | libellés de groupe, badges, kbd, métadonnées |
| `--fs-2` | 13 / 20 | navigation, listes, champs denses |
| `--fs-3` | 14 / 20 | UI par défaut : boutons, titres de barre, titres de carte |
| `--fs-4` | 16 / 26 | lecture : messages, compositeur, palette |
| `--fs-5` | 20 / 28 | titres de section |
| `--fs-6` | 24 / 32 | titres de page (−0,02 em) |
| `--fs-7` | 32 / 40 | salut de l'état vide |

Espacement en pas de 4 : `--sp-1…6` (4-24), puis `--sp-8/10/12/16` (32/40/48/64) pour la respiration entre blocs.
Rayons : `--r-xs` 4 (kbd), `--r-sm` 6 (nav, petits boutons), `--r-md` 8 (boutons, champs), `--r-lg` = `--radius`
10 (cartes, popovers), `--r-xl` 14 (compositeur, palette), `--r-pill`. Contrôles : 36 / 28 px, 44 px au doigt.
Ombres : `xs` (boutons, cartes au repos), `sm` (carte de validation), `md` (compositeur), `lg` (menus), `xl` (palette).
Focus : `outline 2px var(--ring)` décalé de 2 px, partout, identique en clair et en sombre.

## Composants montrés

Barre latérale groupée (contexte assistant › espace en un seul sélecteur, Nouveau `C`, Rechercher `⌘K`, Travailler /
À traiter / Automatiser / Assistant, badge unique de la boîte de réception, indicateur « en cours » des Travaux,
compte avec pastille d'état du worker) · colonne de conversations (non-lus, archivées) · barre du haut (titre,
confidentialité calme, recherche, bascule d'inspecteur) · séparateur de jour · bulle utilisateur neutre · réponse sans
carte avec étapes repliées (« A consulté 4 sources ») · markdown (titres, listes, gras, chiffres) · carte d'outil
(tâche créée) · **carte de validation** (verbe + objet, champs, aperçu du mail, Refuser / Approuver, « Toujours
autoriser » dans ⋯, ancienneté) · barre d'actions (copier, régénérer, confidentialité, Faire…) · **flux en cours**
(étape avec spinner et shimmer, curseur, bouton Arrêter) · rappel « 1 validation en attente » · compositeur (joindre,
niveau, un seul micro, Envoyer/Arrêter) · inspecteur (travaux avec progression et file d'attente, à valider, fichiers,
réglages de l'espace) · barre du bas mobile à 5 · palette ⌘K (portée, groupes Contacts / Actions / Conversations /
Fichiers / Aller à, surlignage, raccourcis, pied d'aide) · kbd, badges, compteurs, avatars.

## Pourquoi ça fait « pro »

- **Une police dessinée pour l'écran**, une seule échelle, des graisses moyennes : fini le serif système et les 20
  tailles en dur.
- **Un accent qui signifie quelque chose** : quand la sarcelle apparaît, c'est une action, un focus ou un travail en
  cours. Le reste est gris : l'œil va où il faut.
- **Gris vraiment neutres** (zinc), plus de fond vert-gris teinté.
- **Précision** : bordures 1 px alignées, rayons cohérents par famille, hauteurs fixes, chiffres tabulaires, ombres
  qui ne servent qu'aux objets qui flottent ou qui attendent une décision.
- **Objets d'action** : la validation dit ce qui va partir, à qui, depuis quel compte, et le bon bouton est le seul
  noir. C'est ce qui rassure un client qui paie.

## Risques et faiblesses (honnêtement)

- **Peut paraître froid ou « déjà vu »** : c'est l'esthétique de mille SaaS shadcn. La personnalité repose sur le logo,
  la sarcelle et le ton des textes ; sans eux, Talixio ressemble à un gabarit.
- **Accent très rare** : en clair, la sarcelle n'apparaît que sur 4-5 points de l'écran. Bien pour le calme, mais la
  marque est peu présente ; et en sombre le `#2dd4bf` reste lumineux (assumé, mais à surveiller sur grandes surfaces).
- **Densité** : à 1440 px avec les 4 colonnes, la lecture tient en ~600 px. Il faut que l'inspecteur se replie bien
  (et se souvienne de l'état), sinon le fil paraît étroit.
- **Gris faibles** : `--border` à 1,27:1 suffit sur écran de qualité, moins sur un vieux portable ou en plein soleil.
- **Zéro illustration** : les états vides devront compter sur la typographie et une icône ; c'est sobre, parfois sec.
- **Rayon 10 px** : sort de l'échelle testée aujourd'hui (6 / 12 px) — voir ci-dessous.

## Correspondance avec le plan technique (`tech-components.md`)

- **Noms shadcn** repris tels quels : `--background`, `--foreground`, `--card(-foreground)`, `--popover(-foreground)`,
  `--primary(-foreground)`, `--secondary(-foreground)`, `--muted(-foreground)`, `--accent(-foreground)`,
  `--destructive(-foreground)`, `--border`, `--input`, `--ring`, `--radius`, `--sidebar-*`.
  **Attention** : chez shadcn `--accent` est la surface de survol, pas la marque. L'accent de Talixio s'appelle donc
  `--brand` (+ `--brand-foreground`, `--brand-soft`, `--brand-border`) et alimente `--ring`. C'est aussi le futur
  `--accent` de notre `app.css` actuel : au moment du branchement, notre `--accent` historique → `--brand`.
- **Thème** : les deux sélecteurs (`.dark` et `[data-theme=dark]`) sont déjà posés, ce qui laisse `app.js` inchangé.
- **Échelle** : `--fs-1…7`, `--sp-*`, `--h-btn` 36 / `--h-btn-sm` 28 restent compatibles avec `design.mjs`. Deux
  décisions à prendre : (1) nos `--fs-1…5` actuels (11,5 / 13,3 / 14,7 / 16 / 23) changent de valeurs et l'échelle
  passe à 7 paliers ; (2) le rayon de base passe à 10 px avec `--r-md` 8 : `assess_f.php` (l. 20) n'accepte que 6/12 et
  devra évoluer, comme le prévoit le §6 de l'étude.
- **Portée** : à brancher sous `:root.ui-next` / `.ui-next …` derrière le drapeau `?ui=next`, sans toucher l'ancienne UI.
- **Icônes** : le sprite de `icons.js` (~50 tracés) préfigure `vendor/lucide-x.y.z/sprite.svg` + helper `icon()`.
- **Composants natifs** : la palette est prévue sur `<dialog>` (`role=combobox` + `listbox`, `aria-activedescendant`),
  les menus sur l'API `popover` ; la maquette en donne les attributs ARIA, pas le comportement.
- **Polices** : Geist latin seule (29 Ko) ; ajouter `latin-ext` (17 Ko) si des noms d'Europe centrale doivent s'afficher.
- **PWA** : ajouter `fonts/*.woff2` et le sprite à `SHELL` dans `web/sw.template.js`.
