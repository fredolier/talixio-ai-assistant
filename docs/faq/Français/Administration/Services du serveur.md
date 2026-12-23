# Services du serveur

Sur un serveur Docker (plusieurs personnes), l'onglet **Services** de la page d'administration active ce que le serveur
sait faire lui-même pour tous les assistants. Il n'y a pas de commande à taper : le serveur télécharge ce qu'il faut, le
lance et y branche les assistants.

| Service | Ce qu'il fait | Mémoire | Disque |
|---|---|---|---|
| **Recherche dans la mémoire** (Ollama) | les assistants retrouvent ce qu'ils savent par le sens, sans clé d'API | jusqu'à 1,5 Go, en permanence | 0,3 à 1,5 Go |
| **Transcription** (whisper.cpp) | les enregistrements sont transcrits sur le serveur | seulement pendant qu'elle travaille | environ 0,6 Go |
| **Voix de Talia** (Piper) | trois voix françaises et une anglaise | seulement pendant qu'elle travaille | environ 0,3 Go |
| **Documents** (Collabora Online) | Word, Excel et PowerPoint modifiés dans les assistants | jusqu'à 2 Go, en permanence | environ 2 Go |
| **Prévisions** (TimesFM, Chronos-2) | de meilleures prévisions de chiffres | jusqu'à 2 Go, en permanence | environ 4,5 Go |

## Activer un service
1. Page d'administration → **Services** → **Activer**. Quand il y a un choix, prenez d'abord le modèle.
2. Lisez la confirmation : elle dit quand la mémoire ou le disque sont justes sur ce serveur.
3. Suivez l'avancement en haut de l'onglet. Vous pouvez fermer la page en attendant.

- Chaque assistant redémarre pendant quelques secondes à la fin : une réponse en cours est interrompue.
- Le meilleur modèle de transcription a besoin de 2 Go pour la personne pendant qu'il travaille : la confirmation propose
  de les lui donner.
- Les prévisions demandent jusqu'à une demi-heure de préparation la première fois.
- La voix de Talia se choisit ensuite sur l'écran de Talia, sur chaque appareil : d'ici là, la voix du téléphone lit.
- Quand le disque est trop juste, le serveur supprime d'abord ce que rien n'utilise (voir *Mettre à jour*, *Libérer de la
  place*). Si cela ne suffit pas, le service est refusé avant tout téléchargement. Quand un service ne démarre pas, il est
  désactivé et l'onglet le dit.
- Un seul service s'active ou se désactive à la fois.

## Désactiver un service
**Désactiver** l'arrête et rend sa mémoire. Cochez *Libérer aussi le disque* pour supprimer ce qui a été téléchargé ;
sinon c'est gardé, et réactiver le service est rapide. La recherche dans la mémoire garde toujours ses modèles. Vos fichiers, conversations et réglages ne sont jamais touchés.

## Avec install-stack.sh
Les options `--with-models`, `--with-collabora` et `--whisper-model` marchent toujours. Lancé sans elles, le script garde
ce qui a été choisi dans l'onglet Services.

## Ce que la page peut lancer, et ce qu'elle ne peut pas
La page nomme seulement un de ces cinq services. Les adresses, les versions et les limites sont écrites dans le programme,
et chaque fichier téléchargé pour la transcription et pour la voix est vérifié avant usage. Aucun autre conteneur ni
commande ne peut être lancé depuis elle. Chaque changement est inscrit dans l'onglet **Activité**.
