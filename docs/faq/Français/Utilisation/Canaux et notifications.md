# Canaux et notifications

## Notifications de l'app
**Réglages → Canaux** → *Activer pour cet appareil* (sur iPhone : d'abord l'ajouter à l'écran d'accueil et
l'ouvrir depuis là). Un appareil à la fois ; aucun service supplémentaire. *Envoyer une notification de test* pour vérifier.

## Lire ses notifications dans l'app
Tout ce que l'assistant envoie (rappels, routines, rapports de missions, validations, alertes) est aussi
gardé dans l'app : **Notifications** dans le menu (sur téléphone, dans la barre du bas). Un nombre rouge
indique combien sont non lues ; l'icône de l'app les compte aussi, avec les validations en attente. Touchez-en
une pour ouvrir sa conversation et la marquer comme lue, ou *Tout marquer comme lu*. Ouvrir la page les retire
aussi de l'écran verrouillé du téléphone. Les 200 dernières sont gardées, pendant 60 jours. Dans un espace
Secret, la liste dit seulement où regarder.

## Quelle notification va où
Depuis la 1.68.0, chaque notification a un type, et **Réglages → Canaux → Notifications → Canaux par type de notification**
est un tableau : une ligne par type, une colonne par canal. Cochez où chaque type peut vous joindre. Par défaut :
- **Validations**, **Agents : une question, une décision, un problème** et **Agents : ce qui est fait** (un tour fini, un
  fichier envoyé, un objectif atteint) : notifications de l'app seulement ;
- **Rappels, routines et briefings** : les canaux cochés dans *Canaux utilisés* ;
- **Sécurité** (connexions échouées, un lien partagé ouvert, un autre assistant appairé ou désappairé) : tous les canaux ;
- **Système** (une mise à jour, une sauvegarde échouée, des missions interrompues par un redémarrage, un transfert) :
  notifications de l'app et e-mail.

Un canal non coché dans *Canaux utilisés* reste coupé pour tous les types. La page **Notifications** de l'app les garde
toutes, quoi que dise le tableau. *Envoyer une notification de test* essaie tous les canaux utilisés.

## Moins de notifications, et une nuit silencieuse
Depuis la 1.289.0, ce qui a besoin de vous sonne tout de suite, et ce que vos agents ont seulement *fait* attend une heure au plus, pour arriver en
un seul message. Ce que vous lisez dans l'app entre-temps ne sonne pas. De 23 h à 8 h, rien ne sonne sauf la sécurité et vos rappels : le reste
arrive à 8 h, en un seul message, avec d'abord ce qui vous attend. La page **Notifications** a tout, tout de suite, même la nuit.
Dans **Réglages → Canaux → Notifications** : *Silence la nuit* prend deux heures (`22-7`) ou `off` ; *Regrouper ce que vos agents ont fait* prend des
minutes, 0 pour chacun tout de suite. Si le travail de fond de l'assistant est arrêté, rien n'attend : chaque notification part tout de suite.

## Validations
Une demande de validation dit ce qui est demandé et son numéro : validez-la ou refusez-la dans l'app, sous la
conversation d'où elle vient (la notification l'ouvre). La même action redemandée pendant que la première demande attend ne crée pas de seconde demande.
Une commande que vous avez validée dans un espace Confidentiel (le bac à sable avec internet) s'exécute sans vous être
redemandée ; de même un script modifié depuis votre dernière validation, ou un script enregistré après la lecture d'un
contenu écrit par d'autres : la demande montre son code dans *Voir le détail*, et votre validation vaut pour ce code
seulement (modifié avant votre réponse, il ne s'exécute pas). Une demande contient toujours la commande ou le code entier,
même quand le résumé n'en montre que le début (*… more characters: see the details*) : deux commandes qui ne diffèrent
qu'après ce début font deux demandes.

## Vos agents de code
Le tableau des agents compte les sessions dans *À vous* sur l'entrée **Agents** et sur sa
première page. **Me notifier**, en haut du tableau, choisit ce qui est aussi envoyé en notification : *Demandes
d'autorisation* (par défaut), *Autorisations et tours terminés*, ou *Aucun*.

## Rapports de vos agents
Depuis la 1.45.0, vos agents de code rendent compte sur le tableau (Agents). Le nombre rouge sur l'entrée
**Agents** compte les sessions dans *À vous* ; le réglage **Me notifier** du tableau choisit ce qui arrive sur votre
téléphone (voir plus haut). L'interrupteur *Rapports de la flotte* de l'orchestrateur cloud est parti avec lui.

## Telegram
Créez un bot avec @BotFather, mettez son jeton dans Réglages → Telegram, écrivez au bot : il répond
avec votre identifiant, à mettre dans la liste des identifiants autorisés.
Les messages partent sans aperçu des liens : sinon Telegram ouvrirait les adresses qu'ils contiennent.

## Signal
Il faut un numéro dédié à l'assistant (une carte prépayée ou une eSIM qui reçoit un SMS).
Réglages → Signal : le numéro de l'assistant et le vôtre, puis l'enregistrement :
- installation simple : `sudo talixio signal register`, puis `sudo talixio signal verify 123456` ;
- sous Docker : `docker exec -it talixio-<vous> talixio signal register`, puis `… verify 123456`, puis `docker restart talixio-<vous>`.
Si un captcha est demandé : https://signalcaptchas.org/registration/generate.html, puis
`register --captcha 'signalcaptcha://…'`.

## E-mail
Écrire à l'assistant par e-mail, et recevoir ses messages : Réglages → E-mail (SMTP, IMAP, expéditeurs autorisés).
Les messages de l'assistant (routines, briefing, rapports, réponses) arrivent mis en page : une carte avec le titre,
l'espace et sa couleur, les titres, listes, tableaux et liens du message, et un bouton qui ouvre l'app.
Pour que les liens et le bouton fonctionnent, l'app doit connaître son adresse : l'ouvrir une fois dans le navigateur suffit
(ou Réglages → adresse publique). Un e-mail que l'assistant vous envoie à vous seul depuis votre propre boîte (un récap
d'actualités) a la même présentation ; ceux envoyés en votre nom à d'autres personnes restent sobres, sans ce cadre. Tous suivent
la largeur de l'écran, téléphone ou ordinateur ; une longue adresse web dans le texte s'affiche sous le nom de son site.

**Expéditeurs vérifiés.** Avec *Exiger un expéditeur vérifié (SPF/DKIM)* coché (par défaut), l'assistant ne répond qu'aux
e-mails vérifiés par votre serveur de mail. Depuis la 1.35.35, il lui faut aussi le *Nom de votre serveur de mail dans
Authentication-Results* (réglages avancés) : le premier mot de la ligne `Authentication-Results:` que votre serveur ajoute
à un e-mail reçu (ouvrez la source d'un e-mail reçu, par ex. `mx.example.com`). Sans lui, aucun e-mail n'obtient de réponse
et *Réglages → Canaux* le signale, avec le nom donné par le dernier e-mail reçu : un expéditeur pourrait sinon écrire une ligne qui imite
celle de votre serveur. Inutile avec Gmail et Microsoft 365 (reconnus au nom du serveur IMAP). Sur un serveur à plusieurs,
la page d'administration peut le renseigner une fois pour tous (*Réglages* → *Mails reçus*) ; le réglage de
chacun l'emporte.
Les e-mails de l'assistant ne chargent aucune image extérieure à l'ouverture : une image apparaît comme un lien vers elle.

## Boîtes Outlook / Microsoft 365
Microsoft supprime les mots de passe pour SMTP et IMAP (smtp.office365.com, outlook.office365.com) ; beaucoup
d'organisations les refusent déjà (« 535 5.7.3 Authentication unsuccessful » ou « 5.7.30 »). Connectez-vous
plutôt avec le compte Microsoft :
1. Configurez l'application Microsoft sous Réglages → *Calendrier* → *Outlook / Microsoft 365* (étapes 1 à 5),
   et ajoutez les autorisations déléguées *SMTP.Send* et *IMAP.AccessAsUser.All*.
2. Dans les réglages e-mail (ceux de l'assistant, ou de votre boîte), *Connexion* → *Compte Microsoft 365 (OAuth)* : les serveurs
   passent à ceux de Microsoft (smtp.office365.com, outlook.office365.com) ; enregistrez. Le jeton du compte n'est
   envoyé qu'aux serveurs de Microsoft.
3. Appuyez sur *Se connecter avec Microsoft* et connectez-vous avec le compte de cette boîte. Laissez le mot de passe vide.
   De retour dans les Réglages, vous lisez *Connecté en tant que …*. Si le bouton est toujours là, la raison
   de l'échec s'affiche dessous (secret de l'application faux ou expiré, autorisation non accordée…).
L'adresse de l'assistant, votre boîte et le calendrier ont chacun leur propre connexion.
Dans le centre d'administration Microsoft 365, *SMTP authentifié* doit rester activé pour la boîte
(Utilisateurs → l'utilisateur → Courrier → Gérer les applications de messagerie), même avec cette connexion.

## Boîtes Gmail
Google refuse le mot de passe de votre compte Google en IMAP et SMTP (« Application-specific password required »).
Utilisez plutôt un mot de passe d'application :
1. Activez la validation en deux étapes sur le compte Google (myaccount.google.com → Sécurité).
2. Créez un mot de passe d'application sur https://myaccount.google.com/apppasswords (nom libre, par ex. « Talixio »).
3. Dans les réglages e-mail : serveur IMAP *imap.gmail.com*, port 993 ; serveur SMTP *smtp.gmail.com*, port 465
   (laissé vide, le serveur SMTP devient smtp.gmail.com tout seul) ; utilisateur = votre adresse Gmail complète ;
   mot de passe = les 16 lettres du mot de passe d'application (avec ou sans les espaces). Enregistrez, puis *Vérifier maintenant*.
Si le mot de passe est refusé, le message sous la boîte dit maintenant quoi faire. Sur un compte Google Workspace,
l'administrateur peut désactiver l'IMAP ou les mots de passe d'application : demandez-lui si la page des mots de
passe d'application indique qu'ils ne sont pas disponibles.

## ntfy
Une autre façon de recevoir les notifications : Réglages → *ntfy*, avec un sujet long et aléatoire.

## Notifications sans contenu
Réglages → *Notifications sans contenu* : « Nouveau message dans … » au lieu du début de la réponse.
C'est automatique dans les espaces Confidentiels et Secrets.

Seuls les expéditeurs autorisés reçoivent une réponse, sur tous les canaux.
