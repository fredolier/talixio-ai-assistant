# La nouvelle interface, en aperçu

L'interface de Talixio est en train d'être redessinée, partie par partie. Pendant ce travail, l'interface actuelle reste
celle par défaut ; la nouvelle peut être essayée sur un seul navigateur.

## Activer et désactiver l'aperçu

- **Activer :** ouvrez l'adresse de l'app avec `?ui=next` avant le `#`, par exemple
  `https://assistant.example.com/?ui=next#chat` (ou `…/fred/?ui=next#chat` pour un assistant dans un dossier).
- **Désactiver :** la même chose avec `?ui=old`, par exemple `https://assistant.example.com/?ui=old#chat`.
- Le choix est retenu par ce navigateur, pour cet assistant seulement : les visites suivantes le gardent sans la partie
  `?ui=`. Les autres navigateurs, les autres appareils et les autres personnes ne sont pas concernés. Effacer les
  données du site dans le navigateur le désactive.
- L'app installée suit le navigateur depuis lequel elle a été installée : ouvrez une fois l'adresse dans ce navigateur
  avec `?ui=next` ou `?ui=old`.

## Ce qui change pour l'instant

- Le texte est en **Geist**, et les couleurs sont la nouvelle palette (gris neutres, la sarcelle du logo « T. »), en
  clair et en sombre, avec la couleur de chaque espace conservée.
- Un contour de focus plus net quand on se déplace au clavier, et les flèches se déplacent dans les menus, les rangées
  d'onglets et les listes.
- Les pages elles-mêmes ne sont pas encore redessinées : elles gardent leur mise en page et leurs boutons. Elles
  changeront une par une dans les prochaines versions.
- Rien n'est chargé hors de votre serveur : la police et les icônes font partie de l'app.

## Nouveau aussi pour tout le monde

- L'icône de l'app, celle de l'onglet du navigateur et le badge des notifications sont le nouveau « T. » sur un carré
  sarcelle.
