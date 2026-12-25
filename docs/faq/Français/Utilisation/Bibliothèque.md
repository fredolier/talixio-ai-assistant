# La bibliothèque (vos documents)

## La page en un coup d'œil
- **Une seule ligne en haut** : le chemin du dossier ouvert (chaque partie se clique), la recherche, **⋮** (ce que
  l'on peut faire de ce dossier, et le tri de la liste) et **＋ Nouveau** (téléverser, nouvelle note, nouveau dossier).
  Sur téléphone, la recherche est une loupe qui s'ouvre sur la ligne ; la liste commence juste dessous.
- **La liste est un tableau** : *Nom*, *Type*, *Taille*, *Modifié*, *Par* (qui a modifié le fichier en dernier : vous,
  l'assistant, une routine…). **Cliquez sur le titre d'une colonne pour trier**, encore pour inverser ; le choix est
  retenu sur cet appareil. Les dossiers restent en haut. Sur téléphone, le tri est dans **⋮ → Trier par**.
- **Sélectionner plusieurs fichiers** : cochez les cases (celle de l'en-tête les coche tous), **Maj-clic** sur un
  second fichier pour sélectionner la plage, **Ctrl/Cmd-clic** pour en ajouter un, ou, sur téléphone, touchez l'icône
  d'un fichier. La ligne du haut devient la barre de sélection : **Déplacer vers…**, **Télécharger le zip**,
  **Supprimer** (redemande une fois). Échap ou ✕ efface la sélection. Glisser l'un des fichiers sélectionnés vers un
  dossier les déplace tous.
- **Dossiers dans une sélection** : cochez la case d'un dossier (ou Ctrl/Cmd-clic) : la barre propose **Télécharger en zip**
  et **Déplacer vers…** pour les dossiers et leur contenu. Pour supprimer un dossier, utilisez son propre menu ⋮.
- **Tout ce qui est dessous** (Affichage → Afficher) : liste tous les fichiers sous le dossier courant, avec leur dossier sous le nom.
- **Favoris et fichiers récents** (en haut de l'arbre) : *Épingler dans l'arbre* dans le menu ⋮ d'un dossier, ou
  *Ajouter aux favoris* dans le menu ⋯ d'un fichier, l'y place ; ✕ le retire. En dessous, les cinq derniers fichiers
  ouverts. Depuis la 1.93.0, les deux listes sont gardées sur le serveur : elles vous suivent d'un appareil à l'autre.
  La date **Modifié** d'un dossier est celle de son fichier le plus récent.
- **Volet d'aperçu** (bouton à côté des icônes d'affichage, sur ordinateur) : un clic sur un fichier montre sa vignette,
  ses détails et un extrait du texte à droite au lieu de l'ouvrir ; un double clic (ou Entrée) l'ouvre. Ouvrir, Plein écran
  et Télécharger sont dans le volet.
- **Les aperçus ne chargent rien de l'extérieur** (depuis la 1.35.35) : une page web enregistrée ou un e-mail affiché dans la
  bibliothèque s'affiche sans ses images et styles hébergés ailleurs, pour que l'ouvrir n'apprenne pas à l'expéditeur que vous l'avez lu.
- **Le menu ⋯ d'un fichier** (ou un clic droit) : *Ouvrir*, *Modifier*, *Plein écran*, *Ouvrir dans un nouvel
  onglet* (le navigateur affiche le fichier seul), *Versions* (le fichier s'ouvre avec ses contenus précédents
  dépliés), *Ajouter aux favoris*, *Renommer*, *Déplacer vers…*, *Dupliquer* (une copie à côté, sous un nom libre),
  *Télécharger*, *Partager…*, *Supprimer*.
- **Naviguer comme dans un explorateur** : à gauche du chemin, **Arborescence** affiche ou masque l'arbre (masqué par défaut
  sur une fenêtre étroite), **Retour** et **Dossier parent**. Le **clic droit** sur un fichier, un dossier ou la zone vide
  donne les mêmes actions que ⋮. Touches : **Ctrl/Cmd+A** tout sélectionner, **Suppr**, **F2** renommer, **flèches** se
  déplacer, **Entrée** ouvrir, **Alt+←** retour, **Alt+↑** ou **Retour arrière** dossier parent.
- **Détails / Liste compacte / Tuiles** (les trois icônes à côté d'Affichage) : le tableau, une ligne fine par fichier,
  ou une grille avec vignettes. Le reste (sélection, tris, filtres) fonctionne pareil ; le choix est mémorisé.
- **Affichage** (à côté de ⋮) : trier, **regrouper** (par type ou par date) et **filtrer** par type, date ou état (partagé
  par lien, illisible ou en cours de lecture, avec un rangement suggéré). La liste suit à chaque clic ; un filtre actif
  s'affiche en pastille sur la barre (✕ pour le retirer), un filtre appartient au dossier où on l'a posé, et le
  regroupement est retenu.
- En bas : le nombre de dossiers et de fichiers affichés et leur taille, et l'état de l'indexation.

## Fichiers ouverts : onglets et plein écran
Depuis la 1.92.0, chaque fichier ouvert a son **onglet** au-dessus de la liste, à côté d'un onglet **Bibliothèque**.
Cliquez un onglet pour revenir à ce fichier, ✕ pour le fermer. Un fichier en cours de modification garde ses
changements quand vous changez d'onglet (un point le signale) ; le fermer demande un second clic, pour ne rien perdre
par erreur. Les modifications non enregistrées restent dans cette fenêtre du navigateur : rien n'est envoyé avant
l'enregistrement (une page Markdown s'enregistre seule pendant que vous tapez, voir *Notes* plus bas). La liste des onglets ouverts (pas leur contenu) est retenue sur cet appareil.

Le bouton **Plein écran** (en haut à droite d'un fichier ouvert), ou la touche **F**, donne toute la fenêtre au
fichier, quel que soit son type. Depuis la 1.106.0, le document a l'écran : les boutons d'action, le chemin,
*Données masquées* et les versions attendent hors du plein écran, et une seule fine barre reste en haut avec le nom
du fichier, l'assistant, **Quitter le plein écran** et le bouton de fermeture. Sur ordinateur, les onglets restent
au-dessus, un fichier Markdown affiche son **plan** à gauche (un clic sur un titre y mène) et une fine barre en bas
indique le type, le nombre de mots et le niveau de confidentialité ; sur téléphone, les onglets et cette barre du bas
disparaissent aussi. **Ctrl/Cmd+S** enregistre, **Échap** quitte le plein écran. Dans la bibliothèque, F ouvre le
fichier sélectionné en plein écran.

Un fichier Word, Excel ou PowerPoint en cours de modification avec Collabora (1.103.0) a tout l'écran en plein écran :
les onglets et les barres de la bibliothèque laissent la place à celles de l'éditeur, et seule une fine barre reste en
haut avec **Quitter le plein écran**. Échap n'en sort pas, car l'éditeur garde le clavier : utilisez ce bouton.

## Ouvrir un fichier par son nom : Ctrl+P
**Ctrl+P** (Cmd+P sur Mac), n'importe où dans l'application, ouvre une recherche par-dessus la page. Vos fichiers
récents viennent en premier ; tapez quelques lettres d'un nom et les fichiers dont le nom correspond s'affichent,
puis ceux qui contiennent les mots ; **Entrée** ouvre celui qui est en surbrillance, dans un onglet. La dernière
ligne, *Nouveau fichier « … »*, crée un fichier du nom tapé.

## Nouveau fichier
*＋ Nouveau → Nouveau fichier…* (ou *Nouveau fichier ici* dans le menu d'un dossier, ou *Nouveau fichier…* dans la
palette) demande un **type**, un **nom** et un **dossier** : une **note** (Markdown), un **tableau** (CSV, ouvert en
tableau), un **texte**, ou une note **rédigée par l'assistant** (dites ce qu'elle doit contenir ; la demande part à
l'assistant dans la conversation de l'espace où vous êtes, et la note est faite de sa réponse, que vous relisez et
modifiez). Le fichier s'ouvre en plein écran, prêt à écrire. *Nouvelle note* reste là pour une note rapide.
Quand Collabora Online est configuré, les types proposent aussi un **document Word**, un **classeur Excel** et une
**présentation PowerPoint** vierges : ils s'ouvrent dans l'éditeur de documents (voir plus bas). Un nom déjà pris en
reçoit un libre.

## Filtrer un tableau
La case au-dessus d'un tableau (un fichier CSV) garde les lignes qui ont tous les mots tapés. Elle peut aussi interroger une colonne :
- `ville:paris` : le mot est dans cette colonne ; `ville=paris` : c'est toute la cellule ; `ville!=paris` : ce ne l'est pas ; `ville:` seul : la cellule est vide.
- `montant>100`, `montant<=80`, `date>=2027-01-31` (ou `31/01/2027`) : les nombres et les dates sont comparés.
- `ville=paris|lyon` : l'un ou l'autre ; `-lyon` : les lignes sans ce mot ; `"rue haute"` : les mots ensemble.
- Une colonne se nomme par son en-tête, entre guillemets s'il a des espaces (`"date de vente":2027`), ou par sa lettre (`B>100`).

## L'assistant à côté d'un fichier
Le bouton **✦** en haut d'un fichier ouvert affiche l'assistant à sa droite. Posez une question sur le fichier
(« résume-le », « que dit-il de l'échéance ? », « écris un paragraphe sur le budget ») : il lit le fichier tel
qu'enregistré en dernier et répond sous votre question. **Copier** met la réponse dans le presse-papiers ;
**Insérer à la fin** l'ajoute à la fin d'une note ou d'un texte modifiable (pas d'un tableau) : le fichier a alors
des modifications non enregistrées, que vous relisez avant d'enregistrer, ou non (une page Markdown s'enregistre
seule : Ctrl+Z annule). Chaque fichier garde ses propres
questions tant que la page est ouverte ; questions et réponses sont aussi gardées dans la conversation de l'espace
où vous êtes, comme tout message.

Quand l'assistant a besoin de votre validation pour agir (lancer une commande, enregistrer un fichier…), la demande
s'affiche **dans le panneau**, sous sa réponse, avec **Valider** et **Refuser** : vous restez sur le fichier (1.105.0).
Elle est aussi dans le chat et dans *À traiter* ; décider à un endroit suffit.

Sur un fichier Word, Excel ou PowerPoint, demandez-lui de remplir ou de modifier le fichier (« crée le tableau
d'amortissement dans ce classeur ») : il écrit **une nouvelle version du même fichier** plutôt qu'un nouveau fichier
(le contenu précédent reste dans *Versions*), et le lecteur affiche la nouvelle version dès qu'elle est enregistrée.
Depuis la 1.106.1, c'est vrai aussi quand sa commande attend votre approbation : une fois approuvée, la commande
s'exécute et le fichier modifié est enregistré comme nouvelle version (avant, la modification restait dans le bac à
sable de l'assistant). Enregistrez ce que vous avez tapé dans l'éditeur avant de demander : la nouvelle version
remplace ce qui est ouvert.

### Laisser l'assistant modifier le fichier
Dans une note, un texte ou un tableau modifiable, écrivez ce qu'il faut changer (« raccourcis l'introduction », « mets
les dates au format 12/03/2027 », « ajoute une colonne pour le prix ») et appuyez sur **Modifier** (ou Ctrl+Entrée)
plutôt que sur **Demander**. L'assistant lit le fichier tel qu'il est dans l'éditeur, modifications non enregistrées
comprises, et le rend modifié. Ses modifications sont listées une à une, avec la ligne où elles commencent : les lignes
retirées en rouge, les lignes ajoutées en vert, les mots qui diffèrent marqués. **Acceptez** ou **refusez** chacune,
puis **Appliquer les modifications acceptées** ; **Tout accepter** les applique toutes d'un coup et **Tout refuser**
écarte la proposition. Les modifications acceptées vont dans l'éditeur : rien n'est enregistré avant **Enregistrer**,
qui garde la version précédente dans l'historique du fichier, comme d'habitude (une page Markdown les enregistre seule). Si vous avez tapé dans le fichier après
avoir demandé, la proposition n'est pas appliquée : redemandez. Une modification n'est pas gardée dans la conversation.
Elle suit les mêmes règles que toute question à l'assistant : le modèle de l'espace, le budget, le masquage des données
personnelles et le niveau du dossier du fichier (un fichier du dossier d'un espace Secret, ouvert depuis Général, ne
part que vers un modèle que Secret autorise).

Une page Markdown affiche ces modifications dans son texte, pas dans la liste : voir *Notes* plus bas.

## Le même fichier dans plusieurs fenêtres ou appareils
Vous pouvez ouvrir un fichier dans plusieurs fenêtres ou sur plusieurs appareils (votre ordinateur et votre téléphone,
deux onglets) en même temps. Sous le nom du fichier, le lecteur indique alors où il est aussi ouvert (« Ouvert aussi
sur Firefox sur Linux »), et si vous êtes en train de le modifier là-bas (« en cours de modification »). Il indique
aussi quand le fichier a été **modifié ailleurs** depuis son ouverture : enregistré depuis une autre fenêtre, modifié
par l'assistant, dans l'éditeur de documents ou par un partage. Si vous ne l'avez pas modifié vous-même, **Recharger**
montre la nouvelle version.

Une nouvelle version écrite par **l'assistant** (une commande que vous avez approuvée, à côté du fichier ou dans la
discussion) s'affiche **d'elle-même** dans le fichier ouvert, en une vingtaine de secondes au plus, y compris sur
l'onglet **Modifier**, dans l'éditeur de texte et dans l'éditeur Word, Excel ou PowerPoint, avec le mot « L'assistant a
enregistré une nouvelle version de ce fichier ». Si vous avez tapé quelque chose sans l'enregistrer, elle attend : le
lecteur le dit, et **Recharger** montre la version de l'assistant (ce que vous avez tapé depuis votre dernier
enregistrement est alors perdu) ; dans l'éditeur de texte, **Enregistrer** fusionne les deux comme ci-dessous.

