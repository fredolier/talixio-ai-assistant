# Tâches (`#board`) : maquette

`taches.html` présente la page Tâches dans la coque du socle : barre latérale, barre du haut, barre d'onglets sur mobile. Elle s'appuie sur `../../socle/tokens.css`, `ui.css`, `icons.js`, `demo.js` et `demo.css`, plus deux fichiers locaux, `taches.css` et `taches.js`. Aucun jeton n'est redéfini.

## Paramètres d'URL

- `?mode=today|board|list|week|month` choisit la vue. Les onglets changent aussi la vue.
- `?state=empty|loading` affiche l'état vide ou le chargement.
- `?theme=light|dark` choisit le thème. `?inspector=open|closed` règle l'inspecteur (géré par `demo.js`).

Les données de démonstration se placent au jeudi 10 décembre 2026 à 11:20, sur trois espaces : Clients, Projet Atlas et Général.

## Ce que montre la page

- **Une barre unique** : le titre, les cinq vues en onglets (Aujourd'hui, Tableau, Liste, Semaine, Mois), un menu ⋯ et « Nouvelle tâche ».
  - Le menu ⋯ regroupe Ordre global, Modifications et Corbeille.
  - Sous la barre, une ligne d'outils réunit la portée (« Tous les espaces »), le filtre texte (« / »), « Filtrer » et les commandes propres à la vue : tri, groupement, navigation dans la période, « Mon agenda ».
- **Aujourd'hui** :
  - Une progression : « 2 sur 5 faites » et les heures prévues.
  - Une saisie rapide sur la page.
  - Trois sections :
    - « En retard », avec les actions Aujourd'hui et Demain.
    - « Aujourd'hui ».
    - « À suivre dans votre ordre global », avec « + Aujourd'hui ».
  - L'agenda du jour, en grille de 15 min avec la ligne de l'heure actuelle.
- **Tableau** :
  - Les en-têtes d'état ne sont affichés qu'une fois : nombre de tâches ouvertes et heures restantes.
  - Chaque espace a sa rangée, repliable, avec ses tâches ouvertes et ses heures.
  - Les cartes portent le code, la priorité, l'échéance, la charge, la checklist, les dépendances et les étiquettes.
  - Chaque cellule a « Ajouter ».
- **Liste** :
  - Des vues rapides : Toutes, Cette semaine, Critiques et hautes, En attente, Sans date.
  - Les tâches sont groupées par échéance.
  - Deux lignes sont sélectionnées pour montrer la barre d'actions groupées flottante : État, Replanifier, Priorité, Espace, Étiquette, Corbeille.
- **Semaine** :
  - Un plateau « Pas encore planifié », avec un groupe « Sans date ».
  - La charge réservée sur la semaine et les heures par jour.
  - Une grille horaire. Les échéances s'affichent en puces dans l'en-tête des jours, et les rendez-vous de l'agenda sont en gris neutre.
- **Mois** :
  - Une grille avec au plus trois éléments par jour, puis « +n de plus ».
  - L'interrupteur « Mon agenda » et le lien de l'agenda.
- **La fiche tâche dans l'inspecteur** (elle remplace la boîte de dialogue `#card-dialog`) :
  - Le titre est modifiable sur place.
  - Les propriétés suivent la forme « libellé → valeur cliquable ».
  - La description contient une checklist.
  - Les liens entre tâches (Attend / Bloque).
  - Le temps passé et l'historique.
  - L'origine de la tâche.
  - Un pied de fiche : Enregistrer, Annuler, Corbeille.
- **États** :
  - Vide : une icône, un titre, une phrase, un bouton et un exemple à copier dans la discussion.
  - Chargement : des squelettes en colonnes pour le Tableau, en lignes pour les autres vues.

## Décisions

- **Statuts.** Chaque statut a une icône, prise dans les couleurs de statut du socle :
  - Idées : sparkles.
  - À faire : cercle pointillé.
  - En cours : play, couleur running.
  - Bloquée : cadenas, couleur waiting.
  - Terminé : coche.

  Une colonne « Bloquée » vide n'est jamais rouge (audit §2.2). Le rouge est réservé aux échéances dépassées.
- **Priorités.** P1 est en badge danger, P2 en badge warning. P3 à P5 restent neutres.
- **Couleur d'espace.** La couleur d'un espace n'apparaît que sous forme de filet (blocs, puces, plateau) ou de pastille. Les rendez-vous de l'agenda sont neutres, ce qui distingue « mes tâches » de « mon agenda ».
- **Portée.** La portée est un bouton de menu, pas un sélecteur segmenté, parce que le nombre d'espaces n'est pas borné. Les filtres (priorité, étiquette, tri) passent dans un popover « Filtrer ».
- **Inspecteur.** L'inspecteur garde un bouton Enregistrer explicite : l'application gère des conflits de version et n'enregistre pas en continu.
- **Mobile.**
  - Aujourd'hui est la vue par défaut.
  - Le « + » est dans la barre du haut, pas en bouton flottant, pour ne pas masquer la barre d'actions groupées.
  - La portée se lit dans le sous-titre.
  - Les vues ont leur propre ligne d'onglets.
  - Le Tableau montre un seul état à la fois, choisi dans les en-têtes qui défilent.
  - La Semaine montre un seul jour, choisi dans une bande de 7 jours.
  - Le Mois devient un agenda par jour.
  - La fiche s'ouvre en plein écran.
  - Les cibles tactiles font 44 px.
- **Requêtes de conteneur.** Les vues s'adaptent à la largeur de la zone principale (`container: tk`), pas à celle de la fenêtre.
  - Sous 860 px, l'agenda et le plateau passent sous la vue, et la colonne Charge de la liste disparaît.
  - Sous 600 px, c'est le rendu téléphone.

  À 1440 px avec l'inspecteur ouvert, l'agenda du jour passe donc sous la liste.

## Écarts avec l'application actuelle

- Ordre global, Modifications et Corbeille quittent la barre de vues pour le menu ⋯.
- La recherche de page devient un filtre.
- Le tableau tous espaces garde ses rangées par espace, mais les en-têtes d'état ne sont plus répétés dans chaque rangée.
- Les échéances de la semaine sont en puces dans l'en-tête des jours, comme dans l'application, mais sans le libellé « Échéance » : il est passé en `title` et `aria-label`.

## Propositions pour le socle

1. **`.insp-foot`** : le pied d'inspecteur collant (actions principales et suppression). Il est réimplémenté ici sous le nom `.tk-insp-foot`.
2. **Barre d'actions groupées** (`.tk-bulk`) : une barre collante en bas, sous forme de popover, avec le nombre de lignes sélectionnées. Elle servira aussi aux Fichiers et aux Contacts.
3. **Correspondance statut de tâche → icône et couleur** (`.tk-st-*`), à documenter avec les statuts.
4. **Composants « carte kanban » et « bloc d'agenda »** (`.tk-card`, `.tk-blk`, `.tk-mchip`), ainsi que la propriété `--tk-sp`, qui fait l'alias de la couleur d'espace. Le socle n'a aujourd'hui que `.space-dot`. Une classe `.sN` qui poserait une variable `--space` serait plus générale.
5. **`.topbar-sub` utilisable comme bouton** : la réinitialisation est faite ici localement.
6. **Case ronde « fait »** (`.tk-check`) : elle est distincte de `.check`, qui sert à la sélection.
7. **Squelette** : `.skeleton` utilise `--muted`, presque identique à `--background` en clair. La page passe à `--border` pour le chargement. Il faudrait un jeton `--skeleton`.
8. **Séparateur « · »** : dans une ligne de métadonnées qui passe à la ligne, le point peut se retrouver en tête de ligne. Un composant `.meta-list` du socle devrait le gérer.

## Captures

Les captures sont dans `shots/`. Il y en a 18, au facteur ×1, réduites à 128 couleurs :

- Bureau 1440 : Aujourd'hui (clair et sombre), Tableau (clair et sombre), Liste, Semaine, Mois sombre, vide, chargement.
- Tablette 900 : Tableau, puis Aujourd'hui avec la fiche en sombre.
- Mobile 390 : Aujourd'hui (clair et sombre), Tableau, Liste, fiche en sombre, Semaine, Mois sombre.

Pour les régénérer :

```
node docs/design/redesign/maquettes/pages/taches/shots.mjs   # échoue sur requête externe, erreur console ou débordement horizontal
python3 docs/design/redesign/maquettes/pages/taches/reduce.py   # contrôle aussi que le dossier reste sous 1 Mo
```
