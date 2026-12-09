# Direction B — « Chaleureux »

Maquette statique, haute fidélité, de la coquille et de la page **Discussion** de Talixio. Ouvrir `index.html`
dans un navigateur (aucune requête externe) ; la petite barre en bas à droite bascule **Sombre**, **Mobile**
(cadre 390 × 844, même balisage), **Flux terminé**, et ouvre la palette **⌘K** (aussi `Ctrl K` ou `/`).
`palette.html` ouvre directement la maquette avec la palette. Paramètres : `?theme=dark`, `?view=mobile`,
`?state=idle`, `?palette=1`.

## L'intention en 5 lignes

1. Un assistant à qui l'on confie ses mails et son agenda doit d'abord **rassurer** : fonds sable, encre presque
   noire, ombres chaudes, rien qui clignote sauf ce qui travaille.
2. **Une seule couleur d'action**, l'*Encre* (indigo profond) : bouton primaire, focus, sélection. Tout le reste est
   neutre et chaud ; les couleurs sémantiques (vert, ambre, rouge) ne servent qu'à l'état.
3. **Le contenu d'abord** : réponses sans carte, sur le fond, à 68 caractères ; seules les choses sur lesquelles on
   agit (carte d'action, validation, compositeur, menus) flottent avec une ombre.
4. **Une voix humaine** : Inter pour l'interface, une serif fine (Instrument Serif) réservée à la marque et aux
   très grands titres (salut de l'état vide, pages d'accueil) — jamais dans l'interface courante.
5. **La confiance en silence** : un bouclier vert discret, une phrase sous le compositeur (« Rien d'irréversible
   sans votre accord »), et la validation **dans le fil**, avec le mail rendu lisible, jamais en JSON.

## Palette

Neutres « pierre / sable » chauds + une signature **Encre `#3B44B0`**.

**Pourquoi l'encre et pas la terracotta** : la terracotta est la couleur évidente du « chaleureux », mais elle
est voisine du rouge d'erreur et du « Refuser » (risque de confusion sur la carte de validation) et rappellerait
Claude.ai. Le bleu-indigo, complémentaire des sables, dit *fiabilité* (mail, agenda, données), reste lisible à
7,3:1 et laisse le chaud aux neutres. La terracotta survit en touche d'identité (point pêche du logo, pastille
d'un espace).

Contrastes WCAG 2.x calculés (`L1+0,05 / L2+0,05`) :

| Rôle (token shadcn) | Clair | Contraste | Sombre | Contraste |
|---|---|---|---|---|
| `--background` | `#F7F5F1` | — | `#171513` | — |
| `--card` / `--popover` | `#FFFFFF` | — | `#1F1C19` / `#25221E` | — |
| `--sidebar` | `#F0EDE7` | — | `#1C1A17` | — |
| `--foreground` sur fond | `#1F1B16` | **15,7:1** AAA | `#F0EBE3` | **15,4:1** AAA |
| `--foreground` sur carte | | 17,1:1 | | 14,3:1 |
| `--muted-foreground` sur fond | `#6B635A` | **5,4:1** AA | `#A69D92` | **6,8:1** AA |
| `--muted-foreground` sur barre latérale | | 5,1:1 AA | | 6,5:1 AA |
| `--muted-foreground` sur `--muted` | `#6B635A` / `#F0EDE7` | 5,1:1 AA | `#A69D92` / `#29251F` | 5,7:1 AA |
| `--primary` (texte, lien) sur fond | `#3B44B0` | **7,3:1** AAA | `#A3A9FF` | **8,4:1** AAA |
| `--primary-foreground` sur `--primary` | `#FFFFFF` | **8,0:1** AAA | `#171513` | **8,4:1** AAA |
| `--selected-foreground` sur `--selected` | `#2A2F7C` / `#E5E6F7` | 9,5:1 | `#D3D6FF` / `#262846` | 10,1:1 |
| `--bubble-foreground` sur `--bubble` | `#1F1B16` / `#EAE6DF` | 13,8:1 | `#F0EBE3` / `#2B2723` | ≈ 12:1 |
| `--destructive` sur fond | `#B42318` | 6,0:1 | `#F07A6A` | 6,7:1 |
| `--warning` sur fond | `#9A5B06` | 5,0:1 | `#E2A94A` | 8,7:1 |
| `--success` sur fond | `#2E7650` | 5,0:1 | `#6BC495` | 8,6:1 |
| `--icon` (non-texte, ≥ 3:1) | `#8B8276` | 3,5:1 | `#8F877C` | 5,1:1 |
| `--ring` (focus, ≥ 3:1) | `#3B44B0` | 7,3:1 | `#A3A9FF` | 8,4:1 |
| `--border` / `--input` | `#E4DED5` / `#D8D1C6` | décoratif (1,5:1) | `#34302A` / `#45403A` | décoratif |

Les bordures sont volontairement faibles (séparateurs) : aucun contrôle ne dépend d'elles seules — les champs ont un
fond carte + une ombre, et le focus est un anneau Encre de 2 px décalé de 2 px.

Couleurs d'espaces (pastilles de 8 px uniquement, jamais du texte) : argile `#C2410C`, encre `#3B44B0`,
sauge `#2E7650`, ocre `#A16207`, prune `#9D174D`, lagune `#0E7490` (versions éclaircies en sombre).

## Typographie

- **Inter** variable (latin, 48 Ko) pour toute l'interface, approche `-0,011em`.
- **Instrument Serif** 400 (latin, 21 Ko) : mot-symbole, salut de l'état vide, titres d'accueil. Jamais sous 24 px.
- Les deux viennent de `@fontsource` 5.3.0 (OFL 1.1), copiées dans `fonts/` (69 Ko au total, licence incluse).

| Token | Taille | Usage | Interligne / graisse |
|---|---|---|---|
| `--fs-1` | 12 px | badges, heures, légendes | 1,4 · 500 |
| `--fs-2` | 13 px | métadonnées, sous-titres, palette | 1,4 · 400/500 |
| `--fs-3` | 14 px | interface par défaut, navigation | 1,4 · 500 |
| `--fs-4` | 16 px | messages, champs, titres de barre | 1,6 (lecture) · 400/600 |
| `--fs-5` | 20 px | titres de section | 1,2 · 600 |
| `--fs-6` | 24 px | titre de page | 1,2 · 600 |
| `--fs-7` | 32 px | titre d'accueil (serif) | 1,1 · 400 |
| `--fs-8` | 40 px | salut de l'état vide (serif) | 1,1 · 400 |

Trois graisses seulement (400 / 500 / 600). Libellés de groupe en petites capitales 11 px espacées (`--tracking-caps`).

Espacement en pas de 4 px (`--sp-1…6`, puis `--sp-8/10/12/16` = 32/40/48/64) ; rayons `--r-xs` 4, `--r-sm` 8,
`--radius`/`--r` 12, `--r-lg` 16 (compositeur, carte de validation), `--r-xl` 20 (palette, feuilles) ; boutons à
10 px. Ombres teintées terre (`rgb(60 40 20 / …)`), jamais grises froides.

## Ce que montre la maquette

- **Coquille** : barre latérale 248 px groupée *Travailler / À traiter / Automatiser / Assistant*, marque +
  sélecteur d'assistant, **contexte d'espace unique** (« Espace · Clients »), **Rechercher ⌘K**, **+ Nouveau** (N),
  badges (un par entrée d'*À traiter*, compteur discret ailleurs, pastille « 2 en cours » pour les Travaux), puce de
  compte avec **pastille d'état du worker** (fini la ligne rouge permanente).
- **Colonne Discussions** (espaces avec non-lus, archivés en bas) — conforme à `ux-architecture.md` §4.2.
- **Barre du haut** d'une ligne : titre, sous-titre sans jargon, pilule de confidentialité « Business », recherche
  dans la discussion, bascule de l'inspecteur, menu ⋯.
- **Fil** : séparateur de jour, bulle utilisateur **neutre**, réponse **sans carte** (markdown : paragraphes, titres,
  listes à puces et numérotées), **étapes d'outils repliées** en une pilule (« A consulté l'agenda, 6 mails et
  2 fichiers »), **carte d'action** (note enregistrée + « Ouvrir »), barre d'actions (copier, régénérer, utile,
  **Faire…**, bouclier « Resté en Europe »).
- **Carte de validation dans le fil** : verbe + objet en titre (« Envoyer ce mail à Claire Dupont ? »), état et
  ancienneté, destinataire en puce, objet, **mail rendu**, compte d'envoi, puis ⋯ (Toujours autoriser…) ·
  *Refuser* · **Approuver et envoyer** — le primaire à droite, « Toujours autoriser » hors de portée du mauvais clic.
  En état « Flux terminé », l'ajout demandé est surligné dans le mail (`<ins>`).
- **Flux en cours** : libellé d'étape en *shimmer* avec icône qui tourne, texte en cours avec curseur, bouton
  Envoyer devenu **Arrêter**.
- **Compositeur** : un seul conteneur, joindre, choix du modèle, **un seul micro**, Envoyer/Arrêter dans le champ ;
  tient dans 390 px.
- **Inspecteur** 320 px : travaux en cours (barre de progression), à valider, fichiers de l'espace (vignettes de type),
  réglages de l'espace.
- **Mobile 390 px** : barre du haut 52 px (espace ▾ · loupe · contexte · +), avatar masqué, carte de validation
  repliée en deux rangées, compositeur de 20 px de rayon, **barre du bas à 5** (Discussion · Tâches · À traiter
  (badge) · Fichiers · Plus). Aucun débordement horizontal (vérifié automatiquement par `shots.mjs`).
- **Tablette (761-1279 px)** : barre latérale en icônes avec badges, colonne et inspecteur repliés (`tablet-light.png`).
- **Palette ⌘K** (`<dialog>` natif) : champ, portée « Tous les espaces », groupes *Aller à · Actions · Discussions et
  mémoire · Fichiers · Tâches*, correspondances soulignées en Encre, élément actif voilé, pied avec raccourcis ;
  flèches au clavier, Échap, clic hors de la boîte. Plein écran ou presque sur mobile.
- **Logos** : trois propositions, voir `logo/README.md`.

## Ce qui le rend « pro »

- Une hiérarchie qui tient sans couleur : 3 graisses, 8 tailles, l'accent n'apparaît que là où l'on agit
  (on le compte : Approuver, la sélection de la palette, le lien « Tout voir », le focus).
- Des surfaces à deux niveaux seulement (fond / carte qui flotte) et des ombres chaudes très douces au lieu d'un
  quadrillage de bordures.
- Le fil se lit comme un document (68 caractères, interligne 1,6) et pas comme un formulaire.
- Des détails de produit payant : heure discrète, pastille de non-lus, vignettes de type de fichier, compteur
  ⌘K / N visibles, espaces insécables fines avant « ? » et « : », micro-texte de réassurance.
- Le même balisage sert le bureau, la tablette et le mobile (container queries) : ce n'est pas un bureau rétréci.

## Risques et faiblesses (honnêtement)

- **Le sable peut paraître « beige »** sur des écrans mal calibrés ou à côté d'apps très blanches ; en plein soleil
  sur téléphone, les surfaces `--muted` et `--bubble` se distinguent peu. À tester sur appareils réels.
- **La serif est un pari** : charmante dans le logo, elle peut sembler « éditoriale » ou précieuse si elle déborde
  de son rôle. Règle stricte : marque et ≥ 32 px uniquement. Elle ne couvre que le latin (pas de latin-ext ici).
- **L'indigo est sûr mais attendu** (Linear, Stripe, Things…) : l'identité vient surtout des neutres chauds et du
  logo, moins de la couleur.
- **Densité** : à 1440 px avec colonne + inspecteur, le fil n'a que 600 px ; l'inspecteur devra être repliable et
  se souvenir de son état. Sous 1280 px, la colonne Discussions disparaît (l'accès passe par le contexte d'espace).
- **Mode sombre** : les cartes et le fond sont proches (`#1F1C19` sur `#171513`) ; l'élévation repose sur les
  bordures plus que sur les ombres. Les badges Encre clairs sur fond sombre sont un peu « néon » à côté du reste.
- **Rayons** : la proposition demande 8 / 10 / 12 / 16 / 20 px alors que `tests/more/assess_f.php` n'accepte que
  6, 12 et pilule : c'est une **décision d'échelle** à prendre (et un test à modifier), pas un écart à glisser.
  Idem pour `--h-btn-sm` (28 px, conservé) et les nouveaux paliers `--fs-5…8`, `--sp-8…16`.
- Le *shimmer* et le curseur clignotant sont coupés par `prefers-reduced-motion` dans les tokens, mais la maquette
  ne gère pas encore les variantes à fort contraste (`forced-colors`).
- Le 3ᵉ logo introduit une seconde couleur (argile) contraire à la règle « un accent ».

## Correspondance avec le plan technique (`tech-components.md`)

- `tokens.css` utilise **les noms shadcn** : `--background`, `--foreground`, `--card(-foreground)`,
  `--popover(-foreground)`, `--primary(-foreground)`, `--secondary(-foreground)`, `--muted(-foreground)`,
  `--accent(-foreground)`, `--destructive(-foreground)`, `--border`, `--input`, `--ring`, `--radius`, et la famille
  `--sidebar-*`. Ajouts propres au produit : `--selected(-foreground)` (sélection voilée Encre, distincte du survol
  `--accent` comme chez shadcn), `--bubble`, `--success/--warning(-soft)`, `--icon`, `--space-1…6`.
- **Thème** : `[data-theme="dark"]` sur `<html>` (mécanisme actuel d'`app.js`) **et** `.dark` (vocabulaire
  shadcn/Basecoat), plus `prefers-color-scheme` par défaut. Pour le drapeau `?ui=next`, il suffit de préfixer
  `:root` par `:root.ui-next`.
- **Échelle existante conservée et étendue** : `--fs-1…`, `--sp-1…6`, `--r-sm`, `--r`, `--r-pill`, `--h-btn` (36),
  `--h-btn-sm` (28) gardent leur nom ; `.btn`, `.btn-primary`, `.btn-quiet` (ici `.btn-ghost`), `.small` gardent
  leur rôle. Nouveaux tokens à faire valider : `--fs-5…8`, `--sp-8/10/12/16`, `--r-xs/--r-lg/--r-xl`,
  `--h-btn-lg`, `--h-input`, `--shadow-*`, `--focus-ring`, `--dur-*`, et les points de rupture `--bp-*`
  (documentaires ; la maquette utilise des **container queries** à 760 / 1279 px).
- **Icônes** : sprite `<symbol>` au style **Lucide** (24×24, trait 1,75, bouts ronds), appelé par
  `<svg><use href="#i-…">` — exactement le schéma `vendor/lucide-x/sprite.svg` + helper `icon()` prévu.
- **Composants natifs** : la palette est un `<dialog>` avec `showModal()`, `role="combobox"`/`listbox`/`option` et
  `aria-activedescendant` ; les menus (espace, compte, ⋯) sont marqués `aria-haspopup` et sont prévus sur l'API
  `popover`. La palette pourrait reprendre `basecoat command.min.js` comme le recommande l'étude.
- **Polices** auto-hébergées `font-display: swap` + pile système en repli, conformes à la CSP (`font-src 'self'`).
- Aucune URL externe dans le dossier (vérifié par `shots.mjs`, qui échoue sur toute requête hors `file:`/`data:`).

## Fichiers

```
README.md            ce document
tokens.css           jeu de tokens complet (clair + sombre)
mockup.css           composants et gabarits de la maquette
mockup.js            thème, mode mobile, état du flux, palette ⌘K (aucune requête)
index.html           coquille + Discussion (bureau / tablette / mobile)
palette.html         ouvre index.html avec la palette
fonts/               Inter variable + Instrument Serif (latin, OFL 1.1)
logo/                3 logos (clair, sombre, icône 512) + logos.html + README.md
shots/               captures (2×) ; shots.mjs les régénère, compress.py les allège (256 couleurs)
```

Captures : `desktop-light`, `desktop-dark`, `desktop-light-tall` (fil entier), `tablet-light`, `mobile-light`
(flux terminé, validation), `mobile-streaming`, `mobile-dark`, `palette`, `palette-mobile`, `logos`.
