# Refonte UI — quels composants « façon shadcn/ui » pour Talixio

Étude technique, décembre 2026 (base : 1.72.26). Pas de code changé. Les versions, dates et licences viennent du
registre npm (consulté le 2026-12-06) ; les tailles ont été mesurées sur les paquets téléchargés hors dépôt. Ce qui
n'a pas pu être vérifié est marqué *non vérifié* (basecoatui.com et l'API GitHub n'étaient pas joignables depuis la
session : pas d'étoiles ni de rythme de commits).

## 1. Ce que notre code impose (vérifié dans le dépôt)

| Contrainte | Où | Conséquence |
|---|---|---|
| `script-src 'self'` (+ un hash pour Preview) | `src/Web.php` l. 12 et 31 | Pas de script tiers ni de CDN ; pas d'`eval`/`new Function`. `style-src` accepte `'unsafe-inline'`, `font-src 'self' data:`. |
| Pas d'appel sortant à l'exécution | invariants CLAUDE.md (`Http`, verrou Europe, journal) | Toute librairie, police, icône est **copiée** dans `web/public/vendor/` avec version et licence (comme `milkdown-7.22.3.*`, `qrcode.js`). Un build éventuel se fait chez le mainteneur (`web/vendor-src/milkdown/build.sh` est le précédent), sortie commitée. |
| Pas d'étape de build | `app.html` charge `i18n/fr.js`, `i18n.js`, `app.js`, `app.css` tels quels | Composants = CSS + petit JS vanilla, jamais JSX/Tailwind à la volée. |
| Échelle de design | `tests/more/assess_f.php` (lit **uniquement** `app.css`) ; `tests/browser/design.mjs` | `font-size` = `var(--fs-n)`/em/% (ou rem ≥ 1.15) ; `border-radius` = `--r-sm` (6px), `--r` (12px), `--r-pill`, 50 %, 0 ; `gap` = `--sp-n` ; `.btn{…height:var(--h-btn)…white-space:nowrap}` dans `app.css`, `.btn-primary`/`.btn-quiet` ; tout `.btn` visible mesure 36 ou 28 px dans 14 vues. |
| Thèmes | `app.css` l. 3-27 ; `app.js` l. 966 | `data-theme=light|dark` sur `<html>` + `prefers-color-scheme` ; teinte par espace (`.tinted`, `--tint`). shadcn/Basecoat utilisent une classe `.dark`. |
| i18n | `t('English')` + `web/public/i18n/fr.js` | Les libellés des gabarits importés doivent passer par `t()`. |
| PWA hors ligne | `web/sw.template.js` (`SHELL`) | Tout nouveau fichier (CSS, JS, police, sprite) doit entrer dans la liste du cache, sous `v/<version>/`. |

Volume à migrer : `app.js` 8 300 l. (329 `class="btn…"` entre JS et HTML, 12 `<dialog>` dans `app.html`,
~70 rôles `tab`/`menu`/`dialog`/`aria-expanded`), `app.css` 2 165 l., `app.html` 1 131 l., 14 vues
(`VIEWS`, l. 7516), `web/admin/admin.{js,css}` 417 + 73 l. Les plus grosses : Réglages (~2 100 l. JS,
l. 3151-5240), Pilotage (~1 530 l., l. 6642-8176), Tableau/Calendrier (~1 200 l.), Bibliothèque (~900 l.).
Les icônes sont déjà des SVG 24×24 à trait (style Lucide), en ligne (≈ 76 `<svg>`).

## 2. shadcn/ui tel quel : non

shadcn (CLI `shadcn` 4.24.1, MIT, publié le 2026-12-04) n'est pas une bibliothèque mais du code React copié dans le
projet, stylé en Tailwind et animé par Radix (`@radix-ui/react-dialog` 1.3.2). Il faut React, JSX, un bundler et la
compilation Tailwind : trois choses que nous n'avons pas et qu'un fichier servi tel quel ne peut pas porter. Ce qu'on
peut reprendre : **les tokens** (`--background`, `--foreground`, `--primary`, `--muted`, `--border`, `--ring`,
`--radius`…), **les proportions** (contrôles 36/32 px, rayon ~10 px, ombres légères, gris neutres), **les
schémas d'accessibilité** de Radix (focus piégé, Échap, flèches, `aria-*`), **Lucide** et **Geist/Inter**.

## 3. Options comparées

Légende adéquation : ✅ direct, ⚠️ possible avec travail, ❌ non.

