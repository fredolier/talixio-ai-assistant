# Choisir le modèle (le « cerveau »)

## Le plus simple : se connecter avec Claude
Avec un abonnement Claude Pro ou Max : Réglages → *Modèle et budget* → **Se connecter avec Claude**
(ou le bouton affiché dans la conversation tant qu'aucun modèle n'est réglé).
1. Ouvrez la page de connexion de Claude et acceptez.
2. Claude affiche un code : copiez-le et collez-le dans Talixio, puis *Connecter*.
C'est la connexion officielle de Claude Code (installé sur le serveur, et inclus dans l'image Docker) ;
Talixio ne voit jamais votre mot de passe. Le jeton obtenu vaut un an.

L'utilisation compte dans les limites de votre abonnement. Les conditions d'Anthropic sur l'usage d'un
abonnement par des outils comme celui-ci ont changé plusieurs fois en 2026 : vérifiez-les.
Pour un usage professionnel, une **clé d'API** (facturée à l'usage, sous contrat pro) reste la voie la plus sûre.

## Les autres choix
Réglages → *Modèle et budget* → *Fournisseurs* (ou un modèle réglé dans les réglages principaux) :

| Option | Réglage |
|---|---|
| API Claude | fournisseur `anthropic`, clé `ANTHROPIC_API_KEY` |
| Abonnement Claude Pro/Max | `--with-claude-code`, puis `claude setup-token` ; fournisseur `claude-code` |
| API Gemini | fournisseur `gemini`, clé `GEMINI_API_KEY` (https://aistudio.google.com/apikey) |
| OpenAI | fournisseur `openai`, clé `OPENAI_API_KEY` |
| Fournisseur européen (OVHcloud, Mistral, Scaleway, Infomaniak, AKI.IO) | à connecter sur sa carte de l'onglet *Fournisseurs* (voir *Rester en Europe*) ; fournisseur `sovereign` |
| Modèle local (Ollama…) | fournisseur `openai`, adresse `http://localhost:11434/v1`, nom du modèle |

## Un fournisseur différent par espace (comptes d'IA)
Réglages → *Modèle et budget* → *Fournisseurs* : connecter un fournisseur sur sa carte crée un compte d'IA (un nom, un fournisseur et sa clé ou son jeton) ;
*+ Ajouter un fournisseur sur mesure* ouvre le formulaire de compte complet pour les cas moins courants.
Choisissez ensuite le compte dans les réglages de l'espace (*Compte d'IA*) ; pour Général, dans le menu des espaces.
Les espaces sans compte utilisent les réglages principaux.

- **Deux abonnements Claude** (par ex. « Pro » et « Provite ») : sur un ordinateur connecté à chaque abonnement, lancez
  `claude setup-token` et collez le jeton dans un compte de type *Abonnement Claude*.
- **Plusieurs fournisseurs européens** : un compte par fournisseur (Mistral pour un client, OVHcloud pour un autre…).
  Un espace sur un compte européen peut recevoir des conversations *confidentielles* même si le modèle principal est un abonnement.
- Chaque compte a ses propres limites chez le fournisseur : la charge se répartit entre eux.
- *Tester* vérifie le compte avant de l'enregistrer. Les clés et jetons ne quittent jamais le serveur ; laissez le champ vide pour garder celui enregistré.
- La transcription, la lecture des images et la recherche par le sens se choisissent dans le tableau des modèles (voir plus bas) ; les modèles d'un compte ne servent que les trois niveaux de conversation.
- Supprimer un compte remet ses espaces sur les réglages principaux.

## La page Modèle et budget
Réglages → *Modèle et budget* a trois onglets.

- **Modèles** : un catalogue de tous les fournisseurs et modèles, que l'on trie et filtre (recherche, type, fournisseur,
  niveau de confiance, disponibilité). Chaque ligne indique son **rang** (1 basique → 10 haut de gamme), son **prix**
  (entrée / sortie par million de jetons, par minute pour la voix, par image pour les images ; un « ~ » signale une
  estimation), son **type** (LLM, vision, voix, texte → image, **embedding**) et son **niveau de confiance** de 1 (grand
  public) à 5 (souverain, RGPD) ; *loc* désigne un modèle sur votre propre machine.
