# Vos machines : état, mises à jour et sauvegardes

L'assistant peut vous dire comment vont vos serveurs, conteneurs et VM : lesquels demandent votre
attention, quelles mises à jour de sécurité attendent, quels services sont en échec, quelle machine doit
redémarrer, et quand a eu lieu sa dernière sauvegarde. Demandez « état du parc », « quelles machines ont
un problème ? » ou « où en est pve3-caddy ? ».

Il **ne fait que lire**. Il ne change rien sur vos machines : les mises à jour et les redémarrages restent
à vous.

## D'où vient l'état
Vos machines envoient leur état à leur collecteur **talixio-monit** (talixio-debian) : toutes les cinq
minutes leur charge, leur mémoire et leur disque, et une fois par jour leur état complet (paquets, mises
à jour en attente avec celles de sécurité signalées, services en échec, redémarrage nécessaire, dernière
sauvegarde). Il faut sur la machine `talixio-core` et `talixio-monit` avec l'envoi activé
(`monit.push.enabled: true`). Tant qu'une machine n'a pas envoyé son état du jour, l'assistant ne connaît
que sa santé et l'heure de son dernier envoi.

Une mise à jour de sécurité en attente corrige des failles connues (CVE) de ce paquet : l'installer les
referme.

## Mise en place
1. Sur le collecteur, créez un jeton qui ne peut que lire :
   `talixio-monit-admin token:create talia reader`.
2. Dans l'assistant, **Réglages → Comptes connectés → Infrastructure** : l'adresse du collecteur
   (par exemple `https://monit.example.com`) et ce jeton.

L'adresse doit être joignable depuis le serveur de l'assistant. Avec le verrou « Europe uniquement »,
autorisez l'hôte du collecteur sur la page Confidentialité s'il n'est pas reconnu.

## Ce qu'il ne fait pas encore
- Agir sur une machine (mettre à jour, redémarrer, créer) : cela viendra, toujours avec une simulation
  montrée d'abord et votre accord.
- Donner les numéros de CVE eux-mêmes : pour l'instant, `talixio-cli cve <machines>` sur la machine
  d'administration le fait.
