# Espace Assistant : maquettes

Quatre pages réunies dans un même espace, avec une sous-navigation commune :

| Page | Fichier | Route de l'app | Sections |
|---|---|---|---|
| Réglages | `reglages.html` | `#settings/…` | Essentiel, Modèle, Canaux, Comptes, Autres assistants, Système |
| Mémoire | `memoire.html` | `#memory` | Caractère, Savoir-faire, Scripts, Condensé, Fichiers, Recherche, Apprentissage |
| Confidentialité | `confidentialite.html` | `#privacy` | Niveau, Espaces, Données masquées, Flux, Sécurité, Journal |
| Utilisation | `utilisation.html` | `#activity` | Dépenses, Usage, Problèmes de modèle, Appels d'outils, Budget |

Les quatre pages partagent `assistant.js` (coquille, sous-navigation, recherche, enregistrement, graphique) et
`assistant.css`. Les tokens viennent du socle (`../../socle/tokens.css`, `ui.css`, `icons.js`, `demo.js`), et aucun
n'est redéfini. Les libellés et les valeurs viennent de `src/Settings.php`, `src/Privacy.php` et de
`web/public/app.html`. Aucun réglage n'a été inventé.

## Paramètres de planche

Les paramètres du socle s'appliquent : `?theme=light|dark`, `?tech=1`, `?shot=1`. S'y ajoutent :

- `#section` ou `#section/clé` : ouvre une section et met la ligne en évidence (par exemple `#modele/key`).
- `?state=dirty|error|saved|empty` : modifications en attente, échec d'enregistrement, toast de succès, états vides.
- `?q=texte` : recherche pré-remplie.
- `?m=list` : sur téléphone, ouvre la liste au lieu du détail.
- `?tip=N` : ouvre l'info-bulle du graphique sur le jour N (de 0 à 29).

Pour les captures : `node docs/design/redesign/maquettes/pages/assistant/shots.mjs [nom…]`. Le script produit
23 PNG dans `shots/` : bureau 1440, tablette 900 et téléphone 390, en clair et en sombre. Il échoue sur toute requête
hors du dossier `maquettes/`, toute erreur de console et tout débordement horizontal. Il réduit ensuite les images
(palette de 128 couleurs) et vérifie que le dossier reste sous 2 Mo (il fait 0,87 Mo).

## Décisions

- **Une sous-navigation pour quatre pages.** Sur bureau et tablette, une colonne de 264 px (240 px en dessous de
  1280 px) liste les quatre pages ; seule la page courante est dépliée. Chaque section affiche une ligne d'état
  (« 2 actifs », « 1 à approuver »), et un point orange signale qu'une action est attendue. Sur téléphone, on voit
  d'abord la liste (toutes les pages dépliées, lignes de 56 px), puis le détail, avec un bouton retour dans la barre du
  haut.
- **Une recherche pour tout l'espace.** Le champ en tête de la sous-navigation (raccourci `/`, Échap pour effacer)
  cherche dans les quatre pages, y compris par mots-clés (« pwa », « rgpd », « ollama »). Un résultat ouvre la
  section et met la ligne en évidence. Quand rien ne correspond, la page propose d'effacer ou de demander à
  l'assistant. Sur téléphone, le champ reste au-dessus des résultats.
- **Enregistrement.** Une barre collante par page indique « N modifications non enregistrées », avec Annuler et
  Enregistrer. La barre du haut affiche en permanence « Tout est enregistré » ou « N modifications ». En cas d'échec,
  la barre passe en rouge, le champ en cause est marqué (`aria-invalid` et message), et un toast s'affiche au-dessus
  de la barre, sans la recouvrir.
- **Lignes de réglage.** Le libellé et l'aide sont à gauche, le contrôle à droite (320 px). Quand le contenu fait
  moins de 640 px (requête de conteneur), le contrôle passe sous le libellé. Les réglages rares sont repliés dans
  « Réglages avancés (N) ».
- **Graphique des dépenses.** Une seule série, avec un axe unique en euros (de 0 à 3 €). Le budget du jour est une
  ligne pointillée, et le jour en cours est une barre atténuée. Une légende accompagne le graphique. L'info-bulle
  s'ouvre au survol ou au clavier (flèches, Échap) et détaille le niveau Rapide, Standard ou Approfondi. La phrase
  sous le graphique cite le jour le plus cher, et « Voir les chiffres » affiche le tableau des 30 jours. Les barres
  utilisent `--brand`, ce qui évite d'ajouter une couleur de série.
- **Détails techniques.** Les identifiants de modèle, les variables `TALIXIO_*`, les commandes des connecteurs et
  les repères de masquage n'apparaissent qu'avec `?tech=1`. Les colonnes de tableau utilisent une classe locale
  `.tc`, parce que `.tech` impose `display: inline-flex`.
- **Journaux sur téléphone.** Les tableaux des problèmes et des appels d'outils (`.table.stack`) deviennent des
  blocs. Les colonnes ne sont donc jamais rognées.

## Écarts par rapport à l'app actuelle

- Le **budget** passe de Réglages › Modèle à Utilisation › Budget. Modèle garde un lien vers lui.
- La **sécurité** passe dans Confidentialité : mot de passe, connexion en deux étapes, actions sans validation,
  commandes, sites de confiance et sites bloqués. Sur Essentiel, un bandeau ne s'affiche que si une action est
  attendue.
- Mémoire › **Recherche** réunit la recherche dans l'historique et les réglages de recherche sur le web, de
  recherche par le sens et de classement des documents. Le choix du service de recherche par le sens reste dans
  Modèle.
- Les montants s'affichent **en euros** (l'app affiche des dollars et convertit avec `TALIXIO_EUR_USD`).
- Les **données masquées** perdent les boutons A à Z au profit d'une recherche, d'un filtre par type et d'un tri. Le
  repère (`[SOCIETE_12]`) est une colonne technique.
- Les « Vérifications périodiques » passent dans Utilisation › Usage.

## Propositions pour le socle

1. **Composants** : la barre d'enregistrement (`.savebar`, y compris l'état `.is-error`), le groupe et la ligne de
   réglage (`.set-group`, `.set-row`, `details.adv`), la sous-navigation de section (`.asst-nav`, `.sn-*`), le champ
   avec suffixe (`.input-suffix`), la tuile de chiffre (`.kpi`) et le tableau qui se replie en blocs
   (`.table.stack`).
2. **`.tech` pour les cellules** : une variante qui garde `display: table-cell` (ici `.tc`).
3. **Toasts et barre collante** : quand une barre collante est visible en bas, la pile de toasts devrait se décaler
   d'elle-même. La règle est locale aujourd'hui (`body:has(.savebar:not([hidden])) .toaster`).
4. **Tokens de graphique** : `--chart-bar`, `--chart-bar-muted` et `--chart-ref` (ligne de référence). Aujourd'hui,
   `--brand`, une opacité et `--muted-foreground` en tiennent lieu.
5. **`.status-icon` dans une `.list-row`** : prévoir l'alignement sur la colonne des tuiles de 32 px. La règle est
   locale aujourd'hui.
6. **Typographie** : adopter comme règle l'espace insécable à l'intérieur des guillemets « … ». Ces maquettes
   l'appliquent déjà, pour éviter un « orphelin en début de ligne.
