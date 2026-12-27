# Notes vocales, réunions et transcription

- **Note vocale** : le micro dans l'app, ou un message vocal sur Telegram/Signal. Elle est transcrite puis traitée.
  Un message vocal que vous **transférez** (ou un fichier audio) contient les mots de quelqu'un d'autre : l'assistant le lit
  comme un document écrit par d'autres, et ce qu'il changerait ou enverrait ensuite attend votre validation.
- **Savoir qu'il vous entend** (1.301.0) : dès qu'un micro enregistre (dictée, note vocale, réunion, *Parler* sur la page
  Projets), des barres rouges bougent avec votre voix, et le téléphone vibre une fois s'il le peut. Les barres suivent le vrai
  son : si rien n'est entendu, elles restent plates, et après quelques secondes la page le dit (micro couvert ou coupé).
- **« Oui » dit à la voix** (une note vocale, ou Talia, le mode vocal en construction) : il ne valide que la demande
  qu'on vient de vous relire, dans les 30 secondes, quel que soit le numéro dit. Un « oui » sans relecture ne valide rien,
  pas même la seule demande en attente. Dites ou tapez « lis-moi la demande » : la plus ancienne demande en attente vous est
  relue, avec ses propres mots (venus du serveur, jamais du modèle) et le nombre de celles qui suivent ; puis « oui » ou
  « non ». Sur Telegram ou Signal, une demande d'un espace au-dessus d'Interne n'est nommée que par son numéro.
  « Qu'est-ce qui m'attend ? » compte les demandes, les sessions d'agent qui ont besoin de vous et les notifications non
  lues (1.113.0).
- **Vos noms propres** (1.112.0) : Réglages → Documents → *Noms pour la transcription*, par exemple
  « Talia = Thalia, Tahlia; Talixio; Dolibarr ». Séparez les noms par « ; » ; après « = », les façons dont un nom est mal
  entendu, remplacées par le nom après chaque transcription (notes vocales, dictée, réunions). Les noms sont aussi donnés
  au service comme indices : Gemini, OpenAI, Mistral et whisper.cpp en local ; pas aux autres fournisseurs européens, dont
  on ne sait pas s'ils les acceptent. Si un service les refuse, on le lui redemande sans.
- **Talia sur grand écran, et sa petite lumière partout** (1.225.0) : sur un écran large (un PC), l'écran de Talia a
  trois zones : à gauche, la lumière (plus grande), sa phrase, Arrêter et les deux boutons, qui ne bougent jamais ; au
  milieu, les cartes de la réponse côte à côte et le fil du jour ; à droite, *À toi* ou *Objectifs* en colonne. Sur
  toutes les autres pages sauf le chat, une petite lumière en bas à droite montre l'état de Talia : touchez-la pour lui
  parler sans quitter la page (la réponse est dite ; ses cartes attendent sur son écran, et un point ambre le signale :
  touchez de nouveau la lumière pour y aller). Sur téléphone, rien ne change.
- **« À toi » et « Objectifs » sur l'écran de Talia** (1.224.0) : les deux boutons du bas ouvrent maintenant les listes
  de Talia au lieu d'autres pages. *À toi* est une seule liste, la plus ancienne d'abord : les demandes à valider (en
  cartes de décision), les questions des agents (une ligne par option) et les gestes que vous seul faites (bordure en
  pointillés, la commande à copier). Son chiffre compte les trois. *Objectifs* montre chaque objectif, où il en est
  (état, tour, vérifications qui passent) et *Arrêter* pour celui qui tourne, plus les objectifs des équipes. *Tout dans
  « À traiter »* et *Tout dans Projets* ouvrent les pages complètes ; Échap ou *Fermer* referme la liste. Un nouveau
  son, « fait », ne sonne qu'une fois une action vraiment faite (une demande validée, les dix secondes écoulées, un geste
  noté fait). Les vibrations suivent les sons : une courte quand Talia écoute, deux courtes quand c'est à vous, une
  longue en erreur, une ferme quand c'est fait (Réglages de Talia → *Vibrations* ; l'appli Android vibre d'elle-même).
  Pendant une réunion, les sons se taisent, les vibrations restent.
