# Mettre à jour Talixio

## Installation simple
- **Depuis l'app** : Réglages → *Mises à jour* montre les nouvelles versions (vérifiées toutes les 6 h),
  avec *Mettre à jour maintenant* (sauvegarde, `git pull`, réinstallation, redémarrage) et
  *Revenir à la version précédente*. La mise à jour automatique s'active dans les Réglages.
- **À la main** : dans le dossier du dépôt, `git pull && sudo ./install.sh` (réglages et données conservés ;
  ajoutez les mêmes options `--with-…` que la première fois si vous voulez les garder à jour).
- Les apps ouvertes affichent « Une nouvelle version est prête – Recharger ».
- **Dépôt GitHub privé** (1.217.0) : créez sur GitHub un jeton limité au dépôt (*fine-grained token*, droit
  *Contents : Read*). Sur le serveur, avec le compte propriétaire du dossier du dépôt, lancez
  `git config credential.helper store` puis une fois `git fetch`, et donnez votre identifiant GitHub avec le jeton
  comme mot de passe (gardé dans `~/.git-credentials` de ce compte). Mettez ensuite le même jeton dans Réglages →
  *Sauvegardes et mises à jour* → *Jeton GitHub pour l'appli Talia* : sans lui, l'appli Talia et son mot d'éveil ne se
  mettent plus à jour (ce qui est installé continue de marcher). Pour couper l'accès, révoquez le jeton sur GitHub.

## Serveur à plusieurs (Docker)
- Page d'administration → **Mises à jour** : l'image est reconstruite depuis le dépôt, puis chaque
  assistant passe dessus l'un après l'autre. Si l'un ne démarre pas, il revient à la version précédente
  et la mise à jour s'arrête. *Revenir à la version précédente* annule la dernière.
- **Installer les mises à jour automatiquement la nuit** (1.238.0), dans le même onglet, désactivé tant que vous ne cochez pas
  la case : ce qui est fusionné dans la branche en service est installé entre 2 h et 5 h du matin, à votre heure, jamais
  pendant qu'un assistant a une mission en cours. Un assistant qui ne démarre pas revient à la version précédente, et
  cette version n'est plus retentée ; une version que vous annulez à la main n'est pas réinstallée non plus. Un
  téléchargement ou une construction qui échoue est retenté la nuit suivante. L'assistant que vous choisissez vous dit
  le matin comment ça s'est passé.
- L'onglet indique s'il existe une version plus récente sur la branche, et ce qui change. En fin de mise
  à jour, la page d'administration et son agent passent aussi sur la nouvelle version (depuis 0.19.6) :
  rechargez la page quelques secondes après.
- L'image est faite en deux étages. Les **dépendances** (paquets système, Chromium, LibreOffice,
  whisper.cpp, signal-cli…) sont une image à part, `talixio-base`, reconstruite seulement quand
  `deploy/docker/base.Dockerfile` change (plusieurs minutes). L'**application** se pose dessus : une mise
  à jour ordinaire ne recopie que le code et prend quelques secondes, plus le redémarrage des assistants.
- Pour reconstruire aussi les dépendances (dernières mises à jour de sécurité des paquets, ou un
  téléchargement raté) : `sudo deploy/docker/install-stack.sh --rebuild-base`.
- Place disque : depuis 1.63.0, chaque mise à jour (et chaque `install-stack.sh`) supprime les anciennes images datées
  (`talixio:20260101-120000`) et les anciennes images `talixio-base`, en gardant `talixio:current`, `talixio:previous` et
  les dépendances utilisées. Depuis 1.234.0, elle supprime aussi le cache de construction inutilisé depuis une semaine.
- **Libérer de la place** : page d'administration → **Contacts** → *Disque*. Le bouton supprime tout le cache de
  construction de Docker, les images sans nom que rien n'utilise et les anciennes versions. Il ne touche jamais aux données,
  aux modèles, aux services ni à la version précédente. Sous 7 Go libres, la page affiche un avertissement sur tous les
  onglets, avec le même bouton.
- Quand le disque est trop juste pour une mise à jour ou un service, le serveur fait d'abord ce ménage. Si cela ne suffit
  pas, il refuse avant de toucher à un assistant et dit combien il manque.
- En ligne de commande : `git pull`, puis `sudo deploy/docker/install-stack.sh` (sans autre option :
  les réglages de la pile sont gardés dans `deploy/docker/.env`).
- Dépôt GitHub privé : créez sur GitHub un jeton à lecture seule limité au dépôt (*fine-grained token*,
  droit *Contents : Read*), ajoutez la ligne `GIT_TOKEN=le_jeton` dans `deploy/docker/.env`, puis relancez
  `sudo deploy/docker/install-stack.sh`. Pour couper l'accès, révoquez le jeton sur GitHub.

## Revenir à la version précédente : les données
- *Revenir à la version précédente* change le code, pas les données : la base reste telle que la version plus récente
  l'a laissée. Une version plus ancienne la lit (ce qu'elle ne connaît pas, une nouvelle colonne par exemple, elle l'ignore).
- Depuis 1.89.1, avant qu'une nouvelle version modifie la base, une copie en est faite dans le dossier des données :
  `backups/talixio-before-update-<date>.db` (les deux dernières sont gardées ; aucune si le disque manque de place, avec
  une ligne dans le journal). Sur un serveur pour plusieurs personnes, chaque assistant a la sienne, dans son volume.
- Pour revenir aussi aux données d'avant : arrêtez l'assistant, mettez cette copie à la place de `talixio.db` (et
  supprimez `talixio.db-wal` et `talixio.db-shm`), puis redémarrez-le. Ce qui a été écrit depuis la mise à jour est perdu.
- Données personnelles masquées : revenir en arrière puis remettre la nouvelle version ne pose pas de problème. Les
  textes qu'une version plus ancienne a laissés masqués sont remis dans la file et affichés avec leurs vraies valeurs une
  fois la passe faite (Confidentialité → Données masquées montre où elle en est).

## Ce qui a changé
Le dossier **/FAQ/English/What's new** contient une page par version (en anglais, tirée du journal des
modifications). La version installée est en bas du menu
et dans Réglages → *Mises à jour*.

## L'app reste figée après une mise à jour ?
Rechargez la page (ou fermez et rouvrez l'app). Depuis la 0.12.1, les scripts sont servis à une adresse
qui porte la version : une page ne peut plus tourner avec des scripts d'une autre version.

## Que deviennent les missions en cours ?
La mise à jour attend d'abord jusqu'à 10 minutes que les missions en cours se terminent, sans en
lancer de nouveaux. Une mission encore en cours au redémarrage de l'app (ou après un redémarrage du
serveur) est relancée une fois : une mission de recherche reprend à partir des étapes déjà faites. Vous
recevez un message listant les missions interrompues. Les missions en attente et les routines s'exécutent
dès que l'app est revenue ; une réponse en cours d'écriture dans le chat est coupée : reposez la question.
