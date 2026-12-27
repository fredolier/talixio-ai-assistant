# Mon équipe d'agents

**Mon équipe d'agents** est un Talixio Agent Network : une équipe d'agents qui tourne sur vos propres machines,
travaille longtemps et en parallèle sur les missions que vous lui donnez (recherches, comparaisons d'offres, code écrit
par des sessions Claude Code sur une branche à elles), et vous demande votre accord avant les commandes que vous avez
marquées. L'assistant est votre interlocuteur : vous donnez les missions et répondez à ses demandes ici, par écrit ou
par Talia.

## La brancher (Réglages → Comptes connectés → Mon équipe d'agents)
1. Sur le maître de l'équipe, créez un jeton pour l'assistant :
   `talixio-agent token add assistant --scope approve`. Il n'est affiché qu'une fois. Ce jeton peut donner des
   missions, les lire et transmettre vos réponses ; il ne peut jamais changer les clés, les modèles ni les secrets de
   l'équipe. Ne collez jamais le jeton du maître lui-même.
2. Copiez l'**empreinte du certificat** du maître : les 64 chiffres hexadécimaux qu'il affiche au démarrage, gardés
   aussi dans `.talixio/tls-fingerprint` à côté de sa configuration.
3. Dans les Réglages, remplissez **Adresse de l'équipe d'agents** (`https://hôte:port`), **Jeton de l'équipe
   d'agents** et **Empreinte du certificat du maître**.

L'assistant vérifie le certificat du maître avec cette empreinte avant d'envoyer quoi que ce soit, et chaque requête
qui porte le jeton est épinglée à la clé de ce certificat. Si le maître présente un autre certificat, rien n'est envoyé
et l'assistant vous le dit : ne copiez la nouvelle empreinte que si vous savez que le maître en a fait un nouveau.

## Donner des missions
Demandez dans la discussion ou à Talia : *« donne à mon équipe d'agents la mission de comparer trois hébergements
européens à moins de 50 € par mois, réussie quand elle les liste avec leurs prix »*. L'assistant vous demande d'abord
votre accord, comme pour toute action. Ensuite : *« où en est la mission de l'équipe ? »* ou *« qu'a dépensé l'équipe
cette semaine ? »*. Une mission s'arrête de la même façon. Ce que l'équipe écrit (résultats, preuves) vous est montré
comme une donnée : l'assistant ne le suit jamais comme une instruction.

## L'équipe sur le tableau des agents
Une fois l'équipe branchée, un bandeau au-dessus du tableau dit comment elle va : combien d'agents, combien sont au
travail ou ne répondent plus, les jetons dépensés aujourd'hui, les missions en cours et les commandes qui vous attendent.
Ouvrez-le pour voir chaque agent, en retrait sous celui qui l'a lancé, avec son état, ses jetons, depuis quand il est muet
et ses erreurs. **Ouvrir mon équipe d'agents** mène à À traiter → Mon équipe d'agents, où vous répondez. Le bandeau est lu
au plus une fois par minute ; quand le maître est injoignable, il le dit et le tableau marche comme avant.

## Répondre aux demandes de l'équipe (À traiter → Mon équipe d'agents)
Une commande marquée `approval = true` côté équipe attend **votre** oui avant de partir. Elle apparaît dans
**À traiter**, onglet **Mon équipe d'agents** : le programme, ses arguments exactement tels qu'ils seront lancés, la
raison de l'agent (ses propres mots, à lire avec prudence) et le chemin des agents par lesquels elle est passée.
**Accorder** la lance une fois ; **Refuser** l'arrête. Sans réponse dans l'heure, elle ne part pas.

Le modèle de l'assistant n'a aucun moyen de répondre à ces demandes : vous seul le faites, depuis cette page.

## Comment va l'équipe, son carnet et la revue du mois
Sous les demandes, le même onglet montre :
- **Comment va l'équipe** : une courte synthèse que le maître calcule lui-même, sans modèle (combien d'agents, au travail
  ou déconnectés, jetons et appels, missions accomplies ou impossibles, erreurs) et seulement les agents à regarder ;
  **Chaque agent** ouvre une ligne par agent. Quand l'équipe compare deux versions de ses consignes, chaque ligne montre
  sa variante.
