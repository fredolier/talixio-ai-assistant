# Suivi de la refonte de l'interface

Généré par `node docs/design/redesign/burndown.mjs` depuis `plan.json` (ne pas éditer à la main). Mis à jour le 6 déc.

Unités : taille = jours-homme estimés (ce que prendrait un développeur) ; consommé = temps d'horloge de la session (horodatages, pauses retirées), compté à 7 h par jour-homme ; reste réévalué = reste à faire × consommé ÷ taille des tâches terminées.

| | Taille (j-h) | Temps réel passé | Reste (j-h) |
|---|---:|---:|---:|
| Étude et maquettes | 6,75 | 36 min | 3,5 |
| Bascule vers la nouvelle interface | 56 | — | 56 |
| **Total** | **62,75** | **36 min** | **59,5** |

Fin au rythme d'un développeur : 8 mars 2027 (1 jour-homme par jour ouvré, hors week-ends et fériés). C'est une borne haute.

**Au rythme mesuré** : 58 min d'horloge depuis le début (07:45 → 08:43 UTC, pauses retirées) pour 3,25 j-h terminés, soit 18 min par jour-homme. Consommé : 0,14 j-h (7 h par j-h). **Reste réévalué : 2,53 j-h**, soit 17 h 43 de travail effectif pour les 59,5 j-h estimés restants. Ce rythme vient de tâches d'étude faites par des agents en parallèle ; le développement (suites de tests de 10 min par livraison, tes validations) sera plus lent : la projection se recale à chaque tâche terminée.

## Étude et maquettes (jalon 10 déc. : choix de la direction)

| Tâche | Intitulé | Priorité | Taille (j-h) | Temps réel | Reste (j-h) | État |
|---|---|---|---:|---:|---:|---|
| E1 | Captures de l'interface actuelle (bureau, téléphone, sombre) | P1 | 0,25 | 4 min (captures 07:45→07:49, plan compris) | 0 | fait le 6 déc. |
| E2 | Audit UX : architecture d'information et parcours → ux-architecture.md, ux-audit.md | P1 | 0,5 | 8 min (deux agents en parallèle : 3 min 41 s + 4 min 19 s) | 0 | fait le 6 déc. |
| E3 | Étude technique : équivalent shadcn sans React ni build → tech-components.md | P1 | 0,5 | 4,5 min (un agent : 4 min 23 s, en parallèle d'E2) | 0 | fait le 6 déc. |
| E4 | Trois directions de design (layout, chat, logo) → proposals/a-sobre, b-chaleureux, c-cockpit | P1 | 1,5 | 15,5 min (trois designers en parallèle : 10 min 22 s, 12 min 57 s, 14 min 56 s) | 0 | fait le 6 déc. |
| E5 | Revue du directeur artistique et synthèse → revue-direction-artistique.md, comparaison.png | P1 | 0,5 | 4 min (un agent : 3 min 39 s) | 0 | fait le 6 déc. |
| E6 | Maquettes détaillées de toutes les pages, bureau et téléphone | P2 | 3 | — | 3 | en cours |
| E7 | Logo final, icônes de l'app et de la PWA | P2 | 0,5 | — | 0,5 | à faire |

## Bascule vers la nouvelle interface

| Tâche | Intitulé | Priorité | Taille (j-h) | Temps réel | Reste (j-h) | État |
|---|---|---|---:|---:|---:|---|
| D1 | Fondations : tokens shadcn, police Geist, icônes Lucide, ui.js, drapeau ?ui=next, tests de design | P1 | 6 | — | 6 | à faire |
| D2 | Composants : dialogue, popover, menu, onglets, combobox, toasts, squelettes, infobulles | P1 | 5 | — | 5 | à faire |
| D3 | Shell : barre latérale groupée, en-tête, espace global, navigation mobile à 5 entrées | P1 | 3,5 | — | 3,5 | à faire |
| D4 | Palette ⌘K et bouton « + Nouveau » | P2 | 2 | — | 2 | à faire |
| D5 | Discussion (chat) | P1 | 3,5 | — | 3,5 | à faire |
| D6 | À traiter : boîte unique (validations, questions des agents, mails) | P1 | 3 | — | 3 | à faire |
| D7 | Tâches (tableau, liste, semaine, mois) | P2 | 4 | — | 4 | à faire |
| D8 | Fichiers (bibliothèque) | P2 | 3,5 | — | 3,5 | à faire |
| D9 | Espace Assistant : réglages, mémoire, confidentialité, utilisation | P2 | 6 | — | 6 | à faire |
| D10 | Pilotage | P2 | 6 | — | 6 | à faire |
| D11 | Automatisations et travaux | P3 | 2,5 | — | 2,5 | à faire |
| D12 | Mails et contacts | P3 | 2,5 | — | 2,5 | à faire |
| D13 | Apps, connexion, page admin, PWA | P3 | 2 | — | 2 | à faire |
| D14 | Passe accessibilité et responsive, FAQ et captures, parcours de test navigateur | P2 | 3 | — | 3 | à faire |
| D15 | Bascule par défaut et retrait de l'ancienne CSS | P2 | 3,5 | — | 3,5 | à faire |

Priorités : P1 = chemin vers une première interface utilisable (fondations, shell, discussion, à traiter) ; P2 = reste des pages et bascule ; P3 = pages secondaires.
