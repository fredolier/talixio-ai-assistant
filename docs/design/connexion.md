# Connexion sur téléphone et entre assistants : diagnostic et proposition

Proposition du 2026-12-12, après le retour de Frédéric : l'app installée sur Android redemande le mot de passe à chaque
lancement, et « Se connecter » ne fait rien. La même adresse dans le navigateur fonctionne. Rien de la partie 2 n'est
construit en 1.99.2, qui ne contient que la correction de la partie 1 ; l'étape C l'est en 1.100.0.

## 1. Diagnostic (corrigé en 1.99.2)

- **Le cookie de session était `SameSite=Strict`.** Un navigateur n'envoie un tel cookie que si la navigation vient du
  site lui-même. Un lancement depuis l'écran d'accueil, ou depuis une autre app (un lien dans Telegram, une
  notification), n'est pas toujours compté comme tel : Firefox pour Android ne l'envoie pas. Sur une app installée
  depuis Chrome, je n'ai trouvé aucune source qui le confirme.
- **Ce que la personne voit :**
  1. La page arrive sans cookie, donc le serveur écrit `data-session="0"` et l'app affiche la connexion d'emblée.
  2. Après « Se connecter », le mot de passe est accepté, mais la requête suivante peut revenir sans cookie (401).
  3. L'app réaffiche alors la connexion avec « Veuillez vous connecter » : on croit que rien ne s'est passé.
- **Pourquoi le navigateur marche :** une adresse tapée dans la barre compte comme venant du site, donc le cookie est
  envoyé.
- **La correction :**
  - Le cookie devient `SameSite=Lax` : il part avec toute ouverture de l'app.
  - Ce que Strict empêchait encore, une requête à l'API envoyée par un autre site ou par un assistant voisin en
    sous-domaine, est refusé grâce à l'en-tête `Sec-Fetch-Site` (403). Un test rejoue cette attaque
    (`tests/more/signin_app.php`).
  - Si une fenêtre ne garde toujours pas la connexion, la page le dit au lieu de se réafficher.
- **Non vérifié sur un vrai téléphone.** À vérifier après la mise à jour :
  1. supprimer l'app ;
  2. ouvrir l'adresse dans Chrome et se connecter ;
  3. réinstaller l'app (⋮ → *Installer l'application*) ;
  4. la fermer, puis la rouvrir : elle doit rester connectée.

## 2. Proposition : se connecter sans taper le mot de passe

Le mot de passe donné par la page d'administration est long et aléatoire (le « token »). Le taper sur un téléphone est
pénible, et c'est la seule porte d'entrée. Je propose trois étapes, chacune livrable seule.

### Étape A : appairer un téléphone par QR code (recommandée en premier)

- **Le parcours :**
  1. Sur l'ordinateur déjà connecté, aller dans Réglages → **Appareils** → **Connecter un téléphone**.
  2. Un QR code s'affiche. Il contient un lien à usage unique, valable 2 minutes.
  3. Le téléphone le scanne avec l'appareil photo.
  4. L'assistant s'ouvre, connecté, et propose « Installer l'application ».
- **Chaque appareil a sa session, nommée** (« Chrome sur Android », « Firefox sur Linux »). La liste dit la dernière
  activité de chacune, et chacune se révoque seule. Aujourd'hui, se déconnecter partout demande de changer le mot de
  passe.
- **La connexion en deux étapes reste exigée** pour le premier appareil. Un appareil appairé hérite de la confiance de
  celui qui l'a appairé.
- **Ce qui existe déjà :** le principe de ticket court existe (`Links` pour passer d'un assistant à l'autre, `/sso`).
  Il faut une table des sessions par appareil, au lieu des seuls fichiers de session PHP.

### Étape B : clés d'accès (empreinte ou visage)

- Après une première connexion, l'app propose « Se connecter avec l'empreinte » (WebAuthn, les passkeys d'Android et
  d'iOS). Les fois suivantes, il n'y a plus de mot de passe à taper.
- Le mot de passe reste en secours.
- **Mode chemin** (`domaine/fred/`, `domaine/thread/`) : tous les assistants partagent le même identifiant de site
  (le domaine). Chaque assistant garde ses propres clés, et le téléphone propose la bonne.
- **Mode sous-domaine** : une clé par sous-domaine.
- **Ce qu'il faut ajouter :** une bibliothèque de vérification WebAuthn côté PHP (à choisir, ou à écrire : la
  vérification ES256/RS256 est courte), et des tests avec un authentificateur simulé (Playwright le permet).

