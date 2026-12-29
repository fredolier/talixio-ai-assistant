# Vos machines : état, mises à jour et sauvegardes

L'assistant peut vous dire comment vont vos serveurs, conteneurs et VM : lesquels demandent votre
attention, quelles mises à jour de sécurité attendent, quels services sont en échec, quelle machine doit
redémarrer, et quand a eu lieu sa dernière sauvegarde. Demandez « état du parc », « quelles machines ont
un problème ? » ou « où en est pve3-caddy ? ».

Lire ne change rien sur vos machines. Pour les mettre à jour ou les redémarrer, l'assistant vous montre
d'abord ce qui changerait, et n'agit qu'après votre accord (voir « Mettre à jour et redémarrer » plus bas).

## « État du parc » d'un coup d'œil
« état du parc » ou « comment vont mes machines ? », écrit ou dit à Talia, est répondu sans le modèle : une
phrase (combien de machines, lesquelles sont à regarder), puis deux cartes : un tableau des machines, celles
à regarder en premier, et le nombre de failles connues. Dans une messagerie (Telegram, Signal…) sous le
niveau Interne, vous avez les nombres seulement, sans nom de machine.

## Un audit de vos machines
Dites ou écrivez **« lance un audit de mon infra »**, « audite mes serveurs », « optimise mon infra » ou « passe en revue mes
machines », suivi si vous voulez de ce qu'il faut regarder (« … basé sur son utilisation actuelle »). Répondu sans le modèle :
- **La première phrase, dite à voix haute** : combien de machines, combien à surveiller, les mises à jour de sécurité en
  attente, les services en échec, les redémarrages attendus, les sauvegardes à vérifier et les CVE graves, tels que la
  console du collecteur les remonte.
- **Affiché, pas lu** : un tableau avec, pour chaque machine qui a besoin de quelque chose, ce que remonte la console et quoi
  faire. Une machine sans rien à corriger n'y figure pas. Sous le niveau Interne sur une appli de discussion, les chiffres seuls.
- **Un audit approfondi**, quand Mon équipe d'agents est connectée : son rôle `infra/watcher` lit chaque machine (en lecture
  seule), à partir de leur utilisation actuelle (charge, mémoire, disques quand le collecteur les remonte) et des remontées de
  la console, et propose des actions. Vous recevez une notification à la fin, les actions numérotées : « prépare l'action 1 »
  en simule une, la réaliser vous est demandé, toujours. Un audit à la fois.
Rien n'est changé sur une machine. Un audit demandé avec une action (« audite et redémarre… ») va au modèle, qui demande
d'abord.

## À la voix : failles critiques, mise à jour d'un groupe
Répondu aussi sans le modèle, à l'écrit ou à la voix :
- « quelles CVE critiques ? » : les failles élevées (l'urgence la plus haute du suivi de sécurité Debian) par
  machine, sur tous les parcs, puis une carte en tableau.
- « mets à jour le groupe web », « mets à jour la machine pve3-caddy », « applique les correctifs de sécurité
  sur le groupe web », éventuellement suivi de « du parc <nom> » : Talia simule d'abord la mise à jour et dit
  combien de changements elle ferait (avec une carte par machine). Rien ne change encore : elle attend votre
  « oui ». Un « oui » dit à voix haute est retenu dix secondes (« stop » l'annule), puis appliqué exactement
  comme simulé. La demande garde qui a dit oui, quand, et d'où (voix, appli, messagerie).
Il faut nommer un groupe ou une machine : « mets à jour le site » n'est pas pris pour une mise à jour de machine.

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

## Mettre à jour et redémarrer
Demandez « installe les correctifs de sécurité sur pve3 », « mets à jour pve3-caddy » ou « redémarre caddy
sur pve3-caddy ». Cela se fait en deux temps :
1. **Le plan** : l'action est simulée sur chaque machine (rien ne change) et l'assistant vous montre,
   machine par machine, les paquets et versions qui seraient installés, ou le service qui redémarrerait.
   Actions : les correctifs de sécurité seuls, toutes les mises à jour en attente (jamais un nouveau
   paquet), redémarrer un service, redémarrer la machine.
2. **Votre accord** : l'assistant vous le demande, avec ce plan dans la demande. Une fois que vous dites
   oui, exactement ce plan est appliqué, une seule fois. Une machine dont les mises à jour ont changé
   depuis le plan est laissée de côté (demandez un nouveau plan), et un plan expire au bout d'une heure.
   Cet accord est toujours demandé, même si vous avez autorisé d'autres actions sans demande.

Mettre à jour un **serveur de sauvegarde** verrouille les sauvegardes qu'il garde. Pour les rouvrir, talixio-cli (1.60.0
ou plus) lit le mot de passe de sauvegarde sur chaque machine et le donne au serveur. Le plan et la demande d'accord
nomment ces machines, et disent quelles sauvegardes restent verrouillées et pourquoi.

Mise en place, sur la machine où tourne talixio-cli :
1. Créez un jeton au rôle **operator** dans le fichier des jetons de talixio-cli (limitez-le à certaines
   machines avec `hosts:` si vous voulez).
2. Dans l'assistant, même page : **Adresse des actions** (l'API de talixio-cli) et **Jeton des actions**.

