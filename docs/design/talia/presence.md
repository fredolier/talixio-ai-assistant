<!-- Talia's redesign (20/12/2026). The design team's synthesis: four Fable 5.2 experts (UX in the spirit of Don Norman, visual design after Jony Ive and Dieter Rams, a « Steve Jobs »-like product view, voice interaction), then a review of the mock-up. Lot 1 is built in 1.220.0, lot 2 in 1.222.0, lot 3 in 1.223.0, lot 4 in 1.224.0, lot 5 in 1.225.0 (the button names the action by the request's summary; divergences of lot 2: the cards come up when the answer is complete, the figure at the scale's largest step, 32 px; the thread on the device). -->

# Talia, le vrai design : synthèse et arbitrages

Équipe (Fable 5.2, nuit du 19 au 20/12) : expérience (esprit Don Norman) `ux.md`, direction visuelle (Jony Ive, Dieter
Rams) `design.md` + `design-swatch.html`, produit « à la Steve Jobs » `produit.md`, conversation vocale `voix.md`.
La maquette cliquable (téléphone et PC) qui applique ces arbitrages est hors du dépôt, avec les fichiers de chaque expert.

## En une phrase

**« Dis-le. Talia s'en occupe, et ne te dérange que pour ce qui compte. »** Talia devient une présence (une lumière
qui respire sur un écran vide), pas une page de réglages : elle répond en une phrase, pose une seule carte quand il
faut voir ou décider, puis se retire.

## Ce sur quoi les quatre sont d'accord

1. **L'écran actuel est un banc d'essai.** Le titre, la phrase d'explication, les cases à cocher, « Vérifier Talia »,
   les temps mesurés, l'essai des transcripteurs et le bloc de téléchargement quittent l'écran principal.
2. **Talia est un mode, pas une page du menu « Plus ».** L'appli Android s'ouvre sur elle ; dans l'assistant, elle
   devient la porte d'entrée. Le reste (chat, pilotage, bibliothèque) est « l'atelier » derrière elle.
3. **La voix mène, l'écran suit.** Aucune carte avant le premier mot de Talia ; une phrase courte dite, la preuve à
   l'écran.
4. **L'orbe ne ment jamais.** Elle suit le vrai niveau du micro quand Fred parle (l'analyseur existe déjà), et chaque
   état a une forme propre, lisible même sans couleur et sans animation.
5. **La sécurité se lit et s'entend dans la forme, jamais dans une lettre.** Les classes A/B/C restent dans le code,
   mais l'écran écrit le geste attendu et Talia le dit dans sa question.
6. **Rien à dire, c'est un compte rendu.** « Rien. Tout tourne. » Talia rend compte des écarts et des décisions, pas
   de l'activité des agents.
7. **Le risque numéro un est la lenteur**, avant toute beauté : premier signe en moins de 300 ms, premier mot visé en
   moins de 2,5 s (objectifs proposés, pas encore mesurés chez Fred).

## Les arbitrages (là où ils divergeaient)