- **Des décisions lisibles** (1.223.0) : quand Talia vous lit une demande, sa carte dit comment répondre : *Dis oui ·
  annulable 10 s*, *Dis oui, puis touche la carte*, ou *Dans l'appli seulement* (alors pas de bouton d'accord, mais
  *Ouvrir dans l'appli*). Dessous : ce qui est demandé, en une phrase, ce qui partira, et un bouton qui nomme l'action
  (*Oui : …*). Après un « oui », une barre se vide pendant les dix secondes : dites « stop » ou touchez *Annuler* et rien
  ne part ; à la fin, *C'est parti.* Les options d'un agent sont dites par leurs mots (« garder ou retirer ») : répondez
  par les mots, « la deuxième » ou la lettre ; à l'écran, chaque option est une ligne entière avec sa lettre. Nouveaux
  mots : « silence » (Talia se tait, rien n'est annulé), « répète » (la dernière réponse à nouveau), « plus tard » (ce qui
  a été lu reste en attente ; un « oui » ensuite ne valide rien). Les réponses parlées sont plus courtes : la réponse
  d'abord, trois éléments au plus, une question au plus.
- **Une réponse à la fois** (1.222.0) : quand Talia répond, la lumière se range dans la barre du bas, entre *À toi* et
  *Objectifs*, et les cartes de la réponse montent au milieu. Un tableau montre cinq lignes, puis *Et N de plus*. À la
  réponse suivante, la précédente part dans le fil du jour ; au repos, une réponse part aussi au bout de dix secondes,
  sauf si vous l'avez touchée ou si elle attend votre décision. *Plus tôt aujourd'hui* (en haut à gauche), ou tirer
  l'écran vers le bas, ouvre le fil : les questions et réponses du jour, les plus récentes d'abord, sur cet appareil.
  Échap ou *Fermer* le referme.
- **Sur un téléphone Android, écran éteint** (1.295.0) : l'appli de Talia enregistre elle-même la réunion, la garde si le réseau se coupe
  et vous prévient quand le compte rendu est prêt. Comment : *Talia sur votre téléphone et votre PC*, « Enregistrer une réunion ».
- **Une réunion transcrite au fur et à mesure** (1.221.0) : sur l'écran de Talia, dites « mode réunion » ; l'écran reste
  sur Talia et toutes les 30 secondes le dernier morceau est transcrit, sa dernière ligne s'affiche sous la lumière.
  Pendant la réunion, demandez à Talia « qu'est-ce qu'on a décidé ? » ou « qui a parlé du budget ? » : elle répond
  d'après la réunion jusque-là. Dites « fin de la réunion » (ou « fin de réunion ») : le compte rendu vient tout de suite
  des morceaux déjà transcrits, sans renvoyer tout l'enregistrement. Les intervenants sont étiquetés (« Speaker 1 », ou
  leur nom quand il est dit) et suivis d'un morceau à l'autre ; dans le compte rendu, Talia ne les nomme que si la
  conversation montre qui ils sont, et vous demande qui sont les autres. Un morceau qui n'a pas pu partir est rattrapé
  par la transcription habituelle à la fin. L'enregistrement prend le niveau de confidentialité du dossier, comme tout
  enregistrement.
- **Le nouvel écran de Talia** (1.220.0) : un écran vide et sombre, avec une seule lumière. Sa couleur dit qui
  parle : celle de Talia quand elle parle ou attend, la couleur du texte pendant que vous parlez (l'anneau autour suit
  votre voix), l'ambre quand elle attend votre réponse ; en erreur, la lumière s'éteint et seul son contour reste. Les
  options, *Vérifier Talia*, les temps et *Talia sur votre téléphone et votre PC* sont derrière le rouage en haut à
  droite (*Réglages de Talia* : Ma façon de parler, Situations, Mes appareils, Diagnostic). La première fois, la carte
  d'installation s'affiche sous la lumière ; *Plus tard* la range dans *Mes appareils*. En bas : *À toi* (demandes et
  questions des agents qui vous attendent, avec leur nombre) et *Objectifs* (*Projets*). L'écran est sombre
  même quand le système est clair ; il n'est clair que si vous choisissez le thème clair. Plus bas, « sous l'orbe »
  veut dire désormais dans les *Réglages de Talia*.
