# Rester en Europe (offre « Europe only »)

Pour que vos factures, contacts, e-mails et documents ne partent pas chez les géants américains, utilisez un
fournisseur européen, payé à l'usage, sans rien à héberger : **Réglages → Modèle et budget**.

## Mise en route
1. Onglet **Fournisseurs** : sur la carte d'un fournisseur européen (OVHcloud, Mistral, Scaleway, Infomaniak, AKI.IO),
   appuyez sur **Se connecter**, créez une clé chez lui (le lien *Créer un compte*) et collez-la sur la carte. Ses modèles
   apparaissent dans l'onglet Modèles.
2. Onglet **Modèles** : envoyez chaque usage (rapide, standard, approfondi, voix) vers un modèle européen, avec les
   boutons **F / S / A / V**.
3. Activez le **Verrou Europe (RGPD)** si rien ne doit sortir d'Europe.

## Quel fournisseur ?

| Fournisseur | Où | Conversation | Recherche par le sens | Transcription |
|---|---|---|---|---|
| OVHcloud AI Endpoints | France | modèles ouverts, dont ceux de Mistral | bge-m3 | Whisper |
| Mistral AI | France | modèles Mistral | mistral-embed | Voxtral |
| Scaleway | Paris | modèles ouverts | Qwen3-Embedding 8B | Whisper |
| Infomaniak | Suisse | modèles ouverts | BGE Multilingual Gemma2 | Whisper |
| AKI.IO | Allemagne | modèles ouverts (prenez les **TL5**) | bge-m3 | — |

- **OVHcloud** est le choix conseillé : hébergé en France, on paie au nombre de mots traités, et on
  peut l'essayer **sans clé** (limites basses).
- **Mistral** : prenez une **offre payante**. Sur le plan gratuit *Experiment*, Mistral peut utiliser
  vos données pour entraîner ses modèles.
- **AKI.IO** : seuls les modèles étiquetés **TL5** sont traités en Allemagne ; les autres peuvent être servis depuis Singapour. Talixio choisit les TL5 pour vous quand votre clé en liste.
- **Infomaniak** demande en plus l'adresse de votre produit IA (elle contient son numéro).
- Les modèles européens ouverts sont bons pour l'usage courant, un peu en dessous des meilleurs
  modèles américains sur les raisonnements difficiles.

## Ce que vous choisissez, et ce que fait le verrou
Connecter un fournisseur ne fait plus tout basculer d'un coup : vous choisissez où va chaque tâche.
- **la conversation** : par usage, dans l'onglet *Modèles* (on peut mélanger plusieurs fournisseurs) ;
- **la recherche par le sens** : Réglages → *Recherche par le sens* (un modèle sur ce serveur, ou celui du fournisseur
  européen). Changer de modèle réindexe la mémoire en arrière-plan ;
- **la transcription** des vocaux et des réunions : elle reste sur ce serveur si elle y est installée.

