# Où vont mes données

La page **Confidentialité** montre :
- le niveau global : **Local** (rien ne sort), **Entreprise** (seuls des services sous contrat pro,
  sans entraînement sur vos données) ou **Personnel** ;
- chaque service utilisé, avec ce qu'il reçoit, ce qu'il peut en faire, et un bouton pour corriger quand c'est possible ;
- la sécurité : HTTPS, connexion en deux étapes, sauvegardes ;
- le **journal** de chaque envoi vers l'extérieur (service, usage, taille, espace ; jamais le contenu),
  exportable en CSV, conservé 180 jours. Depuis 1.68.3, il note aussi ce qui sort autrement que par une requête web :
  chaque connexion à vos serveurs de mail (envoi et lecture), chaque message envoyé par Signal (et sa relève, une fois
  toutes les 10 minutes), chaque lancement de Claude Code (une réponse ou une session de code, chez Anthropic), chaque
  commande lancée dans le bac à sable quand il a internet, chaque démarrage d'un connecteur local et, pour le navigateur
  web, une ligne par site d'où une page se charge (pas une par requête). Pour le navigateur, un chargement est une vraie
  navigation : une page ouverte, un lien suivi, un formulaire envoyé (une redirection vers un autre site ajoute ce site) ;
  un clic ou une saisie qui ne charge pas de nouvelle page n'ajoute rien. Rien de ce qui reste sur ce serveur (un relais
  mail sur cette machine, Ollama) n'y figure. Déplacer un assistant vers un autre serveur (`talixio transfer-pull`)
  ajoute une ligne *Transfer from* (le transfert depuis l'ancien serveur) au journal du nouveau serveur, quelle que soit
  son adresse ;
- ce que l'assistant a fait dans la conversation (ses outils et leurs résultats, dans *Activité*) est gardé 90 jours
  (Réglages → Budget, *Garder le journal des actions de l'assistant*). À côté, sous *Réglages avancés*, une durée par
  type d'enregistrement, en jours (0 = tout garder) :
  - *Garder les messages entre agents* : les messages entre vos agents et ceux envoyés à d'autres assistants, une fois
    livrés (30 jours) ;
  - *Garder les questions d'autres assistants* : les questions posées au vôtre, une fois répondues ou en échec (90 jours) ;
  - *Garder ce qu'ont envoyé d'autres assistants* : les messages et réponses reçus d'eux (180 jours) ;
  - *Garder les observations et journaux de décision* : ce que l'assistant a remarqué, son journal de décision et les
    exécutions des rôles dans Pilotage (365 jours) ;
  - *Garder chaque ligne de coût* : au-delà, les coûts sont additionnés par jour, modèle et type ; les totaux restent
    (90 jours) ;
- *Garder les e-mails triés* (Réglages → *Votre boîte mail*) : ce que le tri des e-mails garde de chaque e-mail, voir
  *Vos e-mails* plus bas (90 jours) ;
- un **registre des traitements (RGPD)** pré-rempli, à télécharger et compléter.

Pour passer au niveau Entreprise, en général :
- clé Gemini sur une offre payante (ou transcription locale) ;
- notifications sans contenu si vous utilisez Telegram ;
- mot de passe sur les liens de partage.

Pour que rien ne sorte d'Europe : voir *Rester en Europe*.

Sur un serveur à plusieurs (Docker), chaque personne a ses propres données ; l'administrateur du
serveur peut techniquement y accéder.

## Vos e-mails
Talixio ne copie pas votre boîte : vos e-mails restent sur votre serveur de messagerie (Gmail, OVH, Outlook…).
- **Le tri** (*Trier les nouveaux e-mails*) lit les nouveaux e-mails toutes les 15 minutes et garde pour chacun une
  fiche : expéditeur, objet, date, les 600 premiers caractères du texte, son classement, un résumé d'une ligne et une
  échéance. Ce sont ces fiches que montrent la page Mail, la page d'un contact et le briefing du matin. Elles sont
  effacées après *Garder les e-mails triés* (90 jours par défaut ; 0 = les garder). Ce que le tri a appris de vos
  corrections reste (sous forme de nombres, pas de texte).
- **Lire un e-mail** en entier (quand l'assistant en a besoin) le récupère sur le serveur de messagerie pour cette
  réponse ; il n'est pas rangé à part.
- **Ce qui sort :** ce qui est envoyé au modèle (e-mails à trier, e-mail lu) est masqué (*Données personnelles
  masquées*) ; ce qui part à un service de recherche par le sens hors de ce serveur aussi. Les e-mails que vous
  envoyez passent par votre serveur de messagerie ; la copie est dans *Envoyés* de votre propre boîte.

## Les secrets enregistrés sont chiffrés
Vos clés d'API, mots de passe (e-mail, agenda), jetons de connexion (Google, Microsoft, Spotify, connecteurs), le
secret de la connexion en deux étapes et les secrets des comptes d'IA et des assistants appairés sont gardés
**chiffrés** dans le dossier de données. La clé n'est pas dans ce dossier : sur une installation simple, c'est
`/etc/talixio/secret.key` (créée par l'installeur) ; sur un serveur à plusieurs (Docker), chaque assistant a la
sienne, donnée par le serveur. Une copie du seul dossier de données (une sauvegarde, un disque) ne donne pas vos secrets.
- **Sauvegardez la clé à part des données** (un gestionnaire de mots de passe, une clé USB). Sans elle, une
  sauvegarde restaurée sur un autre serveur revient sans ses secrets : vous les saisissez à nouveau (tout le reste est là).
- *Réglages → Lancer les vérifications* indique si les secrets sont chiffrés, et combien ne s'ouvrent pas avec cette clé.
- Si la clé manque ou n'est pas la bonne, rien n'est effacé : remettez la bonne clé et tout s'ouvre à nouveau.
- Non chiffré : ce que d'autres parties gardent elles-mêmes (la connexion propre de Claude Code, les fichiers de la
  page d'administration multi-utilisateur), et le mot de passe, gardé de toute façon seulement sous forme d'empreinte.
