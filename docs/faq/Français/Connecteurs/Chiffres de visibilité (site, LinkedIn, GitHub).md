# Chiffres de visibilité : site, LinkedIn, GitHub

L'assistant tient les chiffres de visibilité du pilote Business mois par mois et les compare à vos objectifs.
Demandez « les chiffres de visibilité » ou « où en est la visibilité ? », par écrit ou à voix haute à Talia. La réponse
vient directement des chiffres, sans demander au modèle. Par exemple : « Ce mois-ci : 312 visiteurs uniques sur le site
(objectif 800), 8 000 impressions LinkedIn (objectif 20 000), 25 étoiles GitHub. »

## D'où viennent les chiffres
- **Le site :** ses propres chiffres. Le kit du site compte les visites sur la machine du site, depuis le journal d'accès
  de son serveur web, sans cookie et sans garder aucune adresse : les pages vues, et les visiteurs comptés une fois par
  jour chacun (les visiteurs d'un mois sont la somme de ses jours). L'assistant les lit une fois par jour à l'adresse des
  statistiques du site avec un jeton en lecture seule, avec les cinq pages les plus lues.
- **LinkedIn :** vous dites le chiffre. LinkedIn n'ouvre les statistiques des publications des membres qu'à des outils
  agréés : vous lisez le nombre dans LinkedIn et vous dites ou écrivez « impressions LinkedIn : 4 200 ». Vous pouvez
  ajouter « cette semaine » ou « la semaine dernière » ; dit un lundi sans l'un ni l'autre, il compte pour la semaine
  passée. Le mois additionne ses semaines. Avec un objectif LinkedIn, une notification demande le chiffre de la semaine
  passée le lundi à 9 h, sauf si vous l'avez déjà donné.
- **GitHub :** les étoiles des dépôts publics que vous listez, additionnées, lues une fois par jour.

## Le régler (Réglages → Comptes connectés → Chiffres Business)
- **Adresse des statistiques du site** (par exemple `https://www.talixio.com/_stats`) et **Jeton des statistiques du
  site** : le jeton en lecture seule affiché à l'installation du site, pas le secret de publication.
- **Objectifs mensuels**, par exemple `site_visitors=800; linkedin_impressions=20000; github_stars=50`.
- **Dépôts dont les étoiles comptent**, par exemple `fredolier/talixio-ai-assistant`.

Le modèle peut lire les mêmes chiffres (outil « visibility »), pour les comparer ou les mettre dans un rapport. Rien
n'est publié ni envoyé d'ici : la publication reste au paquet `publish` de l'équipe.