- **Fournisseurs** : une carte par fournisseur avec son état, son pays, sa facturation et sa confiance. **Se connecter** sur
  la carte, collez la clé sur place (le lien *Créer un compte* ouvre l'inscription du fournisseur), et ses modèles
  apparaissent aussitôt dans l'onglet Modèles. Les fournisseurs locaux, DeepSeek, Hugging Face et ElevenLabs passent par la
  carte *+ Ajouter un fournisseur sur mesure*.
- **Budget** : les limites (voir plus bas) et ce qui a été dépensé ce mois-ci.

### Chaque usage sur son propre modèle
Les cartes au-dessus du tableau montrent ce que chaque usage utilise : **rapide**, **standard**, **approfondi**, **voix**,
**images** et **embeddings**. Les petits boutons **R / S / A / V / I / E** d'une ligne envoient cet usage vers ce modèle : le travail courant peut tourner sur
un petit modèle européen pendant que le raisonnement difficile va vers un modèle haut de gamme, chacun chez un fournisseur
différent. Le sélecteur *Routage* bascule entre le **défaut global** et un **réglage propre à l'espace** (les usages
modifiés sont marqués ; la réinitialisation revient au défaut global). Sans rien de réglé, tout se comporte comme avant.

### Voix, images et embeddings
Trois autres tâches se choisissent dans le même tableau ; **cliquez leur carte** pour filtrer le tableau et voir ce qu'il reste à régler :
- **Voix** (bouton **V**) : transcription des enregistrements, réunions et dictées, chez un fournisseur européen (Whisper,
  Voxtral), OpenAI ou Gemini, ou **Whisper (local)** sur ce serveur, où l'audio ne le quitte pas. Un modèle d'un fournisseur
  qui ne sait pas transcrire n'est pas proposé. La carte garde les réglages des réunions : le niveau des résumés, et la durée
  à partir de laquelle un enregistrement est une réunion.
- **Images** (**I**) : lecture des photos et des PDF scannés pour que la bibliothèque puisse les chercher. Tout modèle qui sait
  lire une image convient ; tant que vous n'en choisissez pas, c'est le modèle rapide qui le fait. L'interrupteur reste dans
  Réglages → Bibliothèque.
- **Embeddings** (**E**) : la recherche par le sens. Tous les espaces partagent un même index : ce choix se fait donc
  uniquement dans le *défaut global*. Le changer réindexe la mémoire en arrière-plan, et un modèle local est téléchargé s'il
  manque. La carte garde la taille des vecteurs, l'état de l'index et *Mesurer sur ce serveur* ; une clé Voyage reste dans Réglages.

### Le catalogue se tient à jour
Une fois par semaine, et quand vous appuyez sur **Actualiser maintenant**, l'assistant demande à chaque fournisseur connecté
sa liste de modèles et ajoute ceux que le catalogue ne connaît pas encore (marqués comme estimations tant qu'un prix et un
rang ne sont pas confirmés). L'en-tête n'affiche une date de mise à jour qu'après une vraie actualisation ; avant, il
indique « Catalogue de base ».

### Le verrou Europe
Le bouton **Verrou Europe (RGPD)** est dans l'onglet Modèles (voir *Rester en Europe*). Il masque les modèles et fournisseurs
non conformes et fait refuser par Confidentialité tout service d'IA ou de recherche hors d'Europe.

### AKI.IO
Quand votre clé AKI.IO liste des modèles étiquetés **TL5**, les choix rapide/standard/approfondi sont pris uniquement parmi
eux : l'assistant est donc traité en Allemagne sans rien faire de plus. Choisir à la main un modèle non TL5 désactive ce choix.
Parmi eux, le **DeepSeek V4.1 Flash** le plus récent fait le travail courant et difficile, et **Kolibri** les petites tâches.

### Mistral
Chez Mistral, **Small** fait les petites tâches, **Mistral 5 Flash** le travail courant et **Large** (Large 4) les tours
difficiles. Large coûte environ trois fois moins que Medium 3.5, que Mistral arrête.

