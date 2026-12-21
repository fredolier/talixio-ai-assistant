Talixio est un assistant qui travaille pour vous et qui demande avant d’agir. L’interface est calme, dense et précise : du blanc ou du noir, des gris, une seule couleur, le sarcelle. Elle suit le vocabulaire de shadcn/ui, sans React : des classes CSS et un peu de JavaScript.

## Écrire

- L’interface est en français. L’application vouvoie ; Talia, à la voix, tutoie (« Dis oui · annulable 10 s »).
- Des phrases courtes, à la voix active. Une majuscule au début, pas à chaque mot. Pas d’emoji.
- Un bouton dit ce qui va se passer : « Approuver et envoyer », « Déconnecter ». Jamais « OK ».
- Une erreur dit quoi corriger : « Il manque la fin de l’adresse (par exemple .fr). »
- Un état vide dit ce qui viendra : « Quand l’assistant aura besoin de votre accord, ce sera ici. »
- Les détails techniques (identifiants, noms d’outils, modèles) sont masqués par défaut.

## Couleur

- Posez le texte en `foreground` sur `background`, le texte secondaire en `muted-foreground`. Les surfaces calmes sont `muted`.
- `brand` est la seule couleur d’identité : bouton principal (`primary`), liens, élément en cours, lumière de Talia. Un seul aplat sarcelle par zone.
- `accent` est le gris de survol, pas la marque.
- Chaque état a son couple : `status-running`, `status-waiting`, `status-done`, `status-failed`, `status-idle`, avec son fond `-bg`. L’ambre veut dire « à vous ». Le rouge veut dire échec, retard ou suppression, rien d’autre.
- Un état a toujours un mot ou une icône en plus de sa couleur.
- `border` décore, `input` délimite un contrôle : ne mettez jamais `border` autour d’un champ.
- Un espace peut avoir sa propre couleur : elle remplace `brand` dans toute l’interface. N’écrivez donc jamais la valeur du sarcelle, prenez le jeton.

## Typographie

- Geist pour tout, Geist Mono pour le code. Sept tailles, `text-1` à `text-7` (12, 13, 14, 16, 20, 24, 32 px). Pas de 11 ni de 15.
- L’interface est en `text-3`, la discussion en `text-4`, l’aide et la navigation en `text-2`.
- Trois graisses : 400, 500 (boutons, libellés), 600 (titres). La hiérarchie vient de la taille et du gris, pas du gras.
- Les nombres d’un tableau s’alignent à droite, en chiffres de même largeur.

## Espace et forme

- Les espaces vont par pas de 4 px, `sp-1` à `sp-16`.
- Deux rayons : `r-sm` (6 px) pour ce qu’on touche, `r` (12 px) pour ce qui contient. `r-pill` pour les compteurs et les interrupteurs.
- Trois hauteurs de bouton : 28, 36 et 44 px. Au doigt, une cible fait 40 px au moins.
- Un filet sépare, une ombre élève : `shadow-xs` pour une carte, `shadow-lg` pour un menu, `shadow-xl` pour un dialogue. Pas de dégradé, pas de bord coloré à gauche d’une carte.

## Mouvement

- 120 ms pour un survol, 180 ms pour un changement d’état, 320 ms pour une carte de Talia. Courbe `cubic-bezier(0.2, 0, 0, 1)`.
- Seule la lumière de Talia bouge en continu. Tout s’arrête quand le système demande moins d’animations.

## Focus et accessibilité

- Un seul anneau de focus partout : 2 px en `ring`, décalé de 2 px.
- Le texte tient 4,5:1 et les contours de contrôle 3:1, dans les deux thèmes.

## Thèmes

- Clair et sombre à égalité, avec `data-theme="light"` ou `"dark"` sur `<html>`. L’écran de Talia est sombre par défaut.
- Dans le sombre, le sarcelle s’éclaircit et le texte posé dessus devient sombre : prenez toujours `primary-foreground`.

## Icônes et logo

- Lucide, trait de 2 px, 16 px par défaut, dans la couleur du texte. Voir le composant `Icons`.
- Le logo est la bulle blanche au « T » sur un carré sarcelle, le même dans les deux thèmes. Ne le recolorez pas.

## Utiliser les composants

- Chargez `tokens.css`, puis `components/bundle.css`, puis `components/bundle.js` à la fin de `<body>`. Le script pose les icônes dans la page et donne `window.TalixioUI` (toasts, infobulles, menus au clavier).
- Les composants sont des classes, pas des composants React. Le balisage exact est dans l’aperçu de chacun.
- Certains styles ne valent que dans leur vue : `.chat-view` pour la discussion, `#view-board` pour les tâches, `.set-card` pour les formulaires, `.talia-page` pour Talia.