Une **page Markdown** n'a pas besoin de tout cela : le texte enregistré ailleurs arrive tout seul, et ce que les deux côtés
ont changé est fusionné ; une question n'est posée que si les deux ont changé les mêmes lignes.

Dans les autres fichiers, si vous avez des modifications non enregistrées, rien n'est perdu : quand vous appuyez sur **Enregistrer**, votre
version et l'autre sont **fusionnées**. Les modifications faites à des endroits différents sont toutes gardées et
mises dans l'éditeur, pour que vous vérifiiez avant d'enregistrer à nouveau. Là où les deux ont changé les mêmes
lignes, vous choisissez quelle version l'emporte (**Garder ma version** ou **Garder l'autre version**) ; tout le reste
des deux est gardé. **Annuler** laisse votre texte tel quel, non enregistré. Cela vaut pour les notes, les textes et
les tableaux ; les fichiers Word, Excel et PowerPoint se partagent en direct dans l'éditeur de documents (plus bas).

## Les fichiers PDF : lire, annoter, commenter
Un PDF s'ouvre dans un lecteur, dans son onglet (ou en plein écran). La barre au-dessus des pages propose :
- le bouton des **miniatures** (les pages à gauche ; un clic pour y aller), le numéro de page (tapez-en un pour y
  sauter) et le **zoom** (−, le pourcentage pour revenir à la largeur, +) ;
