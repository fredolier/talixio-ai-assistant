# Télécharger Talia sur votre téléphone et votre PC

Talia est votre assistant à la voix. Elle s'utilise dans le navigateur (*Plus* → *Talia*), et elle a sa propre appli pour
Android et un programme pour Windows.

## Où la télécharger
- Votre nom en bas à gauche → *Mon compte* → **Télécharger Talia** (sur téléphone : *Plus* → *Mon compte*).
- Ou *Réglages* → **Télécharger Talia**, en haut de la page.
- Ou sur l'écran de Talia, sous la lumière. Si vous avez touché *Plus tard*, le bloc est dans ses réglages (la roue dentée),
  *Mes appareils*.

La première fois, votre serveur va chercher le fichier : quelques secondes, puis le téléchargement part tout seul.

## Sur un téléphone Android
1. Ouvrez cette page sur le téléphone et touchez *Télécharger Talia pour Android*. Depuis un ordinateur, scannez le QR code.
2. Ouvrez le fichier téléchargé. Android demande une fois d'autoriser les installations depuis ce navigateur : acceptez.
3. **Un Samsung refuse ?** Le *Bloqueur automatique* arrête les applis qui ne viennent pas d'un magasin : Paramètres →
   *Sécurité et confidentialité* → *Bloqueur automatique*, désactivez-le, installez, puis réactivez-le. Il peut aussi arrêter les mises
   à jour de Talia : même geste.
4. Talia s'ouvre toute seule sur votre assistant. Connectez-vous comme dans le navigateur. Si elle demande l'adresse, elle est
   écrite sous le bouton, avec *Copier*.

### Changer l'adresse
Si Talia montre une mauvaise page, ou si votre assistant a déménagé :
- dans Talia : la roue dentée, *Mes appareils*, **Changer l'adresse de l'assistant** (aussi sur la page de connexion) ;
- ou gardez le doigt sur l'icône de Talia, sur l'écran d'accueil, puis **Changer d'adresse**.

Talia ne garde une adresse que si un assistant y répond. Pas besoin de désinstaller.

Quand une nouvelle version existe, l'appli la propose dans les réglages de Talia, *Mes appareils*.

*Installer l'application* (Réglages → Essentiel) est autre chose : cela met l'assistant lui-même sur votre écran d'accueil.

## Sur un PC Windows
1. Touchez *Télécharger talia-pc.exe*.
2. Touchez *Connecter ce PC* et lancez la commande affichée dans un terminal, dans le dossier du programme (elle sert une fois,
   pendant 2 minutes).
3. Lancez `talia-pc` : il écoute « Talia » et répond à voix haute.

Mauvaise adresse, ou un autre assistant : relancez la commande de *Connecter ce PC*, elle remplace la première.

## Sur iPhone
Il n'y a pas encore d'appli : Talia s'utilise dans le navigateur.

## « Pas encore sur ce serveur »
La personne qui gère le serveur a coupé la récupération de Talia (`TALIXIO_TALIA_BUILD=off`), ou l'a installé d'une autre façon :
elle met alors `TALIXIO_TALIA_BUILD=on`.
