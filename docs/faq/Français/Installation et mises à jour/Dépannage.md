# Dépannage

## Premier réflexe
Réglages → *Lancer les vérifications* (ou `sudo talixio doctor`, sous Docker
`docker exec talixio-<vous> talixio doctor`) : chaque ligne en rouge dit ce qui ne va pas.

## Vous avez une erreur sous les yeux
Collez le message ou le journal dans la conversation, ou joignez une capture avec « comment faire ? ». L'assistant dit ce qui a échoué, un seul prochain
geste, et propose de faire corriger le projet s'il s'agit de code. Cela vaut aussi pour le journal d'un job GitLab. (1.305.0)

## L'assistant est lent
Réglages → *Vitesse*, à côté de *Lancer les vérifications* : le temps que prend sur ce serveur une recherche en mémoire, une
page ou le premier mot d'une réponse, avec les chiffres de la version précédente et un verdict (rapide, lent, trop lent).
L'assistant se mesure tout seul environ 15 minutes après chaque mise à jour, sans appeler de modèle payant.
*Mesurer maintenant* recommence ; *Copier les chiffres* donne un texte à envoyer.
- *Une écriture sur le disque* est lente : le disque est la limite (vieux disque dur, copie ou sauvegarde en cours).
- Seul le *Premier mot d'une réponse* est lent : c'est le modèle d'IA, pas le serveur. Claude Code met quelques secondes à démarrer.
- *Comprendre une phrase dite à Talia* est lent : c'est la transcription, avant toute réponse. (1.321.0)
- *Plus longue attente derrière un autre travail* est longue : une tâche planifiée ou un compte rendu passait avant votre question. (1.321.0)
- « La base se prépare encore » : une mise à jour ajoute des index en tâche de fond ; mesurez à nouveau quelques minutes après.

## « Fichiers de plantage dans le dossier des données » (crash dumps)
Un programme a planté et laissé un fichier `core.<nombre>` (des dizaines de Mo chacun) dans le dossier des données.
La ligne dit quel programme (php, soffice.bin pour LibreOffice, whisper-cli…), combien, la date du dernier et ce qui l'a
arrêté (par exemple « SIGSEGV, memory fault ») : si cela se répète, signalez-le avec cette ligne. Depuis la 1.35.50, le
navigateur sans fenêtre (chromium) n'en écrit plus et a le temps de se fermer, moment où il plantait ; les anciens
fichiers de chromium peuvent simplement être supprimés. *Supprimer les fichiers de plantage* à côté (ou `talixio cleanup`,
sous Docker `docker exec talixio-<vous> talixio cleanup`) libère la place. `talixio-hostbackup.sh` ne les copie pas.

## « Aucun modèle d'IA n'est encore configuré »
L'assistant n'a ni clé d'API ni connexion Claude. Un encart dans la conversation propose
*Se connecter avec Claude* ou *Utiliser une clé d'API*. Après un passage à Docker, ce peut être l'import
des réglages qui a échoué : voir *Administration / Passer en multi-utilisateur*.

## Mes documents n'apparaissent plus ou ne s'ouvrent plus après un déménagement
Depuis la 0.16, les chemins des fichiers sont remis à jour automatiquement au démarrage quand le dossier
de données a changé (installation simple → Docker, transfert). Si un document reste introuvable, vérifiez
qu'il est bien dans le volume (`docker exec talixio-<vous> ls /data/files`).

## « Processus d'arrière-plan arrêté »
Les routines, Telegram et les missions sont arrêtés. Installation simple :
`systemctl status talixio-worker` et `journalctl -u talixio-worker -n 50`. Docker : `docker logs talixio-<vous>`.

## L'app ne répond plus ou reste sur une ancienne version
Rechargez, ou fermez et rouvrez l'app. Si rien n'y fait : dans le navigateur, paramètres du site → effacer les données.

## Je ne peux plus me connecter
- Mot de passe oublié : `sudo talixio password` (Docker : page d'administration → la personne → *Téléphone ou mot de passe perdu*).
- Téléphone perdu (deux étapes) : `sudo talixio totp off` (Docker : *Réinitialiser la connexion en deux étapes*).
  Depuis la 1.249.0, tous les appareils sont déconnectés et les clés d'accès ne marchent plus. Si le téléphone était déverrouillé,
  changez aussi le mot de passe.
- Le code par mail n'arrive pas : regardez dans les indésirables, puis demandez-en un autre. Boîte mail perdue :
  `sudo talixio signin-email off` (Docker : page d'administration → la personne → *Connexion*, ou corrigez l'adresse avec *Nom et adresse mail*).
- Après 5 erreurs en 15 minutes, l'adresse est bloquée un moment.

## L'app du téléphone redemande le mot de passe à chaque fois, ou « Se connecter » ne fait rien
Avant la 1.99.2, le cookie de connexion n'était pas envoyé quand l'app était ouverte depuis l'écran d'accueil, sur
certains téléphones et navigateurs ; depuis la 1.99.2, il l'est. Mettez à jour, ouvrez l'app et connectez-vous une fois. Si la
connexion dit « cette fenêtre ne garde pas la connexion », ouvrez la même adresse dans le navigateur du téléphone,
connectez-vous, puis réinstallez l'app depuis le menu du navigateur (⋮ → *Installer l'application*), après avoir
supprimé l'ancienne.

## Les documents restent « en lecture… »
La lecture se fait en arrière-plan par le processus d'arrière-plan : vérifiez qu'il tourne. Un fichier « illisible » :
ouvrez-le et choisissez *Relire*.

## La transcription locale échoue
- « not enough memory » : sous Docker, donnez 2 Go à la personne (page d'administration → la personne → *Technique* → *Mémoire et processeurs*),
  ou choisissez le modèle `small`.
- « model file not found » : relancez `sudo ./install.sh --with-whisper` (sous Docker : page d'administration → Services → Transcription).

## Un e-mail ou Signal ne répond pas
**Réglages → Canaux** : la dernière erreur de chaque canal y est affichée. Vérifiez que l'expéditeur est dans la liste des autorisés.