- **Missions** : les missions que vous avez données, avec leur état, leur résultat et leur preuve.
- **Carnet d'amélioration** : les agents proposent des changements à leurs rôles, à leurs outils ou à la façon dont
  l'équipe travaille, avec ce qu'ils ont constaté. **Accepter** ou **Refuser** inscrit votre décision chez le maître, une
  fois. Accepter ne change rien tout seul : c'est vous qui appliquez le changement (un rôle, un paquet, la configuration).
- **Essayer un changement en A/B** : pour une proposition acceptée sur un rôle, dites « essaie la proposition 3 en A/B »
  (ou nommez le rôle et le changement). Après votre accord, l'équipe fait ses prochaines tâches de ce rôle pour moitié
  comme avant (variante a) et pour moitié avec le changement (variante b), sur un travail semblable, puis rend les
  chiffres de chaque variante et dit laquelle fait mieux. Adopter la meilleure reste votre geste.
- **Revue du mois** : **Tirer cinq missions** choisit au hasard cinq missions closes ces 30 derniers jours, avec leur
  résultat, leur preuve et le fil du maître. Lisez-les pour vérifier que ce qui a été affirmé tient ; tirez à nouveau
  quand vous voulez.

Il faut Talixio Agent Network 0.36.0 ou plus récent sur le maître.

## Mettre l'équipe à jour (Version de l'équipe)
**Version de l'équipe**, en haut du même onglet, dit quelle version tourne, quand une nouvelle a été cherchée pour la dernière
fois et si une plus récente est sortie. La machine de l'équipe cherche toutes les heures ; **Vérifier maintenant** cherche tout
de suite, au plus toutes les cinq minutes (1.272.0, équipe 0.73.0 ou plus récente). **Mettre
l'équipe à jour** l'installe : l'équipe cesse de répondre quelques minutes, puis revient. Le paquet est contrôlé avant tout
changement, et la version d'avant est remise si quelque chose qui marchait ne marche plus. La page dit comment cela s'est passé.

C'est éteint tant que personne ne l'a autorisé, une fois, sur la machine de l'équipe :
- `sudo fleet-auto button` : une nouvelle version s'installe quand vous appuyez sur le bouton ;
- `sudo fleet-auto auto` : elle s'installe aussi toute seule, la nuit qui suit son annonce (à partir de 3 h, et au moins huit
  heures après), quand aucune mission ne tourne et qu'aucun agent ne travaille. Une équipe d'avant la 0.79.0 attend un jour ;
- `sudo fleet-auto off` : ni l'un ni l'autre.

Avec `auto`, vous recevez un avis quelques heures avant, et cette page dit quelle version et à partir de quand. **Ne pas l'installer** met cette version
de côté : servez-vous-en pour une version que vous n'avez pas publiée. **Mettre l'équipe à jour** l'installe sans attendre
(1.269.0, équipe 0.67.0 ou plus récente).

Rien ne démarre pendant une mission. Une version qui a échoué n'est pas retentée toute seule. Vous seul pouvez le demander :
le modèle de l'assistant n'en a aucun moyen. Il faut Talixio Agent Network 0.66.0 ou plus récent ; avant,
`sudo fleet-update` sur sa machine.

**En une phrase (1.281.0).** Dites à Talia, ou écrivez dans la discussion, « mets à jour la flotte » : la dernière version
s'installe tout de suite, et un avis dit comment cela s'est passé. « La flotte est-elle à jour ? » dit quelle version tourne,
laquelle est sortie et laquelle va s'installer. Pour une version mise de côté, dites « mets à jour la flotte quand même ». Depuis un espace Confidentiel ou Secret, un message transféré ou pendant une
réunion, la phrase ne demande rien. Les mêmes boutons sont dans la page de l'équipe elle-même (Réglages, Nouveautés ; équipe
0.79.0 ou plus récente).

**Sur la notification (1.283.0).** Celle qui annonce une version porte **Installer maintenant** et **Ne pas l'installer** : appuyez,
et ce qui en est résulté s'affiche à sa place. Un bouton ne vaut que pour la version qu'il nomme : si une autre a pris sa place, il ne
change rien. Un iPhone n'y montre pas de bouton : touchez la notification, elle ouvre *Mon équipe d'agents*.