- **Rechercher dans le document** : les mots sont marqués dans les pages ; Entrée ou les flèches passent au résultat
  suivant ou précédent, Maj+Entrée revient en arrière ;
- les outils pour annoter : **Sélectionner du texte**, **Surligner**, **Note** et **Dessiner**, et la couleur (jaune,
  vert, bleu, rose, rouge) ;
- le bouton des **commentaires**, avec leur nombre, qui ouvre à droite la liste des annotations, page par page.

Pour **surligner**, sélectionnez du texte (avec l'outil Surligner, ou avec Sélectionner du texte puis *Surligner* ou
*Commenter* dans le petit menu qui apparaît). Une **note** est une punaise : cliquez où elle va et écrivez-la.
**Dessinez** à la souris, au stylet ou au doigt ; chaque trait est gardé quand vous levez le doigt. Un clic sur une
annotation ouvre son **fil** : commentez et répondez (Ctrl+Entrée envoie), changez sa couleur, **Résolvez**-la (les
annotations résolues sont cachées de la liste, sauf si vous cochez *Afficher les résolus*), ou supprimez-la. Le
crayon à côté d'un commentaire le modifie (**Enregistrer**, ou Ctrl+Entrée ; Échap annule) ; il est alors marqué
*modifié*. Dans le panneau **Commentaires**, la corbeille à côté de chaque annotation (visible quand le pointeur la
survole, toujours sur un écran tactile) la supprime avec ses commentaires, après un second clic.