- **Talia** (essai en 1.114.0, écran en 1.115.0 ; Plus → Talia, ou Assistant → Talia dans la barre latérale) : touchez
  l'orbe et parlez. L'orbe a six états : veille, écoute, réflexion, parole, attente de votre réponse (orange : une demande
  vient de vous être relue) et erreur, avec un son court pour l'écoute, la réflexion, l'attente et l'erreur (*Sons* les
  coupe). *Mains libres* (par défaut) : l'enregistrement s'arrête seul après un court silence une fois que vous avez parlé,
  et Talia réécoute quand elle attend votre « oui » ou « non ». Talia répond court et à voix haute, avec la voix de votre
  téléphone ; les détails restent à l'écran, dans une carte. **Stop** la fait taire et jette ce qui s'enregistrait. Ce que
  vous dites part dans la discussion comme parlé : un « oui » n'y valide qu'une demande qu'on vous a relue. *Essai*
  compare deux transcripteurs (celui de l'espace et whisper.cpp ou Gemini), chronométrés, et garde un tableau des mesures
  tant que la page est ouverte ; chacun suit les règles de l'espace (dans un espace Confidentiel, un service qui n'a pas
  le droit d'entendre affiche son refus).
- **« Stop »** (1.116.0) : un « oui » dit à la voix attend 10 secondes avant que rien ne parte, et Talia le dit. Dites
  « stop » (ou « arrête », « annule »), ou touchez **Stop**, dans ce délai : rien ne part, et la discussion le note.
  Après, Talia dit honnêtement que c'est déjà parti : un mail envoyé ne se rattrape pas. Un « oui » par bouton ou tapé
  part tout de suite, comme avant. Un « stop » tapé est un message ordinaire.
- **Au volant** (1.116.0, mode trajet) : dites « je conduis » (ou cochez *Au volant*) : les mains libres restent
  actives, les cartes sont cachées et Talia sait que rien n'est affiché, elle dit donc tout. Dites « je suis arrivé » à
  la fin : Talia vous dit ce qui vous attend.
- **Dans la discussion** (1.117.0) : ce que vous avez dit à la voix (à Talia, ou en note vocale) porte l'étiquette *Dit
  à la voix*, et les réponses de Talia l'étiquette *Répondu à la voix* : seule leur partie avant la ligne « --- » vous a
  été lue. Un message dit à la voix que vous modifiez repart comme tapé.
- **Ce qu'un « oui » parlé valide** (1.118.0) : ce qui peut se défaire (une note, une tâche, un rendez-vous sans invités)
  part après les 10 secondes. Ce qui sort du serveur (un mail, un message, un formulaire web, une invitation, l'action
  d'un connecteur) se confirme d'un toucher : la carte de Talia montre *Valider* et *Refuser* ; au volant, elle attend
  que vous soyez arrêté. Le code, les commandes, les installations et l'argent ne se valident jamais à la voix : ouvrez
  la demande dans l'application. « Non » marche toujours. La demande relue dit quelle réponse elle attend. Réglages →
  Documents → *Règles plus strictes pour un « oui » dit à la voix* rend une action plus stricte (« mail_send = C »),
  jamais plus souple.
- **« Oui, mais … »** (1.118.0) : répondez à une demande relue « oui, mais en français » (ou « plus court »…) : la
  demande est mise de côté, rien ne part, et l'assistant la prépare à nouveau avec votre changement, vous le redit et
  redemande.
- **Les questions de vos agents** (1.119.0) : dites « lis-moi la question » : Talia lit la plus ancienne session d'agent
  qui a besoin de vous comme une carte : le projet, la question, ses options et celle recommandée. Répondez ensuite à
  la voix dans les 90 secondes : « A », « option B », « A, mais … », « vas-y », « non », ou « réponds : … » pour le reste.
  La réponse part à la session comme la vôtre, comme tapée sur le tableau ; la carte de Talia montre aussi un bouton par
  option. Un agent qui demande à lancer un outil sur votre machine peut être refusé à la voix (« non »), jamais
  autorisé : autorisez-le sur le tableau.
- **Les gestes que vous seul faites** (1.129.0) : un push, une fusion, une étiquette, un déploiement, un script sur une
  de vos machines. Une session d'agent ou l'assistant (« rappelle-moi de pousser la branche à 18 h ») le prépare : la
  commande exacte, la machine, le lien du pipeline. Rien ne le lance. Il apparaît sous *Vous seul* sur l'écran de Talia
  et un avis vous prévient quand il est dû ; « qu'est-ce qui m'attend ? » et le point du matin le comptent. Dites
  « lis-moi le geste » pour l'entendre (la commande reste à l'écran, avec un bouton pour la copier), puis « geste fait »
  une fois fait (dans les 30 minutes), ou touchez *Fait*. Depuis 1.137.0, un geste peut être dû sur un événement plutôt
  qu'à une heure : « rappelle-moi de fusionner quand le pipeline est vert » le lie à un veilleur (dans
  Automatisations, voir *Tâches et routines*), et l'avis arrive quand ce veilleur reçoit son événement ; une session d'agent
  écrit `on:<nom du veilleur>` à la place des minutes. Si le veilleur est supprimé, le geste devient dû aussitôt, il
  n'est pas oublié.