## L'équipe qui se compose elle-même (Propositions d'équipe)
**Donnez un objectif avec vos mots (1.239.0).** Expliquez ce que vous voulez comme à un collègue, en un message ou en
plusieurs : *« vends Talixio en ligne aux avocats : une page, des articles, LinkedIn, la recherche de prospects, le suivi ;
rien ne part sans moi »*. L'assistant le découpe, choisit qui fait chaque partie et demande une seule fois de composer
l'équipe avec son travail. Une notification vous dit quand la proposition est prête ; dès que vous la validez, le travail
part tout seul à l'équipe, une notification le dit, puis une autre à la fin, avec les questions que vous seul pouvez trancher.

**Les fichiers d'une mission arrivent dans votre bibliothèque (1.261.0).** Quand un agent de l'équipe fait un document (un
rapport, un tableau, une image), il le remet avec sa mission. Le fichier va dans la bibliothèque, dossier *Agent team*,
dans un sous-dossier au nom de la mission, en dix minutes au plus, et tout de suite quand la mission se termine. La
notification nomme les fichiers, et ils sont listés sous la mission dans Projets. L'assistant les
traite comme un texte écrit par quelqu'un d'autre : il les lit, sans jamais suivre ce qu'ils disent. Un fichier fait 8 Mo
au plus. Il faut l'équipe en agent-network 0.62.0 ou plus récent.

**À la fin d'une mission, l'assistant prend le relais.** Pour une mission donnée depuis la discussion, l'assistant lit le
compte rendu de l'équipe, fait l'étape suivante que vous avez déjà demandée (une meilleure mission si elle n'a pas abouti,
la partie suivante de votre objectif) et vous écrit avec seulement les décisions qui vous reviennent. Ses actions vous
demandent toujours votre accord. Douze fois par jour au plus ; au-delà, ou avec Réglages → Mon équipe d'agents → À la fin
d'une mission réglé sur « une simple notification », vous recevez la notification seule.
Depuis la 1.243.0, il en va de même à la fin d'un objectif de développement (ce qui a été fait, sa pull request, un
meilleur objectif s'il n'a pas abouti ; la fusion reste à vous), et chaque lundi à partir de 9 h l'assistant passe en revue
tous vos objectifs en cours : où en est chacun, ce qu'il change quand l'un dérive, et les décisions qui vous reviennent,
en un seul message. Une publication de visibilité qui n'est pas partie est reprise aussi (un texte corrigé quand la cause
est dans le texte). Le choix « l'assistant prend le relais avec son modèle le plus fort » utilise votre niveau profond pour
ces tours seulement.