### Quand un fournisseur arrête un modèle
Les fournisseurs arrêtent leurs modèles à une date fixée. Dès 30 jours avant cette date, l'assistant vous
demande par quoi remplacer un modèle que vous avez choisi, avec une suggestion, et ses choix automatiques écartent ce modèle. Connus à ce jour : chez AKI.IO, les versions TL5 de
DeepSeek V4.1 Flash 1017, GPT-OSS 120B, Mistral Small 4 et Qwen 3.8 27B s'arrêtent le 7 janvier 2027, et GLM 5.3 le
15 janvier 2027 ; chez Mistral, Medium 3.5 s'arrête le 30 avril 2027.

Cette liste est écrite dans le programme : elle ne change qu'avec une mise à jour. **Avec un inventaire des modèles** (Talixio
Cloud Inventory, depuis 1.263.0), l'assistant apprend chaque arrêt tout seul. Indiquez son adresse et une clé en lecture seule
dans Réglages → Modèle et budget → *Modèles qui s'arrêtent*. Une fois par jour, l'assistant envoie les noms et les prix de ses
modèles et ceux que vous utilisez, avec un numéro tiré au hasard qui distingue les assistants d'un même serveur sans rien dire de vous,
et lit les prix du moment, les dates de fin et par quoi remplacer chaque modèle. Ensuite, pour un modèle
que vous utilisez :

- **un équivalent existe** (même fournisseur, même région, mêmes capacités, prix proche) : il est remplacé deux semaines avant
  la fin, et vous êtes prévenu. Réglez *Quand un modèle utilisé s'arrête* sur *toujours me demander* pour décider à chaque fois ;
- **rien n'est équivalent** : la question vous est posée, avec une suggestion, à partir de 30 jours avant la fin. Sans réponse le
  lendemain de l'arrêt, la suggestion n'est utilisée que si elle reste chez le même fournisseur, dans la même région, et coûte au
  plus un quart de plus. Sinon rien ne change : vous recevez une alerte, et ce qui utilise ce modèle échoue tant que vous
  n'avez pas choisi.

Le haut de l'onglet Modèles liste ces modèles. Vous pouvez y prendre un autre des modèles proposés, ou revenir à l'ancien tant
qu'il répond encore. Un modèle d'embeddings n'est jamais remplacé tout seul, car il faudrait réindexer la bibliothèque. Chez
AKI.IO, seuls des modèles traités en Allemagne sont proposés. Si l'inventaire est injoignable, sa dernière réponse reste utilisée.

Sur un serveur à plusieurs personnes, l'administrateur règle l'inventaire une fois pour tout le monde (depuis 1.320.0) : page
d'administration → Réglages → *Modèles qui s'arrêtent*. L'adresse et la clé apparaissent alors dans les Réglages de chacun comme
réglées par l'administrateur, et ne s'y changent plus. Si le nom de l'inventaire ne répond pas depuis le serveur, parce que les
deux sont derrière la même adresse publique, l'administrateur ajoute son adresse privée. Quand
talixio-debian gère le serveur, il règle tout cela lui-même (depuis 1.322.0).

Depuis 1.275.0, l'assistant dit aussi à l'inventaire de quelles bibliothèques publiques il est fait (leurs noms et leurs versions,
rien qui vous appartienne). La page *À mettre à jour* de l'inventaire montre alors celles qui ont une faille de sécurité connue, et
la version qui la corrige. Vous n'avez rien à faire : la correction arrive avec une mise à jour de l'assistant.