- **Cartes** (1.126.2) : quand Talia répond avec des chiffres, l'écran les montre en carte sous la réponse parlée : un
  chiffre avec son évolution, une courbe ou un tableau (la discussion montre les mêmes cartes).
- **L'appli Android** (1.123.0, en construction) : l'écran de Talia dans une appli, avec la voix du téléphone, un
  raccourci *Parler* sur l'écran d'accueil (appui long sur l'icône) et le bouton du casque (depuis 1.299.0, écran éteint aussi). Elle
  demande l'adresse de votre assistant au premier lancement et n'affiche rien d'autre. Une notification permanente
  « Talia · Touchez pour parler » (1.124.0) l'ouvre à l'écoute, même sur l'écran verrouillé. Installez-la depuis l'écran
  de Talia sur votre téléphone (*Installer Talia pour Android*), une fois que le serveur la détient (1.126.1 : le
  propriétaire lance le workflow *android release*, puis `talixio talia-apk`, voir `android/README.md`) ; l'appli propose
  chaque nouvelle version. Avant que la clé de signature existe (1.131.0), le même workflow fait une *version de test*
  (une pré-version sur GitHub, à côté de la vraie appli) : installez-la depuis la page de la version, et désinstallez-la
  avant la suivante. Depuis 1.133.0, plus rien à faire : un serveur installé avec `install.sh` récupère seul chaque
  nouvelle construction sur GitHub (dans le quart d'heure après une nouvelle version, sinon toutes les 6 heures), la
  vérifie et la signe avec sa propre clé, créée une fois et gardée sur le serveur. Vous touchez seulement *Installer
  Talia pour Android* (autorisez une fois l'installation depuis le navigateur) ; les versions suivantes sont signées
  avec la même clé et s'installent par-dessus. Un APK posé à la main avec `talixio talia-apk` est gardé ;
  `TALIXIO_TALIA_BUILD=off` coupe la récupération. Si le dépôt est privé (1.217.0), le serveur a besoin d'un jeton en
  lecture seule : Réglages → *Sauvegardes et mises à jour* → *Jeton GitHub pour l'appli Talia* (voir *Mettre à jour
  Talixio*).
- **Où récupérer Talia** (1.219.0) : ouvrez l'écran de Talia (Plus → Talia ; Réglages → Appareils y mène). Sous
  *Talia sur votre téléphone et votre PC* : **Android** : *Télécharger Talia pour Android* ; sur un ordinateur, scannez
  le QR code avec le téléphone pour ouvrir la même page dessus (connecté), touchez le lien, ouvrez le fichier téléchargé
  et autorisez une fois les installations depuis le navigateur. **PC Windows** : *Télécharger talia-pc.exe*, puis
  *Connecter ce PC* : lancez une fois la commande affichée dans un terminal, dans le dossier de talia-pc.exe (elle marche
  une fois, pendant 2 minutes), puis `talia-pc` pour écouter. Quand l'un des deux n'est pas encore là, l'écran dit
  pourquoi (pas encore récupéré, récupération coupée sur ce serveur, ou l'erreur de la dernière tentative) ;
  `talixio talia-apk fetch` et `talixio talia-pc fetch` les récupèrent tout de suite sur le serveur.
- **Talia sur votre PC** (1.205.0, Windows) : *talia-pc.exe* écoute « Talia » sur le micro du PC, puis envoie ce que
  vous dites ensuite à l'assistant et lit la réponse courte à voix haute (les détails s'affichent dans sa fenêtre). Rien
  ne quitte le PC avant le mot. Téléchargez-le depuis la pré-version *talia-pc* du dépôt de l'assistant
  (github.com/fredolier/talixio-ai-assistant/releases/tag/talia-pc). Pour le connecter : Réglages → Appareils →
  *Connecter un téléphone*, copiez la commande affichée sous le code (`talia-pc pair <adresse> <code>`, valable
  2 minutes) et lancez-la dans un terminal ; le PC apparaît alors parmi vos appareils et peut y être déconnecté. Lancez
  `talia-pc` pour écouter. Options : `--voice fr_FR-siwis-medium` (une voix Piper du serveur ; sinon la voix de
  Windows), `--quick` (réponses rapides), `--space N`, `--say "…"` (un tour à partir d'un texte tapé). Tant que le
  serveur n'a pas de modèle de mot d'éveil, appuyez sur Entrée pour parler.
- **Vérifier Talia** (1.203.0) : quand Talia est lente ou muette, touchez *Vérifier Talia* sous l'orbe (la vérification
  s'affiche aussi d'elle-même quand aucune réponse ne revient). Ligne par ligne : la version, le transcripteur, le modèle
  qui répond à la voix, si le niveau de cet espace permet à ce modèle de répondre (le forfait Max est refusé dans un
  espace Confidentiel, donc rien ne revient), le démarrage d'une réponse (un programme Claude Code par réponse prend
  quelques secondes), le budget et la voix ; une ligne en rouge ou orange dit quoi changer. Sur le serveur,
  `talixio talia-check [espace] [quick]` affiche la même chose. Les temps de chaque tour montrent aussi la transcription
  seule et l'arrivée du premier mot.
- **Réponses rapides** (1.200.0) : sur l'écran de Talia, cochez *Réponses rapides* et ce que vous dites à voix haute
  part vers le modèle rapide (Réglages → Modèle et budget) au lieu du modèle habituel : attente plus courte, réponse moins
  approfondie. Gardé sur chaque appareil. Sous l'orbe, chaque tour affiche quel modèle a répondu.
- **Talia plus claire** (1.167.0) : la voix du téléphone est une voix française de France (celle de Google quand le
  téléphone l'a, plutôt que le moteur du fabricant) ; une longue attente affiche « Je réfléchis encore… » avec ses
  secondes ; quand aucune réponse ne revient, Talia le dit et renvoie au chat ; sous l'orbe, chaque tour affiche le temps
  pour entendre et pour répondre, et la version (à donner quand Talia semble lente).
- **Voix de Talia** (1.166.0) : sur l'écran de Talia, *Voix de Talia* choisit qui lit les réponses : la voix du
  téléphone (par défaut), ou une voix Piper fabriquée sur votre serveur (voix neuronales naturelles, hors ligne : le
  texte est lu sur votre serveur et seul le son revient au téléphone). Le choix n'apparaît que si le serveur a Piper et
  au moins une voix, et il est gardé sur chaque appareil. Sur un serveur Docker, l'administrateur les ajoute
  dans la page d'administration → **Services** → *Voix de Talia*. Sinon, sur le serveur : installez Piper
  (`pip install piper-tts`, ou réglez `TALIXIO_PIPER` sur son programme), puis `talixio talia-voice fetch
  fr_FR-siwis-medium` (une voix de femme ; aussi `fr_FR-tom-medium`, `fr_FR-upmc-medium`… ; les noms sont ceux de
  huggingface.co/rhasspy/piper-voices, chacun vérifié contre le md5 de l'index), ou `talixio talia-voice <dossier> <nom>`
  pour des fichiers que vous avez déjà ; `talixio talia-voice list` les montre. Si la voix du serveur ne répond pas, celle
  du téléphone lit à sa place et Talia le signale une fois.
- **Mot d'éveil « Talia »** (1.164.0, dans l'appli Android) : sur l'écran de Talia, cochez *Mot d'éveil*. Le téléphone
  écoute alors « Talia », même écran éteint et depuis une autre appli, et ouvre Talia en écoute quand il l'entend, comme
  le bouton *Parler*. L'écoute se fait sur le téléphone lui-même (la méthode d'openWakeWord) : rien n'est enregistré ni
  envoyé avant le mot ; la notification « J'écoute « Talia » » et le témoin de micro d'Android le montrent tout du long,
  et *Arrêter l'écoute* dans la notification la coupe. Autorisez *Superposition sur d'autres applis* quand c'est
  demandé, pour que le mot ouvre l'écran directement ; sinon, une notification apparaît et vous la touchez. Le modèle du
  mot est entraîné dans le dépôt à partir de voix de synthèse seulement, publié quand il reconnaît au moins 80 % des
  « Talia » avec au plus un faux réveil par heure de vrai son (conversations, musique, lecteurs français), et servi par votre assistant (`talixio talia-wake fetch` ;
  votre propre modèle avec `talixio talia-wake <dossier> [seuil]`). Pour les téléphones 64 bits (arm64), soit tous les
  Android récents.
- **Plus rapide** (1.131.0) : la phrase est entendue en une seule requête et n'est gardée nulle part, le micro reste ouvert
  entre deux phrases (relâché 20 secondes après que Talia s'est mise en veille, ou quand vous quittez), la fin de votre
  phrase est détectée après 1,1 s de silence, et un court extrait part au transcripteur tel quel. Depuis 1.132.0, Talia
  commence à parler dès la première phrase complète de la réponse, pendant que la suite s'écrit.
- **Une réunion de bout en bout à la voix** (1.207.0) : quand « mode réunion » lance l'enregistreur, Talia vous demande
  de prévenir tout le monde dans la pièce qu'elle est enregistrée ; l'écran de Talia montre ensuite qu'une réunion est
  en cours d'enregistrement. Dites « fin de la réunion » à Talia (revenu sur son écran, ou avec le mot d'éveil sur le
  téléphone) : l'enregistrement s'arrête et est résumé comme avec *Résumer la réunion*. Le résumé propose ensuite vos
  actions comme tâches et les réunions ou échéances convenues comme entrées d'agenda (invités seulement quand vous les
  nommez). Sur le PC (*talia-pc*), « Talia, silence » arrête l'écoute jusqu'à ce que vous appuyiez sur Entrée, et une
  demande qui sort du serveur attend un toucher sur votre téléphone ou dans l'app.
