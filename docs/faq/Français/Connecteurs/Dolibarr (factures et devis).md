# Dolibarr : factures, devis et clients

L'assistant peut lire votre Dolibarr : qui vous doit de l'argent, quelles factures sont en retard, quels devis
sont encore ouverts, et où en est un client. Demandez « qui me doit de l'argent ? », « les factures impayées »,
« les devis en cours » ou « où en est le client Acme ? ».

Il lit, et depuis 1.202.0 il **prépare aussi les relances** et des **factures en brouillon**, toujours avec votre
accord. Il ne valide jamais (numéro définitif), n'envoie, ne paie ni ne supprime une facture : cela reste à vous, dans
Dolibarr.

## Relances de paiement
« relance les clients en retard » ou « prépare une relance pour Acme » : l'assistant lit les factures en retard, les
regroupe par client et écrit un e-mail par client (une première relance aimable jusqu'à 15 jours de retard, une
deuxième plus nette jusqu'à 45 jours, une relance formelle au-delà), à l'adresse de la fiche du client dans Dolibarr.
Chaque e-mail est une demande que vous approuvez avant qu'il parte, comme tout e-mail envoyé par l'assistant.

## Factures en brouillon
« fais une facture en brouillon pour Acme : deux jours d'audit à 450 € HT » crée une facture **brouillon** dans
Dolibarr, après votre accord sur la demande, qui montre le client, chaque ligne et les totaux. Dolibarr lui donne une
référence provisoire (PROV…) ; vous la vérifiez, la validez et l'envoyez dans Dolibarr. Un « oui » dit à Talia n'en
crée jamais : l'accord se donne à l'écran. Les brouillons demandent une seconde clé (ci-dessous), pour que la clé de
lecture reste en lecture seule.

## Des réponses sans le modèle
« qui me doit de l'argent ? » et « les factures impayées » (écrits, ou dits à Talia) sont répondus directement
depuis Dolibarr, sans interroger le modèle : le nombre de factures impayées, ce qui reste à encaisser et combien
sont en retard, puis une carte des factures en retard. Dans l'application web, les clients en retard sont nommés ; dans une messagerie (Telegram,
Signal…), ils ne le sont qu'au niveau Interne, sinon vous avez les totaux.

Les autres questions (un client, les devis, les chiffres du mois) passent par le modèle, qui appelle l'outil
`dolibarr`. Ce que renvoie Dolibarr compte comme écrit par d'autres : une action demandée juste après demande
votre accord.

## Mise en place
1. Dans Dolibarr, activez le module **API REST** (Accueil → Configuration → Modules).
2. Créez un utilisateur avec des **droits de lecture seulement** sur les factures, les devis et les tiers, et
   donnez-lui une clé API (fiche de l'utilisateur → Clé API).
3. Dans l'assistant, **Réglages → Comptes connectés → Dolibarr** : l'adresse de Dolibarr (par exemple
   `https://erp.example.com`) et cette clé.
4. Pour les factures en brouillon (facultatif) : un second utilisateur Dolibarr qui peut **créer** des factures (pas
   les valider), et sa clé API dans *Clé Dolibarr pour les factures en brouillon*. Sans elle, l'assistant lit et
   prépare les relances seulement.

L'adresse doit être joignable depuis le serveur de l'assistant. Avec le verrou « Europe seulement », autorisez
l'hôte de Dolibarr sur la page Confidentialité s'il n'est pas reconnu.