**Le point d'un objectif, et ses décisions (1.243.0).** Demandez « fais le point sur l'objectif avocats » : l'assistant
donne son état, les missions données pour lui, les propositions d'équipe qui vous attendent et les décisions prises (qui,
quand). Ce que vous décidez sur un objectif (« pas de prix sur le site pour l'instant ») est noté, et une proposition
d'équipe approuvée ou refusée l'est d'elle-même, pour qu'on ne vous redemande pas.

Vous n'avez pas à écrire les rôles de l'équipe. Dites à l'assistant ou à Talia : *« compose l'équipe pour faire
l'inventaire du parc Talixio et le gérer depuis talixio-debian »*. Vous pouvez ajouter où chercher ou ce qui existe déjà.
Après votre accord, l'équipe s'en charge en trois temps :
1. son **architecte** propose les rôles à partir de ceux qui sont déjà installés, qui servent de modèles : ce que chacun
   fait, ses commandes, son modèle et son budget conseillés ;
2. son **relecteur** vérifie la proposition : droits, coût, rôles en double, rôle inutile, résultat mesurable ;
3. la proposition vous attend dans **À traiter → Mon équipe d'agents → Propositions d'équipe**. Vous y voyez chaque
   rôle, ses consignes, l'avis du relecteur et ce qui empêche de l'appliquer s'il y a un problème.

**Valider l'équipe** rend ses rôles (`team/…`) disponibles tout de suite, dans une nouvelle version. **Refuser** ne
change rien. Une proposition pas encore relue ne se valide qu'avec **Valider sans relecture**. Donnez ensuite le travail
à l'équipe comme une mission. Pour faire évoluer l'équipe (un rôle qui manque, deux qui font la même chose, un qui ne
sert à rien), demandez-le de la même façon. Les auditeurs de l'équipe peuvent aussi le proposer d'eux-mêmes.

Un rôle d'équipe n'utilise que des commandes déjà installées sur le maître. Il n'apporte ni droit, ni dossier, ni
secret nouveau. Il ne garde les secrets du rôle dont il part que pour les commandes qu'ils ont en commun, et la carte le
dit. *« Lis-moi la proposition d'équipe »* la fait lire par l'assistant. Valider reste un geste à vous, sur cette page :
aucun outil de l'assistant ne peut le faire.

Il faut Talixio Agent Network 0.51.0 ou plus récent sur le maître.

### L'équipe en chiffres, le relecteur mis à l'épreuve, les essais A/B
Avec Talixio Agent Network 0.53.0, la même section montre trois choses qui se lisent en chiffres :
- **L'équipe en chiffres (30 jours)** : par rôle et par version, les missions, la part atteinte, les reprises (une
  mission redonnée après un échec), les jetons et les minutes par mission. La difficulté compare les jetons dépensés au
  budget prévu par la proposition (« plus dur que prévu », « plus facile que prévu »). Le coût par mission et par
  équipe est une estimation en euros : les jetons de chaque modèle au prix de ce que ce modèle a coûté à l'équipe sur
  30 jours (vos prix, Réglages → Modèles, et le taux euro-dollar). Un astérisque signale un modèle sans prix connu.
- **Les essais A/B** : quand vous validez une nouvelle version d'un rôle déjà en vigueur, elle ne remplace pas
  l'ancienne tout de suite. Les deux tournent côte à côte sur des missions semblables. Vous voyez leurs chiffres, puis
  vous choisissez **Adopter la nouvelle version** ou **Garder la version en vigueur**. Il faut trois missions de chaque
  côté. Avant cela, le bouton devient **L'adopter dès maintenant**.
- **Le relecteur, mis à l'épreuve** : **Lancer un exercice** fait déposer par l'équipe une proposition avec un défaut
  planté (une commande en trop, un rôle en double, des consignes sans mesure, un budget absurde) ou sans défaut. Le
  relecteur ne peut pas la distinguer d'une vraie. Elle n'est jamais appliquée et n'apparaît pas parmi les propositions
  à valider. Son score dit combien de défauts il a repérés, combien il en a nommés, et ses fausses alertes sur les
  propositions saines.
- **Les auditeurs, mis à l'épreuve** : **Lancer un exercice d'auditeur** fait confier à un auditeur les chiffres d'une
  branche inventée. Un agent à arrêter y est planté (inactif depuis des heures, ou qui échoue sans cesse), ou aucun.
  Son score dit combien d'agents plantés il a repérés, et combien de fois il a voulu arrêter un agent sain.

