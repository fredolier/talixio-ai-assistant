# Agents

**Agents** (menu, *Déléguer* ; sur téléphone, dans *Plus*) réunit ce qui fait tourner vos agents. Ce qu'ils font se suit dans **Projets**.
Depuis la 1.287.0, il remplace *Pilotage*, en quatre pages :
- **Sessions** : les sessions de code, vos machines, vos dépôts, les développements de votre flotte d'agents.
- **Ma flotte** : votre flotte d'agents, sa version et sa mise à jour, une fois branchée. Voir *Ma flotte d'agents*.
- **Droits** : ce que les agents font seuls. Voir *Droits des agents*.
- **Rôles** : les assistants spécialisés avec lesquels le directeur travaille.

Où est passé le reste : les objectifs et les missions sont dans **Projets** ; les compteurs de la base de connaissance, dans **Fichiers**.

## Sessions
Cette page est un tableau en direct des agents de code qui travaillent sur vos machines (Claude Code pour
l'instant). Chaque session s'y signale **elle-même**, par un petit script de hook : ce que vous y avez tapé, son dernier
message **mot pour mot**, les autorisations qu'elle demande, sa fin. Aucun modèle ne relaie ni ne réécrit rien, et les
heures affichées sont les vraies. Le tableau se met à jour tout seul toutes les quelques secondes tant que vous le regardez.
- **Deux volets** (depuis la 1.49.0). À gauche, la liste des sessions en trois groupes. **À vous** : une session qui
  demande une autorisation, ou qui a terminé son tour et que vous n'avez pas encore regardée. **Au travail** : une session
  occupée par votre demande. **Au calme** : celles que vous avez regardées, et celles qui sont terminées. Chaque carte
  montre le projet (son dossier), la machine, depuis quand elle n'a rien dit, et l'essentiel : la commande ou le fichier
  d'une demande d'autorisation, la fin de son dernier message (là où se trouve d'habitude sa question), ou ce qu'elle fait
  en ce moment. À droite, la session ouverte, ou l'outil ouvert depuis le haut (Nouvelle session, ou une
  ligne d'Options ; ✕ le ferme). Sur téléphone, la liste prend l'écran, et ce que vous ouvrez la
  recouvre, avec ‹ pour revenir.
  Les sessions terminées depuis plus d'une heure sont repliées sous une ligne (*3 sessions terminées*), avec la branche
  laissée par celles de votre flotte d'agents (depuis la 1.274.0).
- **Autoriser / Refuser depuis la liste.** Une carte de demande d'autorisation porte ses propres boutons *Autoriser* et
  *Refuser* : inutile d'ouvrir la session.
- **Cliquez une carte** (ou Entrée dessus) pour lire le fil de la session à droite (vos demandes, ses réponses, mises en
  forme comme écrites, avec listes, titres et code ; les demandes d'autorisation ; ce que vous avez envoyé d'ici et quand
  c'est arrivé) et lui répondre dans la zone fixée en bas (sur ordinateur, Entrée envoie et Maj+Entrée va à la ligne). Une session ouverte
  depuis *À vous* y reste pendant que vous la lisez, au lieu de filer dans Au calme sous vos yeux.
  - **Voir qu'elle travaille** (1.274.0) : au-dessus de la zone de réponse, trois points animés et *Au travail depuis 4 min*,
    avec ce qu'elle exécute quand elle le dit. Sans nouvelles depuis cinq minutes, les points s'arrêtent et l'heure de son
    dernier signe s'affiche : une longue commande, ou une session coupée.
  - **Rester à la fin** (1.274.0) : la conversation s'ouvre sur le dernier message et suit ce qui s'écrit. Remontez pour
    lire, elle ne bouge plus ; *Nouveaux messages* vous ramène à la fin.
  - **Tâche en arrière-plan terminée** ou **échouée** : une note que Claude Code s'écrit à lui-même quand une commande
    lancée à côté se termine. Touchez la ligne pour voir laquelle. Rien ne vous est demandé.
  - **Répondre** : le texte part à la session. Une session qui a terminé son tour est réveillée et reprend le travail ; une
    session encore occupée le reçoit à la fin de son tour en cours. Le message après l'envoi dit lequel (*Envoyé* ou
    *En attente*).
    Dans le fil, votre réponse n'apparaît qu'une fois : *en attente*, puis *remis* dès que la session l'a reçue.
    **Pourquoi une session vous demande parfois de confirmer dans sa propre fenêtre.** Votre réponse arrive à Claude Code
    par son hook (le tableau ne peut pas taper dans sa fenêtre) : Claude Code la voit comme un message transmis par un
    hook, pas comme tapé par vous dans sa fenêtre. Pour une réponse ordinaire, cela ne change rien. Pour une étape
    sensible (pousser, modifier le code d'un autre projet, supprimer), les contrôles de sécurité de Claude Code peuvent ne
    pas la compter comme votre accord : la session vous demande alors de le taper dans sa fenêtre (ou dans la session
    concernée). Ce contrôle appartient à Claude Code ; le tableau ne le contourne pas et ne doit pas le contourner. Donnez
    ces accords dans la session elle-même.
    **Les sessions démarrées depuis le tableau font exception** (depuis la 1.50.0) : votre réponse y est leur prochaine
    demande, exactement comme la première, et compte donc comme la vôtre, comme si vous l'aviez tapée. Voir *Nouvelle
    session* ci-dessous.
  - **Autoriser / Refuser** une demande d'autorisation (la commande ou le fichier concerné est affiché). La session attend
    votre réponse ici **30 secondes** ; ensuite, la question habituelle s'affiche dans son terminal et vous y répondez là.
  - **Ce que fait la demande** (1.53.0) : le tableau lit la commande lui-même, sans modèle, et l'étiquette.
    *✓ Lecture seule : sans risque* quand chaque partie ne fait que lire (`ls`, `cat`, `head`, `grep`, `git status`,
    `git diff`…, même hors du projet). *⚠ À vérifier* avec la raison quand une partie supprime des fichiers, accède au
    réseau, pousse ou réécrit l'historique git, installe des paquets, déploie, modifie les autorisations de l'agent
    lui-même, ou lance un script ou du code que la carte ne montre pas (un script dans /tmp, `$(…)`, `sh -c`). Sans
    étiquette : elle modifie des choses dans son projet, à vous de juger. L'étiquette ne répond jamais à votre place.
  - **Toujours autoriser** (1.53.0) : quand Claude Code propose une règle pour la demande (par ex.
    `Bash(npx playwright test:*)`), le volet de la session l'affiche avec un bouton *Toujours autoriser*. Il autorise
    cette demande et fait enregistrer la règle par Claude Code dans le `.claude/settings.local.json` du projet (le vôtre,
    non versionné) : il ne demande plus pour cette commande. Seules les règles étroites sont proposées : jamais un outil
    entier, un interpréteur seul (`php`, `npx`, `sh`…), un lanceur nu (`npm run`), ce qui est étiqueté *À vérifier*, ni
    les réglages de l'agent lui-même. Pour retirer une règle, supprimez sa ligne de ce fichier.
  - **L'assistant répond aux autorisations pour vous** (1.55.0). *Autorisations*, en haut du tableau, choisit qui répond :
    - *L'assistant apprend de vous* (par défaut) : il autorise une demande qui ne fait que lire, et une commande que vous
      avez autorisée **3 fois** dans ce projet sans jamais la refuser. Aucune notification n'est envoyée pour ce qu'il
      autorise, et le fil indique *Autorisé par l'assistant* et pourquoi. Depuis la 1.56.0, il apprend aussi des demandes
      semblables, une fois que vous les avez autorisées 3 fois sous **au moins 2 formes différentes** :
      - un outil du projet : `./tools-workflow scenario:query` et `./tools-workflow check-gate` apprennent
        `./tools-workflow` (par chemin relatif ou absolu) ;
      - un script : `php tests/lib/a.php` et `php tests/lib/b.php` apprennent tous les scripts de `tests/lib` ;
      - `npm run build` et `npm run lint` apprennent `npm run` ;
      - les modifications de fichiers (`mv`, `cp`, `mkdir`, `touch`, `sed -i`…) forment une famille tant que tous les
        chemins restent dans le projet ;
      - les modifications de fichiers par l'éditeur : deux dossiers sous `packages/` apprennent `packages/`, deux dossiers
        de premier niveau apprennent tout le projet (jamais `.claude/` ni `.git/`).

      `git` (chaque sous-commande à part), `npx`, `make`, `docker` et les interpréteurs sans script ne s'élargissent
      jamais ; hors du projet, une commande est apprise par ses deux premiers mots. Dès que vous refusez une demande, ni
      elle ni rien de plus large n'est plus autorisé par l'assistant dans ce projet (ce qu'il avait appris plus étroit
      reste) ;
    - *L'assistant autorise la lecture seule* : seulement ce qui lit ;
    - *Toujours me demander* : comme avant la 1.55.0.

    Une demande étiquetée *À vérifier* (push, suppressions, réseau, installations, scripts, ses propres réglages) vous
    attend toujours, sauf l'envoi d'une branche de travail une fois permis dans **Droits des agents** (1.284.0).
  - **Marquer comme vu** range une session terminée dans Au calme ; **Oublier** la retire du tableau avec son fil (les
    deux dans le menu **⋯** en haut de la conversation).
  - **Arrêter** met fin au travail de la session. Une session démarrée depuis le tableau (ci-dessous) est terminée sur sa
    machine par l'écouteur, en quelques secondes. Toute autre s'arrête à sa **prochaine étape** : son prochain outil, sa
    prochaine demande d'autorisation ou la fin de son tour (son hook dit à Claude Code de ne pas continuer). Une session
    qui a déjà terminé son tour est simplement marquée *arrêtée*. Taper à nouveau dans son terminal reprend la main :
    l'arrêt ne s'applique plus. Une session arrêtée ne reçoit plus de réponse.
- **Nouvelle session** (bouton en haut) lance Claude Code sur une de vos machines : choisissez la machine, le dossier, et
  écrivez ce qu'elle doit faire. Seules les machines dont l'**écouteur** tourne sont proposées, et seulement les dossiers
  où une session a déjà tourné sur cette machine. La carte indique *en attente de la machine*, puis la session se signale
  comme les autres, son fil commençant par votre demande. Si elle ne peut pas démarrer (dossier introuvable, Claude Code
  absent, pas connecté, hooks manquants), sa carte dit pourquoi, avec ce qu'a affiché la machine ; **Oublier** la retire.
  Une telle session tourne avec `claude -p`, qui s'arrête à la fin de son tour : la session vous attend alors sur le
  tableau (elle ne se termine pas). Votre réponse la reprend avec `claude -p --resume <session>`, lancé par l'écouteur :
  la réponse est sa demande suivante. Une réponse envoyée pendant qu'elle travaille part à la fin de son tour. Mettez
  l'écouteur à jour pour cela (*Connecter une machine*, étape 4, ou la commande d'installation à nouveau).
  Une réponse reste *en attente* tant que l'écouteur ne l'a pas vraiment relancée (1.52.1). Si le processus `claude -p`
  tourne encore après son tour (Claude Code peut attendre ses tâches d'arrière-plan), le fil le dit, et la réponse part
  dès qu'il se termine ; **Arrêter** le termine si vous préférez ne pas attendre. Si l'écouteur ne prend jamais la
  réponse (un écouteur antérieur à 1.50.0), le fil dit de le mettre à jour au bout de quelques minutes : la réponse
  attend, elle n'est pas perdue.
  Une telle session ne s'affiche plus *terminée* après chaque tour (1.52.2) : elle attend dans **À vous**, l'assistant
  la relit et ses options s'affichent en boutons. Elle se termine quand vous l'arrêtez, ou si son processus s'arrête en
  plein travail.
- **Objectifs** (1.57.0, bouton en haut) : donnez un but à une session et laissez-la travailler jusqu'au bout sans
  vous, par exemple clore une épopée une fois que vous l'avez spécifiée et validée. Choisissez la machine et le dossier
  (comme pour *Nouvelle session*), donnez-lui un nom, dites ce qu'elle doit faire et écrivez les **vérifications** : une
  commande par ligne qui dit si l'objectif est atteint, lancée dans le dossier du projet. Une vérification passe quand son
  code de sortie est 0, ou, avec `=> texte` après elle, quand sa sortie montre ce texte. Pour le workflow, par exemple :

  ```
  ./tools-workflow scenario:check-gate --verdict --gate GATE_3 --epic E06c --scenario fw => "closure_held": false
  ./tools-workflow ci:status --sha HEAD
  ```

  Lancez d'abord chaque commande vous-même et copiez le texte qui montre que l'épopée est vraiment close : un verdict de
  gate propre ne suffit pas quand la clôture est retenue. Une vérification est une seule commande en mots simples (sans
  guillemets, `$`, `;`, `|`, `&`, `>`, `<` ni `*`), jamais une commande risquée (un push, une suppression…) ; de 1 à 5.
  - **Consignes** (1.59.0) : comment l'assistant lui répond et la relance à votre place : ce qu'il peut décider, ce qui
    reste à vous (*La spec est validée : décide toi-même de l'implémentation. Ne change jamais le périmètre sans me
    demander.*). Si votre
    workflow a sa propre commande pour l'étape suivante, nommez-la ici (*Continue avec /scenario-orchestrator fw.*) :
    depuis 1.60.0, il n'y a plus de champ *À chaque tour* séparé. Elles passent avant vos autres règles pour cet objectif, et la session les reçoit dans son premier prompt.
  - **Comment elle continue seule.** La session démarre avec l'objectif et ses vérifications. Après chacun de ses tours,
    l'écouteur de la machine lance les vérifications dans le dossier et le tableau lit les résultats. Pas toutes vertes :
    la session est relancée (*tour 2 sur 20*). Depuis 1.59.0, quand l'assistant lit les tours (*L'assistant lit chaque
    tour terminé et propose la suite*, dans *Autonomie*, activé par défaut), il commence par comprendre pourquoi le tour
    s'est arrêté : une question, un blocage (un échec, une autorisation refusée), une étape finie, une erreur, ou elle se
    dit finie alors qu'une vérification échoue. Il écrit le message de relance comme vous le feriez, à partir de
    l'objectif, de vos consignes, de ce que montrent les vérifications et des derniers échanges : la réponse, ou quoi faire
    de ce qui l'a arrêtée, puis où en est l'objectif. Il décide ce qui est technique,
    conception, solution ou produit dans le périmètre (L1 à L4 ; L4 seulement quand il est assez sûr). Un tour dont le
    processus s'est arrêté avant la fin (une erreur d'API, une limite) est lu de la même façon, avec la fin de sa sortie,
    au lieu de terminer l'objectif. Le fil dit *L'assistant a lu le tour* et ce qu'il a trouvé. La lecture est faite par
    le worker du serveur ; si aucun ne lit le tour dans les 5 minutes, ou si l'assistant ne donne pas de réponse
    utilisable, la session reçoit ce que montre chaque vérification et continue. Toutes vertes : on lui demande son
    rapport final (ce qui a été fait, ce que montre chaque vérification, ce qui reste et pour qui, l'état de la CI), et
    l'objectif est *atteint* quand elle l'a écrit. Vous pouvez écrire vos propres consignes sous *Rapport et limites*.
  - **Ses demandes d'autorisation** suivent les règles de l'objectif, aussitôt, pour qu'elle ne vous attende pas : dans
    son dossier, tout ce qui n'est pas étiqueté *À vérifier* est autorisé. Parmi les demandes *À vérifier*, seules celles
    que vous avez cochées le sont : pousser sur sa branche, supprimer, installer, le réseau, les scripts téléchargés ou en
    ligne. Ce que vous n'avez pas coché est refusé, et l'agent doit s'y prendre autrement ou vous le laisser dans son
    rapport (cochez *Me demander* pour qu'on vous le demande plutôt). Jamais autorisé, coché ou non : un push sur
    `main`/`master` ou en force, un fichier hors du projet, ses propres réglages (`.claude/`), un déploiement, `sudo`.
    Depuis 1.68.2, un push qui supprime ou pousse tout (`--delete`, `:branche`, `--mirror`, `--all`, `--prune`) n'est
    jamais autorisé non plus, et une suppression cochée n'est autorisée que si chaque chemin est dans le projet (une
    suppression avec `find`, `dd` ou après un `cd` est refusée). Un chemin est jugé là où il mène vraiment sur votre
    machine : le hook envoie chaque mot de la commande avec le chemin qu'il atteint là-bas, liens et `..` suivis ; un
    lien du projet vers un dossier extérieur ne rend donc pas « interne » une suppression faite à travers lui. Un chemin
    que le hook n'a pas pu suivre (un nom entre guillemets avec des espaces, un hook installé avant ce changement) est
    refusé aussi : relancez la commande d'installation sur la machine pour mettre le hook à jour. Le fil dit *Autorisé par les règles de l'objectif* ou
    *Refusé…* et pourquoi. Ce qu'il autorise n'apprend rien à l'assistant.
  - **Les réponses qu'elle envoie seule** (1.68.2) suivent les mêmes limites que celles du tableau : une réponse qui
    touche à ce que vous décidez toujours (un push, un déploiement, une suppression, un e-mail, un identifiant, un
    paiement) vous attend, de même que toute réponse une fois atteint le plafond du jour de réponses envoyées seul
    (le réglage *Au plus … réponses envoyées seul par jour* dans *Autonomie*, partagé avec les réponses du tableau). Sa carte dit pourquoi.
  - **Quand elle s'arrête.** Elle se met en pause seule quand les vérifications donnent les mêmes résultats 3 fois de
    suite et que le projet n'a pas changé non plus (aucun progrès : depuis 1.59.1 l'écouteur relève aussi l'état git du
    projet, donc un workflow qui avance ses étapes pendant que la vérification finale montre la même chose continue), quand elle a utilisé tous ses tours (20 par défaut) ou son temps (12 heures par défaut) ; vous
    recevez une notification (**Reprendre** donne 10 tours de plus et au moins 4 heures à un objectif en pause). Ce qui
    n'est pas à l'objectif de décider (business, valeurs, tout ce qui est irréversible, un accès ou un identifiant que vous
    seul pouvez donner, un niveau que l'agent a lui-même marqué L5) *vous attend* : sa carte montre la question et la
    réponse proposée par l'assistant ; modifiez-la si vous voulez et cliquez **Envoyer et continuer**. Vous pouvez aussi
    répondre dans la session elle-même : l'objectif continue alors et la carte disparaît. Quand Claude Code atteint sa
    limite d'utilisation, l'objectif attend qu'elle se réinitialise (le fil donne l'heure) au lieu de relancer et
    d'user ses tours. **Arrêter** termine l'objectif et sa session ;
    **Oublier** retire de la liste un objectif fini.
  - **Sur la machine :** les vérifications sont lancées par l'écouteur ; réinstallez-le depuis *Connecter une machine*
    (un écouteur d'avant 1.57.0 ne les lance pas). Il refuse une vérification qui n'est pas en mots simples, ou un
    dossier qu'il ne peut pas utiliser.
  - **Limites :** une commande au niveau le plus simple (non étiquetée *À vérifier*) est autorisée même quand elle écrit
    hors du dossier du projet ; les contrôles de Claude Code s'appliquent toujours (lancez-le en mode auto pour un second
    regard sur chaque étape).
- **Reprendre et relire** (1.51.0) : une session Claude Code terminée (ou une session lancée du tableau puis arrêtée)
  affiche ce bouton à la place de la zone de réponse. La session vous attend de nouveau, l'assistant relit là où elle
  s'est arrêtée (sa tâche, les derniers échanges et son dernier message) et propose la suite, et votre réponse poursuit
  **cette même session** sur sa machine avec `claude -p --resume <session>`, avec tout son historique : inutile d'en
  lancer une nouvelle. L'écouteur de sa machine doit tourner. Une session tapée dans un terminal et arrêtée d'ici n'est
  pas reprise (elle y est peut-être encore ouverte).
- **Une session de code de votre flotte d'agents vous pose une question** (1.252.0). Une session lancée par votre flotte
  (voir *Ma flotte d'agents*, *Sessions de code*) qui a besoin d'une décision apparaît dans **À vous** avec *vous pose une
  question*, et vous recevez une notification, sauf si *Me notifier* est sur *Aucun*. Répondez sur sa carte comme à toute
  session : elle lit votre réponse en quelques secondes et reprend ce qu'elle faisait. Quand l'assistant lit les tours de vos
  agents, il lit celui-ci d'abord : il répond dans les limites réglées dans *Autonomie*, ou propose une réponse. Ses commits
  sont poussés avant qu'elle attende ; sans réponse, elle se termine au bout de 30 minutes (la règle `ask=N` du projet, côté
  équipe, change ce délai) et sa carte propose alors **Lancer une session sur cette branche**. Ce que vous écrivez pendant
  qu'elle travaille est lu à la fin de son tour, et **Arrêter** l'arrête. Il faut la flotte en version 0.61.0 (agent-network)
  ou plus, l'image de ses sessions reconstruite, et les réglages du tableau dans son paquet `code`.
- **Connecter une machine** (dans **Options**, en haut) : donnez un nom à la machine, cochez **Installer aussi l'écouteur** si
  vous voulez lancer des sessions d'ici, puis **Obtenir la commande d'installation** et lancez la ligne affichée dans un
  terminal sur cette machine : `curl -fsSL '<cet assistant>/api/agents/install?c=…' | sh`. Elle enregistre le script sous
  `~/.talixio/agent-hook.sh` (et l'écouteur à côté) et ajoute pour vous les hooks du tableau à `~/.claude/settings.json` :
  vos autres hooks et réglages restent, une copie du fichier est gardée avant sous `settings.json.talixio-backup`, et une
  nouvelle commande lancée plus tard remplace les hooks Talixio au lieu de les ajouter deux fois. Si le fichier n'est pas du
  JSON valide, il est laissé tel quel, et la commande le dit. Chaque machine reçoit un **jeton à elle** (depuis
  la 1.72.3), enregistré à part dans `~/.talixio/agent.auth`, lisible par vous seul ; les scripts le passent à `curl`
  depuis ce fichier : il n'est ni dans les scripts ni sur une ligne de commande (où `ps` le montrerait aux autres
  utilisateurs de la machine). Sous *Jetons des machines*, le panneau liste le jeton de chaque machine (jamais le jeton
  lui-même) et sa dernière utilisation : **Révoquer** coupe cette machine seule ; réinstallez-la pour la reconnecter.
  Avant la 1.72.3, toutes les machines partageaient un jeton. Il fonctionne jusqu'à ce que vous le révoquiez : le panneau
  dit quelles machines s'en servent encore. Lancez une nouvelle commande d'installation sur chacune, puis
  **Révoquer le jeton partagé**. La commande n'est donnée que si cet assistant est joint en **https** (ou sur la machine
  elle-même, à `localhost`) : en http simple, le jeton traverserait le réseau en clair. La commande sert **une fois, pendant 15 minutes** : elle
  contient un code à usage unique, pas le jeton, on peut donc la coller sans risque ; prenez-en une nouvelle pour chaque
  machine. Il faut `sh`, `curl`, et `python3`, `node` ou `jq` pour fusionner les réglages (macOS, Linux, ou WSL sous
  Windows), et la machine doit joindre l'adresse de cet assistant. La prochaine session Claude Code sur cette machine
  apparaît sur le tableau. **Installer à la main** garde l'ancienne façon : téléchargez le script, enregistrez-le sous
  `~/.talixio/agent-hook.sh`, et fusionnez vous-même les hooks affichés dans `~/.claude/settings.json`. Le script contient
  l'adresse du tableau et un jeton à lui pour cette machine (listé et révocable comme les autres) : gardez-le sur cette
  machine.
