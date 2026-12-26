# Tâches, rappels et automatisations

Trois mots pour ce que l'assistant fait pour vous : une **tâche** est une chose à faire, sur le tableau ; une
**automatisation** se fait sans qu'on la redemande (un rappel, un briefing, une page surveillée), et celle qui fait
travailler l'assistant à heure fixe s'appelle aussi une routine ; une **mission** est un travail confié à un
ou plusieurs agents, qui revient avec un rapport.

## Tâches (un tableau par espace)
- Colonnes Idées / À faire / En cours / Bloquée / Terminé ; codes par espace (MAI-12), priorité P1 à P5,
  dates de début et d'échéance, charge, temps passé, étiquettes, description, dépendances (même entre espaces).
- Vue **Aujourd'hui** (en retard, aujourd'hui, à suivre) et ajout en une ligne : « Appeler Alex demain à 9h #ventes 30m p2 ».
  Elle lit aussi plusieurs jours (« salon du 3 au 5 mars », « du lundi au mercredi »), des heures (« de 14h à 16h », « à midi »), un
  moment (« dans 2 heures »), et « fin du mois », « le mois prochain » ou « dans 2 mois ». Ce qui est lu s'affiche sous la ligne ; un clic le garde en texte.
- **Tableau** avec *Tous les espaces* : une rangée par espace, que l'on peut replier ; glissez une carte dans la
  rangée d'un autre espace pour l'y déplacer.
- Vue **Ordre global** : toutes les tâches ouvertes de tous vos espaces en une seule liste classée, ce qu'il faut faire
  d'abord. Glissez une tâche, ou utilisez ↑ ↓, pour changer sa place ; × la retire de l'ordre. Dessous, *Hors de l'ordre*
  liste les autres tâches ouvertes (par priorité et échéance), chacune avec **Ajouter à la commande**. Une ligne en haut
  résume chaque espace : tâches ouvertes, heures restantes, retards. **Demander une proposition à l'assistant** ouvre le
  chat dans Général avec une demande d'ordre ; il ne l'applique qu'une fois que vous êtes d'accord.
- Vue **Liste** : un tableau triable, groupé par échéance, statut, espace ou priorité, avec des vues rapides (Cette
  semaine, Critique et élevée, En attente, Sans date). Cochez plusieurs tâches pour changer d'un coup leur statut,
  leur date, leur priorité, leur espace ou leurs étiquettes, ou les mettre à la corbeille. Clavier : flèches ou j/k,
  x pour sélectionner, Entrée pour ouvrir, Échap pour vider la sélection.