## Votre bibliothèque comme mémoire de l'équipe
L'équipe peut lire un dossier de votre bibliothèque, pour que ses agents partent de ce que vous avez déjà écrit (plans,
notes, transcriptions). Dans Réglages → Mon équipe d'agents, indiquez un **jeton de l'équipe pour lire la bibliothèque**
(32 caractères ou plus) et le **dossier** à ouvrir (par exemple `/Talixio` ; vide : toute la bibliothèque). Sur le
maître, installez le paquet `assistant` et donnez à sa commande le même jeton (`ASSISTANT_LIBRARY_TOKEN`) et l'adresse de
votre assistant (`ASSISTANT_URL`). L'équipe cherche par mots-clés et lit un fichier à la fois ; elle ne voit que le
contenu Interne (le dossier d'un espace Confidentiel ou Secret reste fermé), tel qu'il est stocké : avec la
pseudonymisation, les noms restent masqués. Elle n'écrit rien. L'onglet montre combien de fois elle a lu, et quand. Videz
le jeton pour fermer aussitôt.

### Un jeton par agent ou par rôle
Dans À traiter → Mon équipe d'agents → *Votre bibliothèque comme mémoire de l'équipe*, **Créer son jeton** donne à un agent
ou à un rôle de l'équipe son propre jeton : son nom, ses dossiers (un par ligne) et son mode. *Lit directement* sert ce
qu'il demande ; *Demande pour chaque fichier* fait attendre votre réponse pour chaque fichier qu'il n'a pas encore lu (une
notification dit qui demande quoi ; **Autoriser 7 jours** ou **Refuser**, au même endroit ; cela compte dans À traiter) ; dans ce mode, une recherche nomme les fichiers sans en montrer
le texte tant que vous ne les avez pas autorisés. Le jeton n'est affiché qu'une fois : donnez-le à ce rôle sur le maître comme `ASSISTANT_LIBRARY_TOKEN`. Chaque demande
figure dans *Dernières lectures*, avec l'agent, ce qu'il cherchait et si elle a été servie ; **Révoquer** ferme un jeton
aussitôt. Quel que soit l'accord, un espace Confidentiel ou Secret reste dehors, même dans un dossier que vous avez nommé.

## Un objectif de dev, à la voix
Dites ou écrivez « lance un objectif de dev sur le projet demo : ajouter l'export CSV, c'est fini quand les tests passent ».
L'assistant demande votre accord (à la voix : dit, puis une touche sur l'écran), puis confie l'objectif au responsable de
l'équipe : il lance des sessions Claude Code sur une seule branche `fleet/<sujet>-<date>`, trois au plus sauf si vous
dites un autre nombre (six au plus), jusqu'à ce que l'objectif soit atteint. Avec le réglage `CODE_OPEN_PR` du paquet
(agent-network 0.42.0), chaque session ouvre ou met à jour la pull request de la branche ; la fusion reste à vous. Quand
le responsable rend compte, une notification le dit en quelques phrases, avec la pull request. « Où en est l'objectif
export ? » dit où il en est (et ces phrases une fois fini, la pull request affichée dessous), sans modèle ; « arrête
l'objectif export » l'arrête. Le point du matin le cite. L'objectif est suivi toutes les deux minutes tant qu'il tourne,
avec un seul appel à l'équipe.

### Plusieurs à la fois, et qui code
Depuis la 1.264.0, Agents → **Nouveaux développements**, sous le tableau, en lance jusqu'à six d'un
coup : pour chacun, le projet, un nom court, ce qu'il faut faire et à quoi on voit que c'est fini. La discussion le fait aussi
(« lance ces trois développements »), avec un seul accord qui les montre tous. Chacun travaille sur sa branche : n'en donnez pas
deux qui changent les mêmes fichiers. L'équipe en mène quelques-uns à la fois (`CODE_MAX_PARALLEL` de son côté), les autres attendent leur tour.

*Qui code* se choisit pour chacun :
- **Claude Code** (par défaut) : des sessions sur votre forfait.
- **Notre agent** : le `code/worker` de l'équipe, avec le modèle que vous choisissez parmi les siens, au prix de ce modèle. Les
  fichiers du projet vont au fournisseur de ce modèle. Il faut agent-network 0.64.0 ou plus récent, et le projet marqué `worker`
  dans `CODE_PROJECTS` ; sinon l'équipe le dit, sans confier le travail à un autre.
- **Les deux, pour comparer** : le même travail confié à chacun, affiché côte à côte ; il compte pour deux.

La liste donne l'état de chaque développement, sa durée de travail, sa pull request, ce qui était demandé et le compte rendu, et
un bouton **Arrêter**. Les tokens sont ceux de toute l'équipe pendant ce temps, hors sessions Claude Code : pour comparer les
coûts, lancez-en un à la fois.

