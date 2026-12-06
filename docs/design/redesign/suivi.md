# Suivi de la refonte de l'interface

Généré par `node docs/design/redesign/burndown.mjs` depuis `plan.json` avec `model.js` (ne pas éditer à la main). Mis à jour le 6 déc. 15:56, heure de Paris.

Unités : taille = points (l'estimation initiale en jours-homme d'un développeur, utilisée seulement comme poids) ; toutes les courbes sont en heures d'effort = temps de chaque agent lancé + temps de la session principale hors pauses et hors plages où un agent tourne (pendant ces plages elle attend surtout son retour : on ne compte pas deux fois) ; règle 0/100 : une tâche compte comme terminée seulement une fois finie, son effort compte dès qu'il est dépensé (le ratio est pessimiste tant qu'une tâche est en cours) ; référence (BAC) = taille × ratio a priori, une hypothèse tant qu'il n'est pas validé ; ratio observé = effort ÷ taille terminée, par phase ; retard en jours calendaires.

Référence : validé par Frédéric le 6 déc. comme hypothèse de départ : 1 h d'effort par point, 6 h d'effort par jour travaillé ; la projection se recale sur les mesures.

## Lecture

- Effort : estimation à terminaison 9,7 h pour une référence de 62,75 h (hypothèse de départ validée), soit −53,05 h (économie).
- Délai : fin projetée le 7 déc., fin prévue le 24 déc., soit −17 j calendaires d'avance.
- Scénario : si les phases non mesurées suivent le ratio observé (0,11 h par point), estimation à terminaison 9,7 h, fin le 7 déc.
- Aujourd'hui : reste à faire 41,5 h pour 59,92 h prévus, soit 18,42 h d'avance sur le plan.

Ratios : Étude et maquettes : ratio observé 0,43 h par point (2,94 h pour 6,75 points terminés) ; Bascule vers la nouvelle interface : ratio observé 0,11 h par point (1,56 h pour 14,5 points terminés) ; pilotage (suivi du burndown) : 0,74 h comptées dans le consommé, dans le ratio d'aucune phase ; rythme a priori 6 h d'effort par jour travaillé (aucune journée complète mesurée). Le ratio de l'étude n'est pas appliqué au développement : tant qu'aucune tâche de développement n'est terminée, le développement garde le ratio a priori.

| Phase | Taille (points) | Terminé (points) | Effort consommé | Ratio (h par point) | Reste réévalué |
|---|---:|---:|---:|---:|---:|
| Étude et maquettes | 6,75 | 6,75 | 2,94 h | 0,43 (observé) | 0 h |
| Bascule vers la nouvelle interface | 56 | 14,5 | 1,56 h | 0,11 (observé) | 4,46 h |
| Pilotage (révisions du burndown depuis 08 h 41 UTC ; le suivi tenu entre 07 h 50 et 08 h 20, mêlé aux tâches de l'étude, reste compté dans l'étude) | — | — | 0,74 h | — | — |
| **Total** | **62,75** | **21,25** | **5,24 h** | | **4,46 h** |

L'effort d'une phase = le temps de la session principale pendant la phase (planification, coordination et suivi compris) + le temps de chaque agent lancé pour ses tâches. La colonne « Agents » ci-dessous ne compte que les agents ; le reste de l'effort est celui de la session principale.

## Étude et maquettes (jalon 10 déc. : choix de la direction)

| Tâche | Intitulé | Priorité | Taille (points) | Agents | État |
|---|---|---|---:|---:|---|
| E1 | Captures de l'interface actuelle (bureau, téléphone, sombre) | P1 | 0,25 | session principale seule | faite le 6 déc. 08:48 |
| E2 | Audit UX : architecture d'information et parcours → ux-architecture.md, ux-audit.md | P1 | 0,5 | 0,13 h (expert UX : architecture, expert UX : parcours) | faite le 6 déc. 08:51 |
| E3 | Étude technique : équivalent shadcn sans React ni build → tech-components.md | P1 | 0,5 | 0,07 h (étude technique) | faite le 6 déc. 08:51 |
| E4 | Trois directions de design (layout, chat, logo) → proposals/a-sobre, b-chaleureux, c-cockpit | P1 | 1,5 | 0,64 h (designer A, designer B, designer C) | faite le 6 déc. 09:12 |
| E5 | Revue du directeur artistique et synthèse → revue-direction-artistique.md, comparaison.png | P1 | 0,5 | 0,06 h (directeur artistique) | faite le 6 déc. 09:17 |
| E6 | Maquettes détaillées de toutes les pages, bureau et téléphone → maquettes/socle, maquettes/pages (taches, fichiers, automatiser, assistant) | P2 | 3 | 1,51 h (socle : tokens, composants, shell, maquettes : Fichiers, Contacts, Apps, maquettes : Tâches, maquettes : Automatisations, Travaux, Pilotage, Plus, maquettes : espace Assistant) | faite le 6 déc. 11:05 |
| E7 | Logo final, icônes de l'app et de la PWA → maquettes/socle/logo (icône sarcelle validée) | P2 | 0,5 | logo et icônes déjà produits avec le socle ; reste à valider la couleur, fait au jalon ; branchement dans l'appli en D1 et D13 | faite le 6 déc. 12:33 |

## Bascule vers la nouvelle interface

| Tâche | Intitulé | Priorité | Taille (points) | Agents | État |
|---|---|---|---:|---:|---|
| D1 | Fondations : tokens shadcn, police Geist, icônes Lucide, ui.js, drapeau ?ui=next, tests de design → 1.73.0 (572298a) | P1 | 6 | 0,28 h (fondations : jetons, drapeau, Geist, Lucide, ui.js, tests) | faite le 6 déc. 13:05 |
| D2 | Composants : dialogue, popover, menu, onglets, combobox, toasts, squelettes, infobulles → 1.74.0 (37ad33d) | P1 | 5 | 0,45 h (composants : boutons, champs, menus, dialogues, toasts, tests) | faite le 6 déc. 15:27 |
| D3 | Shell : barre latérale groupée, en-tête, espace global, navigation mobile à 5 entrées → 1.75.0 (2da44ca, fusionnée) | P1 | 3,5 | 0,31 h (coquille : barre latérale, rail d'icônes, barre du bas, tests) | faite le 6 déc. 15:56 |
| D4 | Palette ⌘K et bouton « + Nouveau » | P2 | 2 | — | à faire |
| D5 | Discussion (chat) | P1 | 3,5 | — | à faire |
| D6 | À traiter : boîte unique (validations, questions des agents, mails) | P1 | 3 | — | à faire |
| D7 | Tâches (tableau, liste, semaine, mois) | P2 | 4 | — | à faire |
| D8 | Fichiers (bibliothèque) | P2 | 3,5 | — | à faire |
| D9 | Espace Assistant : réglages, mémoire, confidentialité, utilisation | P2 | 6 | — | à faire |
| D10 | Pilotage | P2 | 6 | — | à faire |
| D11 | Automatisations et travaux | P3 | 2,5 | — | à faire |
| D12 | Mails et contacts | P3 | 2,5 | — | à faire |
| D13 | Apps, connexion, page admin, PWA | P3 | 2 | — | à faire |
| D14 | Passe accessibilité et responsive, FAQ et captures, parcours de test navigateur | P2 | 3 | — | à faire |
| D15 | Bascule par défaut et retrait de l'ancienne CSS | P2 | 3,5 | — | à faire |

Priorités : P1 = chemin vers une première interface utilisable (fondations, shell, discussion, à traiter) ; P2 = reste des pages et bascule ; P3 = pages secondaires.