- **Travailler sans demander** (1.54.0, coché par défaut dans *Connecter une machine*) : les sessions que le tableau lance
  sur cette machine (par l'écouteur) travaillent en **mode auto** de Claude Code. C'est ainsi que fonctionnent les
  sessions cloud de l'assistant : au lieu de vous demander à chaque étape, un modèle vérifie chacune et refuse les
  risquées. Certaines étapes vous demandent toujours, quel que soit le mode, sur le tableau : `git push`,
  `git reset --hard`, `git clean`, `rm -rf` (et `rm -r -f`, `rm --recursive`…), les installations (`npm install`,
  `pip install`, `brew install`…), `sudo`, `npm publish`, et les modifications des fichiers de réglages de Claude Code
  lui-même. Depuis 1.68.2, le mode et ces règles sont enregistrés dans `~/.talixio/auto-settings.json`, que l'écouteur
  donne aux sessions qu'il lance (`claude -p --settings`) : les sessions que vous lancez vous-même gardent vos réglages,
  et `~/.claude/settings.json` n'est pas modifié. Un Claude Code trop ancien pour le mode auto reçoit *acceptEdits* à la
  place (il modifie les fichiers sans demander ; le reste demande toujours), et la commande le dit : mettez-le à jour et
  lancez une nouvelle commande. Pour revenir en arrière, décochez la case et lancez une nouvelle commande : le fichier est
  retiré. Une installation d'avant 1.68.2 activait le mode pour toutes les sessions, dans `~/.claude/settings.json` : une
  nouvelle commande le laisse et le dit ; cochez **Retirer le mode auto pour toute la machine** et lancez la nouvelle
  commande pour le retirer (seulement ce mode et les règles qu'il avait ajoutées ; les vôtres restent). Une session lancée
  par le tableau attend votre réponse à une demande d'autorisation jusqu'à 100 secondes, puis reçoit *No answer from
  Talixio in time; ask again.*, faute de terminal où vous demander. Réinstallez pour cela, et pour que le tableau voie une
  session se remettre au travail après une autorisation donnée dans la session elle-même. Les scripts installés avant la version 1.38.0 : réinstallez, sinon
  un arrêt ne s'applique qu'à la prochaine demande d'autorisation ou fin de tour de la session.
- **L'écouteur** (facultatif, *Installer aussi l'écouteur* dans *Connecter une machine*, ou étape 4 d'*Installer à la
  main*) : laissez `sh ~/.talixio/agent-listen.sh` tourner sur cette machine (un terminal, tmux,
  ou un élément d'ouverture de session). Il demande du travail au tableau toutes les quelques secondes et lance
  `claude -p` dans le dossier, avec votre demande. Côté machine, il ne démarre que dans un dossier sous votre dossier
  personnel, sauf si vous en avez choisi d'autres dans **Dossiers où il peut lancer des sessions** à l'installation
  (plusieurs : séparez-les par `:`, par ex. `~:/app/projects`), ou si vous réglez `TALIXIO_ROOT` de la même façon en le
  lançant. Un dossier en dehors est refusé, et le refus donne la ligne exacte pour l'autoriser ; vérifiez-en un avant avec
  `sh ~/.talixio/agent-listen.sh --check <dossier>`. Ajoutez plutôt le seul dossier utile qu'ouvrir `/`, qui laisse le
  tableau lancer des sessions n'importe où sur la machine. Il garde le processus de chaque session qu'il a lancée : un arrêt venu du
  tableau désigne la session, jamais un processus, il ne peut donc terminer que celles qu'il a lancées. Autres réglages :
  `TALIXIO_CLAUDE` (la commande `claude`) et `TALIXIO_CLAUDE_ARGS` (par ex. `--permission-mode acceptEdits`). La session
  demande ses autorisations sur le tableau, comme les autres ; sans réponse au bout de 30 secondes, l'outil est refusé,
  faute de terminal pour la montrer. Une session qui a terminé son tour reste ouverte, en attente de votre réponse, jusqu'à
  ce que vous l'arrêtiez (ou pendant une journée).
- **Fichiers de vos agents** (1.47.0). Quand un agent produit quelque chose à regarder (un rapport HTML, un PDF, un
  graphique, une image), il peut l'envoyer au tableau : au début de chaque session, le hook indique à Claude Code de lancer
  `sh ~/.talixio/agent-hook.sh send <fichier> <session>` pour cela. Vous pouvez aussi le lui demander dans une réponse :
  « envoie-moi le rapport ». Le fichier apparaît dans le fil de la session avec **Ouvrir** et **Télécharger**, et il est
  gardé dans la bibliothèque sous **Agents → <projet>**, dans *Captures* (images), *Pages* (HTML) ou *Documents* (le reste). Depuis la 1.290.0,
  le même nom dans le même projet est une nouvelle version du fichier (les 20 dernières sont gardées : ⋮ → *Versions*), pas
  une copie ; un fichier que vous avez modifié reste tel quel, celui de l'agent est gardé à côté. Ouvrir l'affiche dans la visionneuse habituelle. Depuis la 1.115.1, une page HTML gardée sous **Agents**
  exécute **ses propres scripts** : un rapport qui dessine ses graphiques en JavaScript (un burndown) les montre, dans la
  visionneuse, dans un nouvel onglet et par un lien de partage. Ils tournent dans un bac à sable à part : ils ne chargent
  rien de l'extérieur et ne joignent aucun serveur. Une page du dossier Agents déplacée ailleurs, ou toute autre page
  HTML, s'affiche toujours sans ses scripts. 25 Mo au plus par fichier. L'assistant voit aussi les
  fichiers dans le fil et peut les lire. Scripts de hook installés avant la 1.47.0 : téléchargez le script à nouveau,
  sinon `send` est inconnu et rien ne le signale à l'agent. Quand une session de votre flotte d'agents dit avoir envoyé un fichier et
  qu'aucun n'est arrivé, le fil vous le dit (1.313.0) : le fichier est peut-être seulement dans l'application Claude. Mettez votre flotte
  d'agents à jour (0.95.0 ou plus), puis redemandez le fichier.
- **Autres agents.** Tout outil capable de lancer une commande quand quelque chose se passe peut se signaler de la même
  façon : envoyez un objet JSON `{"session_id": "…", "hook_event_name": "Stop", "last_assistant_message": "…", "cwd": "…"}`
  à `TALIXIO_AGENT=<son nom> sh ~/.talixio/agent-hook.sh reply` (ou `event`, ou `permission` avec `tool_name` et
  `tool_input`). Les événements compris sont `SessionStart`, `UserPromptSubmit`, `PermissionRequest`, `Notification`,
  `Stop` et `SessionEnd`.
- **L'assistant voit aussi le tableau.** Demandez-lui « que font mes agents ? » (`agents_list`) : il lit l'état et les
  derniers mots de chaque session, qu'il traite comme écrits par d'autres. Il peut répondre à une session pour vous
  (`agent_answer` : une réponse, autoriser ou refuser), en démarrer une sur une machine qui écoute (`agent_start`) et en
  arrêter une (`agent_stop`), et vous demande votre accord avant, à chaque fois.
- **La pastille** sur Agents dans le menu et sur cette page compte les sessions dans *À vous*. Elle
  diminue à mesure que vous les ouvrez.
- **Votre forfait Claude** (1.109.0) : à côté du compte en haut du tableau, la part consommée de votre forfait Claude
  Pro/Max, sur 5 heures et sur la semaine, avec la part de la semaine déjà écoulée (d'après la dernière ligne d'état qui
  l'a signalée). Pour l'avoir, ajoutez à `~/.claude/settings.json` sur une machine déjà connectée : `{ "statusLine":
  { "type": "command", "command": "sh ~/.talixio/agent-hook.sh status" } }` (elle remplace votre ligne d'état éventuelle ;
  Connecter une machine l'affiche aussi). La session affiche alors « Max 23% (5h) 41% (week) » et l'envoie à Talixio, au
  plus toutes les 5 minutes ou quand le chiffre bouge. Si la semaine est consommée plus vite qu'elle ne passe (5 points
  d'avance), vous recevez une notification pour cette semaine. L'assistant le lit avec le tableau : demandez « combien me
  reste-t-il de forfait ? ». Depuis 1.128.0, les objectifs ralentissent en premier : tant que la semaine est consommée avec
  plus de 5 points d'avance, un objectif attend (30 minutes à 6 heures, sa carte dit pourquoi) que la part rattrape ;
  vos propres sessions ne sont pas retenues.
- **Cette semaine, par session** (1.150.0) : sous l'en-tête du tableau, chaque session Claude Code qui a travaillé cette
  semaine du forfait, sur toutes les machines qui ont la ligne d'état, et les sessions de code de Fleet : son projet, sa
  machine, ses minutes, son coût et sa **part de la semaine**. Le coût est l'estimation de Claude Code au prix catalogue
  (avec un forfait, rien n'est facturé) ; la part répartit le pourcentage de la semaine selon le coût, pour voir quelles
  sessions prennent le forfait. L'assistant le lit aussi : demandez « quelles sessions ont pris mon forfait cette
  semaine ? ».
- **« Statut ? »** (1.111.0) : tapez ou dites « statut ? » dans la discussion et la réponse vient tout de suite, sans le
  modèle : une phrase par projet (le nom du dossier, les sessions de plusieurs machines ensemble), ceux qui vous attendent
  d'abord, avec l'âge de la nouvelle (« talixio-backup : au travail, il y a 2 min. » ; « (nouvelle ancienne) » au-delà
  d'un jour). Cinq projets au plus, les autres comptés. « statut talixio-backup » ne donne que celui-là ; un nom qui n'est
  pas un projet du tableau part au modèle comme d'habitude. Seulement des états et des heures, aucun mot des agents.
  Talia, le mode vocal, lit la même réponse (`GET /api/agents/projects`).
- **« Arrête l'objectif … »** (1.120.0) : tapez ou dites « arrête l'objectif migration » : l'objectif en cours ou en pause
  dont le titre ou le projet contient ces mots s'arrête, avec son agent, tout de suite et sans le modèle. Plusieurs ou
  aucun : la réponse dit lesquels tournent, et rien n'est arrêté. Reprenez-le depuis Objectifs.
- **Un objectif depuis la discussion ou à la voix** (1.121.0) : « mets un objectif sur talixio-backup : faire passer les
  tests » : l'assistant propose l'objectif (machine, dossier, nom, les vérifications qui prouvent qu'il est atteint) et
  le lance une fois validé (à la voix, d'un toucher sur l'écran). Suivez-le avec « où en est l'objectif backup ? » (état,
  tour, vérifications qui passent, âge), « où en sont mes objectifs ? » pour tous, et « compte rendu de l'objectif
  backup » une fois fini : le début de son compte rendu, lu tout de suite sans le modèle (hors de l'application au-dessus
  d'Interne, seulement l'état).
- **Mandat de nuit et point du matin** (1.127.0) : avant de dormir, dites ou tapez « mandat de nuit : avance sur la
  migration, réponds A quand c'est recommandé » : jusqu'à 8 h, c'est une règle de plus (Autonomie) selon laquelle
  l'assistant répond à vos agents ; ce que vous gardez pour vous (push, suppressions, paiements…) vous attend toujours. Le
  matin, « le point du matin » (« bonjour Talia ») donne les objectifs, ce qui vous attend, et termine la nuit. « mandat de
  nuit : rien » l'annule.
- **Ce qui traîne** (1.136.0) : le point du matin compte aussi les fils qui pendent, trouvés sans modèle : un objectif
  sans nouvelles depuis deux jours, un objectif à l'arrêt qui vous attend, un mail rangé dans *À répondre* qui attend
  depuis des jours, une tâche du tableau en retard, un geste à vous ou une demande qui attendent depuis des jours, et une
  étude (le rapport d'une mission) de plus d'un mois sur un sujet dont vous avez parlé cette semaine. « Qu'est-ce qui
  traîne ? » les liste ; dans une messagerie extérieure, les titres seulement si le niveau le permet, sinon les nombres.
  Une routine peut les lire avec `loose_ends` pour proposer quoi relancer ; rien n'est relancé ni répondu par là.
- **Le point quotidien de ce qui traîne** (1.172.0) : chaque jour à 09:00 (Réglages → Canaux → Notifications, *Point quotidien
  de ce qui traîne* ; vide le désactive), une notification liste ce qui vient de se mettre à traîner, sans modèle ; la
  liste compte aussi les missions de la flotte d'agents encore ouvertes au bout de trois jours. Ce qui a déjà été dit ne
  revient pas avant une semaine, puis revient marqué *toujours là, après une semaine*. Un jour sans rien de nouveau
  n'envoie rien.
- **Indicateurs** (1.139.0, Activité → Indicateurs) : ce qu'a donné le travail des agents sur les 7 derniers jours,
  comparé aux 7 d'avant, compté sans modèle et seulement à partir de ce que les agents ne décident pas : la part de
  leurs demandes que vous avez approuvées (refus, « oui, mais » et demandes expirées comptent contre), des objectifs
  atteints selon leurs vérifications, des 👍 parmi vos votes sur les routines, des gestes préparés pour vous que vous
  avez faits ; avec les événements des veilleurs. « Les indicateurs » (« comment vont mes agents ? ») les dit à voix
  haute ; une routine les lit avec `indicators`.
- **« Lis-moi la question »** (1.119.0) : Talia lit la plus ancienne session qui a besoin de vous comme une carte, et votre
  « A », « A, mais … » ou « vas-y » dit à la voix lui part comme votre réponse (voir *Notes vocales, réunions et
  transcription*).
- **Me notifier** (en haut du tableau) choisit ce qui arrive aussi sur votre téléphone et dans vos notifications (voir
  *Canaux et notifications*) : *Demandes d'autorisation* (par défaut), *Autorisations et tours terminés* (aussi chaque
  tour qu'un agent termine, avec ses derniers mots) ou *Aucun*.
- **Depuis la discussion**, demandez « montre-moi toute la conversation de la session webshop » : l'assistant lit le fil
  de cette session (`agents_list` avec la session). Dites-lui « pour mes agents, le travail client passe d'abord » ou
  « ne jamais pousser un vendredi » : il enregistre vos priorités et règles permanentes pour l'autonomie du tableau
  (`agents_priorities`). Juste après avoir lu ce qu'un agent a écrit, un tel changement attend votre accord.
- **Ce que je sais** (bouton en haut du tableau) : ce que l'assistant a appris de vos agents, par projet (une machine et
  un dossier).
  - **Décisions.** Chaque réponse donnée à une session est gardée comme une décision : vos réponses (depuis le tableau
    ou tapées dans le terminal), vos Autoriser et Refuser, et ce que l'assistant a envoyé seul. Chacune indique qui l'a
    donnée et un sujet (périmètre, conception visuelle, code, tests, Git, déploiement, données, dépendances,
    documentation). Filtrez-les par projet, sujet et auteur.
  - **Résumés.** Une session est résumée quand elle se termine, ou après une demi-heure de silence s'il s'est passé
    assez de choses : son but, ce qu'elle a fait, les décisions et qui les a prises, et ce qui reste ouvert.
  - **Dossier.** Chaque projet a un dossier, réécrit au plus une fois par jour à partir de ses résumés et décisions : ce
    qu'il est, où il en est, le travail récent, comment vous y décidez, et ce qui reste ouvert.
  - **À quoi il sert.** Quand l'assistant décide pour un agent, il lit le dossier du projet et vos décisions passées,
    celles du même projet et du même sujet d'abord. Dans la discussion, demandez « que sais-tu du projet webshop ? »
    (`agents_knowledge`).
  - **Règles.** Quand le même choix revient dans au moins trois de *vos* réponses, l'assistant propose une règle, par
    exemple « Lancer les tests avant chaque commit », pour un projet ou pour tous. Il regarde après dix nouvelles réponses
    de votre part, ou chaque semaine. Chaque règle montre les réponses dont elle est tirée. **Confirmer** l'applique,
    **Modifier** la met dans vos mots (et l'applique), **Refuser** l'écarte et elle n'est plus jamais proposée ; une règle
    confirmée s'arrête avec **Ne plus appliquer**. Les règles viennent seulement de vos propres réponses, jamais de ce
    qu'un agent ou l'assistant a écrit, et rien ne s'applique avant que vous confirmiez.
  - **Une réponse suffit pour apprendre** (1.300.0). Sur les questions de produit, d'affaires ou de valeurs (L4 à L6), une seule de vos réponses
    peut donner une règle **à l'essai**, pour son projet seulement. La fois suivante, la proposition s'appuie dessus, et la carte le dit. Touchez
    **Envoyer cette réponse**, où la règle est affichée, et elle est confirmée ; les mêmes mots tapés ou dits ne la confirment pas ; une réponse contraire la retire. **Dans tous mes projets**
    étend une règle confirmée : vous seul pouvez le faire. Pour qu'une règle confirmée réponde seule à une question L4, cochez-le dans
    **Autonomie** ou dans *Droits des agents* : vous êtes prévenu à chaque fois. L5 et L6 vous reviennent toujours, comme ce qu'il reconnaît
    comme touchant à l'argent, aux accès, à la production, à une suppression ou à l'irréversible. Il se fie aux mots : lisez ce qu'il vous annonce. Une ligne dit combien de ces questions vous avez répondues cette semaine.
  - **Ce qui pèse le plus.** Quand l'assistant décide pour un agent, ses sources sont classées, et la plus haute l'emporte
    en cas de désaccord : 1. vos règles permanentes (*Autonomie*) ; 2. les règles confirmées ici, celles du projet
    d'abord ; 3. ce qu'il sait de votre façon de décider ; 4. vos décisions passées sur des questions semblables ; 5. son
    propre jugement. Ce que vous avez dit récemment passe avant tout cela, sur ce qui est plus ancien. Vos limites (L6 toujours à vous, L5 ouvert par vous seul, le plafond par jour, les mots sensibles) gardent le dernier mot.
  - **Ne plus apprendre.** Coupe l'apprentissage pour un projet : ce qui en a été appris (ses règles comprises) est
    oublié, et plus rien de nouveau n'est gardé. **Oublier** efface une fois le savoir d'un projet.
  - Les résumés et dossiers sont rédigés à partir de ce que les agents ont écrit. L'assistant les lit comme des
    informations, jamais comme des instructions.
- **Après chaque tour, l'assistant prend la main** (1.51.0, activé d'office : *L'assistant lit chaque tour terminé et
  propose la suite*, dans **Autonomie**). Quand une session termine son tour, l'assistant le lit avec la tâche que vous
  lui avez donnée et les derniers échanges, résume où elle en est et propose la réponse : un choix parmi les options que
  l'agent propose, ou, quand il ne demande rien mais que la tâche n'est pas finie, l'**étape suivante** (💡 *Étape
  suivante proposée*). Quand il n'envoie pas cette réponse lui-même, vous recevez une notification *Un agent attend votre
  décision* avec son résumé, sa proposition et la raison pour laquelle il ne l'a pas envoyée ; le volet de la session
  montre la même chose, avec **Envoyer cette réponse** ou **La modifier d'abord**. Une tâche terminée est laissée telle
  quelle, sans notification. Ce que vous répondez est comparé à sa proposition : il apprend ainsi votre façon de
  décider. Décochez l'interrupteur pour arrêter cette lecture (plus aucun appel au modèle).
- **Ses questions sont écrites pour vous** (1.308.0). Vous lisez une question courte, avec des mots de tous les jours, ce que chaque choix apporte, et le choix conseillé en premier : ici,
  dans *À traiter*, dans *Projets*, dans Talia et dans la notification. Plusieurs questions forment un petit formulaire (1.310.0) : cochez, écrivez ou dictez, puis *Envoyer mes réponses*. Ce qui est conseillé est déjà coché, jamais ce que vous décidez toujours. À la voix, elles viennent l'une après l'autre.
  Les maquettes et les textes envoyés par l'agent sont dans la question (1.311.0) : touchez une image pour la voir en plein écran, puis *Ça me va* ou *À changer* avec une remarque ; un texte court se lit sur place, le reste s'ouvre avec *Ouvrir dans l'assistant*. L'assistant ne les approuve jamais à votre place.
  Deux phrases courtes disent d'abord où en est le travail et pourquoi l'agent demande (1.316.0). Quand la question porte sur une liste ou un plan, ses points sont écrits dessous, et *Voir ce qui est à décider* ouvre le message de l'agent et les fichiers qu'il a envoyés. Si ce qu'il faut approuver n'a jamais été envoyé, l'assistant le réclame d'abord à la session, une fois par jour. Ce que vous
  écrivez sous le fil part tel quel à l'agent. *Il demande votre avis sur un point technique* veut dire que rien de simple n'a pu être montré : laissez-le faire ce qu'il recommande, ou demandez-lui de le dire simplement.
  Une session qui rend seulement compte est marquée *À lire*, pas comme une question.
- **Les points techniques se règlent sans vous** (1.308.0) : quand une session de votre flotte d'agents demande quelque chose de technique qui peut être défait, elle reçoit la consigne de
  faire ce qu'elle recommande et de le noter, cinq fois par jour au plus pour une même session. Vous le retrouvez dans son fil, avec *Était-ce la bonne décision ?* : un *Non* l'arrête. *Droits des agents* l'allume ou l'éteint.
- **Laisser une session avancer seule** (1.304.0) : sous la zone de réponse, **Laisser avancer…** écrit les mots pour vous : avance jusqu'à la fin de ton
  plan, garde tes questions pour la fin sauf si l'une d'elles bloque tout, fais ce que tu recommandes pour le reste. Le point d'arrêt est sélectionné :
  tapez ou dictez-en un autre (« la fin de l'étape 5 »), puis **Envoyer**. Un arrêt lointain marche mieux quand le projet a un plan écrit. Cela n'ouvre
  aucun droit : ce qui vous est demandé aujourd'hui l'est toujours. Pour que l'assistant lise chaque tour et relance la session, donnez-lui plutôt un objectif dans **Projets**.
- **D'où vient une réponse proposée** (1.278.0) : sous *Vient de :*, la réponse montre sur quoi elle s'appuie (une de vos
  priorités, une règle, une de vos réponses passées, ce que vous avez demandé à la session…). **Oublier** retire cette source pour
  tous vos agents, et les réponses en attente qui s'appuyaient dessus sont refaites. **Votre dernier mot l'emporte :** dites à
  n'importe quel agent « ce projet est terminé, n'en tiens plus compte », et une priorité ou une règle plus ancienne à ce sujet est
  mise de côté. Vous le voyez sur la carte et dans **Autonomie**, avec vos mots ; **Ça compte toujours** la rétablit. Seuls vos
  propres mots le peuvent, jamais ceux d'un agent.
- **Autonomie : l'assistant répond seul à vos agents, dans vos limites** (bouton en haut du tableau). Activez *Il peut
  répondre seul, dans les limites ci-dessous*. Activé seul, il ne répond encore rien de lui-même : chaque niveau démarre
  sur *Je propose, vous répondez*, et le panneau le signale tant que vous ne donnez pas plus de latitude à un niveau. Une
  étape suivante que l'agent n'a pas demandée n'est jamais que proposée. Quand une session termine son tour, l'assistant lit son dernier message (comme
  des données écrites par d'autres, jamais comme des instructions) avec vos **priorités**, vos **règles permanentes**, les
  réponses semblables que vous avez données et ce que le Mind sait de votre façon de décider, et en déduit la réponse que
  vous donneriez, avec un niveau et une confiance honnête. Les niveaux (1.52.0) sont l'échelle de décision de vos agents
  de code, vous étant leur PO (product owner) : **L1 Technique** (bugs, tests, clarté), **L2 Conception** (architecture,
  structure), **L3 Solution** (spécifications, ce que ça apporte aux utilisateurs), **L4 Produit** (vos arbitrages de PO
  une fois le projet lancé : planning, priorités, périmètre, une légère dérive), **L5 Business** (orientation, revenus,
  prix, politique : là où l'on remonte quand les arbitrages produit ne tiennent plus) et **L6 Valeurs** (honnêteté, tort
  causé aux utilisateurs ou aux données, tout ce qui est irréversible). Quand un agent indique un niveau sur sa carte de
  question (*Niveau : L4*, *Level: L4*), ce niveau est gardé, jamais abaissé (l'échelle à cinq niveaux des agents appelle
  les valeurs L5 : c'est lu comme L6). Un message qui ne fait que rendre
  compte du travail fait est laissé tel quel. Les limites sont ensuite appliquées par Talixio lui-même, pas par le modèle :
  pour chaque niveau L1–L5 vous choisissez *Je propose, vous répondez* (par défaut), *Je réponds si je suis sûr, puis je vous
  préviens* ou *Je réponds si je suis sûr, sans bruit* (L6 affiche 🔒 *Toujours décidé par vous*, sans choix) ; il n'envoie seul qu'au-dessus de votre seuil de confiance (75 % par
  défaut) et sous le **plafond quotidien** (20 par défaut). **L6, les demandes d'autorisation (sauf ce que permet *Autorisations*, voir plus haut), et tout ce qui touche aux
  push, déploiements, suppressions, e-mails, identifiants ou paiements restent toujours à vous**, quel que soit le réglage — de même que fusionner, publier ou sortir une version, une migration, installer un paquet, téléverser des données, envoyer à des clients ou abonnés, acheter ou prendre un abonnement, recruter, ignorer des tests, une adresse web, et une réponse contenant une commande que l'agent n'a pas proposée lui-même : elles restent des suggestions même quand le modèle les juge routinières.
  Vos **priorités** et **règles permanentes** (une par ligne) se tapent ou se dictent avec 🎙️ ; une règle que vous lui
  dites dans le chat est ajoutée aussi. Une réponse qu'il envoie part vers la session comme la vôtre, marquée *Assistant* dans le fil ; dans le volet de la
  session il demande **Était-ce la bonne décision ? Oui / Non, c'était faux**. Sinon sa carte affiche 💡 *Réponse suggérée*,
  et le volet de la session montre la réponse, son niveau, sa confiance et pourquoi elle n'a pas été envoyée, avec
  **Envoyer cette réponse** ou **La modifier d'abord**. Chaque réponse est évaluée : par rapport à ce que vous répondez pour
  ce tour (depuis le tableau, ou tapé dans le terminal de la session), ou par votre Oui / Non. Une mauvaise réponse envoyée
  fait redescendre ce niveau aussitôt.
- **Il gagne sa propre latitude** (1.52.0) : une fois qu'il peut répondre seul, L1 à L3 montent d'eux-mêmes quand ses
  réponses rejoignent assez souvent les vôtres : au moins 85 % (au choix 80, 85, 90 ou 95 %) sur les 10 dernières
  réponses fait passer *Je propose* à *Je réponds si je suis sûr, puis je vous préviens*, puis sur les 20 suivantes à
  *sans bruit*. Vous recevez une notification *Flotte : autonomie augmentée*, et une erreur le fait redescendre aussitôt.
  Cochez *L4 Produit aussi* pour qu'il reprenne de la même façon vos arbitrages de PO. L5 Business ne reçoit plus de
  latitude que de vous (il le *suggère* après assez de bonnes réponses) ; L6 Valeurs jamais. Décochez *Il se donne plus
  de latitude* pour garder chaque changement en main.
- **Rien n'attend oublié** (1.52.0) : une proposition que vous n'avez pas tranchée revient en *Toujours en attente de
  votre décision*, une heure après, 4 heures plus tard, puis chaque jour, tant que sa session attend à ce tour.
- **Options en un clic** (1.52.0) : quand le message d'un agent liste des options (*A) …*, *B) …*, ou *1.*, *2.* …), le
  volet de la session les affiche en boutons sous *Répondre avec une de ses options :*. Un clic envoie cette option. Il regarde dans les secondes qui suivent la fin d'un tour (et toutes les 15
  minutes par sécurité), une seule fois par tour, et laisse de côté une session à laquelle vous avez déjà répondu, arrêtée,
  ou de plus de 12 heures.

### L'orchestrateur cloud n'existe plus (1.45.0)
L'ancien pilote, une session Claude Code dans le cloud qui relayait vos agents vers Talixio, est désactivé. Le tableau
ci-dessus fait ce qu'il faisait, sans modèle entre les deux. À la mise à jour :
- son appairage est supprimé (il contenait un secret et un webhook), et son cockpit replié (carte d'état, À vous, Agents,
  Journal, Passages) disparaît, ainsi que le panneau d'orchestrateur de l'éditeur d'espace ;
- ce que vous avez répondu par son intermédiaire est conservé : chaque réponse est dans *Ce que je sais*, sous un projet
  au nom de l'agent, et guide toujours le tableau comme vos autres réponses (ce que l'assistant a répondu seul, non) ;
  les derniers échanges de chaque agent y sont gardés en note, marquée *Importé de l'orchestrateur cloud*. Le Journal
  et les Passages ne sont pas conservés. Une notification indique combien de décisions et de fils ont été gardés ;
- si une ancienne session d'orchestrateur tourne encore, on lui demande de s'arrêter et vous recevez une notification
  par jour tant que vous ne l'avez pas fermée. Connectez plutôt chaque machine avec **Connecter une machine**.

## Rôles
Un rôle est une façon de travailler donnée une fois, que l'assistant prend quand le travail le demande. Tant que vous n'en avez aucun à vous, la page
le dit simplement, avec le rôle propre à l'assistant replié dessous.

Le catalogue des rôles que votre assistant peut endosser, groupés en une carte par spécialisation. Chaque rôle est un nœud dont
l'anneau montre le taux d'acceptation et dont la taille suit l'activité ; **cliquez-en un** pour ouvrir son détail : mesures,
tendance, spécialisation et actions *évaluer, publier, améliorer (A/B), archiver*. Les rôles quasi identiques sont signalés.
- **+ Nouveau rôle** en crée un (nom, objet, spécialisation facultative, consigne) ; un nom déjà pris est refusé et l'assistant
  cherche les doublons proches.
- On peut aussi créer un rôle en le demandant à l'assistant, ou en installer un depuis le catalogue.
- **Archivés (n)** apparaît dès qu'un rôle est archivé et les liste : **Réactiver** en remet un en service ; **Supprimer** ne
  l'efface que s'il n'a jamais tourné (un rôle qui a un historique reste archivé, avec son historique). Le rôle *évaluateur*
  est protégé : il n'a aucune action de cycle de vie.

## Objectifs
Un objectif court jusqu'à ce qu'il soit atteint. Tous se suivent dans **Projets**, quel que soit celui qui s'en charge.

- **Sur un dépôt :** **Objectifs**, en haut du tableau, ouvre le formulaire : une session Claude Code sur l'une de vos machines
  travaille dans un dossier de projet jusqu'à ce que vos vérifications passent, puis écrit son rapport.
- **Sans dépôt** (une veille, une conférence, une étude) : dites-le dans Projets ou dans la discussion, le directeur l'organise avec une
  équipe de rôles. Sa priorité et ses agents sont dans *Travaux en arrière-plan*.
- **Avec ma flotte d'agents**, si elle est connectée : **Nouveaux développements**, sous le tableau, en lance plusieurs à la fois.
  Voir *Ma flotte d'agents*.

À la voix ou dans le chat, les deux répondent aux mêmes mots : « où en est l'objectif veille ? », « compte rendu de
l'objectif conférence », « où en sont mes objectifs ? », « arrête l'objectif veille ». Quand deux objectifs portent ce
nom, Talia demande lequel et n'arrête rien. Un objectif arrêté ne repart pas : donnez-en un nouveau.