- **À la voix** (1.122.0) : dites « mode réunion » (« enregistre la réunion ») à Talia : l'enregistreur de réunion de la
  discussion démarre, visible là ; touchez *Résumer la réunion* à la fin. Demandez à voix haute un rapport (« fais-moi un
  rapport sur … ») ou une appli : il est fait, Talia dit en une phrase ce qu'il dit et où il est, le lien reste à l'écran.
- **Réunion** : micro → *Résumer la réunion* (gardez la page ouverte et le téléphone allumé), ou
  téléversez un enregistrement (tout audio de plus de 3 minutes compte comme une réunion).
  Vous recevez un résumé, les décisions, les actions (qui/quoi/quand) et les questions ouvertes,
  avec la proposition de créer les rappels et les tâches.
- Les transcriptions et résumés sont cherchables ensuite. Le compte rendu est aussi enregistré comme note, à côté de l'enregistrement.
- Telegram limite les fichiers à 20 Mo : téléversez les longs enregistrements dans l'app web.

## Longues réunions, et quand l'enregistrement est interrompu
- **Sauvegardé au fur et à mesure** : pendant l'enregistrement, l'app envoie l'audio au serveur toutes les 5 secondes (la barre
  indique *sauvegardé au fur et à mesure*). Si l'onglet se ferme, si la batterie lâche ou si la connexion tombe, vous perdez au
  plus les dernières secondes.
