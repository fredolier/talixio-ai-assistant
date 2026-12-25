# Données personnelles masquées

Talixio remplace les données personnelles par des marqueurs avant tout envoi à un modèle d'IA : le nom d'une
personne devient `PERSON_12`, une société `ORG_3`, une adresse e-mail `EMAIL_7`. Vous voyez toujours les vraies
valeurs ; le modèle ne lit que ce que vous laissez passer. C'est activé par défaut, pour tout le serveur.

## Ce qui est masqué
- Adresses e-mail, numéros de téléphone (français et internationaux), IBAN, numéros de carte, numéros de
  sécurité sociale, SIREN/SIRET, adresses postales françaises.
- Les personnes : une civilité suivie d'un nom (M., Mme, Me, Dr…), un prénom courant suivi d'un nom, le nom écrit
  devant une adresse e-mail, et les noms de vos contacts. Une fois un nom complet trouvé, le nom ou le prénom seul
  dans le même document désigne la même personne.
- Les sociétés : un nom suivi de sa forme juridique (SAS, SARL, SA, GmbH, Ltd…), ou écrit après « société »,
  « entreprise » ou « cabinet ». Le nom sans sa forme juridique désigne alors la même société.
- Ce que vous masquez vous-même (voir plus bas), et toute valeur déjà dans la table, où qu'elle apparaisse. Un
  seul mot trouvé par les règles (un nom seul, le nom court d'une société) n'est reconnu qu'avec ses majuscules,
  ou tout en majuscules : « Martin » est masqué, « martin » non. Plusieurs mots, ou une valeur que vous avez
  masquée vous-même, sont reconnus quelle que soit la casse. Les mots courants (« avec », « pour », « with »…)
  ne sont jamais pris pour un nom.

Rien n'est masqué à l'intérieur d'une adresse web, pour que le modèle puisse toujours ouvrir les liens.

## Où
- Le texte que Talixio garde de vos documents de la bibliothèque (ce que lisent la recherche et l'assistant)
  est enregistré avec les marqueurs. Vos fichiers d'origine ne sont jamais modifiés : téléchargements, aperçus
  et notes montrent le vrai contenu.
- La conversation (chaque message, dans tous les espaces), ses résumés, les détails gardés avec un message (les
  documents et liens qu'il a lus) et les résultats des outils de l'assistant dans **Activité** sont aussi
  enregistrés avec les marqueurs. Le chat, la recherche dans la conversation, Activité et
  un espace déplacé vers un autre assistant montrent ou emportent les vraies valeurs.
- Tout ce qui est envoyé à un modèle est masqué juste avant de partir : instructions, conversation, documents,
  résultats des outils. La réponse retrouve les vraies valeurs avant que vous la lisiez.
- Un modèle installé sur ce serveur (Ollama) lit les vraies valeurs : rien ne sort du serveur.
- Recherche par le sens (embeddings) : quand son service est hors de ce serveur (Mistral, OpenAI, Gemini, Voyage), ce
  qu'il reçoit est aussi masqué depuis la 1.91.0 : vos documents, la recherche tapée et les e-mails comparés par le tri
  des e-mails (expéditeur, objet, début du texte). Sur ce serveur (Ollama), il lit les vraies valeurs.
- Une même valeur a toujours le même marqueur, dans tous les documents et tous les espaces.

## La liste des valeurs masquées
**Confidentialité → Données masquées** liste toutes les valeurs masquées : leur vrai texte, leur type, leur
marqueur, leurs autres formes, les documents qui les contiennent et d'où elles viennent. Pour l'ouvrir
directement : **Réglages → Données masquées**, ou **Réglages → Sécurité
→ Voir les valeurs masquées**. Cherchez une valeur, filtrez par type, triez par date ou de A à Z, ou cliquez sur
une lettre pour ne voir que les valeurs qui commencent par elle (les lettres grisées n'en ont aucune). Le
tableau montre 50 valeurs par page ; les flèches en dessous passent d'une page à l'autre.

Pour démasquer une valeur qui n'est pas personnelle (un mot courant, un nom de produit), choisissez *Pas une
donnée personnelle* dans sa dernière colonne : elle est remise partout et n'est plus détectée. **Ne jamais
masquer**, sous le tableau, fait de même pour des mots qui ne sont pas encore dans la table.

## Envoyé tel quel ou masqué
Chaque valeur a un choix dans **Confidentialité → Données masquées** : *Par défaut*, *Toujours envoyer*,
*Toujours masquer* ou *Pas une donnée personnelle* (elle est remise partout et n'est plus détectée). Par défaut
tout est masqué, sauf les noms de sociétés dans les espaces Internes. Un espace Secret n'utilise qu'un modèle
installé sur ce serveur, qui lit donc les vraies valeurs.

## Voir ce qui est masqué
- Dans le chat, les valeurs masquées d'un message sont soulignées : en jaune si elles sont masquées, en pointillés bleus si elles partent telles quelles.
- Dans la bibliothèque, une note ou un document montre ses valeurs masquées en surbrillance : en jaune quand le
  modèle voit le marqueur, en bleu pointillé quand elle est envoyée telle quelle. Survolez une valeur pour voir
  son marqueur.
- **Données masquées**, sous le document, liste ses valeurs avec leur choix. **Comme le modèle le voit** montre
  le texte que lit le modèle.
- Pour masquer ce qui a été oublié, sélectionnez-le dans le document (la page, **Modifier** ou **Texte seulement**)
  puis **Masquer la sélection** : choisissez son type, et s'il est masqué partout ou seulement dans ce document.

## Désactiver et réactiver
**Confidentialité → Données masquées → Masquer les données personnelles**. Désactiver remet les vraies valeurs
dans tous les textes enregistrés (quelques documents par minute, puis la conversation, ses résumés et le journal d'activité ; la progression est affichée) ; réactiver les
masque de nouveau avec les mêmes marqueurs. La table est conservée ; **Oublier les valeurs masquées** la vide une
fois tout restauré. Le réglage serveur `TALIXIO_PII=0` ou `1` l'emporte sur l'interrupteur.

## Recherches sur le web
Une recherche web, une page web ou une base juridique ne reçoit jamais une valeur masquée : si le modèle tente
de chercher un nom masqué, la recherche est refusée et il sait pourquoi. Les autres outils (envoyer un mail,
enregistrer une note) reçoivent les vraies valeurs, et ceux qui demandent votre accord les affichent.

## Deux marqueurs pour la même personne
Quand une personne (ou une société) a deux valeurs dans la table, par exemple « Jean-Paul Sartorius » et
« JP Sartorius », fusionnez-les : dans **Confidentialité → Données masquées**, appuyez sur **Fusionner…** sur la
première, puis sur **La même que celle-ci** sur l'autre (**Annuler** arrête). Elles deviennent une seule valeur
avec un seul marqueur ; les documents, la conversation et le journal d'activité qui contenaient le premier
marqueur sont réécrits, ils se lisent donc comme avant et le modèle voit une seule personne. La valeur fusionnée
garde le type et le choix de la seconde.

## Détection renforcée (facultative)
Deux compléments trouvent plus de noms. Les deux sont désactivés tant que vous ne les activez pas, et restent sur
ce serveur.
- **Prénoms à reconnaître** (**Réglages → Sécurité**) : la liste INSEE des prénoms donnés en France depuis 1900
  (données publiques, Licence Ouverte) : les prénoms donnés au moins 500 fois. **Télécharger les
  prénoms** la récupère sur insee.fr seulement quand vous cliquez, comme toute requête vers l'extérieur (elle
  figure dans le journal de Confidentialité comme *téléchargement de dictionnaire* ; elle n'emporte rien de vous).
  La carte affiche le nombre de prénoms, la taille du fichier et son SHA-256. Avec elle, un nom comme « Maëlys
  Durand » est masqué, pas seulement les prénoms de la liste intégrée ; les documents sont relus en arrière-plan.
  **Retirer** oublie la liste. Les registres d'entreprises (SIRENE, GLEIF) ne sont pas proposés : des millions de
  noms, trop gros pour un petit serveur.
- **Modèle de détection local (Ollama)** (**Réglages → Sécurité → Données personnelles masquées**) : indiquez un
  modèle installé dans votre Ollama (par exemple `qwen3:8b`). En arrière-plan, une fois tous les textes masqués,
  il lit chaque document de la bibliothèque une fois et cherche les noms de personnes et de sociétés que les
  règles ont manqués ; ce qu'il trouve est masqué comme le reste (source *modèle local* dans la table), puis
  partout où il apparaît, conversation comprise. Il ne tourne qu'à l'enregistrement des textes, jamais quand
  quelque chose est envoyé à un modèle. L'adresse d'Ollama doit être sur ce serveur ou son réseau : une autre est
  refusée, donc rien ne part à l'extérieur. D'un long document, il lit environ les 48 000 premiers caractères
  (les règles couvrent le reste). Indiquer un autre modèle fait relire tous les documents.

## Limites
- La détection repose sur des règles et des listes : un nom qu'elle ne reconnaît pas part tel quel. Masquez-le
  à la main ; il est alors masqué partout. Cela réduit ce que voit le fournisseur ; les niveaux de
  confidentialité ne changent pas.
- Les images et les pages scannées envoyées à un modèle ne sont pas masquées.
- Les fichiers de mémoire (page Mémoire) sont enregistrés avec les vraies valeurs, puisque vous les modifiez
  vous-même ; ils sont masqués à l'envoi.
- Le modèle lit `PERSON_12` au lieu d'un nom : ce qu'il sait publiquement de cette personne ou société est perdu.
- Un texte qui contient lui-même quelque chose écrit comme un marqueur (`<PERSON_12>`) s'affiche tel qu'il est
  écrit, dans un document, une note, un message ou un fichier de mémoire. Dans le résultat d'un outil, dans
  **Activité**, il peut encore afficher la vraie valeur de ce marqueur (un résultat peut citer la bibliothèque
  masquée).