Un texte surligné en caractères étranges (`W□DORUV…`) vient en général du PDF lui-même : sa police n'a pas de table entre ses
glyphes et les lettres, le texte qu'elle donne n'est donc pas lisible, et **Rechercher** ne le trouve pas non plus. Le
surlignage et ses commentaires fonctionnent quand même.

Les annotations sont gardées **à côté du fichier, pas dedans** : le PDF n'est pas modifié, et le télécharger donne
l'original. Elles appartiennent à cette version précise du fichier : quand une nouvelle version arrive, la liste dit
combien d'annotations restent sur une version plus ancienne. Quelqu'un dont le niveau permet seulement de lire le
fichier voit les annotations sans pouvoir les changer. Le lecteur n'est chargé qu'à l'ouverture d'un PDF ; s'il ne peut
pas démarrer, les images des pages s'affichent comme avant.

### Organiser les pages d'un PDF
**Pages**, dans la barre du lecteur, montre une carte par page. Sur chaque carte : **Tourner à gauche** et **Tourner à
droite**, **Avancer** et **Reculer** (ou faites glisser la carte à sa place), et **Retirer cette page**. **Ajouter un PDF
de la bibliothèque** (tapez une partie de son nom) ou **Depuis cet ordinateur** ajoute les pages d'un autre PDF à la
fin. Rien ne change avant de cliquer sur **Enregistrer comme nouvelle version** : le fichier reçoit alors le nouveau
contenu, et l'ancien reste dans ses **versions** (restaurez-le là si besoin). Le nouveau contenu est relu et indexé à
nouveau : la recherche et l'assistant voient les nouvelles pages.

