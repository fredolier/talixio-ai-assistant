# Direction C — « Cockpit »

## Intention (5 lignes)

1. Un poste de pilotage : une barre latérale **sombre teintée** (même en thème clair) qui encadre un contenu calme.
2. Une seule couleur de marque, l'**iris** (+ un dégradé iris → aurore réservé au logo, au filet du haut et au « Nouveau »).
3. L'activité des agents se **lit d'un coup d'œil** : 4 statuts (en cours, à vous, terminé, échec), toujours icône + libellé.
4. Densité « power user » : boutons de 32 px, listes à 13 px, détails techniques en **Geist Mono**, raccourcis affichés.
5. Clavier d'abord : ⌘K partout, ⌘N, ⌘F, ⌘I (inspecteur), ⌘↵ (approuver), `/` et `@` dans le compositeur.

## Fichiers

| Fichier | Rôle |
|---|---|
| `tokens.css` | Jeu de tokens complet, clair et sombre, nommé comme shadcn + échelle Talixio |
| `index.html`, `mockup.css`, `mockup.js` | Maquette de la coquille et de la Discussion. Responsive : ≥ 1280 px avec 4 colonnes, 761-1279 px sans liste ni inspecteur, ≤ 760 px en mobile avec barre du bas. Barre d'outils (bas droite) : thème, aperçu mobile 390 px, ⌘K |
| `palette.html` | Ouvre la maquette avec la palette ⌘K (`index.html#palette`) |
| `logos.html`, `logo/` | 3 logos (marque + logotype, version inverse, icône 512 px) ; `logo/README.md` |
| `fonts/` | Geist et Geist Mono variables, sous-ensemble latin (52 Ko au total), licence OFL dans `fonts/OFL.txt` |
| `shots/` | Captures à ×2 : `desktop-dark` (bas du fil), `desktop-light` (haut du fil), `mobile-dark`, `palette`, `logos` |
| `shots.mjs` | Script Playwright des captures ; échoue si une requête sort de `file://` et signale tout débordement horizontal |

Aucune URL externe : icônes Lucide 1.88.0 (ISC) copiées en sprite dans la page, polices locales. Les PNG ont été réduits
à 256 couleurs (Pillow) pour tenir sous 1,5 Mo.

## Palette

Contraste WCAG 2.x calculé (rapport de luminance relative). Cible AA : 4,5:1 pour le texte, 3:1 pour les éléments
d'interface et le texte ≥ 18,66 px gras.

### Sombre (thème de référence)

