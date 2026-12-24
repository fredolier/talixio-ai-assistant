# Prospects et échéances

Deux parties du pilote Business que l'assistant tient pour vous : les personnes à relancer, et les déclarations que vous devez.

## Les prospects à relancer
Parlez à l'assistant de quelqu'un qui pourrait devenir client : « note Claire Dupont, de l'Atelier Dupont, comme
prospect : elle a demandé un devis d'hébergement ». Il tient une courte liste par étape : **nouveau**, **contacté**,
**a répondu**, **inscrit** (sur une liste d'attente ou en essai, pour une vente en ligne ; depuis la 1.242.0),
**rendez-vous**, **proposition**, puis **gagné** ou **perdu**, avec la date de la prochaine relance (une semaine après un
premier contact, trois jours après une réponse, deux semaines après une inscription, sauf si vous donnez une date).
« mes prospects » commence par toute la liste en une ligne : combien à chaque étape.

- « qui relancer ? » (écrit, ou dit à Talia) répond tout de suite, sans le modèle : combien de relances sont à faire,
  et qui, dans l'application web ou au niveau Interne.
- « prépare les relances » : l'assistant écrit un court courriel par personne à partir de ce qu'il sait (les notes,
  d'où elle vient), et chaque courriel est une demande que vous approuvez avant qu'il parte. Il passe ensuite le
  prospect à l'étape suivante.
- Les relances à faire arrivent aussi dans le point quotidien sur ce qui traîne (Réglages → Point quotidien sur ce qui traîne).
- Mon équipe d'agents peut chercher de nouveaux prospects (« demande à mon équipe de trouver dix agences web en
  Bretagne… ») : ce qu'elle trouve vous est montré et, depuis la 1.239.0, les entreprises qu'elle rapporte entrent dans les
  prospects à l'étape **nouveau**, avec le lien d'où elles viennent, une fois la mission approuvée. Personne n'est contacté ;
  une adresse n'est gardée que si la source l'a publiée. Depuis la 1.245.0, il en va de même pour une mission donnée à
  l'équipe par Claude (le connecteur Fleet) : ses cabinets arrivent une fois, avec une notification.

## Les échéances administratives
Dans **Réglages → Comptes connectés → Chiffres Business → Échéances administratives**, listez ce que vous déclarez, par
exemple `URSSAF=monthly:last; TVA=monthly:24; CFE=yearly:12-15` :

- `monthly:24` : le 24 de chaque mois (`last` : le dernier jour), pour le mois précédent ;
- `quarterly:last` : le dernier jour de janvier, avril, juillet et octobre, pour le trimestre précédent ;
- `yearly:12-15` : une fois par an, le 15 décembre.

Chaque échéance arrive dans le point quotidien une semaine avant, puis la veille. « les échéances » les lit à voix
haute. Avec Dolibarr connecté, chaque échéance mensuelle ou trimestrielle montre ce qui a été facturé sur sa période,
HT et TTC : une aide pour remplir le formulaire, pas le chiffre à déclarer (une micro-entreprise déclare ce qu'elle a encaissé).

**L'assistant ne déclare, ne paie et ne signe jamais rien.** Vous le faites vous-même sur le site officiel (urssaf.fr, impots.gouv.fr).

## Relances de paiement : une fois par semaine au plus
Une facture dont la relance a été préparée est mise de côté des relances suivantes pendant une semaine : un client
n'est pas relancé deux fois en quelques jours. Pour relancer quand même, demandez-le (« relance Acme quand même »).
