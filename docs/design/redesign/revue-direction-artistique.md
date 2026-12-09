# Refonte — revue de direction artistique (coquille + Discussion)

Revue des trois directions de `proposals/` (`a-sobre`, `b-chaleureux`, `c-cockpit`), le 2026-12-06. Sources : les
24 captures de `proposals/*/shots/` (A : 9, B : 10, C : 5), les trois `README.md`, `tokens.css` et `mockup.css`,
`ux-architecture.md`, `ux-audit.md`, `tech-components.md`, `tests/more/assess_f.php`, `tests/browser/design.mjs`.
Aucune page n'a été modifiée. Comparaison côte à côte (bureau clair) : `comparaison.png`.

![Les trois directions, bureau clair](comparaison.png)

## En bref

1. **On construit sur A « Sobre »** : la plus vendable auprès d'un public pro non technique, la meilleure lecture du
   fil, la plus proche du plan technique (noms shadcn, `data-theme` + `.dark`, boutons 36/28).
2. Son point faible est la marque. On le corrige en faisant de la sarcelle (déjà notre `--accent` `#0e7c6b`) la couleur
   du bouton primaire, et en reprenant de B la **carte de validation** et le ton rassurant.
3. On reprend de C le **système de statuts d'agents** (4 états, icône + libellé), la carte « 3 actions · Terminé »
   repliable, et les actions visibles sous la réponse (« Créer une tâche », « Enregistrer dans Fichiers »).
4. Logo : **monogramme « T. »** de A, avec une reprise de dessin (brief plus bas).
5. Échelle : boutons **36/28** (44 au doigt), rayons **6/12/pilule** inchangés, typo **12-13-14-16-20-24-32**, plus de
   11 ni de 15 px, bordure des champs **≥ 3:1** (`--input` distinct de `--border`).

## Notes (1 à 5)

| Critère | A Sobre | B Chaleureux | C Cockpit |
|---|---|---|---|
| Aspect pro, vendable | **5** | 4 | 4 |
| Singularité de la marque | 2 | **4** | **4** |
| Lisibilité du fil | **5** | **5** | 3 |
| Clarté des validations / confiance | 4 | **5** | **5** |
| Lisibilité de l'état des agents | 3 | 3 | **5** |
| Mobile | **4** | **4** | 3 |
| Mode sombre | 4 | 3 | **5** |
| Accessibilité (contraste, focus, champs) | 3 | 3 | 3 |
| Accord avec le plan technique et nos tests d'échelle | **4** | 2 | 3 |
| Qualité des logos | **4** | 3 | 3 |
| **Total /50** | **38** | 36 | **38** |

A et C sont à égalité brute. A l'emporte parce que les critères qui pèsent le plus pour Talixio sont la lecture du
fil (le cœur du produit), le public (des pros non techniciens, `ux-audit.md` : « jargon ») et le coût de mise en
œuvre. C gagne sur des critères qu'on peut **emprunter** (statuts, sombre) ; ses défauts (densité, jargon, barre
sombre) sont dans sa structure.

### Justifications (ce qui a été vu)

**A — Sobre**
- *Pro* : gris zinc neutres, Geist, hiérarchie par la graisse, rien de superflu (`desktop-light`, `desktop-light-top`).
  C'est l'écran qui ressemble le plus à un produit payant « sûr ».
- *Marque* : la sarcelle n'apparaît qu'à 4-5 endroits (Envoyer, barre de progression, pastilles) ; le bouton primaire
  est noir. Sans le logo, c'est un gabarit shadcn (le README le dit lui-même).
- *Fil* : réponse sans carte, 16 px, interligne large, ~70 caractères ; markdown propre (titres, puces, liste
  numérotée, gras sur les chiffres). Étapes repliées « A consulté 4 sources » avec icônes de source.
- *Validations* : carte dans le fil, verbe + objet (« Envoyer ce mail à Claire Verdier ? »), badge « En attente »,
  À / Objet, aperçu du mail, compte d'envoi et ancienneté, « Toujours autoriser » caché dans ⋯. Mais le corps du mail
  est **coupé en fondu** après deux lignes, et le rappel « 1 validation en attente · Voir » flotte au-dessus du
  compositeur et masque le texte du fil (`tablet-light`).
- *Agents* : spinner + barre de progression + « Étape 3 sur 5 » dans l'inspecteur, « en train d'écrire » et
  « Lecture de CGV_2026.pdf » dans le fil. Aucun état d'échec ni « à vous » montré.
