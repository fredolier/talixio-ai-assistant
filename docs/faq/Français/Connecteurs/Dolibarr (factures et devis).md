# Dolibarr : factures, devis et clients

L'assistant peut lire votre Dolibarr : qui vous doit de l'argent, quelles factures sont en retard, quels devis
sont encore ouverts, et où en est un client. Demandez « qui me doit de l'argent ? », « les factures impayées »,
« les devis en cours » ou « où en est le client Acme ? ».

Il **lit seulement**. Il ne crée, ne modifie et n'envoie rien dans Dolibarr : factures et relances restent à vous.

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

L'adresse doit être joignable depuis le serveur de l'assistant. Avec le verrou « Europe seulement », autorisez
l'hôte de Dolibarr sur la page Confidentialité s'il n'est pas reconnu.
