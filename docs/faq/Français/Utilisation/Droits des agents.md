# Droits des agents

**Droits des agents** (menu, **Agents**, puis *Droits* ; sur téléphone, *Agents* est dans *Plus*) montre toutes les règles qui retiennent vos agents, en clair, et vous
laisse assouplir ou durcir chacune. (1.284.0)

## Lire une ligne
Chaque règle dit ce qu'elle couvre. Dessous, seulement ce qui est utile : qui l'a changée (*Votre choix*, *Votre organisation*) et combien de
fois un agent vous a sollicité à cause d'elle en 30 jours. Rien d'écrit : elle est comme au départ. **Ce qui vous sollicite le plus** mène tout droit aux règles à revoir.

## Moins de questions techniques
Avec une flotte d'agents, **Points techniques qui peuvent être défaits** est allumé au départ : la session reçoit la consigne de faire ce qu'elle recommande et de le noter. L'argent, les accès,
la production, une suppression, une maquette à approuver ou ce qui est irréversible vous revient toujours. (1.308.0)

Pour aller plus loin :
1. Mettez **L'assistant répond aux agents à votre place** sur *Oui*. D'ici là, ce à quoi il peut répondre seul est replié dessous, car cela ne compte pas encore.
2. Mettez *Détail technique* sur *Répondre, puis me le dire*, puis *La conception* si vous le souhaitez.

Pour les questions de produit, mettez *Les questions de produit couvertes par une règle confirmée* sur *Sans demander* : il y répond seul, d'après une règle que vous avez confirmée, et vous le dit. (1.300.0)

L'assistant ne répond que s'il est assez sûr. Le reste vous attend toujours dans *À traiter*.

## Laisser les agents enregistrer et envoyer leur travail
Mettez **Enregistrer son travail et envoyer sa branche** sur *Sans demander*. `git add`, `git commit` et l'envoi d'une branche de travail
nommée dans la commande, comme `claude/fix-menu`, passent alors sans question. La branche principale, un envoi forcé, une étiquette de
version, une fusion ou un déploiement vous sont toujours demandés.

Une session de votre flotte d'agents n'en a pas besoin : la flotte envoie sa branche après chaque réponse.

## Laisser votre flotte d'agents fusionner
**Fusionner leur travail** énumère les dépôts de votre flotte d'agents, avec un choix pour chacun, *Me demander* au départ. Sur *Sans demander*,
la flotte fusionne ce qu'une session a fini, seulement si tous les contrôles sont verts, et jamais ce qui touche aux contrôles, aux règles des
agents ou à un secret. Le dépôt d'un client n'a pas ce choix. Si une fusion publie ou installe quelque chose dans ce dépôt, cela part sans vous :
laissez ceux-là sur *Me demander*. Une notification vous dit chaque fusion, et les dernières sont affichées là avec leur pull request, où une fusion s'annule.
Il faut la version 0.85.0 de votre flotte d'agents. Une session déjà ouverte ne peut fusionner qu'une fois rouverte ; l'éteindre vaut
tout de suite. Un dépôt fermé puis rouvert revient sur *Me demander*. (1.286.0)

### Accepter une seule fusion, d'un toucher
Sur *Me demander*, la flotte vérifie ce qu'une session a fini, puis vous pose la question : « Accepter une fusion dans … » vous attend dans *Pour vous*,
dans Talia comme dans l'application, avec la page de la fusion. Vous pouvez aussi dire « fusionne » pour revoir la demande. Dit à voix haute, votre oui demande encore un toucher.
Il vaut pour ce travail-là, une fois : si l'agent a continué depuis, rien n'est fusionné et la question revient. La flotte revérifie tout avant de fusionner, et
une notification vous dit ce qu'il en est, en quelques minutes.
Ce qui change les contrôles, les règles des agents, un déploiement ou un secret ne se demande pas ainsi : vous le trouvez au même endroit, avec un lien, à
fusionner vous-même sur GitHub ou GitLab. Il faut la version 0.104.0 de votre flotte d'agents. (1.323.0)

## En le demandant
Écrivez ou dites « revois les règles de mes agents » : l'assistant dit ce qui vous sollicite le plus et propose. Il ne change rien avant
votre oui, sur une demande qui énumère chaque changement. *Les revoir ensemble*, sur la page, ouvre cette conversation.

## Ce qui reste à vous
La branche principale, les déploiements, les fusions (sauf par votre flotte d'agents là où vous les avez permises ou acceptées), les suppressions, les installations, l'argent au-delà du budget fixé, les réglages des
agents. Aucun réglage ni aucune phrase ne change cela. Si votre organisation veut que chaque action soit validée, sa règle l'emporte, et la ligne le dit.

## Revenir en arrière
Chaque choix peut être repris à tout moment. *Derniers changements* dit ce qui a changé, quand, et si c'était vous ou l'assistant.