Les annotations suivent leurs pages : une page déplacée ou tournée les garde (tournées avec elle), celles d'une page
retirée restent sur l'ancienne version. Cochez **Inscrire les annotations dans les pages** pour les dessiner plutôt dans
le PDF (surlignages, dessins, notes, chaque fil gardé comme une note du PDF que tout lecteur PDF affiche) : elles ne
sont alors plus gardées à côté du fichier, et l'ancienne version les garde. Les annotations résolues ne sont pas
inscrites. Les pages ajoutées depuis un autre PDF n'apportent pas ses annotations. Un PDF protégé (chiffré) ne peut pas
être modifié ainsi. Pages n'apparaît que pour quelqu'un dont le niveau permet de modifier le fichier.

## Word, Excel et PowerPoint dans l'application (Collabora Online)
Quand votre serveur a **Collabora Online** (sur un serveur Docker, activé dans la page d'administration → **Services** ; ou
indiquez son adresse dans **Réglages → Documents → Adresse de Collabora Online**), un fichier Word, Excel, PowerPoint ou
OpenDocument s'ouvre sur un onglet **Modifier** : l'éditeur de documents, dans le lecteur, avec ses propres menus. Ses
modifications sont enregistrées par l'éditeur lui-même (et à sa fermeture) ; chaque enregistrement est une **nouvelle
version** du fichier, l'ancienne restant dans ses **versions**, et le nouveau contenu est relu et indexé à nouveau pour
que la recherche et l'assistant le voient. **Plein écran** lui donne toute la fenêtre. Les autres onglets
(**Afficher**, **Pages**, **Texte seulement**) restent comme avant.

Dans un dossier que vous pouvez seulement lire, l'onglet s'appelle **Document** et le fichier s'ouvre en lecture seule.
Si l'éditeur ne peut pas ouvrir le fichier, l'onglet dit pourquoi, avec **Afficher l'aperçu** pour voir l'aperçu
habituel en lecture seule.