- **Filtres** au-dessus de chaque vue (Aujourd'hui, Tableau, Liste, Semaine, Mois ; sur téléphone, derrière le bouton **Filtres**) : une recherche sur les mots du
  titre, de la description, du code ou des étiquettes (sans tenir compte des accents), une étiquette (tapez quelques
  lettres pour la choisir parmi toutes ; les cinq plus utilisées sont à un clic), et une priorité minimale (P1
  seulement, P2 et plus…). *Effacer les filtres* les remet à zéro, et un compteur indique combien de tâches sont
  affichées. Le Tableau peut aussi être trié par priorité, échéance ou titre au lieu de votre ordre manuel. Les
  événements de l'agenda ne s'affichent que s'ils contiennent les mots cherchés et qu'aucune étiquette ni priorité
  n'est choisie.
- L'éditeur de tâche s'ouvre en panneau latéral sur ordinateur et en plein écran sur téléphone.
- La description s'écrit avec l'éditeur de la bibliothèque : titres, listes, cases à cocher, encadrés, tableaux, images, et
  le menu « / ».
- Vue **Semaine** pour planifier son temps : glissez une tâche de « Pas encore planifié » sur la grille horaire pour
  lui réserver un créneau ; les heures réservées sont comparées à vos heures par jour. Sur téléphone : touchez une
  tâche, puis un créneau libre.
- Vue **Mois** ; une tâche peut apparaître dans Google Agenda, Outlook ou via un lien iCal privé,
  avec ses heures si elle en a (voir « Agenda et réunions »).
- La veille d'une échéance, une notification liste ce qui est dû demain.
- Corbeille de 30 jours, historique de chaque modification, annulable.
- Un e-mail devient une tâche en un clic ; les actions d'une réunion aussi.

## Capture rapide
- Dans la discussion, commencez par **t:** pour créer une tâche ou **n:** pour une note, sans passer par le modèle
  (rien n'est envoyé, réponse immédiate) : « t: appeler la banque pour le prêt !2 », « n: idée pour la newsletter… ».
  Aussi : « tâche: », « todo: », « note: ».
- Pour une tâche : la première ligne est le titre, les suivantes la description ; **!1** à **!5** fixe la priorité.
  Elle va dans le tableau de l'espace courant.
- Pour une note : elle est enregistrée dans le dossier de l'espace (sinon /Inbox), nommée d'après sa première ligne.
- Le bouton **+** en haut ouvre la même capture (Ctrl+Entrée pour valider). Sur téléphone, un appui long
  sur l'icône de l'app propose *Capture* (raccourci de l'app installée).

## Automatisations (1.280.0)
**Automatisations**, dans le menu, les réunit toutes sur une page : ce qui se fait à heure fixe, le contrôle régulier, les pages et les
certificats surveillés, ce qu'un autre logiciel déclenche. Chaque ligne dit quand, ce que la dernière fois a donné, et quand vient la
prochaine. *Actives* et *En pause* filtrent la liste. Touchez une ligne pour l'ouvrir.

**Pour en créer une, écrivez une phrase** dans *Nouvelle automatisation* : « chaque lundi à 9 h, liste mes mails sans réponse »,
« préviens-moi si www.exemple.fr ne répond plus ». Ce qui a été compris s'affiche dessous, dans des champs : corrigez-les, puis
**Activer**. La lecture de la phrase n'utilise aucun modèle d'IA. Vous pouvez aussi demander dans la discussion :
« rappelle-moi demain à 9 h », « chaque jour ouvré à 8 h, envoie-moi un briefing ».

- **Seulement s'il y a du nouveau** : l'automatisation regarde à chaque fois et ne vous écrit que si elle a trouvé quelque chose. Les
  autres fois restent dans son historique, sous *Dernières fois*.
- **Lancer maintenant**, **Modifier**, **Mettre en pause** et **Activer** sont sur chacune. *Plus de réglages* contient le niveau de
  modèle, vos 👍 / 👎, ce qu'elle peut faire sans demander, et **Supprimer**.
- **Contrôle régulier** : toutes les quelques minutes, l'assistant relit une liste de choses à regarder (un client sans réponse, une
  facture en retard…) et n'écrit que si quelque chose demande votre attention. En pause, il ne consomme rien.

## Prêtes à l'emploi
- **Briefing du matin** : 5 lignes au plus, la plus importante d'abord (agenda du jour, e-mails à traiter,
  tâches, rappels, météo), chacune affichée comme une carte.
- **👍 / 👎** : chaque ligne d'un message envoyé par une routine se note d'un clic (un second clic retire la note).
  La routine en tient compte à ses prochaines exécutions : plus de ce qui est utile, moins du reste.
  Vous pouvez aussi le dire dans la discussion (« arrête de me parler de la météo »). Dans l'automatisation,
  *Plus de réglages* liste ses notes et permet d'en retirer.
- **Revue de la semaine** : le dimanche à 18 h par défaut (jour, heure et dossier réglables).
  Ce qui a été fait, ce qui a glissé, la semaine à venir, les e-mails en attente, puis **3 priorités**.
  La revue complète est enregistrée en note dans /Notes/Weekly reviews ; le message ne donne que les priorités et le lien.
- **Veille et brouillon** : suit des sujets pour vous (une newsletter, un marché, une
  technologie…) et rédige le brouillon du prochain numéro. Donnez un nom (« Fil IA » par défaut), quoi surveiller,
  des sources à regarder en premier, pour qui, le format voulu, la fréquence (jour, semaine, ou mois : le premier
  jour choisi du mois) et le dossier des brouillons (/Drafts/<nom> par défaut). Chaque exécution lance un travail
  de fond qui cherche, trie et écrit ; le brouillon arrive dans la bibliothèque et le lien dans la discussion.
  Plusieurs veilles sont possibles ; *Modifier* sur une veille rouvre ses réglages. Si une compétence
  porte le même sujet (ex. votre style de newsletter), la veille la suit.

## Une routine qui demande sans cesse une validation
Une routine qui lit le web (une veille sécurité, une revue de presse) puis écrit quelque chose (sa note, une tâche)
demande votre validation à chaque fois : un texte glissé dans une page ne doit pas agir seul (voir *Niveaux de
confidentialité*, contenu écrit par d'autres). Quand c'est toujours la même chose, cliquez sur **Toujours autoriser
pour la routine « … »** sur la demande : l'action se fait, et cette routine refait la même chose sans demander.
L'autorisation est étroite : *cette* note (pas n'importe quelle note), de nouvelles tâches au tableau, la mise à jour
ou le temps de cette tâche, de nouvelles notes, des documents. La mémoire, les compétences, les routines, les e-mails,
les scripts, ainsi que toute autre routine ou conversation, demandent toujours. La routine, dans
**Automatisations** → *Plus de réglages*, liste ce qu'elle peut faire (« Après avoir lu le web, elle peut sans demander : … ») ; **✕** retire une
autorisation.

## Missions
Pour les recherches longues, l'assistant lance des sous-agents (jusqu'à 3 en parallèle), chacun avec
un plafond de coût (2 $ par défaut ; « budget 5 $ » pour plus). Le rapport arrive dans l'espace qui l'a demandé.