talixio-cli n'accepte les actions que sur sa propre machine (127.0.0.1) : faites tourner l'assistant sur
cette machine, ou passez par un tunnel SSH. Chaque plan et chaque action est écrit dans le journal de
talixio-cli (`/var/lib/talixio-cli/actions.jsonl`) et dans son journal d'audit.

## Ajouter une machine aux sauvegardes
Dites ou écrivez **« ajoute web1 à la sauvegarde »**. Le nom n'a pas besoin d'être exact : un nom mal entendu est rapproché
de vos machines, et celle qui est trouvée est toujours redite.
1. **Ce qui serait sauvegardé, dit à voix haute** : la taille, l'heure, les bases de données copiées entières et surtout
   **ce qui n'est pas copié entier** (une base PostgreSQL, par exemple). Rien n'a encore changé.
2. **« oui »** : l'agent de sauvegarde est installé sur la machine, qui reçoit une place chiffrée à elle sur le serveur de
   sauvegarde, et sa première copie part.
3. **La preuve** : une notification dit comment cette première copie s'est terminée : réussie, incomplète, ou en échec et
   pourquoi. Sans réponse au bout d'une journée, elle le dit aussi.

Cela ne fait qu'ajouter : une machine déjà sauvegardée n'est pas touchée, et rien n'est jamais supprimé ni restauré par ce
chemin. Quand la machine ne répond pas, ou ne peut pas joindre le serveur de sauvegarde, l'assistant le dit et ne change rien.

Mise en place, une fois, par la personne qui gère les machines : le droit d'ajouter une machine reste **sur le serveur de
sauvegarde**, qui en ajoute au plus quelques-unes par jour ; ni l'assistant ni la console ne le détiennent. Voir
`docs/backup-protect.md` dans talixio-debian (talixio-cli 1.49 ou plus récent).

## Savoir pourquoi une sauvegarde a échoué
Demandez à Talia, ou écrivez : **« pourquoi la sauvegarde de web1 a échoué ? »**, « mes sauvegardes vont bien ? ». La réponse
commence par la cause : un disque de sauvegarde qui n'est pas monté, plus de place, un serveur injoignable, une machine
occupée. Elle dit ensuite quelles machines sont touchées et quoi faire. Demandez-le d'un hôte Proxmox : il répond pour
les machines qu'il copie.

**Vous n'avez pas à demander.** L'assistant regarde toutes les demi-heures et vous prévient, une fois, quand une copie a
échoué, quand un disque de sauvegarde n'est pas monté, quand une copie est trop ancienne ou quand la place va manquer. Il
le redit après trois jours si rien n'a changé, et vous dit quand tout est rentré dans l'ordre. Il explique, il ne répare pas.

Il faut talixio-monit 1.20 ou plus récent sur le collecteur et sur les hôtes Proxmox. Les sauvegardes du serveur
Talixio Backup sont lues en plus quand l'adresse des actions est réglée.

## Le pilote infra (Ma flotte d'agents)
Avec **Pilote infra** activé (Réglages → Comptes connectés → Infrastructure), une machine qui passe en critique devient
aussi une mission pour votre flotte d'agents : son rôle `infra/watcher` (paquet `infra` sur le maître, en lecture seule)
lit l'état et les CVE de la machine, trouve la cause probable et propose des actions. Quand il a fini, vous recevez une
notification : ce qu'il a trouvé, lu à voix haute, et les actions numérotées (« 1. restart db1 postgresql.service ;
2. security-upgrade db1 »). Dites **« prépare l'action 1 »** : l'assistant la simule avec talixio-cli, sans rien changer,
et montre ce qu'elle ferait ; l'exécuter vous est demandé, toujours. La flotte ne détient jamais le jeton de talixio-cli,
et une machine reçoit au plus une mission toutes les 6 heures. Demande le secret des alertes, l'adresse des actions et
Ma flotte d'agents.

## Plusieurs parcs (le vôtre, celui d'un client)
Chaque parc a sa propre installation talixio-debian : son collecteur, son talixio-cli, ses jetons et son
secret d'alerte, si bien que les accès d'un parc n'ouvrent jamais un autre. Dans l'assistant, Réglages →
Comptes connectés → Infrastructure :
- **Nom de ce parc** : le nom du parc réglé au-dessus (le même que `alerts.fleet` sur son collecteur).
- **Autres parcs** : les autres, en JSON, une entrée par parc avec l'adresse de son collecteur et son
  jeton de lecture, et si besoin son secret d'alerte, l'adresse de son talixio-cli et son jeton d'actions.

« État du parc » montre alors tous les parcs, avec une colonne Parc ; une question sur une machine la
trouve dans le parc qui l'a ; vous pouvez interroger un seul parc par son nom. Une mise à jour ou un
redémarrage nomme toujours son parc (Talia demande lequel quand plusieurs peuvent agir), et la demande
d'accord dit de quel parc il s'agit. Une alerte est rangée sous le parc dont le secret l'a signée.

## Ce qu'il ne fait pas encore
Créer une machine, ou donner au parc d'un client ses propres règles d'accord (quelqu'un d'autre que vous
qui approuve) : cela viendra plus tard.
