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
- Ce que vous masquez vous-même (voir plus bas), et toute valeur déjà dans la table, où qu'elle apparaisse.

Rien n'est masqué à l'intérieur d'une adresse web, pour que le modèle puisse toujours ouvrir les liens.

## Où
- Le texte que Talixio garde de vos documents de la bibliothèque (ce que lisent la recherche et l'assistant)
  est enregistré avec les marqueurs. Vos fichiers d'origine ne sont jamais modifiés : téléchargements, aperçus
  et notes montrent le vrai contenu.
- La conversation (chaque message, dans tous les espaces) et les résultats des outils de l'assistant dans
  **Activité** sont aussi enregistrés avec les marqueurs. Le chat, la recherche dans la conversation, Activité et
  un espace déplacé vers un autre assistant montrent ou emportent les vraies valeurs.
- Tout ce qui est envoyé à un modèle est masqué juste avant de partir : instructions, conversation, documents,
  résultats des outils. La réponse retrouve les vraies valeurs avant que vous la lisiez.
- Un modèle installé sur ce serveur (Ollama) lit les vraies valeurs : rien ne sort du serveur.
- Une même valeur a toujours le même marqueur, dans tous les documents et tous les espaces.

## Envoyé tel quel ou masqué
Chaque valeur a un choix dans **Confidentialité → Données masquées** : *Par défaut*, *Toujours envoyer*,
*Toujours masquer* ou *Pas une donnée personnelle* (elle est remise partout et n'est plus détectée). Par défaut
tout est masqué, sauf les noms de sociétés dans les espaces Internes. Un espace Secret n'utilise qu'un modèle
installé sur ce serveur, qui lit donc les vraies valeurs.

## Voir ce qui est masqué
- Dans le chat, les valeurs masquées d'un message sont surlignées de la même façon.
- Dans la bibliothèque, une note ou un document montre ses valeurs masquées en surbrillance : en jaune quand le
  modèle voit le marqueur, en bleu pointillé quand elle est envoyée telle quelle. Survolez une valeur pour voir
  son marqueur.
- **Données masquées**, sous le document, liste ses valeurs avec leur choix. **Comme le modèle le voit** montre
  le texte que lit le modèle.
- Pour masquer ce qui a été oublié, sélectionnez-le dans le document (la page, **Modifier** ou **Texte seulement**)
  puis **Masquer la sélection** : choisissez son type, et s'il est masqué partout ou seulement dans ce document.

## Désactiver et réactiver
**Confidentialité → Données masquées → Masquer les données personnelles**. Désactiver remet les vraies valeurs
dans tous les textes enregistrés (quelques documents par minute, puis la conversation et le journal d'activité ; la progression est affichée) ; réactiver les
masque de nouveau avec les mêmes marqueurs. La table est conservée ; **Oublier les valeurs masquées** la vide une
fois tout restauré. Le réglage serveur `TALIXIO_PII=0` ou `1` l'emporte sur l'interrupteur.

## Recherches sur le web
Une recherche web, une page web ou une base juridique ne reçoit jamais une valeur masquée : si le modèle tente
de chercher un nom masqué, la recherche est refusée et il sait pourquoi. Les autres outils (envoyer un mail,
enregistrer une note) reçoivent les vraies valeurs, et ceux qui demandent votre accord les affichent.

## Limites
- La détection repose sur des règles et des listes : un nom qu'elle ne reconnaît pas part tel quel. Masquez-le
  à la main ; il est alors masqué partout. Cela réduit ce que voit le fournisseur ; les niveaux de
  confidentialité ne changent pas.
- Les images et les pages scannées envoyées à un modèle ne sont pas masquées.
- Les fichiers de mémoire (page Mémoire), les résumés de conversation et les détails gardés avec un message
  (quel modèle a répondu, quels liens ont été lus) sont enregistrés avec les vraies valeurs ; ils sont masqués à
  l'envoi.
- Le modèle lit `PERSON_12` au lieu d'un nom : ce qu'il sait publiquement de cette personne ou société est perdu.
- Un texte qui contient lui-même quelque chose écrit comme un marqueur (`<PERSON_12>`) affiche la vraie valeur correspondante.