- **Interrompu ?** À la prochaine ouverture de l'app, une barre au-dessus de la zone de saisie indique *Un enregistrement
  interrompu a été sauvegardé*, avec sa durée : **Résumer la réunion**, **Envoyer en message vocal** ou **Supprimer**. Il est
  gardé 7 jours.
- **Connexion perdue pendant l'enregistrement** : la barre le signale et l'enregistrement est conservé sur votre appareil ;
  gardez la page ouverte, il rattrape son retard quand la connexion revient. Si elle ne revient pas, l'enregistrement entier est
  envoyé quand vous l'arrêtez.
- **Pas de limite de durée en pratique** : les longs enregistrements sont transcrits par morceaux (40 minutes avec Gemini,
  20 minutes avec OpenAI et les fournisseurs européens), puis réunis, les horodatages se suivant. Les noms des intervenants sont
  devinés dans chaque morceau : dans une longue réunion aux voix non nommées, « Intervenant 1 » d'un morceau peut être
  « Intervenant 2 » dans le suivant.
- Une transcription très longue (au-delà d'environ 5 heures de parole) est résumée à partir de sa première partie ; la
  transcription entière reste enregistrée et cherchable, et le résumé indique où elle a été coupée.

## Pourquoi une transcription séparée ?
Claude ne prend pas l'audio en entrée : la transcription est une étape à part.

## Les choix de transcription (Réglages → Modèle et budget → Modèles → carte *Voix*)
Choisissez le modèle avec le bouton **V** d'une ligne du tableau : Whisper ou Voxtral chez un fournisseur européen, OpenAI, Gemini, ou
**Whisper (local)** sur ce serveur. La carte *Voix* contient aussi les réglages des réunions : le niveau des résumés et la durée
à partir de laquelle un enregistrement est une réunion. Les possibilités :
- **Gemini** : environ 0,15 $ par heure d'enregistrement, avec les noms des intervenants. Avec une
  clé gratuite, Google peut utiliser les données pour entraîner ses modèles ; avec la facturation
  activée, non. Indiquez-le dans Réglages (« Ma clé Gemini est sur une offre payante »).
- **OpenAI** : gpt-4o-transcribe.
- **Local (whisper.cpp)** : l'audio ne quitte pas le serveur, c'est gratuit, mais plus lent (environ la
  moitié de la durée de l'enregistrement sur 4 cœurs) et sans noms d'intervenants.
- **Fournisseurs européens** (OVHcloud, Scaleway, Infomaniak : Whisper ; Mistral : Voxtral) : l'audio reste en Europe.
- **Quand le transcripteur est saturé** (1.130.1 : trop de demandes, erreur du serveur, injoignable) : le transcripteur
  suivant configuré prend l'enregistrement (un compte d'IA européen comme Mistral, puis whisper.cpp sur ce serveur, puis
  Gemini ou OpenAI, chacun selon les règles de l'espace) ; s'il n'y en a pas, il est redemandé une fois, puis vous lisez
  pourquoi, en clair. OVHcloud marche sans clé, avec des limites très basses : ajoutez sa clé (Comptes d'IA) ou un
  second transcripteur.
- **Aucun modèle choisi** : automatique. Le fournisseur européen d'abord, s'il est votre fournisseur principal ou si le
  **Verrou Europe (RGPD)** est activé (verrou activé sans fournisseur européen prêt : seulement en local) ; sinon Gemini si
  une clé est renseignée ; puis OpenAI s'il est votre fournisseur ; puis local si whisper.cpp est installé ; sinon pas de
  transcription.
- Dans un espace **Confidentiel**, la transcription se fait toujours en local.

## Quel modèle Gemini ? (Réglages → Modèle et budget → Modèles → bouton **V**)
Le modèle est la ligne choisie avec le bouton **V** ; sans choix, il est automatique, et c'est le bon réglage dans la plupart des cas.

**Gemini** (le nom commence par `gemini`) :

| Modèle | Pour quoi |
|---|---|
| `gemini-2.5-flash` | Le choix par défaut. Bonne qualité, noms des intervenants, peu cher. |
| `gemini-2.5-flash-lite` | Le moins cher. Suffit pour les notes vocales ; un peu moins fiable sur les longues réunions à plusieurs voix. |
| `gemini-2.5-pro` | Plus cher et plus lent, rarement meilleur pour une transcription. |
| `gemini-3-flash-preview`, … | Les modèles plus récents de votre clé marchent aussi (la liste est dans Réglages → Modèle et budget). |

Avec Gemini mais sans modèle Gemini choisi : le modèle « standard » de Gemini si Gemini est votre fournisseur, sinon `gemini-2.5-flash`.

**Local (whisper.cpp)** : le nom d'un fichier `ggml-<nom>.bin` dans `/opt/whisper.cpp/models`, ou son chemin.

| Modèle | Taille | Qualité en français | Vitesse |
|---|---|---|---|
| `large-v3-turbo-q5_0` | 0,55 Go | Très bonne | Le choix par défaut, le meilleur compromis |
| `large-v3-turbo` | 1,6 Go | Très bonne | Comme ci-dessus, plus de mémoire |
| `large-v3` | 3,1 Go | La meilleure | Environ 4 fois plus lent que turbo |
| `medium` (`medium-q5_0` : 0,5 Go) | 1,5 Go | Bonne | Plus lent que turbo |
| `small` (`small-q5_1` : 0,2 Go) | 0,5 Go | Correcte (noms propres et chiffres moins sûrs) | Rapide |
| `base`, `tiny` | 0,15 / 0,08 Go | Faible en français | Très rapide |

Le modèle doit être téléchargé sur le serveur : `sudo ./install.sh --with-whisper` (variable
`WHISPER_MODEL=small` pour en choisir un autre), ou sous Docker
`install-stack.sh --whisper-model small`. Les fichiers viennent de
huggingface.co/ggerganov/whisper.cpp. Prévoyez environ deux fois la taille du modèle en mémoire.