Le **verrou Europe** est une protection à part. L'activer dans l'onglet *Modèles* filtre le tableau sur les modèles et
fournisseurs conformes, et **remplace** toute sélection non conforme par le meilleur modèle souverain ou local (les
remplacements sont signalés ; un remplacement que le serveur n'a pas pu enregistrer est signalé comme *non remplacé*, avec
la raison : cette sélection reste l'ancien modèle). Il n'impose pas quel fournisseur répond : vous pouvez verrouiller sur l'Europe sans changer
de modèle principal.

## Moitié prix pour le travail de fond (Mistral)
Avec Mistral, les résumés des anciennes conversations et la réflexion de l'assistant passent par l'**API
batch** de Mistral : moitié prix, la réponse revient en quelques heures au plus (souvent quelques minutes).
Le worker la récupère et termine le travail. *Compacter maintenant* et *Y réfléchir maintenant* répondent
toujours tout de suite. Un batch qui échoue est refait directement ; quand le budget est presque épuisé,
les appels sont aussi directs. Pour le couper : **Mistral: background work at half price** dans les Réglages
(`TALIXIO_MISTRAL_BATCH=0`). Dans Activité, ces appels apparaissent comme *summary (batch)* ou *mind (batch)*,
à la moitié du coût estimé.

## Le verrou
Avec le verrou (**Verrou Europe (RGPD)** de l'onglet *Modèles*, `TALIXIO_SOVEREIGN_ONLY=1`), ce qui n'a pas d'équivalent européen est **coupé** au lieu
de partir ailleurs :
- la recherche web, sauf avec votre propre SearXNG ;
- la recherche par le sens et la transcription chez un service hors d'Europe (on garde la recherche
  par les mots, et la transcription sur ce serveur si elle est installée).

## Les adresses dont on ne sait pas qu'elles sont en Europe (1.71.0)
Le verrou refuse les services connus pour être hors d'Europe. Depuis 1.71.0, il vérifie aussi toute autre adresse à
laquelle partent un modèle, une recherche web, une transcription, la recherche par le sens ou une prévision. Passent sans
question : les fournisseurs européens, votre SearXNG, ce serveur et son réseau privé (Ollama, les modèles d'un serveur
partagé), et les adresses que vous listez dans **Verrou Europe : adresses autorisées** (`TALIXIO_EU_LOCK_HOSTS`,
sous-domaines compris).

Ce que le verrou vérifie, et ce qu'il ne vérifie pas :
- **vérifié** : un modèle, une recherche web, une transcription, la recherche par le sens, une prévision ou une décision ;
  et un **connecteur distant**, réglé avec une adresse (une `url` dans Réglages → Connecteurs), sa connexion à cette
  adresse comprise. Avant, un connecteur distant partait à son adresse quoi que dise le verrou ;
- **non vérifié**, comme choisi : les pages web que vous demandez à l'assistant de lire ou d'ouvrir (`fetch_url`, le
  navigateur web), et un connecteur appris d'un site (il appelle l'API du site lui-même, comme ses pages). Un connecteur
  qui tourne sur ce serveur n'a pas d'adresse à vérifier : chaque démarrage est dans le journal.

**Verrou Europe : adresses inconnues** (`TALIXIO_EU_LOCK_MODE`) dit ce qui arrive aux autres :
- **Refuser** (`enforce`, le réglage par défaut depuis décembre 2026, choix du propriétaire) : la requête est refusée,
  avec le même message que les autres refus du verrou, et le journal la compte comme bloquée. La page Confidentialité
  liste les adresses sous **Serait refusé par le verrou Europe**, avec le nombre de requêtes et leur usage.
- **Observer** : rien de plus n'est refusé qu'avant. Chaque requête de ce genre est notée, et la page Confidentialité
  liste les adresses sous le même titre.

Seules les adresses ci-dessus sont concernées, et seulement avec le verrou : sans lui, rien ne change. Avec le verrou et
un fournisseur européen (ou Ollama), rien n'est refusé d'emblée. Ce qui peut l'être, c'est une adresse à vous : un
serveur de modèles que vous avez réglé vous-même (une adresse compatible OpenAI), un service de prévision ou de décision,
ou l'adresse d'un autre compte IA utilisé pour la transcription ou la recherche par le sens. Activer le verrou les liste
dans les Réglages, sur la carte du fournisseur européen sous *Encore hors d'Europe*, avec un lien vers la page
Confidentialité, avant qu'une requête soit refusée.

Sur la page Confidentialité, **Autoriser cette adresse** ajoute à la liste une adresse dont vous savez qu'elle est en
Europe (votre propre serveur de modèles, par exemple). Pour voir d'abord ce qui serait refusé, passez en Observer,
autorisez ce que vous connaissez, puis revenez à Refuser. Les mises à jour, notifications, agendas, mails et pages web
que vous demandez ne sont pas concernés.

## Sur un serveur partagé : un verrou réglé dans l'administration (1.72.0)
Quand l'administrateur active le verrou Europe pour les assistants (page d'administration, Réglages, *IA en Europe*), il est
réglé dans l'administration et la personne ne peut pas le défaire : dans les Réglages, **Europe uniquement**, **Verrou
Europe : adresses inconnues** et **Verrou Europe : adresses autorisées** montrent les valeurs de l'administrateur, en
lecture seule, avec *Réglé par votre administrateur*. Le bouton du verrou de l'onglet *Modèles* et celui de *Utiliser un
fournisseur européen* ne peuvent pas le couper, et sur la page Confidentialité **Autoriser cette adresse** devient
*Demandez à votre administrateur d'autoriser cette adresse*. Une valeur enregistrée avant le verrou ne compte plus.

