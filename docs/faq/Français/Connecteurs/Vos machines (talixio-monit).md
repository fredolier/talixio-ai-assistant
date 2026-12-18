# Vos machines : état, mises à jour et sauvegardes

L'assistant peut vous dire comment vont vos serveurs, conteneurs et VM : lesquels demandent votre
attention, quelles mises à jour de sécurité attendent, quels services sont en échec, quelle machine doit
redémarrer, et quand a eu lieu sa dernière sauvegarde. Demandez « état du parc », « quelles machines ont
un problème ? » ou « où en est pve3-caddy ? ».

Il **ne fait que lire**. Il ne change rien sur vos machines : les mises à jour et les redémarrages restent
à vous.

## « État du parc » d'un coup d'œil
« état du parc » ou « comment vont mes machines ? », écrit ou dit à Talia, est répondu sans le modèle : une
phrase (combien de machines, lesquelles sont à regarder), puis deux cartes : un tableau des machines, celles
à regarder en premier, et le nombre de failles connues. Dans une messagerie (Telegram, Signal…) sous le
niveau Interne, vous avez les nombres seulement, sans nom de machine.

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

## Failles connues (CVE)
Demandez « quelles failles sur mes machines ? » ou « les CVE de pve3-caddy » : le collecteur compare les
paquets de chaque machine au suivi de sécurité Debian (rafraîchi chaque jour par
`talixio-monit-admin cve:refresh`), et l'assistant donne, par machine, chaque CVE avec la version qui la
corrige, ou « pas encore de correctif ».

## Alertes
Le collecteur peut vous prévenir dès qu'une machine change d'état (OK → avertissement, avertissement →
critique, retour à OK) : une notification sur vos canaux habituels, les critiques comme alertes de
sécurité.
1. Dans l'assistant, **Secret des alertes** (même page) : au moins 16 caractères au hasard.
2. Sur le collecteur, dans `/etc/talixio-monit/config.yaml` :
   `alerts: { webhook_url: https://<votre assistant>/api/infra/alert, secret: "<le même secret>" }`.

Chaque alerte est signée ; une alerte non signée, falsifiée, ancienne ou rejouée est refusée.

## Ce qu'il ne fait pas encore
Agir sur une machine (mettre à jour, redémarrer, créer) : cela viendra, toujours avec une simulation
montrée d'abord et votre accord.