### Étape C : un portail pour plusieurs espaces

- Frédéric se connecte surtout à un assistant, mais peut en ouvrir d'autres. Aujourd'hui, chaque assistant est une app
  à part, avec son mot de passe et sa propre installation.
- **Mode chemin :**
  - La racine du domaine (aujourd'hui « Ouvrez l'adresse qu'on vous a donnée ») devient un portail : la liste des
    assistants auxquels **cet appareil** s'est connecté, retenue sur l'appareil, et l'ouverture directe du dernier
    utilisé.
  - On installe **une seule** app « Talixio » (portée `/`). Passer d'un assistant à l'autre se fait dans l'app, sans
    nouvel onglet.
  - Le passage utilise les tickets `Links` déjà en place, entre assistants reliés : se connecter à un assistant ouvre
    les autres sans redemander le mot de passe.
- **Mode sous-domaine :** chaque assistant est une origine à part. Le portail ne peut pas les ouvrir dans la même app,
  mais il peut ouvrir chacun connecté, par ticket.
- **Rappel de la FAQ :** le mode chemin met tous les assistants dans la même origine web. Un portail commun ne convient
  donc qu'à des assistants qui se font confiance (les siens).
- **Plus tard :** une vraie identité commune à la flotte (un compte qui donne accès à plusieurs assistants) demanderait
  des comptes dans la page d'administration. C'est la même question que la co-édition à plusieurs (ROADMAP).

### Ordre proposé

1. **Vérifier la 1.99.2 sur le téléphone.** Si elle ne suffit pas, chercher pourquoi avant toute autre chose
   (navigateur, mode chemin ou sous-domaine, adresse http ou https).
2. **A**, l'appairage par QR code et la liste des appareils : une livraison. C'est ce qui supprime la saisie du mot de
   passe.
3. **B**, les clés d'accès : une livraison.
4. **C**, le portail : une livraison, après la décision ci-dessous.

### Décision (2026-12-12)

Frédéric : « 1 seule connexion pour tous les espaces », et les trois propositions. L'ordre devient :

1. **C, une seule connexion (livrée en 1.100.0).** Le mot de passe sur un assistant ouvre aussi, en arrière-plan,
   tous ceux qui lui sont liés (un ticket `Links` chacun, présenté par `/sso?bg=1`). Déconnecté de l'un, sa page de
   connexion propose d'entrer par un autre encore connecté (`?go=`). La racine du serveur liste les assistants que cet
   appareil a ouverts. Une seule app installée, en mode chemin, existait déjà (portée `/` quand des assistants sont liés).
2. **A, l'appairage par QR code et la liste des appareils (livrée en 1.102.0).** Réglages → Sécurité → *Appareils* →
   *Connecter un téléphone* : un QR code à usage unique (2 minutes, gardé haché sur le serveur, passé après un `#`).
   Le téléphone touche *Connecter cet appareil* (un bouton plutôt qu'une entrée directe : un aperçu de lien qui ouvrirait
   l'adresse ne consomme pas le code). Chaque connexion est un appareil de la liste, révocable seul ou « tous les
   autres ». Les sessions d'avant la 1.102.0 restent valides et entrent dans la liste à leur requête suivante.
3. **B, les clés d'accès (livrée en 1.108.0).** Après une connexion par mot de passe, l'app propose une fois de créer une
   clé d'accès (WebAuthn, vérification de la personne exigée) ; la page de connexion la propose ensuite en premier. Elle
   vaut mot de passe et code d'authentification. Vérification ES256/RS256 écrite en PHP (`src/Web/Passkeys.php`, `src/Web/Cbor.php`),
   attestation « none ». Chaque clé garde l'adresse où elle a été créée ; changer le mot de passe les supprime toutes.
   Réglages → Sécurité → *Clés d'accès* les liste et les supprime. Navigateur du téléphone visé : Chrome sur
   Android.

Reste à faire pour C : se déconnecter de tous à la fois ; le portail en mode sous-domaine (autre origine : il faudrait
que le serveur connaisse l'appareil, pas seulement le navigateur).

### Questions pour Frédéric

- Les espaces de la flotte sont-ils en mode chemin (`domaine/thread/`) ou en sous-domaines (`thread.domaine`) ?
- ~~Quel navigateur sur le téléphone~~ : Chrome (réponse du 2026-12-13).