| Token | Hex | Usage | Contraste |
|---|---|---|---|
| `--background` | `#0F0F13` | contenu | — |
| `--foreground` | `#EDEDF1` | texte | **16,38:1** sur fond |
| `--muted-foreground` | `#9B9BA7` | texte secondaire | **6,96:1** sur fond, 6,62 sur carte, 6,16 sur `--muted` |
| `--card` / `--popover` / `--muted` | `#15151A` / `#18181E` / `#1C1C23` | surfaces | — |
| `--border` / `--border-strong` | `#26262E` / `#34343E` | séparateurs | décoratifs (1,4-1,6:1) |
| `--primary` | `#5B57EB` | bouton primaire, non-lus | blanc dessus **5,24:1** ; contre le fond 3,65:1 (forme du bouton ≥ 3:1) |
| `--primary-text` | `#A5A3FF` | liens, sélection, curseur | **8,45:1** sur fond, 8,04 sur carte |
| `--ring` | `#8B88FF` | anneau de focus | **6,43:1** sur fond |
| `--sidebar` | `#09090F` | barre latérale (les deux thèmes) | texte `#E7E7EE` **16,13:1**, secondaire `#8E8EA0` **6,17:1** (5,47 sur l'élément actif) |

### Clair (contenu clair, barre latérale sombre)

| Token | Hex | Usage | Contraste |
|---|---|---|---|
| `--background` | `#FFFFFF` | contenu | — |
| `--foreground` | `#0D0D12` | texte | **19,38:1** |
| `--muted-foreground` | `#5E5E6C` | texte secondaire | **6,38:1** sur blanc, 5,81 sur `--muted` `#F4F4F7`, 6,01 sur `--surface-2` |
| `--border` | `#E4E4EA` | séparateurs | décoratif |
| `--primary` | `#4F46E5` | bouton primaire | blanc dessus **6,29:1** ; contre le fond 6,29:1 |
| `--primary-text` | `#4338CA` | liens, sélection | **7,90:1** |
| `--ring` | `#4F46E5` | focus | **6,29:1** |

### Statuts (texte sur leur fond teinté, lui-même sur `--background`)

| Statut | Icône Lucide | Sombre | Clair |
|---|---|---|---|
| En cours | `loader-circle` (tourne) | `#5CB8FF` · **7,39:1** | `#0A66C2` · **4,94:1** |
| En attente de vous | `hand` | `#F5B544` · **8,53:1** | `#995400` · **5,04:1** |
| Terminé | `circle-check-big` | `#4ED08E` · **8,03:1** | `#137A47` · **4,69:1** |
| Échec | `circle-alert` / `circle-x` | `#FF7A7A` · **6,43:1** | `#C42B2B` · **4,82:1** |
| Inactif | — | `#9B9BA7` | `#5E5E6C` |

Badge « À traiter » : encre `#1A1206` sur ambre `#F5B544`, **10,22:1**.
Marque : iris `#5B57EB`, aurore `#22C3E6`, dégradé `#6D5BF5 → #4F6BF0 → #22C3E6` (135°).

## Typographie

Geist (interface) et Geist Mono (identifiants d'outils, modèles, heures, tailles, raccourcis). 3 graisses : 400 / 500 / 600.

| Token | Taille / interligne | Usage |
|---|---|---|
| `--fs-1` | 12 / 16 | méta, badges, étiquettes de groupe (capitales, +0,06 em) |
| `--fs-2` | 13 / 18 | navigation, listes, boutons — la taille « cockpit » |
| `--fs-3` | 14 / 22 | messages, texte courant (15 / 23 sur mobile) |
| `--fs-4` | 16 / 24 | titres de bloc, titre de validation, champ de la palette |
| `--fs-5` | 20 / 28 | titres de section |
| `--fs-6` | 24 / 32 | titre de page |
| `--fs-7` | 32 / 40 | écrans vides, connexion |

Espacement : pas de 4 px (`--sp-1` à `--sp-12`). Rayons : `--r-sm` 6 px (contrôles), `--r` 12 px (cartes, dialogues,
compositeur), `--r-pill`. Hauteurs : `--h-btn` 32, `--h-btn-sm` 28, `--h-btn-lg` 44 (mobile). Focus : anneau 2 px
décalé de 2 px (`--focus-ring`), recalculé dans la barre latérale.

## Composants montrés

- **Coquille** : barre latérale groupée (Travailler / À traiter / Automatiser / Assistant), contexte assistant › espace,
  « Rechercher… ⌘K », « Nouveau ⌘N », badge unique À traiter, indicateur vivant sur Travaux, compte avec pastille du
  processus d'arrière-plan.
- **Liste de discussions** (espaces) : pastille de couleur, aperçu, heure mono, non-lus, statut d'agent par icône.
- **Barre du haut** : espace, modèle en mono, badge de confidentialité calme, ⌘F, inspecteur.
- **Fil** : bulle utilisateur, réponse sans carte (markdown : titre, gras, liste numérotée), carte d'actions repliable
  (3 outils, durée), puces de sources, actions sur la réponse (Créer une tâche, Enregistrer dans Fichiers, copier,
  régénérer), **carte de validation** « Envoyer ce mail à Hélène Dumas ? » (Approuver ⌘↵ / Modifier / Refuser), réponse
  **en cours** (statut, curseur, étape `tasks.create`).
- **Compositeur** : joindre, choix du modèle, **un seul micro**, envoyer/arrêter ; aide clavier dessous. Sur mobile, une
  seule ligne de 40 px : joindre, micro, envoyer.
- **Inspecteur** : travaux de l'espace (4 statuts, progression, Réessayer), fichiers, propriétés de l'espace.
- **Mobile 390 px** : barre du haut (menu, espace, recherche, +, contexte), barre du bas à 5 (Discussion · Tâches ·
  À traiter · Fichiers · Plus).
- **Palette ⌘K** : portées en pilules, sections Aller à / Actions / Conversations et mémoire / Fichiers, surlignage,
  raccourcis, pied d'aide ; flèches ↑↓ fonctionnelles dans la maquette.
- Contrôle segmenté, puces, kbd, statuts, cartes, listes.

## Ce qui le rend « pro »

- **Retenue** : neutres vraiment gris, une couleur pour l'action, le dégradé seulement sur la marque. Pas de carte
  autour des réponses, ombres réservées à ce qui flotte (compositeur, palette).
- **Rythme serré mais régulier** : tout sur la grille de 4 px, hauteurs fixes 28/32/44, alignements à gauche nets.
- **La couche technique assumée** : la mono pour ce qui est machine (`mail.send`, `claude-sonnet-4.5`, `00:42`, `212 Ko`)
  donne la précision d'un Vercel/Raycast sans tout rendre technique.
- **L'état du système toujours visible et jamais bruyant** : un point qui pulse sur Travaux, un badge ambre unique,
  des statuts dans l'inspecteur ; la couleur n'arrive que quand quelque chose vous attend ou échoue.
- **Confiance** : la validation est l'élément le plus visible de l'écran (halo ambre), et dit « Rien ne part sans votre
  accord ».

## Risques et faiblesses (honnêtement)

- **Sombre d'abord** : la barre latérale sombre en thème clair divise ; certains y verront un outil de développeur. Le
  thème clair est soigné mais reste « second ».
- **Densité** : 13 px et des boutons de 32 px conviennent aux habitués ; un public moins technique peut trouver l'écran
  chargé à 1440 px avec 4 colonnes (prévoir l'inspecteur fermé par défaut sous 1600 px ?).
- **Mono** : utile mais à doser ; trop d'identifiants (`tasks.create`) peut faire « console ». Les identifiants d'outils
  devraient être masquables (réglage « Afficher les détails techniques »).
- **Iris proche de l'indigo Tailwind** : la teinte seule est peu distinctive ; la singularité repose sur le dégradé
  iris → aurore et le logo. À trancher avec la direction artistique.
- **Bordures** : `--border`/`--input` sont décoratives (≈1,3-1,6:1). Les champs se distinguent par leur fond et leur
  ombre ; un champ isolé sur fond identique devrait passer à `--border-strong` + fond `--input-bg` pour le critère 1.4.11.
- **Écarts aux tests actuels** : `--h-btn` passe de 36 à **32 px** (décision : `design.mjs` lit le token, mais la règle
  U28 « cibles ≥ 40 px » ne vaut que sur mobile, où on passe à 44). Les rayons restent 6/12 (compatibles `assess_f.php`).
  Les tailles 11 px (kbd, heures mono, étiquettes de groupe) sont **hors échelle** : il faut un `--fs-0: 11px` ou les
  remonter à 12 px. Idem 15 px du texte mobile (`--fs-3m`).
- **Logo** : les logotypes sont du Geist vectorisé sans réglage d'approche ; un dessin optique est à prévoir. Logo B
  trop fin sous 24 px, logo C se lit « ✕ » en petit.
- Maquette statique : pas d'états de survol/menus ouverts au-delà de la palette, pas de vue tablette capturée.

## Correspondance avec le plan technique (port maison « shadcn par les tokens »)

| Token shadcn | Ici | Remarque |
|---|---|---|
| `--background`, `--foreground` | idem | |
| `--card`, `--card-foreground`, `--popover`, `--popover-foreground` | idem | |
| `--primary`, `--primary-foreground` | idem | + `--primary-hover`, `--primary-text` (accent texte), `--primary-soft` |
| `--secondary`, `--secondary-foreground` | idem | bouton par défaut |
| `--muted`, `--muted-foreground` | idem | + `--subtle-foreground` (décoratif uniquement) |
| `--accent`, `--accent-foreground` | idem | survol neutre, au sens shadcn (pas la couleur de marque) |
| `--destructive`, `--destructive-foreground` | idem | |
| `--border`, `--input`, `--ring` | idem | + `--border-strong`, `--input-bg` |
| `--radius` | `= --r` (12 px) | contrôles en `--r-sm` (6 px) : pas de `calc(var(--radius) - n)` |
| `--sidebar`, `--sidebar-foreground`, `--sidebar-primary`, `--sidebar-accent`, `--sidebar-accent-foreground`, `--sidebar-border`, `--sidebar-ring` | idem | les noms du composant Sidebar de shadcn ; toujours sombres |
| — | `--status-{running,waiting,done,failed,idle}` (+ `-bg`) | extension Talixio, une paire par statut |
| — | `--fs-n`, `--sp-n`, `--r-*`, `--h-btn*`, `--bp-*` | échelle Talixio conservée, seule source des tailles |

Mise en œuvre : les tokens vont dans `:root.ui-next` / `.ui-next[data-theme=light]` (drapeau `?ui=next`), les classes de
la maquette (`.btn`, `.btn-primary`, `.btn-quiet`, `.small`, `.seg`, `.status`, `.chip`, `.kbd`) reprennent les noms
existants d'`app.css` ; Lucide en sous-ensemble via `icon('x')` ; Geist auto-hébergé dans `vendor/fonts/` (+ ajout à
`SHELL` du service worker) ; palette sur `<dialog>` natif avec le schéma ARIA combobox/listbox de Basecoat
(`aria-activedescendant`), comme dans la maquette.