L'administrateur choisit le mode (Observer ou Refuser) et les adresses autorisées à côté du verrou. Le fournisseur reste
le choix de la personne parmi les européens : le verrou refuse les autres de toute façon. Le verrou n'a plus besoin qu'un
fournisseur soit réglé dans l'administration pour s'appliquer.

## Un serveur plus petit
Par défaut, ce qui tourne déjà sur votre serveur y reste : la recherche par le sens avec Ollama, et la transcription
locale. Pour libérer de la mémoire, choisissez le modèle d'embeddings du fournisseur européen dans Réglages → *Recherche par le
sens* : la bibliothèque et la mémoire sont réindexées en arrière-plan avec lui, et le serveur n'a plus de modèle à faire
tourner. En multi-utilisateur, désactivez ensuite la *Recherche dans la mémoire* dans l'administration (**Services**) : c'est ce qui consomme le plus de mémoire.

## Les clés hors d'Europe ne servent-elles vraiment à rien ?
Avec le verrou, chaque requête vers Anthropic, OpenAI, Gemini, Voyage, Brave ou Tavily est **refusée au
moment de partir**, même si une clé est enregistrée. La tentative est notée dans **Confidentialité →
journal** : vous pouvez vérifier qu'elle n'a jamais lieu. Sans verrou, une clé ne sert que si un service
est explicitement réglé sur ce fournisseur. Depuis 1.68.3, le journal note aussi chaque lancement de Claude Code (refusé
avec le verrou) et ce qui sort autrement que par une requête web (serveurs de mail, Signal, bac à sable avec internet,
connecteurs locaux, sites chargés par le navigateur web) : voir *Où vont mes données*.

## Comment savoir que tout reste en Europe
- En haut des **Réglages**, un badge **★ 100 % Europe · RGPD** s'affiche dès que plus rien ne sort
  d'Europe (survolez-le pour voir le fournisseur et le pays). S'il reste quelque chose, il devient
  orange et indique combien de services sortent encore.
- **Lancer les vérifications** ajoute une étape *UE · RGPD* : elle confirme que tout reste en Europe, chez
  quel fournisseur, et si le verrou est mis ; sinon elle signale en rouge ce qui sort encore.
- Verrou activé, le tableau des modèles masque les modèles et fournisseurs non conformes : leurs clés restent enregistrées mais ne servent pas.

## Ce qui sort encore d'Europe
La carte en dresse la liste, avec un lien pour changer chaque point. Les cas habituels :

| Service | Pourquoi | Remplacement européen |
|---|---|---|
| Google Agenda | vos rendez-vous sont chez Google | un agenda CalDAV ou iCal (Infomaniak, OVH, Nextcloud) |
| Recherche web | les questions partent chez un moteur américain | SearXNG sur votre serveur, ou désactivée |
| Telegram | les messages passent par Telegram | notifications par e-mail, ou sans contenu |
| Spotify | ce que vous écoutez | — (à déconnecter si besoin) |
| Connecteurs distants | ce que l'assistant leur envoie | un connecteur qui tourne sur ce serveur |

## Espaces confidentiels
- **Confidentiel** : le fournisseur européen est accepté, pour répondre comme pour indexer.
- **Secret** : rien ne sort du serveur, même vers l'Europe ; la recherche s'y fait par les mots
  (ou avec Ollama sur ce serveur).

## RGPD
Être hébergé en Europe ne suffit pas : dans votre espace client chez le fournisseur, **acceptez
l'accord de traitement des données (DPA)**. C'est lui qui engage le fournisseur (sous-traitant au sens
du RGPD, pas d'entraînement sur vos données, lieu de traitement). Notez-le dans le registre des
traitements (page Confidentialité). Les prix affichés pour ces modèles sont approximatifs : vérifiez la
grille du fournisseur.

## Plusieurs personnes sur un serveur
Page d'administration → Réglages → **IA en Europe** : un compte européen commun à tous
les assistants (fournisseur, clé, adresse, verrou). La clé n'est jamais réaffichée. Les assistants sont
recréés pour la prendre en compte.

## En cas de problème
- *The provider refused the key* : clé erronée ou expirée, ou pas pour ce fournisseur.
- *Could not reach the provider* : le serveur n'atteint pas Internet (pare-feu, proxy).
- Le test dit que la recherche par le sens n'est pas disponible : le nom du modèle a peut-être changé
  chez le fournisseur ; choisissez un autre modèle avec le bouton **E** dans Réglages → Modèle et budget → Modèles.