| Option | Version / date / licence | No-build + CSP + vendoring | Look shadcn | A11y des parties interactives | JS | Taille (mesurée sauf mention) | Maintenance | Effort de migration |
|---|---|---|---|---|---|---|---|---|
| **shadcn/ui** (React) | 4.24.1 · 2026-12-04 · MIT | ❌ React + Tailwind + bundler | référence | Radix, très bonne | React | — | très active | réécriture complète, hors sujet |
| **Basecoat** (`basecoat-css`) | 1.3.0 · 2026-11-23 · MIT | ⚠️ CSS précompilé (`dist/*.cdn.min.css`, Tailwind 4.3.5 déjà appliqué) + JS vanilla par composant, sans `eval` ; copiable tel quel. **Mais** : preflight Tailwind global (`*{margin:0;padding:0;border:0 solid}`), classes qui entrent en collision avec les nôtres (`.btn` ×341, `.card` ×53, `.field`, `.dialog`, `.tabs`, `.table`, `.badge`), boutons `sm` à 32 px (nous : 28) | ✅ c'est un port de shadcn ; 8 « style packs » (Vega par défaut, Nova, Maia, Lyra, Mira, Luma, Sera, Rhea) compatibles avec les thèmes shadcn | bonne : `role=menu/menuitem/listbox/option/tablist/combobox`, `aria-expanded/selected/activedescendant` dans le JS ; dialog = `<dialog>` natif | `all.min.js` 56 Ko (ou à la carte : dropdown 5,4 Ko, tabs 1,7, popover 1,5, select 9,7, toast 10, combobox 12, command 3,8 ; min, non gzip) | CSS complet 295 Ko min / **30 Ko gzip** ; base sans style 17 Ko gzip | releases fréquentes (1.3.0 il y a 2 semaines) ; un mainteneur principal (*bus factor non vérifié*) | moyen : markup à réécrire vue par vue, collisions à régler (préfixe ou couche) |
| **Franken UI** | 2.1.2 · 2026-01-18 · MIT | ⚠️ CSS précompilé + UIkit 3 (`core.iife.js` 239 Ko) + Lit pour icônes/RTE | ✅ inspiré de shadcn, classes `uk-*` (pas de collision) | UIkit : correcte, moins rigoureuse que Radix (*non vérifié en détail*) | lourd (UIkit + Lit) | `core.min.css` 196 Ko / 26 Ko gzip | dernière release il y a ~11 mois | moyen-fort, dépendance UIkit à porter |
| **Oat** (`@knadh/oat`) | 1.1.0 · 2026-11-01 · MIT | ✅ zéro dépendance | ⚠️ sobre, proche mais pas shadcn | ARIA + clavier annoncés (*non vérifié*) | ~2 Ko gzip (annoncé) | ~6-8 Ko gzip (annoncé, *non mesuré*) | jeune | ❌ stylise les **éléments natifs** globalement (`button`, `input`…) : conflit frontal avec l'UI actuelle pendant la transition |
| **daisyUI** | 5.8.3 · 2026-11-26 · MIT | ⚠️ plugin Tailwind ; CSS seul possible | ❌ autre esthétique | CSS seul, a11y à notre charge | 0 | *non mesuré* | active | moyen |
| **Web Awesome** (ex-Shoelace) | 3.15.0 · 2026-11-17 · MIT (cœur ; composants « Pro » payants) | ⚠️ modules ES servis depuis `self` OK ; shadow DOM | ⚠️ thèmes propres, stylage via `::part` | très bonne | runtime Lit par composant | paquet 21 Mo (dist à trier, *non mesuré*) | active | fort : chaque contrôle devient `<wa-*>`, tests Playwright à adapter au shadow DOM |
| **Shoelace** | 2.20.1 · 2025-03-11 · MIT | idem | idem | idem | idem | — | remplacé par Web Awesome | à écarter |
| **Material Web** | 2.5.0 · 2026-07-15 · Apache-2.0 | ⚠️ web components | ❌ Material 3 | bonne | Lit | — | **en maintenance** depuis juin 2024 (discussion #5642) | à écarter |
| **Fluent UI web components** | 3.2.5 · 2026-11-26 · MIT | ⚠️ | ❌ Microsoft Fluent | bonne | FAST | *non mesuré* | active | fort |
| **Spectrum web components** | 1.12.6 · 2026-11-09 · Apache-2.0 | ⚠️ | ❌ Adobe | très bonne | Lit | *non mesuré* | active | fort |
| **Ionic** (`@ionic/core`) | 9.0.15 · 2026-12-02 · MIT | ⚠️ | ❌ iOS/Material, orienté appli mobile | bonne | lourd (Stencil) | paquet 21 Mo | active | très fort, prend la main sur la navigation |
| **Headless** (ex. Zag `@zag-js/dialog` 1.49.0, MIT) | 2026-11-22 | ⚠️ machines d'état en ESM, à vendoriser par composant | à faire nous-mêmes | très bonne | 5-15 Ko par composant | — | active | moyen ; utile seulement pour combobox/command |
| **Natif** (`<dialog>`, `popover`, `<details>`, `command`/`commandfor`) | navigateurs 2025-26 | ✅ rien à vendoriser | à faire nous-mêmes | bonne pour dialog/popover ; menus et onglets : flèches à coder | 0 à ~300 l. maison | 0 | — | faible ; `@scope` dispo partout depuis Firefox 146 ; `commandfor` : Firefox 144, Safari 26.2 (Chrome plus tôt) → garder un repli JS pour les iPhone non à jour |
| **Port maison des tokens shadcn** (CSS pur sur nos tokens + markup/ARIA inspirés de Basecoat) | — | ✅ | ✅ si on suit les proportions | celle que nous codons (Basecoat sert de référence MIT) | ~300 l. `ui.js` | ~+600-900 l. CSS | nous | moyen, mais sans dette de collision |

**Tailwind v4, CLI autonome** (`tailwindcss`/`@tailwindcss/cli` 4.3.5, 2026-11-06, MIT ; binaire unique, taille
d'environ 100 Mo *non vérifiée*). Il scannerait nos gabarits dans `app.js` et générerait un CSS. Coût honnête :
une étape de build et un binaire à installer sur chaque poste de dev et en CI ; un CSS généré à commiter (sinon un
déploiement sans build casse) ; les classes construites dynamiquement (`'btn-' + kind`) échappent au scan ; les
utilitaires (`text-sm`, `rounded-md`, `gap-2.5`) contournent `assess_f.php` (qui ne lit que `app.css`) et
réintroduisent les tailles hors échelle que la 1.69.0 a chassées. **Non recommandé** pour l'appli. Seul usage
acceptable : chez le mainteneur, pour régénérer un CSS vendorisé (comme Milkdown), jamais au déploiement.
Un **CSS précompilé** (Basecoat `dist/*.cdn.min.css`) suffit si on veut ses styles.

**Icônes — Lucide** (`lucide-static` 1.88.0, 2026-12-05, ISC) : le sprite complet fait 640 Ko (2 506 symboles) →
on vendorise un **sous-ensemble** (~80 icônes, quelques dizaines de Ko) dans `vendor/lucide-1.88.0/sprite.svg` +
`LICENSE`, utilisé par `<svg><use href="vendor/…/sprite.svg#x"/></svg>` (même origine : OK avec la CSP) via un
helper `icon('x')`. Nos icônes sont déjà en 24×24 à trait (`stroke-width:1.8`, shadcn : 2) : la bascule est surtout
mécanique. Le script de découpe du sous-ensemble vit dans `web/vendor-src/lucide/`.

**Polices** (licence OFL-1.1, `@fontsource-variable/*` 5.3.0) : **Geist** variable, latin 29 Ko + latin-ext 17 Ko
(woff2) ; **Inter** variable, latin 48 Ko + latin-ext 85 Ko. Auto-hébergées dans `vendor/fonts/`, `font-display:swap`,
pile système en repli (l'appli doit rester lisible hors ligne avant mise en cache). Geist est le choix shadcn actuel
et le plus léger ; Inter a un meilleur historique de rendu à petite taille. Les deux couvrent le français.

## 4. Recommandation

**Retenu : un port maison « shadcn par les tokens », avec Basecoat comme référence et fournisseur ponctuel.**

1. Ajouter dans `app.css` un jeu de tokens au vocabulaire shadcn (`--background`, `--foreground`, `--card`,
   `--primary`, `--muted`, `--border`, `--ring`…) **alimentés par nos tokens** (`--surface`, `--ink`, `--accent`…),
   en clair et en sombre, avec notre mécanisme `data-theme` et la teinte par espace. L'échelle `--fs/--sp/--r/--h-btn`
   reste la seule source des tailles.
2. Restyler nos classes existantes (`.btn`, `.btn-primary`, `.btn-quiet`, `.seg`, menus, cartes, champs) avec les
   proportions shadcn, et ajouter les composants manquants avec un **markup et des attributs ARIA calqués sur
   Basecoat** (MIT, mention dans l'en-tête de fichier) : `dialog`/`sheet` sur `<dialog>`, menus et popovers sur l'API
   `popover`, onglets, interrupteur, toast, badge, tableau, squelette, état vide.
3. Comportements dans un petit `web/public/ui.js` maison (~300 l. : flèches dans menus/onglets/listes, piège de focus
   de repli, toasts, `commandfor` de repli). Pour les deux composants coûteux à bien faire (select riche/combobox,
   palette de commandes) : vendoriser **à la carte** `basecoat-css@1.3.0/dist/js/{combobox,command}.min.js`
   (12 + 3,8 Ko) dans `vendor/basecoat-1.3.0/` avec `LICENSE.md`.
4. Lucide en sous-ensemble, Geist auto-hébergé.

Pourquoi pas Basecoat entier : son preflight global modifierait l'ancienne UI, ses `.btn`/`.card`/`.field`
collisionnent avec 400+ usages, ses tailles Tailwind (`--text-sm`, rayon `calc(var(--radius) - …)`, bouton sm 32 px)
échappent à `assess_f.php` et feraient échouer `design.mjs` ; et `assess_f.php` exige que `.btn` soit défini dans
`app.css`. On obtient le même rendu en gardant la main sur l'échelle, la CSP et le hors ligne, sans dépendance
d'exécution.

**Repli** (si le port maison s'enlise ou si le rendu ne convainc pas) : vendoriser **Basecoat 1.3.0 complet**
(`basecoat-vega.cdn.min.css`, 30 Ko gzip, + `all.min.js`) chargé **uniquement** sous le drapeau, réécrit une fois
chez le mainteneur par un `web/vendor-src/basecoat/build.sh` qui (a) retire le preflight, (b) enveloppe tout dans
`@layer basecoat` et `@scope (.ui-next)`, (c) remappe ses variables sur nos tokens ; et basculer `.dark` sur `<html>`
à côté de `data-theme` (`app.js` l. 966). Prévoir d'étendre `assess_f.php` à ce fichier ou de l'en exempter
explicitement, et de régler `--h-btn-sm`.

Écartés : web components (Web Awesome, Fluent, Spectrum, Material — ce dernier en maintenance —, Ionic) pour le
look non-shadcn, le shadow DOM qui gêne nos tests Playwright et nos sélecteurs, et le poids ; Franken UI pour UIkit
et l'absence de release depuis janvier 2026 ; Oat pour son stylage global des éléments natifs ; Tailwind CLI pour
l'étape de build.

## 5. Introduction progressive, l'ancienne UI intacte

- **Drapeau** : `?ui=next` (mémorisé dans `localStorage`, `?ui=old` pour revenir, puis un réglage « Nouvelle
  interface (aperçu) » dans Réglages → Apparence). Lu **en tête d'`app.js`** (ou d'`i18n.js`, chargé avant) qui pose
  `document.documentElement.classList.add('ui-next')` ; pas de script en ligne (CSP).
- **Portée CSS** : tokens dans `:root.ui-next{…}` ; composants sous `.ui-next .btn{…}` (spécificité relevée, comme le
  recommande CLAUDE.md pour les menus) ou dans un bloc `@scope (.ui-next){…}`. Sans la classe, rien ne change. Les
  nouveaux fichiers (`ui.js`, police, sprite) ne sont chargés que sous le drapeau (`<link>`/`<script>` ajoutés par
  `app.js`, même origine).
- **Markup** : on garde les `id` et les classes « crochets » utilisés par le JS et les tests (`#board-new`,
  `.seg button[data-mode]`, `.kcol`, `.cal-day`, `#mb-lock`…) ; on change le style avant de changer la structure.
  Quand une vue doit changer de structure, un seul gabarit avec des variantes, pas deux copies.
- **Ordre** : fondations → shell → pages une par une ; chaque page migrée est livrée (version mineure, CHANGELOG,
  FAQ FR+EN si le visible change) et testée dans les deux modes.
- **Bascule** : drapeau par défaut à `next`, une version de recouvrement avec `?ui=old`, puis suppression des
  anciennes règles et de la classe `ui-next` (les sélecteurs `.ui-next X` redeviennent `X`).
- **PWA** : ajouter les nouveaux fichiers à `SHELL` dans `web/sw.template.js` ; tester sur téléphone en mode
  installé (barre du bas, `<dialog>` plein écran en « sheet », zones tactiles ≥ 40 px : règle U28, `app.css` l. 1948).

## 6. Effet sur les tests

- `tests/more/assess_f.php` : passe tel quel tant que tout reste en tokens dans `app.css`. À étendre pour lire
  aussi `ui.css`/`vendor/basecoat-*` si on en ajoute (sinon il ne voit rien). Si le propriétaire veut le rayon shadcn
  (10 px) au lieu de 12/6, c'est une **décision** qui change le test (l. 20), pas un écart à glisser dans un override.
- `tests/browser/design.mjs` : mesure les `.btn` contre `--h-btn`/`--h-btn-sm` calculés → reste vrai si les boutons
  `next` gardent les tokens. Ajouter une seconde passe en `?ui=next` sur les 14 vues, et des contrôles nouveaux :
  focus visible, contraste 4,5:1 dans les deux thèmes, menus et onglets au clavier, rien ne charge hors de `self`
  (écouter `page.on('request')`).
- `tests/browser/flows.mjs` : lancer la suite aussi avec le drapeau (variable du harnais, comme
  `TALIXIO_TEST_SERVER`) tant que les deux modes coexistent ; les sélecteurs d'`id` survivent.
- `tests/run.php` (i18n, l. ~413) : chaque libellé nouveau dans `fr.js`, `{placeholders}` identiques.
- Vendoring : un test qui vérifie que chaque fichier de `web/public/vendor/` a version + licence, et qu'aucune
  URL `https://` externe n'apparaît dans `app.html`/`app.css`/`ui.js`.

## 7. Effort estimé (jours-développeur, ce dépôt, un dev qui le connaît)

| Phase | Contenu | Jours |
|---|---|---|
| 0. Fondations | tokens shadcn ↔ nos tokens (clair/sombre/teinte), drapeau, Geist, sous-ensemble Lucide + `icon()`, `ui.js`, SW, extension des tests (assess_f, design.mjs en double passe, vendoring) | 5-7 |
| 1. Composants | bouton, champ, select, case, interrupteur, carte, badge, tableau, onglets/`seg`, dialog/sheet, menu/popover, toast, squelette, état vide, combobox (Basecoat JS) | 4-6 |
| 2. Shell | rail repliable, menu compte, « Plus », sélecteur d'espace, barre du bas mobile, connexion | 3-4 |
| 3. Pages | Chat 3-4 · Réglages 5-7 · Pilotage 5-7 · Tableau + calendrier + éditeur de tâche 4-5 · Bibliothèque + lecteur + thème Milkdown 3-4 · Tâches 2 · Mémoire 2 · Confidentialité 1,5-2 · Travaux + Activité 2-3 · Mail, Personnes, Apps, Notifications 2-3 · Admin 1-1,5 | 31-41 |
| 4. Bascule | défaut `next`, retrait de l'ancien CSS et du drapeau, FAQ FR+EN, captures (`docs/design/screens-*`), ROADMAP, CHANGELOG | 3-4 |
| **Total** | | **≈ 46-62 j** (≈ 10-12 semaines à un dev) |

Le repli Basecoat complet ne fait gagner que sur la phase 1 (~3 j) et coûte autant ailleurs (collisions, tests,
script de réécriture) : il ne change pas l'ordre de grandeur.

## Sources

- Registre npm (versions, dates, licences, tailles mesurées) : `registry.npmjs.org/{basecoat-css, franken-ui,
  @knadh/oat, daisyui, @awesome.me/webawesome, @shoelace-style/shoelace, @material/web, @fluentui/web-components,
  @spectrum-web-components/bundle, @ionic/core, @zag-js/dialog, shadcn, @radix-ui/react-dialog, tailwindcss,
  @tailwindcss/cli, lucide-static, @fontsource-variable/inter, @fontsource-variable/geist}`.
- README de `basecoat-css` 1.3.0 (paquet npm).
- Material Web en maintenance : https://github.com/material-components/material-web/discussions/5642
- Oat : https://raw.githubusercontent.com/knadh/oat/master/README.md
- `@scope` (Firefox 146), `command`/`commandfor` (Firefox 144, Safari 26.2) : https://web.dev/blog/web-platform-12-2025
