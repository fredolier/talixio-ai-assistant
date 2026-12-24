# Plusieurs personnes sur un serveur (Docker)

Un assistant par personne, chacun dans son conteneur, avec ses données, ses clés (et ses coûts) et son
mot de passe ; un Ollama partagé pour la recherche par le sens ; une page d'administration sans SSH.

## Installer
```bash
sudo deploy/docker/install-stack.sh --domain assistant.example.com --email vous@example.com
```
Le script installe Docker, construit l'image (plusieurs minutes, ~2,5 Go), démarre Caddy (HTTPS),
Ollama, l'agent et la page d'administration, puis affiche un **code de mise en route**.

## La page d'administration (`https://<domaine>/admin/`)
- Première visite : le code, puis votre mot de passe administrateur et l'application d'authentification.
- Trois endroits (depuis 1.253.0) : **Personnes**, **Serveur** (statut, services, mises à jour, activité) et **Réglages** (général,
  sécurité, catalogue). Sur un téléphone, ils sont en bas de l'écran.
- Vous gérez les accès. Aucun écran ne montre ici ce que les gens écrivent ou gardent.
- **Sécurité** contient les adresses autorisées et le mot de passe de cette page.
  Les adresses autorisées s'appliquent à chaque visiteur ; seul le contrôle de santé du conteneur d'administration, depuis
  l'intérieur du conteneur, passe outre, et il ne reçoit que « ok ».
  Derrière un second proxy (un des vôtres, devant le serveur), la page voit l'adresse de la personne, pas celle du
  proxy : une entrée avec l'adresse du proxy, ou une plage privée qui la contient, ne laisse entrer que les personnes de
  ce réseau (avant la 1.68.3, elle laissait entrer tous ceux qui passaient par le proxy). La page signale une entrée qui
  contient l'adresse d'un proxy par lequel votre propre requête est passée.
  Bloqué dehors ? Sur le serveur, `docker exec talixio-admin php /opt/talixio/deploy/docker/admin.php clear-allow-ips` vide la liste (et
  seulement la liste : le mot de passe et le code restent tels quels) ; le changement figure dans le journal d'activité.
  Si la page répond « The admin settings do not read », son fichier de réglages (`admin.json`, dans les données du
  conteneur d'administration) est abîmé : la page reste fermée plutôt que de proposer une nouvelle installation sans vos
  adresses autorisées. Le journal du conteneur dit quel fichier ; réparez-le, ou supprimez-le pour réinstaller la page
  d'administration avec un nouveau code d'installation.

## Les personnes (depuis 1.253.0)
Il y a une ligne par personne : les assistants reliés par une seule connexion sont ensemble. Ceux qui ont besoin de vous passent
en premier, sous *À regarder*. Appuyez sur un nom pour ouvrir la fiche de la personne. Elle dit comment va son assistant, et donne
le seul bouton utile du moment : *Renvoyer l'accès*, *Relancer* ou *Rouvrir l'accès*.
- **Ajouter** : un nom et une adresse mail. Quand le serveur a une boîte mail (**Réglages** → *Mails du serveur*), la personne reçoit
  un lien pour choisir son mot de passe, et vous ne le voyez jamais. Sinon, la page montre une fois un premier mot de passe à
  transmettre.
- **Téléphone ou mot de passe perdu** : dites ce qui est perdu. Un téléphone perdu perd aussitôt son code, ses clés d'accès et toutes
  ses sessions ouvertes.
- **Suspendre** : la personne ne peut plus entrer, ses rappels et ses routines s'arrêtent. Rien n'est effacé. *Rouvrir l'accès*
  remet tout en place.
- **Supprimer** : proposé une fois l'accès suspendu, ou quand l'assistant ne répond plus. Vous choisissez si les données partent
  aussi. Des données laissées ne reviennent qu'à la même personne : pour quelqu'un d'autre au même identifiant, la page demande
  d'abord.
- **Quand un changement s'applique** : la connexion, le nom et les limites, tout de suite. Le métier, le budget d'IA, les fonctions, le
  bac à sable et le serveur web, la nuit entre 2 h et 5 h, quand aucune mission ne tourne. *Appliquer maintenant* le fait tout de
  suite : l'assistant redémarre quelques secondes.
- **Technique**, replié en bas de la fiche : mémoire et processeurs, programmes, serveur web, vérification, sauvegarde, journal.
- *Faire venir un assistant d'un autre serveur*, sous la liste : voir *Transférer un assistant vers un autre serveur*.

**Un client** (un cabinet installé depuis un fichier) a sa propre page : ses places, ses personnes, et ce que fixe son contrat, en
lecture seule. *Ajouter une personne* donne l'offre du contrat, dans la limite des places.

## Le serveur est-il bien dimensionné ?
**Serveur** → *Statut* montre :
- la mémoire, les processeurs (charge sur 1, 5 et 15 minutes) et le disque (images, données, cache de construction) ;
- les **services communs** (Caddy, Ollama, agent, administration) : s'ils répondent, en combien de temps,
  leurs redémarrages et leur mémoire ;
- un **diagnostic** (Bien dimensionné, Juste, Sous-dimensionné). Il compare les limites promises
  (personnes, services communs et système) à la mémoire réelle, et vérifie la charge des processeurs,
  le swap et le disque libre. Il indique aussi combien de personnes on peut encore ajouter.

Pour chaque personne : si son assistant répond, le temps de son dernier contrôle, ses redémarrages et
s'il a été arrêté par manque de mémoire. Dans ce cas, augmentez sa limite (fiche de la personne → *Technique* → *Mémoire et processeurs*).

## Adresses
`https://<domaine>/<personne>/` par défaut, ou `https://<personne>.<domaine>/` (il faut alors un DNS en joker).
Avec une seule adresse, tous les assistants et la page d'administration partagent la même origine web : le
navigateur ne les sépare pas, et quelqu'un qui peut exécuter du code dans son propre assistant pourrait
atteindre la session d'une autre personne. Choisissez les **sous-domaines** sauf si tout le monde sur le
serveur se fait confiance. Sur un serveur partagé, les connecteurs locaux tournent toujours dans le bac à sable.

## Le bac à sable, assistant par assistant
Le shell en bac à sable et les connecteurs locaux tournent dans un bac à sable (bubblewrap) à
l'intérieur du conteneur de l'assistant. Pour qu'il démarre, le conteneur a besoin d'une frontière
avec le noyau plus faible : pas de profil AppArmor, un profil seccomp qui permet le bac à sable, et
son propre `/proc`. Il se règle donc pour chaque assistant : fiche de la personne → *Technique* →
*Exécuter des programmes*.
- **Activé** : le shell et les connecteurs locaux fonctionnent. Le conteneur a ces protections plus faibles.
- **Désactivé** (par défaut pour un nouvel assistant) : le conteneur garde les protections de Docker.
  Le shell et les connecteurs locaux sont refusés, avec un message qui dit à la personne de vous demander
  d'activer le bac à sable. Les connecteurs distants (une adresse) et le navigateur fonctionnent toujours.
- Le changement s'applique la nuit, ou tout de suite avec *Appliquer maintenant*.
- Ubuntu 24.04 et suivants refusent les espaces de noms utilisateur du bac à sable à un programme sans profil
  AppArmor. Depuis 1.72.23, `install-stack.sh` en installe un pour bubblewrap sur un tel serveur (le même que
  `install.sh`) ; il ne change jamais le réglage du serveur, et ne fait rien sur un serveur qui ne l'a pas (Debian).
- Un assistant dont le bac à sable ne peut pas démarrer affiche *le bac à sable ne peut pas démarrer sur ce serveur* sous
  ce choix, suivi du message de bubblewrap. Là où le serveur restreint les espaces de noms utilisateur, la page ajoute
  *lancez install-stack.sh une fois* : faites-le, puis appuyez sur *Refaire son conteneur*. Ailleurs (Debian), la cause est
  autre : le message dit laquelle, et renvoie à cette page.
- La vérification est le bac à sable de l’assistant lui-même, lancé sans rien à exécuter. Vous pouvez la faire sur le
  serveur : `docker exec talixio-<id> php /opt/talixio/bin/talixio sandbox-check` (code 0 : il démarre ; 1 : bubblewrap a
  été refusé, avec son message ; 3 : on ne peut pas le savoir). Seul un refus de bubblewrap lui-même affiche l’alerte.

Les assistants qui existaient avant la version 1.70.0 gardent ce que leur donnait l'ancien réglage AppArmor
du serveur (activé, sauf si vous l'aviez désactivé). Si vous l'aviez désactivé, activez le bac à sable pour les assistants qui se
servent du shell ou des connecteurs locaux : avant 1.70.0, ils gardaient le profil seccomp et leur propre `/proc`, ce qui
suffit au bac à sable sur un serveur sans AppArmor, et leur shell marchait ; il est refusé maintenant. Toutes les capacités restent retirées, sans nouveaux
privilèges, avec un système en lecture seule et un utilisateur sans privilèges, bac à sable activé ou non.

## Le serveur web, assistant par assistant
Depuis 1.72.9, chaque assistant peut être servi par FrankenPHP au lieu de `php -S`, un assistant à la
fois : fiche de la personne → *Technique* → *Serveur web*.
- **php -S** (par défaut, et le réglage de tout assistant créé avant 1.72.9) : rien ne change.
- **FrankenPHP** : la même image, les mêmes limites et protections ; seul le serveur web change.
- Le changement s'applique la nuit, ou tout de suite avec *Appliquer maintenant*.
- Pour revenir : choisissez de nouveau *php -S*. La personne ne peut pas le changer depuis
  son propre assistant.

## Métier, fonctions et budget d'IA, assistant par assistant
Sur la fiche de la personne, sous *Offre* (depuis 1.244.0). Pour une personne du fichier d'un client, c'est le contrat qui les fixe, en
lecture seule :
- **Métier** : ce avec quoi l'assistant de la personne démarre (voir *Votre métier*). Elle peut en changer.
- **Fonctions** (depuis 1.246.0) : décochez ce qui n'est pas compris dans son offre. À la différence du métier, c'est une
  limite : le serveur refuse la fonction, ses réglages sont verrouillés, et sa page *Votre métier* indique qu'elle ne fait
  pas partie de l'assistant. Ce qui existait est gardé et reste lisible. Les automatisations ne peuvent pas être retirées.
- **Budget d'IA** : l'IA que vous lui donnez chaque mois, en dollars aux prix publics des fournisseurs. Elle voit la part
  restante, pas le montant, et ne peut pas l'augmenter. Une fois le budget épuisé, l'assistant n'appelle plus de modèle
  jusqu'au 1er. Vide : pas de budget, elle apporte sa propre IA.
- Donnez un budget seulement avec un modèle dont Talixio connaît le prix : un modèle sans prix n'est pas compté. Ce que la
  personne dépense avec sa propre clé compte aussi.
- Le changement s'applique la nuit, ou tout de suite avec *Appliquer maintenant*.

## La connexion, assistant par assistant (depuis 1.249.0)
Sur la fiche de la personne, sous **Connexion** :
- **Code par mail** : un navigateur que l'assistant ne connaît pas donne, après le mot de passe, un code envoyé à l'adresse de la
  personne. C'est le serveur qui l'envoie, avec sa propre boîte (**Réglages** → *Mails du serveur*, ou `talixio-assistant mail`). Sans cette boîte, ou sans adresse, le
  code n'est pas demandé, et la page le dit.
- **Durée d'une connexion**, et combien de temps un navigateur reste reconnu.

Ce que vous choisissez ici est verrouillé dans les Réglages de la personne. L'assistant redémarre. Le fichier d'un client règle la
même chose avec `signin`.

## Un serveur installé depuis le fichier d'un client (depuis 1.246.0)
Le paquet Debian `talixio-assistant` installe ce serveur et ses assistants à partir d'un seul fichier, sans la page
d'administration : `sudo talixio-assistant apply client.json --check` dit ce qui changerait, et la même commande sans
`--check` le fait. C'est talixio-debian qui écrit ce fichier, à partir de la configuration d'un client.
- Relancée, la commande ne change que ce qui diffère. Personne n'est jamais supprimé : ceux qui ont quitté le fichier sont
  nommés dans la réponse.
- Les premiers mots de passe sont dans `/etc/talixio-assistant/first-passwords/`, lisible par root seul. Supprimez chacun
  une fois transmis.
- La page d'administration fonctionne toujours. Pour une personne qui appartient à un client, modifiez aussi le fichier : le
  prochain déploiement remet ce qu'il indique.
- Les mises à jour viennent avec le paquet (`apt upgrade`, puis `apply` à nouveau), pas de la page d'administration.
- **Une adresse à lui** (depuis 1.254.0) : `domain` sur un client, par exemple `durand.example.com`. Ses personnes sont alors à
  `https://durand.example.com/<personne>/` et nulle part ailleurs ; les autres clients et la page d'administration n'y sont pas. Le nom
  doit mener à ce serveur, et au proxy placé devant s'il y en a un. Une personne qui avait déjà un assistant prend la nouvelle adresse.
- **Le premier accès par mail** (depuis 1.254.0) : `welcome: fr` ou `en` sur un client. Chaque nouvelle personne reçoit un lien pour
  choisir son mot de passe, dès que le serveur a sa boîte mail. Au bout d'une semaine sans boîte, envoyez le lien depuis sa page.
- **Une bibliothèque commune** (depuis 1.259.0) : `library: true` sur un client donne à ses personnes une bibliothèque partagée, à côté de leurs
  propres documents. L'une d'elles doit avoir `manager: true`. C'est un conteneur de plus, qui ne prend aucune place de l'offre ; la page du
  client, dans l'administration, montre son état.
- **Pour sauvegarder tout le serveur** : `/var/lib/docker/volumes`, `/etc/talixio-assistant` et `/var/lib/talixio-assistant`. Sur une machine
  neuve, remettez-les avant que Docker démarre, installez le paquet et relancez `apply` avec le même fichier : chacun retrouve tout, son
  mot de passe compris.

## Plusieurs assistants pour une personne, une seule connexion
Une personne peut avoir plusieurs assistants : un pour le travail et un privé, par exemple, chacun
avec ses données, ses clés et son fournisseur. Talixio a alors deux niveaux : l'**assistant** (un
conteneur à part, rien de partagé) et, dedans, ses **espaces** (une mémoire et une bibliothèque,
avec les règles de leur niveau de confidentialité).
- Sur la fiche de la personne, dans la page d'administration : **Ajouter un assistant** en crée un de plus, déjà relié. Pour
  relier des assistants qui existent, appuyez sur *Une seule connexion pour plusieurs assistants*, puis cochez ceux
  qu'il ouvre. Seulement pour une même personne. Un lien vaut dans les deux sens,
  et les assistants concernés redémarrent. Les liens se suivent aussi : reliez *Travail* et *PIA* à
  *Privé*, et *Travail* ouvre aussi *PIA* ; chaque assistant liste donc tous les autres de la personne.
- Dans l'application, le nom de l'assistant (en haut à gauche, ou dans *Plus* sur un téléphone)
  liste les autres. En choisir un l'ouvre dans le même onglet, déjà connecté. Menu replié, la
  pastille ronde en haut ouvre la même liste.
- Dans l'application installée, changer d'assistant reste dans la fenêtre de l'application quand
  les assistants partagent une adresse (`assistant.example.com/alex-travail/`, `…/alex-perso/`). Si une
  barre avec l'adresse et une ✕ apparaît encore, fermez l'application et rouvrez-la une fois pour
  qu'elle prenne le changement. Avec une adresse par assistant (`alex-travail.example.com`), le
  navigateur montre toujours cette barre : installez chacun.
- Chaque assistant a une pastille colorée avec ses initiales, tirées de son identifiant (`alex-acme`
  → AA) : mêmes couleur et lettres sur tous les assistants, pour voir d'un coup d'œil où vous êtes.
  La liste montre le nom et l'identifiant de chaque assistant, l'actuel en premier.
- Les noms de cette liste viennent de la page d'administration, et sont aussi le nom propre de
  chaque assistant (dans les e-mails et les notifications) : son *Nom* dans les Réglages l'affiche, en
  lecture seule. Pour en changer un, ouvrez la fiche de la personne sur la
  page d'administration, puis **Nom et adresse mail** (`Alex — Travail`, `Alex — Perso`) : cet assistant et ceux qui lui sont liés
  redémarrent, quelques secondes chacun, pour afficher le nouveau nom.
- Le navigateur transporte un ticket signé pour cet assistant seulement, valable une fois et une
  minute. Les assistants ne se parlent jamais.
- La connexion au premier assistant compte : le second ne redemande ni son mot de passe ni son
  code d'authentification. Chaque assistant garde son propre mot de passe, qui marche toujours seul.
- **Une seule connexion pour tous (1.100.0) :** se connecter à un assistant avec son mot de passe
  connecte aussi, en arrière-plan, tous ceux qui lui sont liés. Ouvrez-en un autre ensuite (depuis la
  liste, son adresse ou son application installée) : il est déjà ouvert. Se déconnecter ne déconnecte
  toujours que celui-là. Cela marche entre assistants sous une même adresse (`…/alex-travail/`,
  `…/alex-perso/`) et entre sous-domaines d'un même domaine ; entre deux domaines différents, le
  navigateur le refuse, et la liste dans l'application ouvre toujours l'autre déjà connecté.
- **Déconnecté de l'un, encore connecté à un autre :** sa page de connexion affiche *Déjà connecté à
  un autre de vos assistants ? Entrez par celui-ci*, avec un bouton par assistant lié. Le bouton ouvre
  celui-là, qui vous renvoie connecté. La page les connaît dès que cet appareil s'est déjà connecté à
  cet assistant.
- **La racine du serveur (`https://<domaine>/`)** liste les assistants que cet appareil a ouverts, le
  dernier en premier. La liste est gardée par le navigateur, pas par le serveur : un nouvel appareil
  n'affiche que *Ouvrez l'adresse qu'on vous a donnée.* Avec une adresse par assistant
  (`alex-travail.example.com`), la racine ne les voit pas et garde cette phrase.
- **Après un lien d'accès ou un nouveau mot de passe (1.249.1) :** cet assistant n'ouvre plus les autres tout seul. La première fois,
  l'autre demande sa propre connexion, puis s'il faut le laisser entrer de nouveau. N'acceptez que si c'est vous qui avez renouvelé l'accès.
- Retirer un lien change les clés des assistants concernés : les tickets faits avant ne marchent plus.

## Règles et formules d'IA (1.257.0)
- **Réglages → Règles** valent pour tout le serveur. **Règles**, sur la page d'une personne, valent pour elle ; sur la page d'un client, pour
  tout ce client. Elles s'ajoutent : aucune n'en assouplit une autre. Sans règle, chacun règle tout lui-même.
- **Seulement ces connecteurs** : personne ne peut ajouter un connecteur ni changer l'adresse d'un autre. Pour laisser chacun en ajouter un, écrivez
  son site après son nom : `crm@mcp.example.com`. **Toujours demander avant d'agir** suspend aussi ce qui était déjà autorisé : routines, connecteurs
  de confiance, scripts approuvés.
- **Réglages → Formules d'IA** : un fournisseur, sa clé, ses modèles et la transcription de la voix. Donnez une formule sur la page d'une
  personne, ou nommez-la dans le fichier d'un client (`ai_pack`). La personne n'a alors rien à régler et ne peut pas utiliser une autre IA. La
  clé reste sur le serveur.
- Sur la page d'un client, vous pouvez aussi coller l'IA qu'il apporte, et son compte de droit français (PISTE).
- *IA choisie par l'organisation* attend qu'une IA soit donnée : la page le dit.
- Un changement redémarre quelques secondes les assistants concernés.

## Bon à savoir
- Chaque assistant est limité (1 Go et 1,5 processeur par défaut) ; Ollama prend jusqu'à 1,5 Go et la moitié des processeurs ; désactivé dans **Services**, il est arrêté.
- La transcription locale (modèle large) a besoin de 2 Go pour la personne.
- L'administrateur peut techniquement accéder aux volumes de données.