| Sujet | Propositions | Tranché | Pourquoi |
|---|---|---|---|
| Thème | Design : sombre par défaut pour Talia | **Sombre par défaut** sur l'écran Talia, clair si Fred a choisi le thème clair | Une lumière se voit dans le noir ; OLED du S25 ; la carte devient la seule surface éclairée |
| Place de l'orbe au repos | UX : tiers haut ; Design : aux deux tiers, sous le pouce | **Sous le pouce** (deux tiers de la hauteur) | Toute l'orbe est le bouton ; le S25 Ultra est grand |
| Où va l'orbe quand une carte arrive | UX : en haut ; Design : rangée en bas | **Rangée en bas, au centre du socle** (64 px) | Elle reste sous le pouce, elle « se pousse pour montrer » |
| Navigation | UX : 3 onglets Talia, À toi, Objectifs ; Design : Avant, orbe, Stop | **Socle à trois places : « À toi » (avec son chiffre) · orbe · « Objectifs »** ; le fil du jour en tirant vers le bas | Une seule file de ce qui attend Fred ; aucune quatrième entrée |
| Stop | UX : bouton fixe ; Design : l'orbe elle-même | **Les deux** : l'orbe arrête quand Talia écoute, réfléchit ou parle, et une pastille « Stop » apparaît juste au-dessus, toujours au même endroit | Le réflexe le plus important doit se voir |
| Classes A/B/C à l'écran | Design : pastille lettrée ; UX et voix : jamais nommées | **Jamais de lettre** : une pastille à symbole et la phrase « Un oui suffit » / « Touche pour envoyer » / « Dans les approbations seulement » | Fred n'a pas à apprendre un code ; A sert déjà aux options |
| Classe C | Design : aucun bouton d'accord dans Talia | **Aucun bouton d'accord** : un seul « Ouvrir dans les approbations » | Plus strict que l'existant, et plus clair |
| Bouton d'accord | UX : il nomme l'action | **« Envoyer à client X », « Noter jeudi 10 h »**, le numéro en petit | Fred sait ce qui part avant de toucher (le serveur doit fournir verbe et destinataire : à vérifier) |
| Options des questions d'agents | Voix : dites par leur mot | **Dites par leur mot** (« garder ou retirer »), lettres seulement à l'écran ; Talia accepte le mot, « la première » ou la lettre | « A » se reconnaît mal à l'oral |
| Sons | Produit : 4 ; Voix : 5 ; UX : 7 | **Cinq** : j'écoute, pris, à toi, raté, et **fait** (nouveau, quand une action part vraiment) | Aujourd'hui « envoyé » et « j'ai fini de parler » sonnent pareil |
| Vibrations | UX : une par transition ; Produit : pas à chaque étape | **Même grammaire que les sons, seulement écran éteint, en poche, en réunion ou sur la montre** | Utile sans regarder, fatigant sinon |
| Éveil sans suite | UX : 8 s ; Voix : 5 s | **5 s, sans son ni mot**, la question en attente rejoint « À toi » | Un éveil par accident ne doit rien coûter |
| Attente | UX, voix, design | **« Je regarde. » à 2 s** seulement si rien n'est venu ; compteur discret à 8 s ; battement très bas toutes les 10 s ; **à 20 s, Talia rend la main** et prévient quand c'est prêt (à venir) | Jamais compter les secondes à voix haute |
| « stop » | Voix | **Garde ses deux effets** (se taire et annuler), **« silence » ajouté** pour se taire sans rien annuler (à venir) | Ne pas casser un réflexe déjà appris |
| Cartes sur téléphone | UX et design : une à la fois | **Une réponse à la fois** ; une question, un accord ou un geste ne disparaît jamais seul : réglé, il se replie en une ligne ; sinon il va dans « À toi » | Rien de ce qui attend Fred ne se perd par défilement |
| Réglages | UX : 4 groupes + page appareils ; Design : 3 groupes | **Une feuille qui monte du bas, trois groupes** : *Ma façon de parler* (mains libres, lire à voix haute, voix, sons, réponses rapides, mot d'éveil) · *Mes appareils* (Android, PC, plus tard la montre) · *Diagnostic* (Vérifier Talia, temps, essai des transcripteurs) | Des interrupteurs, pas des cases |
| Installation | Produit : le vrai premier écran | **Une carte « Avoir Talia partout » à la première ouverture**, tant qu'aucun appareil n'est appairé (QR pour le téléphone, bouton pour le PC), puis dans *Mes appareils* | Fred ne la trouvait pas (corrigé en 1.219.0, à rendre évident) |
| Trajet et réunion | UX | **Des situations, pas des cases** : « je conduis », « mode réunion », ou appui long sur l'orbe | Ils se voient tant qu'ils durent |
| PC grand écran | UX et design | **Trois zones** : la présence à gauche (orbe 200 px, sa phrase, Stop), la toile de cartes au centre (côte à côte), « À toi » en colonne repliable à droite | Un tableau de bord fabriqué par la conversation, qui se remplace à la demande suivante |
| Talia parle la première | Voix et produit | **Le matin seulement** (premier déverrouillage ou « Talia, bonjour ») ; elle n'interrompt dans la journée que pour une décision qui bloque, un budget qui dérape ou un incident de sécurité, par le son « à toi » | Une Talia qui sollicite devient une notification de plus |
| Confidentiel sur talia-pc (haut-parleur) | Voix | **Jamais dit à voix haute** : « une demande confidentielle t'attend dans l'appli » | Un bureau n'est pas privé |
| Personnalité | Produit et voix | **Directrice de cabinet** : tutoie, une à trois phrases, résultat d'abord, un avis en une demi-phrase, ni excuses ni « autre chose ? », humour rare | Une Talia bavarde est coupée en une semaine |

## Les trois « waouh » à réussir (produit)

1. **La carte qui se dessine pendant qu'elle parle** : « qui me doit de l'argent ? », la phrase, l'orbe qui se range,
   le tableau qui monte. Possible aujourd'hui, il manque la chorégraphie.
2. **Le « oui » calme** : la question reformulée, « oui », l'anneau de dix secondes qui se vide, « stop » qui casse
   l'anneau : « Annulé, rien n'est parti ».
3. **Le point du matin** : « Bonjour Fred. Trois choses. » après une nuit de travail des agents. Le plus important.

## Ordre de construction proposé

Chaque lot est une PR de l'assistant, testée, que Fred fusionne.

1. **L'écran vide et l'orbe vraie** : retirer tout de l'écran principal vers la feuille de réglages, nouvelle orbe
   (lumière, couleur de qui parle, niveau du micro), sombre, carte d'installation à la première ouverture, Talia sort
   de « Plus » et devient l'entrée de l'assistant.
2. **La chorégraphie des cartes** : une à la fois, l'orbe se range, le fil du jour, cartes redessinées (chiffre,
   courbe, tableau).
3. **Les décisions lisibles** : carte d'accord qui écrit le geste, bouton nommé, anneau de 10 s visible, classe C sans
   bouton, options dites par leur mot, règles d'écriture parlée ajoutées au style de réponse, « silence », « répète »,
   « plus tard », « fin de réunion » accepté.
4. **« À toi » et « Objectifs »** en vraies listes, son « fait », vibrations dans l'appli Android.
5. **Le PC grand écran** en trois zones, puis le petit orbe présent dans tout l'assistant.

Plus tard : transcrire la réunion au fur et à mesure (aujourd'hui le son part au serveur toutes les 5 s, mais la transcription se fait à la fin), interrompre Talia en parlant pendant qu'elle parle, réponse différée avec notification, épingler une carte,
montre (après l'appli Android installée chez Fred).

## Les « non »

Pas de visage ni d'avatar ; aucun réglage sur l'écran principal ; pas de fil de messagerie comme écran principal ;
pas de tableau de bord permanent ; aucun chiffre technique hors diagnostic ; pas de notification d'activité des
agents ; le « oui » vocal ne s'élargit pas, les classes ne bougent pas ; pas de fonction montrée qui ne marche pas à
chaque fois.

## Ce que Fred tranche au réveil

1. Sombre par défaut sur l'écran Talia (recommandé).
2. Talia devient l'écran d'accueil de l'assistant et sort de « Plus » (recommandé).
3. Le lot 1 : je le code dans la nuit en PR ; rien n'est fusionné sans lui, et il peut le refuser.