- *Mobile* : barre du haut 52 px, barre du bas à 5 conforme à l'IA, boutons Refuser/Approuver pleine largeur, pas de
  débordement (`mobile-light`, `mobile-dark`). Palette plein écran propre (`palette-mobile`).
- *Sombre* : propre, le primaire s'inverse (bouton blanc). La sarcelle `#2dd4bf` est très lumineuse sur le bouton
  Envoyer (`mobile-dark`).
- *A11y* : `:focus-visible` global (anneau 2 px décalé), textes secondaires ≥ 5,4:1. **Bordure des champs 1,27:1**
  (calculé : `#e4e4e7` sur blanc), non conforme au critère 1.4.11 si l'ombre ne suffit pas. Tailles 10 et 11 px dans
  `mockup.css`.
- *Plan technique* : noms shadcn, `--brand` séparé de `--accent` (bon choix), `.dark` et `[data-theme=dark]`,
  `--h-btn` 36 / 28. Écarts : rayons 4/8/10/14 (le test n'accepte que 6/12/pilule), `--fs-1…7` change les valeurs.
- *Sidebar* : l'entrée s'appelle « Boîte de réception » alors que l'IA dit **« À traiter »** (`ux-architecture.md`
  l. 113, 161).

**B — Chaleureux**
- *Pro* : le plus soigné dans les détails (vignettes de type PDF/DOC/XLS, puce de contact « CD », espaces fines avant
  « ? »), mais le fond sable tire vers le beige ; un **halo clair débordant** entoure la carte de validation et le
  compositeur (`mobile-light`, `mobile-streaming`, `tablet-light`, et derrière la palette dans `palette.png`) : à ne
  pas reprendre tel quel.
- *Marque* : la plus incarnée (sable + encre indigo + serif du mot-symbole). L'indigo seul reste attendu.
- *Fil* : excellent ; sous-titre de barre sans jargon (« Modèle équilibré · 2 travaux en cours »), carte « Note de
  préparation enregistrée · Ouvrir », phrase sous le compositeur « Rien d'irréversible sans votre accord ».
- *Validations* : **la meilleure carte** : statut + ancienneté en tête, titre-question, destinataire en puce + adresse,
  mail rendu en entier, bouton au verbe exact « Approuver et envoyer », « Compte Cabinet Martin », ⋯ pour
  « Toujours autoriser ». Sur mobile, l'ajout demandé est **surligné dans le mail** (`mobile-light`).
- *Agents* : progression dans l'inspecteur, « Modification du brouillon… » dans le fil ; pas d'échec montré.
- *Mobile* : bon, barre du bas à 5 avec pastille active, compositeur tenu dans 390 px.
- *Sombre* : cartes et fond trop proches, bouton « Approuver » lavande clair qui « néonise », bouton Arrêter blanc
  (`desktop-dark`, `mobile-dark`).
- *A11y* : focus défini, contrastes de texte bons ; champs à 1,39-1,52:1 ; tailles 8, 9, 10, 11, 17, 22 px hors
  échelle dans `mockup.css`.
- *Plan technique* : le plus éloigné : rayons 8/10/12/16/20, `--h-input` 40 ≠ `--h-btn` 36, deux familles (Inter +
  Instrument Serif), bouton Arrêter noir = deuxième couleur d'action.
- *IA* : la barre latérale éclate « À traiter » en **trois entrées** (Validations, Questions des agents, Mails), contre
  l'IA qui veut une entrée et un badge unique ; la tablette en montre trois badges (`tablet-light`).

**C — Cockpit**
- *Pro* : net, précis, tout sur la grille ; mais la barre latérale noire en thème clair et la mono partout donnent un
  outil de développeur.