Les modèles qui raisonnent, comme **gpt-oss**, terminent parfois leur travail sans un mot : ce qu'ils voulaient dire reste
dans leur raisonnement. L'assistant leur demande alors une fois leur réponse. S'ils ne disent toujours rien, la réponse
liste les actions lancées (« Fait, sans un mot du modèle. Actions lancées : … ») : vérifiez le résultat, par exemple la
routine modifiée.
Un modèle qui ne répond rien du tout, sans aucune action (vu avec mistral4-119b), est sollicité une seconde fois (depuis
1.63.1) ; « (pas de réponse) » ne s'affiche que si cette réponse est vide elle aussi. Depuis 1.64.0, ce second essai va à
**un autre modèle** quand l'un de vos niveaux en utilise un (les niveaux plus forts d'abord, « Je demande à un autre
modèle… »), et c'est pareil quand l'appel échoue (une erreur du fournisseur, un délai dépassé) avant que rien ne soit
fait. Quand des actions avaient déjà été lancées, rien n'est redemandé, car elles le seraient deux fois : la réponse les
nomme, pour que vous les vérifiiez.
Chacun de ces problèmes est listé dans **Activité et coûts → Problèmes de modèle** : quand, quel modèle, ce qui n'a pas
marché (l'erreur du fournisseur, ou pourquoi la réponse était vide) et ce que Talixio a fait. Si le même modèle y revient
souvent, choisissez-en un autre pour ce niveau.

## Niveaux et budget
- Trois niveaux : **rapide** (résumés, vérifications), **standard** (conversation), **approfondi** (raisonnements difficiles).
- **Budget** : limites par jour et par mois en dollars. Au-delà de 80 %, il passe au niveau rapide ;
  à 100 %, il n'appelle plus de modèle.
- Un appel au modèle refusé parce que le fournisseur est surchargé ou limite le débit (ou un raté du réseau) est
  retenté deux fois, après l'attente que demande le fournisseur, tant que rien de la réponse n'a encore été affiché.
  Une mission encore en cours après 2 heures (Réglages → Budget, *Durée maximale d'une mission en arrière-plan*) est arrêtée.
- Les coûts affichés sont des estimations à partir des prix publics. Une fois par mois, l'assistant demande ce que
  votre fournisseur a réellement facturé (ou saisissez-le dans Activité → la ligne sous les jauges) : le budget est alors
  corrigé par le rapport entre les vraies factures et les estimations, sur les trois dernières factures.
- **Coûts réels (Anthropic, OpenAI)** : avec une **clé Admin** (pas une clé API ordinaire : Console Anthropic →
  Settings → Admin keys, `sk-ant-admin…` ; OpenAI → Organization → Admin keys), l'assistant lit ce que le fournisseur
  a réellement facturé, toutes les 6 heures. Mettez-la dans Réglages → Modèle et budget → Budget pour les réglages
  principaux, ou sous *Coûts réels* dans un compte d'IA. Ajoutez un identifiant d'espace de travail (Anthropic) ou de
  projet (OpenAI) pour ne compter que cette partie de l'organisation. Les jours passés utilisent alors les vrais
  montants, l'estimation du jour est corrigée d'après les 30 derniers jours, et aucune facture n'est demandée.
  Activité montre ce que chaque source a facturé ce mois-ci (*Synchroniser* relit les chiffres). La clé Admin ne sert
  qu'à lire les coûts, reste sur le serveur et n'est jamais donnée à Claude Code ni aux outils. Mistral et Gemini
  n'ont pas cette API : ils gardent les estimations et les factures que vous saisissez.
- **Quotas** (1.130.0, Activité → Quotas) : ce que chaque fournisseur a coûté ce mois-ci, par type d'appel :
  *conversation* (ce que vous tapez), *voix* (ce que vous demandez à Talia à voix haute) et *fond de tâche* (routines,
  missions, battement de cœur, indexation, transcription). Donnez une limite mensuelle à un fournisseur (*Ajouter une
  limite pour*), et une au fond de tâche pour tous les fournisseurs. À 80 % et 100 %, un avis vous prévient, une fois
  par mois ; à 100 %, le fond de tâche sur ce quota s'arrête jusqu'au 1er, et ce que vous demandez passe toujours
  (seul le budget ci-dessus arrête tout). Le forfait Claude se compte dans son unité, la part de sa semaine (la ligne
  d'état de vos sessions Claude Code l'envoie) : la *part des objectifs* est ce que les objectifs peuvent en utiliser ;
  au-delà, ils attendent la remise à zéro de la semaine, et le reste vous est gardé. Demandez « combien me reste-t-il ? » :
  l'assistant lit le registre.
- Avec Gemini gratuit, Google peut utiliser vos données et les limites sont basses : activez la facturation.
