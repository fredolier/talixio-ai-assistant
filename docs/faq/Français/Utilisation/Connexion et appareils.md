# Connexion et appareils

- **Tout sur une page (1.256.0) :** votre nom en bas à gauche → **Mon compte** (sur téléphone, *Plus* → *Mon compte*). Elle montre
  vos assistants reliés, votre façon de vous connecter et ce qui est activé, vos appareils, ce qu'il reste de votre IA, la
  langue et le thème. Touchez une ligne pour la changer. « Votre mot de passe suffit pour ouvrir cet assistant » veut dire que
  rien d'autre ne le protège : ajoutez une clé d'accès ou un code par mail.
- **Là où vous êtes connecté :** *Confidentialité* → *Connexion et autorisations*
  (ou Réglages → *Sécurité*), onglet **Appareils**. Chaque connexion
  est un appareil, nommé d’après son navigateur et son système (« Chrome sur Android », « Firefox sur Linux »), avec la
  façon dont il est entré (le mot de passe, un appairage, une clé d’accès, un autre de vos assistants) et sa dernière
  activité.
- **Déconnecter un appareil :** *Se déconnecter* sur sa ligne. Le mot de passe lui est redemandé à sa prochaine requête.
  *Déconnecter les autres appareils* le fait pour tous sauf celui que vous utilisez. Se déconnecter depuis un appareil le
  retire de la liste.
- **Connecter un téléphone sans taper le mot de passe :**
  1. Sur un appareil déjà connecté (votre ordinateur), ouvrez **Appareils** → **Connecter un téléphone ou un PC**. Un QR code
     s’affiche.
  2. Scannez-le avec l’appareil photo du téléphone et ouvrez le lien.
  3. Sur le téléphone, touchez **Connecter cet appareil**. Il est connecté, et l’installation de l’application lui est
     proposée.
  - Le code sert une fois, pendant 2 minutes. L’ordinateur dit quel téléphone est entré, et celui-ci apparaît dans la
    liste.
  - Aucun code d’authentification n’est demandé au téléphone : il hérite de la confiance de l’appareil qui a montré le
    code. Ne montrez le code qu’à votre propre téléphone.
  - Le lien porte le code après un `#` : il n’arrive jamais dans un journal de serveur ni chez un autre site.
  - Changer le mot de passe déconnecte tous les autres appareils, et les codes pas encore utilisés ne marchent plus.
- **Se connecter avec l’empreinte ou le visage (clés d’accès, 1.108.0) :**
  - Après une connexion par mot de passe, un téléphone ou un ordinateur qui sait vérifier une empreinte ou un visage
    propose une fois « Vous connecter avec votre empreinte ou votre visage la prochaine fois ? ». **Créer une clé
    d’accès** demande l’empreinte (ou le visage, ou le code de l’appareil), et c’est tout. Vous pouvez aussi en créer une
    dans Réglages → *Sécurité*, onglet **Clés d’accès**.
  - La fois suivante, la page de connexion affiche d’abord **Se connecter avec une clé d’accès** : touchez le capteur,
    vous êtes connecté. Ni mot de passe, ni code d’authentification : la clé d’accès est quelque chose que vous avez
    (l’appareil) et quelque chose que vous êtes (l’empreinte).
  - Sur Android avec Chrome, la clé est gardée par le Gestionnaire de mots de passe de Google.
  - La clé reste sur l’appareil ; ce serveur n’en garde que la partie publique. Une clé d’accès ne marche qu’à l’adresse
    où elle a été créée (un site qui imite celui-ci ne peut pas s’en servir).
  - Les clés d’accès demandent l’application ouverte à son nom, en HTTPS (pas à une adresse IP).
  - **Clés d’accès** les liste, chacune avec son appareil et sa dernière utilisation ; **Supprimer** en retire une (cet
    appareil redemande le mot de passe). Le mot de passe marche toujours. Le changer supprime toutes les clés d’accès ;
    activer ou couper le code d’authentification les garde.
- **Un code par mail (1.249.0) :** Réglages → *Sécurité*, onglet **Code par mail**.
  - Après votre mot de passe, un navigateur que l’assistant ne connaît pas demande un code à 6 chiffres envoyé à votre adresse.
    Tapez-le, il n’y a pas de bouton à presser. Quelqu’un qui apprend votre mot de passe ne peut toujours pas entrer.
  - Il n’est plus demandé dans ce navigateur pendant 30 jours. Décochez la case sur un ordinateur qui n’est pas le vôtre.
  - Le code sert une fois, pendant 10 minutes, dans le navigateur qui l’a demandé. *Envoyer un autre code* est possible après
    30 secondes.
  - Pour l’activer : votre adresse, le code reçu, votre mot de passe. Vos autres appareils se reconnectent une fois.
  - La messagerie de l’assistant doit d’abord être réglée (*Canaux*). Quand votre administrateur exige le code, c’est le serveur
    qui l’envoie, et il ne peut pas être désactivé ici.
  - Avec une application d’authentification, c’est son code qui est demandé et aucun mail ne part. Une clé d’accès n’en a pas
    besoin.
- **Durée d’une connexion (1.249.0) :** même page, onglet **Durée d’une connexion** : de 8 heures à 90 jours, comptés depuis la
  connexion, sur chaque appareil. Par défaut, vous restez connecté tant que vous revenez dans les 30 jours.
- **Assistants liés :** un téléphone appairé à l’un de vos assistants peut entrer dans les autres par celui-ci (leur page
  de connexion le propose), voir *Plusieurs personnes sur un serveur*.