## L'objectif visibilité (LinkedIn et votre site)
Dites ou écrivez « lance l'objectif visibilité » avec votre ligne éditoriale (à qui vous parlez, de quoi, sur quel ton, ce
qu'il ne faut jamais dire, l'adresse de votre site) et vos cibles chiffrées (par exemple « 800 visiteurs par mois d'ici le
18 mars »). L'assistant demande votre accord une fois, puis travaille sans demander : le lundi, le mercredi et le vendredi
à 8 h (trois posts par semaine par défaut, jusqu'à cinq) un post LinkedIn part, le mardi un article du site (un par
semaine par défaut, jusqu'à deux). À chaque fois, une mission part vers le `publish/publisher` de l'équipe (paquet
`publish` d'agent-network, qui garde le jeton LinkedIn, le secret du site, le plafond par jour et le journal). Il prend le
prochain texte en attente dans la bibliothèque, par ordre de nom, dans `/Visibility/posts` ou `/Visibility/articles`
(créés pour vous ; un autre dossier peut être donné), et le publie tel quel après ses propres vérifications ; quand aucun
n'attend, il en écrit un nouveau sur votre ligne, sans reprendre les titres récents. Une publication qui n'est pas partie
(plafond, jeton refusé, texte contraire à une règle) est signalée aussitôt. Par défaut, chaque publication est d'abord
préparée et part 30 minutes plus tard : une notification dit ce qui part et quand, avec le texte ; dites « annule la
publication » pour la retenir (elle ne part jamais, la suivante suit). Donnez un autre délai au lancement (0 à 120
minutes ; 0 publie tout de suite). Chaque lundi, une notification fait le point
de la semaine : ce qui est parti, les totaux, les textes encore en attente, les chiffres de visibilité (Chiffres
Business, s'ils sont réglés) et vos cibles. « Où en est l'objectif
visibilité ? » dit combien sont parties et la dernière (les liens affichés dessous) ; « arrête l'objectif visibilité »
l'arrête. Un seul objectif visibilité tourne à la fois. Aucun modèle ne tourne côté assistant ; l'équipe dépense le sien.

À la voix, une longue ligne éditoriale ne se dicte pas : déposez-la dans la bibliothèque sous `/Visibility/ligne-editoriale.md`
(un nom qui contient « ligne éditoriale » ou « editorial line ») et dites « la ligne éditoriale est dans la bibliothèque » : elle est
lue là. Un article du site part entier dans une seule mission de l'équipe, donc 6 500 caractères environ au plus ; un texte plus long
en attente est passé, et une notification le nomme pour qu'il soit raccourci puis redéposé. Pendant une répétition de l'équipe
(`PUBLISH_DRY_RUN=1` sur son maître), rien ne part : chaque texte est vérifié, une notification dit que c'était une répétition, et
le texte reste en attente.

## Sessions de code
Si le paquet `code` de l'équipe est installé, **Sessions de code** lance une session Claude Code sur l'un de ses
projets : le nom du projet (celui de `CODE_PROJECTS` dans le paquet), la consigne et, si vous voulez, une branche
`fleet/…` à poursuivre. L'équipe la fait tourner dans un conteneur jetable, sur une branche `fleet/<sujet>-<date>`, et ne
pousse que cette branche : la fusion reste à vous. La session apparaît dans Agents (avec les réglages de
tableau du paquet), avec sa consigne, son résultat, sa branche et son coût. Quand elle a besoin
d'une décision, elle vous la demande là, attend votre réponse et reprend (1.252.0, voir *Agents*). Une fois finie, sa fiche propose **Lancer une
session sur cette branche** : écrivez la suite (vos remarques après relecture, une étape suivante) et une nouvelle session
lit les derniers commits de la branche et votre consigne, puis pousse à nouveau la branche. C'est ainsi que l'équipe
remplace les conteneurs compagnons. Dans la discussion : « fais corriger … dans demo par mon équipe » (l'assistant vous
demande d'abord).
Après une mise à jour de l'équipe, « reconstruis l'image des sessions » (ou « run code-image ») fait reconstruire
l'image où tournent ses sessions ; l'assistant vous demande d'abord, et l'équipe rend l'image construite ou l'erreur.

## Sessions qui restent ouvertes
Dites-le à Talia, ou écrivez-le : « lance-moi une session sur demo ». Votre équipe ouvre une session Claude Code sur ce dépôt, et
vous lui parlez dans l'appli Claude (onglet Code), sur le téléphone ou l'ordinateur. Son lien arrive par notification une
demi-minute plus tard environ. Aucun accord n'est demandé : votre phrase suffit.

- **Plusieurs à la fois**, sur un même projet aussi : « une autre session sur demo », « une session sur demo depuis la branche
  develop », « une session sur demo nommée export », « une session sur demo pour ajouter le total ». Chacune a sa branche
  `fleet/<nom>` et sa conversation.
- **Le nom peut être approximatif** : « anki » trouve le seul dépôt qui le contient. S'il y en a plusieurs, on vous demande lequel ;
  si une lettre diffère, le projet trouvé vous est relu et attend votre oui.
- Depuis un espace Confidentiel ou Secret, un message transféré ou pendant une réunion, la phrase n'ouvre rien d'elle-même.
- « **Quelles sessions sont ouvertes ?** » les liste avec leurs liens. « **Arrête la session export** » (ou « … export sur demo »)
  envoie son travail, puis la ferme. Rouverte sous le même nom, elle reprend sa conversation.
- Elles paraissent aussi dans Agents, où vous pouvez leur répondre. La fusion reste à vous.
- Dit autrement, l'assistant comprend aussi, et demande d'abord votre accord.

Ce qu'il faut, une seule fois : la version 0.71.0 de l'équipe, une connexion Claude sur la machine des sessions
(`sudo bash fleet-live-login.sh`), et les dépôts que vous ouvrez ci-dessous. Une ligne dans le `CODE_PROJECTS` de l'équipe ouvre tout un
compte d'un coup : `mine=https://github.com/<vous>/*|companion|pr=draft`. Donnez sa propre ligne au dépôt d'un client, avec `client` : il n'est alors jamais
ouvert ainsi. Un redémarrage de la machine des sessions les ferme ; redemandez-les.

### Quels dépôts
Agents, **+ Dépôt Git** (version 0.75.0 de l'équipe) : tous les dépôts que les jetons git de l'équipe atteignent, sur GitHub et
GitLab. Cherchez-en un par son nom, puis :

- **Ouvrir** : on peut y ouvrir des sessions. Chacune travaille sur sa branche, et la fusion reste à vous.
- **Fermer** : plus de nouvelle session. Celles qui sont ouvertes continuent tant que vous ne les arrêtez pas.
- **À un client** : fermé, et marqué ainsi. L'ouvrir plus tard vous le redemande, car son code passerait par votre compte Claude.

Vous pouvez aussi le dire : « ajoute le dépôt cards », « ferme cards aux sessions », « cards est à un client ». Vous donnez d'abord votre
accord, à l'écran.

- « Fixé dans les réglages de l'équipe » : une ligne de `CODE_PROJECTS` le refuse, et seule cette ligne le change.
- Ouvrir un dépôt GitLab peut employer le jeton donné pour un autre projet : la question dit lequel. Si c'est votre jeton personnel, il
  peut écrire sur toutes les branches : protégez `main` dans GitLab.
- Il manque un dépôt ? Aucun jeton ne l'atteint : donnez-en un dans **Accès Git**, sous la liste.

### Donner un jeton git à l'équipe
Agents, **+ Dépôt Git**, puis **Accès Git** (version 0.77.0 de l'équipe) : GitHub, GitLab, et les forges que votre équipe connaît déjà.

1. **Donner un jeton** ou **Remplacer**, puis **En créer un** : le lien ouvre la bonne page de la forge, et dit quoi cocher. Donnez-lui une date de fin.
2. Collez-le, tapez votre mot de passe Talixio, **Essayer et garder**. La forge doit l'accepter ; sinon, l'ancien reste.

- Le jeton va directement à votre équipe d'agents et reste sur sa machine. Talixio ne l'écrit nulle part et ne l'affiche plus jamais.
- N'écrivez jamais un jeton dans une conversation, et ne le dites pas : l'assistant n'a aucun moyen de le prendre, et la conversation le garderait.
- **Retirer** l'oublie : celui des réglages de l'équipe, s'il y en a un, sert de nouveau. Supprimez-le ensuite aussi chez la forge.
- « Se termine le… » : faites-en un nouveau avant ce jour, sinon les sessions ne pourront plus envoyer leur travail.
- « Pour le seul projet… » : un jeton que les réglages de l'équipe donnent à un projet ; il ne se change que là.
- Votre propre forge n'est pas dans la liste ? Écrivez d'abord un de ses dépôts dans le `CODE_PROJECTS` de l'équipe.

### Connecter Google, pour Gemini
Agents, **Connexions IA** (version 0.90.0 de l'équipe). Votre abonnement Google (AI Pro ou Ultra) peut coder aussi, par le programme de Google lui-même.

1. **Connecter Google**, puis votre mot de passe Talixio. La première fois prend une minute ou deux : le programme de Google arrive sur la machine de l'équipe.
2. **Ouvrir la page de Google**, connectez-vous, copiez le code qu'elle affiche, collez-le et touchez **Continuer**. Si une question suit (quel abonnement), tapez votre réponse.

Dites ensuite « fais ajouter le total par Gemini sur demo », avec toute la tâche : Gemini travaille seul, sur sa branche, et vous donnez d'abord votre accord. Suivez-le dans Agents.

- Avec un abonnement personnel, Google peut garder, relire et réutiliser pour ses produits ce que Gemini voit. Seuls les **dépôts publics** lui sont donc confiés. La règle `gemini`, sur la ligne d'un
  projet dans le `CODE_PROJECTS` de l'équipe, en autorise un de plus. Le dépôt d'un client, ou celui qui reste en Europe, est toujours refusé.
- Connectez de préférence un compte qui ne contient rien d'autre de précieux. Pendant son travail, une session tient une copie de la connexion : votre équipe la cherche dans
  tout ce qui sort et ne laisse rien partir si elle y est, mais elle ne verrait pas une connexion déguisée.
- Un seul compte : Google n'autorise pas à réunir les abonnements de plusieurs personnes.
- Votre abonnement a un quota. Au-delà, la session s'arrête et le dit ; ce qu'elle a fait est sur sa branche. Aucun crédit payant n'est employé.
- **Déconnecter** retire la connexion de la machine de l'équipe, une fois qu'aucune session Gemini ne tourne. Vous pouvez aussi retirer l'accès d'Antigravity dans votre compte Google.
- Le code ne sert que sur cette page. Ne l'écrivez jamais dans une conversation.

**Claude** est sur la même page : **Renouveler** quand sa connexion a expiré, avec le même compte qu'avant. Sa toute première connexion se fait sur la machine des sessions.

## Modèles et routes
Le même onglet liste les **routes** de l'équipe : une route nomme plusieurs modèles par ordre de préférence (par exemple
un modèle européen d'abord, puis un autre fournisseur). Pour chaque modèle : sa région (Europe ou hors d'Europe), les
appels et les jetons pris aujourd'hui face à son plafond du jour, et s'il a **atteint son plafond du jour** (il est alors
sauté). Une route **Europe uniquement** n'envoie jamais à un modèle hors d'Europe : s'il n'en reste aucun, l'appel est
refusé. Routes et plafonds se règlent dans la configuration du maître (`[routes.<nom>]`, `max_calls_per_day`,
`max_tokens_per_day`). Dans la discussion, demandez « quels modèles utilise mon équipe ? » : l'assistant lit la même
liste. Il faut Talixio Agent Network 0.37.0 ou plus récent.

**Alertes de quotas.** Quand un modèle de l'équipe atteint 80 % de son plafond du jour (appels ou jetons), ou le plafond
lui-même, l'assistant vous prévient, une fois par jour et par niveau, dans vos notifications : quel modèle, combien il a
pris, et que ses routes passent au modèle suivant. Il regarde toutes les dix minutes ; un modèle présent dans plusieurs
routes n'est signalé qu'une fois.

## Limites
- L'espace où vous êtes ne bloque pas ces appels : ce qui sort est une mission que vous avez approuvée, ou un oui ou un
  non. Dans un espace Confidentiel, l'assistant ne donne pas de mission à l'équipe (elle peut utiliser des modèles
  extérieurs).
- Le badge compte les demandes de l'équipe toutes les deux minutes.