Collabora lit chaque fichier que vous y ouvrez : un Collabora sur votre serveur (celui de Docker) garde le fichier
chez vous ; pour en installer un, voir *Administration / Modifier des documents avec Collabora*. Un Collabora à une
autre adresse est une **requête sortante** : le niveau décide (un espace confidentiel ou secret la refuse, de même
qu'un fichier du dossier d'un tel espace ouvert depuis un autre espace ; le verrou Europe s'applique), et elle est
inscrite au journal des requêtes sortantes. L'éditeur reçoit une clé valable pour ce seul fichier pendant quatre heures, jamais votre mot de passe.

Ouvert dans plusieurs fenêtres ou appareils à la fois, le document se modifie à plusieurs, en direct : chaque fenêtre
apparaît dans l'éditeur sous votre nom et son appareil (« Vous (Firefox sur Linux) »).

## Ajouter des documents
- **＋ Nouveau → Téléverser** ou glisser-déposer dans la page Bibliothèque, dans le dossier ouvert.
- Les pièces jointes de la conversation, de Telegram ou de Signal arrivent dans `/Inbox` ;
  les enregistrements dans `/Meetings`.
- Sur Android : **Partager → Talixio** depuis n'importe quelle app. L'app demande alors *« 2 fichiers partagés : les
  ajouter ? »* avec leurs noms : rien n'arrive dans `/Inbox` ni dans votre message avant d'appuyer sur **Ajouter**.
  Un partage envoyé par un autre site web est refusé.

## Ranger
- L'app propose un dossier et un nom clair pour chaque nouveau document de `/Inbox`
  (« scan_0012.pdf → /Admin/Factures/Facture EDF 2026-10.pdf ») : *Ranger*, *Modifier…* ou *Tout ranger*.
  Elle apprend de vos rangements. Réglages → *Bibliothèque et mémoire* → *Documents* → *Rangement des nouveaux documents* : proposer, ranger
  les évidents, ou désactivé.
- Dossiers : créer (＋ Nouveau), renommer, déplacer, supprimer (à la corbeille ; ⋮ en haut, ou le ⋯ sur la ligne du dossier) ; un dossier se télécharge en ZIP.
- L'arborescence se **plie et se déplie** (la flèche devant chaque dossier ; le bouton en haut replie tout).
  Le chemin du dossier ouvert reste déplié, et l'état est retenu sur cet appareil. En glissant un fichier,
  un dossier replié s'ouvre si l'on reste dessus un instant.

## Retrouver
- Tout est lu et indexé en arrière-plan : PDF (y compris scannés), Word/Excel/PowerPoint, e-mails,
  texte, audio (transcrit), photos (décrites, texte lu).
- Cherchez dans la page, ou demandez à l'assistant : « d'après mes documents dans /Clients/Alice, … ».
- **« Où est… ? »** : la recherche de la page montre d'abord les dossiers et fichiers dont le **nom** correspond
  (sans tenir compte des accents ni des majuscules ; un clic sur un dossier l'ouvre), puis ceux dont le contenu
  correspond. Dans la discussion, « où est le contrat Dupont ? » donne le chemin et le lien.
- Un lien dans une réponse ouvre toujours un document qui existe : quand un modèle se trompe de numéro, le lien est
  corrigé vers le document qu'il vient d'enregistrer ; quand il annonce un enregistrement qui n'a pas eu lieu, un modèle
  plus fort est chargé de l'enregistrer. Si le document manque encore, son nom s'affiche en gras avec
  *(absent de la bibliothèque)* au lieu d'un lien (depuis 1.63.0).
- La recherche se fait en deux temps : les documents qui contiennent **les mots** s'affichent tout de suite,
  puis la recherche **par le sens** (modèle local) complète la liste quelques secondes plus tard. Un spinner
  l'indique ; *Annuler* (ou Échap) l'arrête en gardant ce qui est déjà trouvé. Changer de dossier ou lancer
  une autre recherche arrête la précédente ; *Fermer la recherche* revient au dossier.
  Il cite le document et la page ; un clic l'ouvre à cette page.
- *Demander à propos de ce dossier* (dans le menu ⋮ en haut) lance une question sur ses documents.


**Recherche par nom avec une expression régulière** : cochez *Regex* à côté de la recherche pour filtrer les noms de fichiers et de dossiers avec un motif (par ex. `facture 2026-0\d`, `\.pdf$`). Dans les résultats, cochez plusieurs fichiers pour les **déplacer**, les **télécharger en zip** ou les **supprimer** d'un coup.
## Un nom par dossier, les versions
- Un nom n'est utilisé qu'une fois par dossier (majuscules comprises). Envoyer un fichier sous un nom déjà présent,
  l'assistant qui enregistre de nouveau une note, ou un enregistrement depuis le lecteur réseau **remplace** ce fichier :
  même fichier, mêmes liens et partages, avec le nouveau contenu.
- L'ancien contenu est gardé comme **version** : la section *Versions* du fichier ouvert les liste (date, taille),
  avec *Télécharger* et *Restaurer* (le contenu actuel devient à son tour une version). Les versions sont gardées
  **30 jours**, 20 au plus par fichier. L'assistant peut aussi les lister et les restaurer (« remets la version d'hier du plan »).
- *Renommer* ou *Déplacer* vers un nom déjà pris demande : **Remplacer** (ce fichier prend ce contenu, l'ancien devient
  une version) ou **Garder les deux** (celui-ci s'appelle « nom (2) »).
- Les pièces jointes du chat gardent les deux (« image.png », « image (2).png »).
- Les fichiers qui portaient le même nom dans un dossier avant la version 0.28.29 ont été fusionnés une fois :
  le plus récent est gardé, les autres sont ses versions.

## Modifications récentes
- *Modifications récentes* (l'horloge dans la barre de la Bibliothèque, ou la première ligne de l'arbre des dossiers) liste les fichiers créés ou modifiés dans la dernière heure,
  aujourd'hui, sur 2 jours ou 7 jours : dossier, ce qui s'est passé (créé, modifié, déplacé, renommé, restauré),
  par qui (**vous**, **l'assistant**, **une routine**, **le lecteur réseau**) et quand. Un point signale un fichier
  modifié par un autre que vous et pas ouvert depuis ; *Tout marquer comme vu* les efface. Cliquez pour l'ouvrir.
  Le nombre sur l'horloge compte ceux des 7 derniers jours.
- **Notifications** : une notification groupée dans l'app, au plus toutes les heures (ou une fois par jour, ou
  jamais : le menu en bas), pour les fichiers modifiés *par d'autres* — jamais pour vos propres modifications.
  *Acquitter* efface le point d'un fichier ; *Ne plus notifier* exclut un dossier des notifications (*Notifier à nouveau* l'y remet).
- Le **briefing du matin** a une ligne du type « Depuis hier : 3 nouveaux fichiers et 2 modifiés ».
- Demandez à l'assistant : « qu'est-ce qui a changé dans ma bibliothèque aujourd'hui ? ».
- Les fichiers d'un espace Secret n'apparaissent que dans cet espace. Les modifications antérieures à cette
  fonction n'affichent que la date de création.

## Supprimer, la corbeille
- *Supprimer* (sur un fichier ouvert, ou sur un dossier avec ses fichiers) met à la **corbeille**, pas
  à la poubelle définitive. Ce qui y est sort des recherches, de l'assistant et des liens de partage.
- La **Corbeille** est en bas de l'arborescence (sur téléphone : ⋮ → *Corbeille*).
  Elle montre d'où vient chaque fichier, quand il a été supprimé et combien de jours il reste.
- *Restaurer* le remet à sa place (le dossier est recréé s'il le faut). Un dossier supprimé revient
  d'un bloc, avec ses fichiers rangés dans leurs sous-dossiers. Rien n'est relu ni retranscrit : il redevient cherchable aussitôt.
- Au bout de **30 jours**, un fichier est effacé pour de bon. *Vider la corbeille* le fait tout de suite
  (deux clics). Un fichier effacé ne se retrouve plus que dans une sauvegarde de la nuit (7 gardées).
- L'assistant voit la corbeille et peut restaurer : « retrouve le devis que j'ai supprimé hier ».
- Les fichiers supprimés avant la version 0.19.0 n'y sont pas : ils étaient effacés tout de suite.

## Notes
*＋ Nouveau → Nouvelle note* crée une note Markdown modifiable. L'assistant peut aussi en enregistrer (`kb_save_note`).

Un fichier Markdown s'ouvre comme une page, que l'on lit et que l'on écrit au même endroit : cliquez dans le texte et
tapez. La barre au-dessus de la page annule et rétablit, choisit le style (paragraphe,
titres), met en gras, en italique, souligne, barre, surligne et met en code, et fait les listes, les cases à cocher,
les liens et les tableaux ; **Insérer** ajoute une citation, un encadré, un bloc de code ou un séparateur. Sur un
ordinateur, une sélection affiche aussi sa petite barre.

- **Sur une ligne vide**, tapez `/` pour choisir un titre, une liste, un tableau, un encadré…
- **Dans un tableau**, une barre au-dessus ajoute une ligne ou une colonne et aligne la colonne ; son **⋯** les
  déplace ou les supprime.
- **Un encadré** est un texte dans un cadre ; cliquez sur son titre pour choisir son type : Note, Astuce, Important,
  Attention ou Danger.
- **Un lien** : sélectionnez les mots, puis Ctrl+K. Quand le curseur est dans un lien, une petite barre montre son
  adresse, pour l'ouvrir, la modifier ou retirer le lien. Ctrl+clic l'ouvre aussi.
- **Une image** : son bouton la prend sur cet appareil ou dans la bibliothèque ; vous pouvez aussi la coller, ou la
  déposer à l'endroit voulu. Elle est gardée à côté de la page, dans un dossier *Images*. Cliquez dessus pour la
  décrire, l'ouvrir ou la retirer.
- **Raccourcis** : Ctrl+B (gras), Ctrl+I (italique), Ctrl+U (souligné), Ctrl+Maj+H (surligné), Ctrl+E (code), Ctrl+Z
  (annuler), Ctrl+Maj+Z (rétablir).

Le fichier reste du Markdown simple : le souligné s'écrit `<u>texte</u>`, le surligné `==texte==` et un encadré
`> [!NOTE]`. Enregistrer ne réécrit que ce que vous avez changé ; un fichier ouvert sans modification reste
exactement tel quel.

- **Elle s'enregistre seule** : il n'y a pas de bouton Enregistrer. Ce que vous tapez est enregistré peu après la dernière
  touche, et quand vous quittez la page ; Ctrl+S enregistre tout de suite. Si la connexion est coupée, la page affiche
  **Non enregistré** et réessaie toute seule.
- **Ce qu'elle était avant** reste dans *Versions* : une version pour chaque fois que vous travaillez sur la page.
- **Rechercher et remplacer** : Ctrl+F, ou la loupe. Entrée va au résultat suivant, Maj+Entrée au précédent ; **Aa**
  respecte les majuscules.
- **Le plan** donne les titres à côté de la page ; cliquez sur un titre pour y aller. Son bouton l'affiche ou le range.
- **Mode lecture**, dans le menu **⋯**, retire les outils : rien n'est tapé par erreur, un clic ouvre un lien, et les
  cases d'une liste peuvent toujours être cochées. **Modifier** revient à l'écriture. **Texte Markdown** est dans le
  même menu.
- **Exporter en Word** et **Exporter en PDF**, dans le même menu, créent un fichier avec les images, les encadrés, les
  tableaux et les notes de bas de page, puis le téléchargent. La page, elle, ne change pas. Il faut LibreOffice sur le
  serveur.
- **Apparence**, dans le même menu : *Standard*, *Rapport* (une police de livre, pour un texte à lire ou à imprimer) ou
  *Compacte* (plus petite, pour des notes et de longs tableaux). Elle est gardée sur cet appareil, vaut pour toutes les pages
  Markdown, ne change jamais le fichier, et les exports Word et PDF la suivent.
- **Sur un téléphone**, le fichier s'ouvre en mode lecture ; appuyez sur **Modifier** pour écrire. Les outils sont alors
  sous la page.

**Demandez une modification à l'assistant** avec le bouton aux étoiles : dites quoi changer, ou choisissez *Plus court*,
*Plus clair*, *Corriger les fautes* ou *Plus formel*. Sélectionnez d'abord des mots pour ne changer que ceux-là. Ses
modifications s'affichent dans la page : ce qui part est barré, ce qui arrive est à côté. Acceptez ou refusez chacune dans
le texte, ou depuis la barre au-dessus de la page, qui permet aussi de tout accepter ou de tout refuser. Rien n'entre
dans la page avant votre accord ; Ctrl+Z l'annule.

*Plein écran* donne toute la fenêtre à la page ; Échap ferme d'abord un menu ou la recherche, puis en sort.

Un en-tête de propriétés en haut du fichier (`---`, `titre: …`, `---`) s'affiche en gris au-dessus du texte ; il se
modifie dans la source **Markdown**. Une image gardée sur un autre site s'affiche comme un bouton avec le nom du site :
elle n'est chargée que si vous appuyez dessus, car ce site sait alors que le document a été ouvert.

Les images de la bibliothèque s'affichent aussi dans les réponses du chat et dans un lien de partage. Un lien ne montre
que les images gardées dans le dossier du document ou en dessous : mettez-y celles que le lecteur doit voir.

## Les fichiers CSV (tableaux)
Un fichier `.csv` ou `.tsv` s'ouvre sous forme de tableau, comme dans un éditeur de CSV : les lettres des colonnes
en haut, la ligne d'en-tête (quand la première ligne en est une : cochez ou décochez *Ligne d'en-tête*), les numéros
de ligne à gauche, les nombres alignés à droite. Le séparateur (virgule, point-virgule, tabulation ou barre
verticale) est trouvé tout seul ; changez-le dans la liste si les colonnes semblent fausses.

- **Modifier une cellule** : cliquez dessus et tapez, ou double-cliquez (ou Entrée, ou F2) pour changer son texte.
  Entrée valide et descend, Tab va à droite, Échap annule. Alt+Entrée ajoute un retour à la ligne dans la cellule.
- **Se déplacer** avec les flèches (Maj sélectionne plusieurs cellules, Ctrl va au bord), Page préc. / Page suiv.,
  Début / Fin. Cliquez sur la lettre d'une colonne ou le numéro d'une ligne pour la sélectionner entière ; le coin
  en haut à gauche sélectionne tout.
- **Suppr** vide les cellules sélectionnées. **Ctrl+C / Ctrl+X / Ctrl+V** copient, coupent et collent en texte
  séparé par des tabulations : un bloc copié depuis Excel, LibreOffice ou Google Sheets arrive dans les bonnes
  cellules (des lignes sont ajoutées si besoin).
- **Ctrl+Z / Ctrl+Y** (ou *Annuler* / *Rétablir*) annulent et rétablissent chaque changement.
- **+ Ligne**, **+ Colonne** et **Supprimer la ligne** partent de la cellule sélectionnée. Le **▾** à côté de la
  lettre d'une colonne trie les lignes selon cette colonne (les nombres comme des nombres, les cellules vides à la
  fin), insère une colonne à gauche ou à droite, ou la supprime. Tirez le bord droit de la lettre d'une colonne
  pour l'élargir.
