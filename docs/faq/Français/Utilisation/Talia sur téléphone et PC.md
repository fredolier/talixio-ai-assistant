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
4. Ouvrez Talia et reliez-la, une seule fois (ci-dessous).

### Relier le téléphone
- **Avec un PC** : ouvrez-y l'assistant, *Réglages* → *Sécurité* → *Connecter un téléphone*. Dans Talia, touchez *Scanner le code* et
  visez l'écran.
- **Avec le téléphone seul** : sur la page de téléchargement, touchez *Connecter Talia sur ce téléphone*. Talia montre l'adresse et demande
  avant de se relier.
- **Sans l'appareil photo** : dans Talia, *Saisir l'adresse à la main*, puis le code de six signes écrit sous le QR code.

Un code sert une fois, pendant deux minutes. Après la mise à jour d'une ancienne Talia, le téléphone reste en général relié.

Autorisez ensuite le micro, puis touchez la lumière pour parler. Le clavier, en haut, permet d'écrire à la place.

### Ce que fait l'appli
- Elle dit une réponse courte et montre le reste en cartes. Une décision montre *Oui* et *Non*.
- Une action acceptée à la voix attend dix secondes : dites « stop » ou touchez *Annuler*.
- Dans ses réglages (en haut à droite) : répondre au mot « Talia », lire à voix haute, réécouter toute seule, réponses rapides, sons.
- *À toi*, en bas à gauche, liste ce qui vous attend. Ouvrez une ligne pour décider, choisir une réponse ou écrire la vôtre.
- *Objectifs*, en bas à droite, montre ce que vos agents font avancer et où ils en sont. Ouvrez-en un pour le détail, ou pour l'arrêter.
- Les fichiers et l'enregistrement d'une réunion sont dans l'assistant : réglages, *L'assistant complet*.

### Déconnecter
Dans les réglages de Talia, *Déconnecter ce téléphone*. Téléphone perdu : sur votre PC, *Réglages* → *Sécurité*, retirez « Talia ».

### Changer l'adresse
Si votre assistant a déménagé, ou si vous en utilisez un autre :
- dans Talia : les réglages, *Mon assistant*, **Changer** ;
- ou gardez le doigt sur l'icône de Talia, sur l'écran d'accueil, puis **Changer d'adresse**.

Talia ne garde une adresse que si un assistant y répond. Pas besoin de désinstaller.

Quand une nouvelle version existe, l'appli la propose dans ses réglages.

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