- *Marque* : forte (barre sombre, iris, dégradé iris → aurore sur le logo et « Nouveau »), proche de l'indigo Tailwind.
- *Fil* : messages en **14 px** (l'audit vise 16), heures et métadonnées en mono, `claude-sonnet-4.5 · Web` dans la
  barre du haut et `tasks.create` / `mail.send` dans le fil : exactement le jargon que l'audit veut retirer
  (« standard · Web »). En revanche : séparateur « Aujourd'hui », pièces jointes et rendez-vous en puces, actions
  **visibles** « Créer une tâche » et « Enregistrer dans Fichiers » (demandées par l'audit §1.1).
- *Validations* : la plus visible (halo ambre, « En attente de vous », Approuver ⌘↵ / Modifier / Refuser, « Rien ne
  part sans votre accord »). « Modifier » est un vrai plus. Destinataire seulement en adresse mono.
- *Agents* : **le meilleur** : 4 statuts icône + libellé (En cours, À vous, Terminé, Échec), « 401 · jeton expiré » +
  « Réessayer », carte repliable « Terminé · 3 actions · 4,2 s », statut d'agent dans la liste des discussions
  (main, croix rouge), filtre « Toutes / Non lues · 3 ».
- *Mobile* : un seul cliché (`mobile-dark`) : compositeur sur une ligne, barre du bas à 5, correct. Pas de mobile
  clair ni de tablette capturés.
- *Sombre* : thème de référence, le plus abouti.
- *A11y* : statuts jamais par la seule couleur ; focus défini ; champs `#C9C9D3` 1,64:1 sur blanc ; **17 occurrences
  de 11 px** + 10, 12,5, 15 px dans `mockup.css`.
- *Plan technique* : rayons 6/12 compatibles avec `assess_f.php` ; `--h-btn` **32** casse `design.mjs` (36/28) ;
  Geist Mono en plus.

### Logos vus (`shots/logos.png` ×3)

- A : **« T. »** (net jusqu'à 16 px, idée claire : la phrase finie / la tâche faite), Bulle (générique), Entrelacs
  (singulier, sarcelle en aplat).
- B : Le pli (joli, mais lié au mot-symbole serif), Le galet (trop abstrait, illisible à 24 px), Le croisement (deux
  couleurs, contre la règle « un accent »).
- C : Signal (même idée que le « T. » de A, en dégradé), Horizon (illisible sous 32 px, capitales espacées datées),
  Relais (se lit « × », fermer).

## Recommandation : A « Sobre », avec trois corrections de fond

1. **Sarcelle = primaire.** `--primary` = `--brand` (`#0f766e` clair, `#2dd4bf` sombre avec `--brand-foreground`
   `#042f2e`, 7,8:1). Le bouton primaire (Approuver, Nouveau, Envoyer) devient sarcelle ; le noir sort. C'est la règle
   de l'audit (« un seul accent, pour l'action »), et c'est notre accent actuel (`--accent:#0e7c6b` dans `app.css`) :
   continuité de marque pour les clients existants. En sombre, réduire la sarcelle aux boutons et aux pastilles,
   jamais en grande surface.
2. **Libellés de l'IA** : « Boîte de réception » → « À traiter » (une entrée, un badge).
3. **Corps du mail en entier** dans la carte de validation (repli au-delà d'environ 12 lignes avec « Afficher tout »),
   et le rappel « 1 validation en attente » ne doit pas recouvrir le fil (il pousse le contenu ou se place dans la
   barre du compositeur).

## Emprunts précis

**De B — Chaleureux**
- La **carte de validation** entière comme gabarit : ligne d'état « En attente de votre accord · depuis 2 min », titre
  question, destinataire en **puce de contact** + adresse, objet, mail rendu, compte d'envoi en pied, ⋯ / Refuser /
  **bouton au verbe exact** (« Approuver et envoyer », « Approuver et supprimer »…).
- Le **surlignage des modifications** dans le mail après une correction demandée (`<ins>`).
- La phrase sous le compositeur : « Rien d'irréversible sans votre accord : envois et suppressions vous sont toujours
  demandés. » (une ligne, `--fs-1`, masquable après la première semaine).
- Le **sous-titre de barre sans jargon** : « Modèle équilibré · 2 travaux en cours ».
- La carte de résultat « Note de préparation enregistrée · chemin · Ouvrir ».
- Les **vignettes de type de fichier** (PDF, DOC, XLS, MD) dans l'inspecteur et la palette.
- Dans la palette : la puce de portée « Tous les espaces » et la deuxième ligne de contexte sous chaque résultat.
- Les pouces « utile » sous la réponse : non (ajoute du bruit, pas de route API pour ça).
- **Ne pas reprendre** : fond sable, Instrument Serif, halos débordants, entrées multiples pour À traiter.

**De C — Cockpit**
- Le **système de statuts** : tokens `--status-{running,waiting,done,failed,idle}` (+ `-bg`), toujours icône Lucide +
  libellé (`loader-circle`, `hand`, `circle-check-big`, `circle-alert`). « En cours » prend la sarcelle de marque ;
  les autres gardent les valeurs de C (clair : `#995400`, `#137A47`, `#C42B2B`, contrastes ≥ 4,69:1 donnés par C).
- Les **cartes de travaux de l'inspecteur** avec statut à droite, ligne de détail, « Réessayer » en cas d'échec.
- La **carte d'étapes repliable** « Terminé · 3 actions · Fichiers, Agenda, Mémoire · 4,2 s » (remplace la pilule
  « A consulté 4 sources » de A une fois la réponse finie ; la pilule reste pendant le flux).
- Les **actions visibles sous la réponse** : « Créer une tâche », « Enregistrer dans Fichiers », puis copier /
  régénérer en icônes (le « Faire… » de A les regroupe : garder les deux premiers visibles).
- Le statut d'agent dans la liste des discussions (icône « à vous » / échec à la place de l'aperçu).
- Le filtre « Toutes / Non lues » de la colonne Discussions.
- « Modifier » dans la carte de validation, et le raccourci **⌘↵ = Approuver** (affiché en `kbd` dans le bouton
  seulement sur bureau).
- Les tokens `--border-strong` et `--input-bg`.
- **Ne pas reprendre** : barre latérale sombre en thème clair, messages en 14 px, identifiants de modèle et d'outil
  visibles par défaut (derrière un réglage « Afficher les détails techniques »), Geist Mono hors blocs de code
  (utiliser `font-variant-numeric: tabular-nums` pour heures et tailles), `--h-btn` 32.

## Logo

**Retenu : le monogramme « T. » de A** (`proposals/a-sobre/logo/a-monogramme*.svg`). Il tient à 16 px, porte la
sarcelle sans aplat, et le concept existe aussi chez C (Signal) : deux designers sont arrivés au même signe, bon
indice. Brief de reprise :

1. **Carré de l'icône d'app en sarcelle** (`#0f766e`) avec T et point blancs ou point menthe clair, pour la cohérence
   avec le nouveau primaire ; garder la version carré noir pour les fonds clairs neutres (documents, favicon clair) et
   une version inverse pour le sombre. Vérifier les icônes PWA et `maskable` (zone de sécurité de 80 %).
2. Point : diamètre et position optiques à reprendre pour qu'il reste visible à 16 px (aujourd'hui presque collé au
   pied du T à 20 et 16 px).