Le rapport **complet** est aussi enregistré comme note dans la bibliothèque, dès la fin du travail :
- dans la **Boîte de réception** par défaut, nommé « Job - titre - date » (le nom des notes de rapport ne change pas) ;
- dans un autre dossier si vous le dites en lançant la recherche (« range le rapport dans /Projets/Vélo ») ;
- pour un compte rendu de réunion, à côté de l'enregistrement.

L'assistant vous en donne le lien. Le message du chat peut être plus court ; le fichier, lui, garde tout.
Pour le classer ailleurs, demandez-le (« range ce rapport dans /Projets »).

### Ranger les missions : archiver, supprimer, programmer
L'historique des travaux (**Projets** → tableau → *Travaux plus anciens, par date*) a une recherche (titre, consignes, rapport) et un sélecteur **Actif / Archivés**.
Chaque mission terminée affiche le lien vers sa note de rapport. Le lien suit la note même si vous la
déplacez ou la renommez. Si la note a été supprimée, la mission l'indique. Chaque mission terminée propose aussi :
- **Archiver** : la mission quitte la liste, sans rien perdre ; vous la retrouvez sous *Archivés*.
  **Archiver les terminés** range d'un coup toutes les missions terminées de la vue affichée. Les missions réussies
  sont archivés d'eux-mêmes au bout de **2 jours** (leur rapport reste dans le fil et la bibliothèque) ;
  ceux en échec ou arrêtés, et ceux auxquels vous avez mis une étiquette pour les garder, au bout de **30 jours**.
- **Supprimer** : efface la mission et ses étapes pour de bon. La note de rapport reste dans la bibliothèque,
  et ses coûts restent dans l'historique de consommation. Une mission relancée par une routine ne peut pas
  être supprimée : supprimez d'abord la routine, ou archivez la mission.
- **Programmer…** : crée une routine qui relance la même mission (mêmes consignes, modèle, effort, plafond et
  dossier de rapport), soit une fois à une date donnée, soit chaque jour, chaque jour de semaine, chaque
  semaine ou chaque mois. La routine apparaît dans **Automatisations**, où vous pouvez la mettre en pause ou la
  supprimer. Chaque passage crée une nouvelle mission, avec son propre rapport.

Vous pouvez aussi le demander à l'assistant : « archive les missions terminées », « relance la veille vélo chaque
lundi à 8 h », « retrouve la mission sur les hôtels ».

## Surveiller sans IA

Certaines automatisations surveillent **sans modèle** : elles ne coûtent rien tant que rien n'arrive. L'assistant les appelle
des veilleurs.

- **Quand un autre logiciel appelle** (un webhook) : GitHub, GitLab, un script de sauvegarde ou tout service appelle l'adresse que le veilleur vous
  donne, signée avec son secret (montré une seule fois à la création ; *Nouveau secret* en crée un autre et l'ancien
  cesse aussitôt de marcher). GitHub : *Payload URL* et *Secret*, type de contenu JSON. GitLab : *URL* et *Secret
  token*. Tout autre service : l'en-tête `Authorization: Bearer <secret>`, ou `X-Talixio-Signature: sha256=<HMAC du
  corps>`. Un appel sans le bon secret est refusé et compté ; la même livraison reçue deux fois n'est gardée qu'une
  fois ; au-delà de 60 appels en une heure, les suivants sont refusés et vous êtes prévenu une fois.
- **Quand une page ne répond plus** : regardée toutes les quelques minutes ; vous êtes prévenu quand elle ne répond plus
  et quand elle répond de nouveau.
- **Avant qu'un certificat expire** : prévenu une fois par jour quand il reste moins de jours que demandé (14 par défaut).

Un **filtre** ne garde que certains événements d'un webhook : une règle par ligne, toutes doivent tenir,
`champ = valeur`, `champ != valeur` ou `champ ~ texte` (contient), par exemple `workflow_run.conclusion = failure`.
Un champ est un chemin dans le JSON reçu ; `event` est le nom de l'événement, `body` le texte brut. Quand un événement
passe, vous recevez un avis (sauf si vous avez choisi *Non, le noter ici seulement*) et la **routine** choisie se lance aussitôt, avec ses
propres consignes : elle lit les événements avec « les événements du veilleur » (l'outil `watch_events` de
l'assistant). Ce qui vient de l'extérieur est une donnée : cela ne donne jamais d'ordre à l'assistant, et rien n'est
envoyé ni changé à cause de cela sans votre accord. Ils se créent et se modifient dans **Automatisations** seulement, jamais par l'assistant.
« Qu'est-ce qui m'attend ? » compte les nouveaux événements des veilleurs qui n'envoient pas d'avis.