- **Filtrer les lignes…** n'affiche que les lignes contenant ce que vous tapez (sans tenir compte des majuscules ni
  des accents) ; le compte en dessous indique combien sont affichées.
- **Texte** montre le fichier tel qu'il sera enregistré, pour le modifier à la main ; cliquez à nouveau pour revenir
  au tableau.

**Enregistrer** écrit le fichier avec son propre séparateur, ses fins de ligne et ses guillemets ; un fichier ouvert
puis enregistré sans modification est gardé à l'octet près. Les gros fichiers restent fluides (seules les lignes à
l'écran sont dessinées). Les fichiers de plus de 2 Mo, et ceux d'un dossier en lecture seule, s'affichent en tableau
que l'on peut parcourir, trier et filtrer mais pas modifier.

## Les documents créés par l'assistant
Demandez un fichier **PDF, Word (.docx), Excel (.xlsx), OpenDocument (.odt/.ods), page web (.html) ou Markdown** et
l'assistant le fabrique sur le serveur avec LibreOffice (`kb_make_document`) puis l'enregistre dans votre
bibliothèque, prêt à télécharger, imprimer, signer ou envoyer. Rien n'est envoyé à un service extérieur. Pour un
rapport, une lettre ou un devis il écrit du Markdown ; pour un tableur, un tableau. Cela nécessite LibreOffice
(l'image Docker l'inclut ; sinon `install.sh --with-office`).

## Le dossier /FAQ
Il est en lecture seule et remis à jour à chaque version : ces pages en font partie. **Dupliquer** met une copie d'une
page dans /Documents, où vous pouvez la modifier.