3. Mot-symbole « Talixio » en Geist 600 vectorisé : réglage d'approche manuel (paires « Ta », « li », « xi »), et
   tester un « i » dont le point reprend le point sarcelle (idée de l'Entrelacs de A), sans en abuser.
4. Livrables : SVG marque seule, marque + mot, inverse, monochrome `currentColor`, favicon 16/32, icônes 192/512 et
   `maskable`, avec une planche à 64/32/20/16 px sur clair et sombre.

## Décisions d'échelle (tokens proposés)

À poser dans `:root.ui-next` derrière `?ui=next` ; l'ancienne UI ne bouge pas.

```css
/* Typo : 7 paliers, une seule famille (Geist), chiffres tabulaires pour heures/tailles/montants */
--fs-1: .75rem;   --lh-1: 16px;  /* 12 : badges, kbd, heures, libellés de groupe (plus de 10/11 px) */
--fs-2: .8125rem; --lh-2: 20px;  /* 13 : navigation, listes, métadonnées */
--fs-3: .875rem;  --lh-3: 20px;  /* 14 : interface par défaut, boutons, champs denses */
--fs-4: 1rem;     --lh-4: 26px;  /* 16 : messages (bureau ET mobile, plus de 15 px), compositeur, palette */
--fs-5: 1.25rem;  --lh-5: 28px;  /* 20 : titres de section */
--fs-6: 1.5rem;   --lh-6: 32px;  /* 24 : titres de page */
--fs-7: 2rem;     --lh-7: 40px;  /* 32 : salut de l'état vide, connexion */

/* Espacement : inchangé (pas de 4) + respirations */
--sp-1…6: 4…24px; --sp-8: 32px; --sp-10: 40px; --sp-12: 48px; --sp-16: 64px;

/* Rayons : on garde l'échelle testée */
--r-sm: 6px;      /* boutons, champs, items de nav et de menu, puces, kbd */
--r: 12px;        /* cartes, carte de validation, popovers, dialogues, compositeur, palette */
--r-pill: 999px;  /* compteurs, avatars, pastilles */
--radius: var(--r);

/* Hauteurs */
--h-btn: 36px; --h-btn-sm: 28px; --h-btn-lg: 44px; /* 44 : contextes tactiles ≤ 760 px seulement */
--h-input: 36px;  /* = --h-btn : un champ et un bouton côte à côte s'alignent */

/* Bordures : décoratif vs contrôle (WCAG 1.4.11) */
--border: #e4e4e7;          /* séparateurs, cartes (décoratif) */
--input: #8e8e96;           /* contour des champs, cases, interrupteurs éteints : 3,25:1 sur #fff */
--border-strong: #d4d4d8;   /* cartes posées sur --muted */
/* sombre */
--border: #27272a; --input: #63636b; /* 3,32:1 sur #0a0a0b */

/* Focus : inchangé de A */
:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; } /* --ring = --brand, 5,47:1 */
```

Réponses aux questions ouvertes :

| Question | Décision | Pourquoi |
|---|---|---|
| Bouton 32 ou 36 | **36** (28 petit, 44 tactile) | `design.mjs` reste vrai sans changement ; 32 sert les habitués, pas notre public ; l'audit cible 36. |
| Rayons | **6 / 12 / pilule**, pas de 4, 8, 10, 14, 16, 20 | `assess_f.php` l. 20 et 31 restent verts ; C montre que 6/12 donne un rendu shadcn ; une famille par usage (contrôle = 6, conteneur = 12). |
| Paliers typo | **7** (12 à 32) | Les 5 actuels (11,5 / 13,3 / 14,7 / 16 / 23) ne tombent pas sur des pixels entiers. `assess_f.php` accepte `var(--fs-n)` et exige seulement `--fs-1…5` : aucun test à changer. |
| 11 px | **Interdit**, on passe à 12 (`--fs-1`) | kbd, heures, libellés de groupe en 12 px restent discrets avec `--muted-foreground` et la graisse 500. |
| 15 px mobile | **Interdit**, messages en 16 px partout | Évite aussi le zoom automatique d'iOS sur le compositeur (champ < 16 px). |
| Bordure des champs | **`--input` ≥ 3:1**, distinct de `--border` | Les trois directions sont entre 1,27 et 1,78:1 (calculé). Les séparateurs restent légers ; seuls les contrôles foncent. |

Tests à adapter : aucun pour les rayons et les hauteurs. `assess_f.php` doit seulement apprendre que les tokens
`ui-next` existent si on le fait lire le nouveau fichier ; à ajouter : un contrôle « pas de `font-size` en px » et
« `--input` ≥ 3:1 sur `--background` » dans les deux thèmes.

## Risques

- **Banalité** : A reste proche d'un gabarit shadcn. La différence doit venir de la sarcelle primaire, du logo, du ton
  des textes et des cartes d'action. À revoir sur les pages suivantes, pas seulement la Discussion.
- **Sarcelle sombre** `#2dd4bf` : éblouissante en grande surface ; limiter aux boutons et pastilles, vérifier le
  bouton Envoyer sur OLED.
- **Champs à 3:1** : rendu un peu plus « formulaire » que shadcn ; à juger sur la page Réglages, qui a le plus de
  champs.
- **Densité à 1440 px** : 4 colonnes laissent ~600 px au fil (A et B le disent). Proposer l'inspecteur fermé par
  défaut sous 1600 px, état mémorisé.
- **Emprunts croisés** : mêler la carte de B et les statuts de C dans la grammaire de A peut produire un patchwork ;
  il faut les redessiner aux tokens de A (rayon 12, ombre `sm`, pas de halo, pas de mono), pas les copier.
- **Rien n'a été vu en contexte réel** : contrastes calculés, pas mesurés sur écran ; aucune maquette ne montre les
  états survol, menus ouverts, erreur réseau, `forced-colors`. C n'a ni tablette ni mobile clair capturés.
- **Coût** : la typo change de valeurs dans toute l'app au moment de la bascule ; à faire par vue derrière
  `?ui=next`, comme prévu dans `tech-components.md`.

## Questions pour Frédéric (porte de validation)

1. **Couleur du bouton primaire** : sarcelle (continuité avec l'accent actuel, marque plus présente — recommandé) ou
   noir façon shadcn (plus neutre, mais Talixio disparaît derrière le gabarit) ?
2. **Logo « T. »** : validez-vous le monogramme, et l'icône d'app en carré **sarcelle** plutôt que noir ?
3. **Détails techniques** (nom du modèle, identifiants d'outils, durée) : masqués par défaut derrière un réglage
   « Afficher les détails techniques », ou visibles pour tous comme chez C ?
4. **Contour des champs à 3:1** : acceptez-vous un rendu un peu plus marqué pour être conforme WCAG 1.4.11, plutôt que
   les bordures très pâles de shadcn ?
5. **Inspecteur à droite** : ouvert par défaut sur les écrans ≥ 1600 px seulement (recommandé), ou toujours ouvert ?
