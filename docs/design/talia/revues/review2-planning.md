# Revue 2 — planning et ordre des jalons (2026-12-16)

Lu : `taches.json` (58 tâches, 240 points), `dates.py`, section Jalons du site, `rtm-v1.1` (297 lignes), `sources-fred.md` (M55–M58), `methode/auditeur.md`, `talixio-code.md`, `debian-ecart.md`, la première revue, et `docs/design/pilotage.md` de l'assistant (1.108.0). Lecture seule. Le rapprochement RTM ↔ tâches est fait sur la colonne « refs » des tâches, puis à la lecture des titres : il peut rester quelques erreurs de rattachement.

## Verdict en cinq points

1. **L'ordre ne sert pas tes deux demandes de M57.** Dans le plan actuel, un objectif réel (J3-1) arrive le 24/03/2027 au mieux, le 14/05/2027 en probable. Le statut des projets de dev passe par J1-5 (11/02 probable), mais les sessions ne remontent qu'en J3. C'est trop tard, et ce n'est pas nécessaire : l'assistant a déjà un tableau des sessions (`AgentHub`, 1.36.0), un onglet « Needs you » et les Chantiers du directeur.
2. **talixio-debian n'est pas dans le plan.** 37 points proposés dans `debian-ecart.md`, zéro dans `taches.json`. Pourtant J2-2 (« source infra en lecture ») et J5-1 (« infra en observation et alertes ») en dépendent sans le dire. Et M58 (installer et configurer talixio-backup, parcs de clients) n'est dans aucune des deux listes.
3. **Le ×1,6 est un plancher, pas une valeur probable.** « 6 trouvées pour 10 fermées » compte des tâches, pas des points, et les tâches trouvées en font trouver d'autres : en régime continu on tend vers ×2,5. Il manque aussi le travail obligatoire de chaque livraison dans l'assistant (tests, FAQ en deux langues, traductions, CHANGELOG, test de sécurité) et ton temps de fusion et de déploiement.
4. **La faisabilité côté forfait n'est pas mesurée.** Le plan suppose deux sessions par jour ouvré pendant six mois, à côté d'Projet client A, de Projet client B et d'un auditeur qui se réveille toutes les 30 minutes. Personne ne sait ce qu'un jour de session coûte en pourcentage du forfait. Tant que ce chiffre manque, les dates ne valent rien.
5. **Rien ne justifie d'attendre le 04/01/2027.** Cette date est un choix du script, pas une contrainte. À 22 % un mercredi soir, il restera du forfait non utilisé dimanche 14 h. Trois choses petites et réversibles peuvent partir cette semaine (voir en bas).

## Constats

| Constat | Gravité | Où | Proposition |
|---|---|---|---|
| Premier objectif réel seulement en J3 (probable 14/05/2027), derrière 63 points de socle Fleet | Bloquant | `dates.py`, J3-1 | Sortir une tranche « premier objectif » sans Fleet, sur les Chantiers existants : jalon B ci-dessous |
| Statut des projets de dev : les sessions ne remontent qu'en J3-3 (test de 2 points placé au sixième jalon) | Bloquant | J3-3, R098 | Faire ce test cette semaine. S'il passe, tu vois backup, Projet client A, Projet client B et debian dans l'assistant avant toute voix |
| debian absent des 58 tâches ; J2-2 et J5-1 comptent 10 points pour ce que `debian-ecart.md` chiffre à 37 | Bloquant | `taches.json`, `debian-ecart.md` §5 | Voie D en parallèle, deux jalons (lecture puis action). J2-2 et J5-1 deviennent « brancher la voie D », 2 points chacun |
| M58 sans tâche : debian installe et configure talixio-backup ; séparation des parcs (le tien, ceux de clients) | Majeur | M58, T1–T9 | Deux tâches en plus dans D2 (5 + 5 points). Un parc client veut des accès, un journal et des alertes séparés |
| ×1,6 sous-estime le travail découvert | Majeur | `dates.py` (k=1.6) | Afficher une fourchette ×1,6 à ×2,5 et la recaler après les 20 premiers points fermés |
| Le script laisse une voie vide pendant J3 (23 jours sur une seule voie) et arrondit chaque jalon au jour supérieur | Mineur | `dates.py`, `plan()` | Répartir J3 sur deux voies ; sans effet sur l'ordre |
| Deux voies sur le même dépôt : chaque livraison de l'assistant change `VERSION`, `CHANGELOG.md`, `fr.js`, `app.js`. S-5, S-6, S-11 (voie socle) sont dans l'assistant comme J1 | Majeur | voies de `dates.py` | Une seule session à la fois par dépôt. Voies par dépôt : assistant, Fleet (Rust), debian |
| Travail obligatoire par livraison non chiffré : suites PHP (minutes) et navigateur, FAQ anglais et français, traductions, ROADMAP, CHANGELOG. Seuls J0-7 et J1-7 en parlent | Majeur | CLAUDE.md de l'assistant, R155 | Une tâche « finition » de 2 points par jalon de l'assistant (J2, J3, J5, J6, J7 : +10 points), ou +20 % sur chaque tâche |
| Tests de sécurité exigés et non listés : outil nouveau classé lecture ou action (J2-2, J2-3, J5-2, J5-5, S-11, J3-4), sorties par `Http::request` (transcripteurs de J0-2, Dolibarr, Fleet), test qui rejoue l'attaque | Majeur | invariants du CLAUDE.md | Critère de fin écrit dans chaque tâche concernée. Seul J0-1 le fait aujourd'hui |
| Transcription et verrou Europe (R109) : aucun test avant de choisir deux transcripteurs en J0-2 | Majeur | J0-2, R109 | Ajouter à J0-2 : l'audio sort par `Privacy::outbound`, refus testé en Confidentiel |
| Ton temps n'est nulle part : fusion, déploiement, essai sur ton téléphone à chaque jalon. Sur debian, une preuve a pris une semaine pour cette raison | Majeur | tous les jalons | Une ligne « de ton côté » par jalon avec une durée. Compter au moins deux jours ouvrés d'attente par jalon |
| J6 à 13 points est optimiste : appli native, mot d'éveil, service permanent, signature, mise à jour. Aucune tâche pour choisir le moteur de mot d'éveil ni pour la chaîne de compilation Android | Majeur | J6-1 | Couper en deux : J6a petite appli (enveloppe, bouton parler, bouton du casque, APK téléchargeable), puis J6b mot d'éveil. J6a répond à M55 plus vite |
| J6 placé après J2 alors qu'il ne dépend que de la boucle voix (J1-2) | Mineur | `dates.py` | J6a juste après le jalon A |
| Coût du forfait par jour de session inconnu ; l'auditeur relit environ 95 000 jetons toutes les 30 minutes pour dire « rien de nouveau » (R231, sans tâche) | Bloquant | J0-5, R231, R200 | J0-5 en premier. Mesurer « % du forfait par point fermé » la première semaine. Si un jour de session dépasse 5 % de la semaine, deux voies ne tiennent pas avec les autres projets |
| J5-4 (visibilité, 8 points) regroupe LinkedIn, site, statistiques, mails, autres réseaux. L'accès à l'API LinkedIn et le CMS du site sont des délais extérieurs | Majeur | J5-4, R002–R006, R260 | Demander l'accès LinkedIn maintenant (cela ne coûte aucun forfait). Découper en quatre tâches, 16 à 20 points |
| 30 questions ouvertes et 19 recommandations « à trancher » pèsent sur des tâches chiffrées | Moyen | RTM, types QO et REC | Avant chaque jalon, lister celles qui le bloquent et les trancher en un lot |
| Date de départ 04/01/2027 non motivée | Moyen | `dates.py` (START) | Départ le 17/12/2026 pour la semaine zéro ; recalculer |

## Lignes de la RTM sans tâche

Ni tâche, ni report écrit :
- **Administratif** : R007 (URSSAF), R008 (comptes bancaires), R010 (virements), R138. Seuls Dolibarr (J5-2) et les paiements plafonnés (J5-5) ont une tâche.
- **Visibilité** : R004 (campagnes de mails), R005 (site), R006 (autres réseaux), noyés dans J5-4.
- **Infra** : R013 (déploiement), R014 (CVE), R015 (sauvegardes), R016 (configuration), R058 (créer des VM de test), R204 (dire sur quelle machine lancer une commande). Tous relèvent de la voie D.
- **Plusieurs fournisseurs** : R068 à R071, R077, R288. S-5 tient un registre ; rien ne route un appel vers Mistral, Gemini ou DeepSeek.
- **Contexte entre agents** : R064 à R066 (seul S-12 touche au sujet).
- **Projets clients** : R101 (vue par projet client), R197 (état du pipeline et réponses Jira qui arrivent seuls).
- **Autonomie et arrêt** : R104 (paliers), R105 (arrêt par objectif), R283 (tu règles ce qui part sur un « oui »), R144.
- **Réponses** : R267 et R268 (répondre « A » ou « A, mais… », un bouton par option), R168 (pouls permanent), R042 (briefing lu à voix haute).
- **Écoute au bureau** : R108 (aucun son ne sort avant le mot d'éveil, voyant), R110 (validation sensible confirmée sur le téléphone). J4 n'en a pas de tâche.
- **Confidentialité vers Fleet et hors d'Europe** : R165, R275 (J3-4 ne couvre que la porte de lecture).
- **Coût du contexte** : R199, R200, R231.

À faire : pour chacune, soit une tâche, soit la mention « reporté après J7 » dans la RTM.

## Ordre proposé

Trois voies, une par dépôt. Les points entre parenthèses viennent de `taches.json` ; « nouveau » signale une tâche à créer.

| Id | Contenu | Points | Dépend de |
|---|---|---|---|
| **Z** — semaine zéro | J0-5 mesure du forfait (2) ; J3-3 test des sessions qui remontent (2) ; brancher les quatre projets au tableau des agents (nouveau, 2) ; debian T1 geler et clés à renouveler (2), T2 inventaire (3) | 11 | rien |
| **J0** — préparer la voix | J0-1, J0-2 (avec le test du verrou Europe), J0-3, J0-4, J0-6, J0-7 | 11 | rien |
| **A** — statut de mes projets à la voix | J1-1, J1-2, J1-5, J1-6, J1-4, J1-7 | 24 | J0, Z |
| **B** — premier objectif réel | J3-1 réduit aux Chantiers existants, sans Fleet (5) ; J1-3 cartes de décision (5) ; J3-5 questions des sessions en carte (5) ; arrêt par objectif (nouveau, 2) ; une semaine d'essai et bilan (nouveau, 2) | 19 | A |
| **D1** — debian en lecture (voie debian) | T1 à T4, T7 en lecture | 18, dont 5 en Z | rien ; alimente B et J2 |
| **J6a** — petite appli Android | Enveloppe de l'écran Talia (nouveau, 3), J6-2, J6-3 | 8 | A |
| **D2** — debian en action | T5, T6, T7 en action, T8, installer et configurer talixio-backup (nouveau, 5), parcs séparés par client (nouveau, 5), T9 | 29 | D1 ; T9 après A |
| **Sa** — socle Fleet minimal (voie Fleet) | S-1, S-2, S-3, S-4, S-6, S-11 | 28 | rien ; S-6 et S-11 passent par la voie assistant |
| **J2** — cartes et sources | J2-1, J2-3, J2-4, J2-5, J2-2 réduit à brancher D1 (2), finition (2) | 20 | A, D1 |
| **J3** — objectifs confiés à Fleet | Reste de J3-1 (3), J3-2, J3-4, J3-6 à J3-10, S-5, S-13, finition (2) | 44 | B, Sa |
| **Sc** — sessions de code lancées par Fleet | S-8, S-9, S-10, S-14, S-15 | 17 | Sa |
| **J6b** — mot d'éveil Android | Choix du moteur (nouveau, 2), J6-1 | 10 | J6a |
| **J4** — PC | J4-1 à J4-3, écoute au bureau R108 et R110 (nouveau, 3) | 12 | J6b |
| **J5** — pilotes | J5-2, J5-3, J5-4 découpé (16), J5-5, J5-1 réduit à brancher D2 (2), administratif à chiffrer après décision | 36 et plus | J3, Sc, D2 |
| **J7** — audit et amélioration | J7-1 à J7-3, S-7, S-12 | 25 | J3 |

Total : 307 points au lieu de 240 (debian 47, le reste en finitions, tâches manquantes et découpage de J5-4 ; hors administratif).

Ce que cet ordre change :
- **Statut des projets de dev** : visible dans l'assistant dès la semaine zéro si le test R098 passe, puis à la voix à la fin de A (41 points sur la voie assistant ; dans le plan actuel, J3-3 vient après J0, J1, J2 et J6, soit 76 points).
- **Premier objectif réel** : à la fin de B, soit 60 points sur la voie assistant, contre 122 points sur la même voie avant la fin de J3 aujourd'hui (plus les 63 du socle en parallèle). Objectif conseillé pour l'essai : « voir mon parc et ses CVE depuis l'assistant ». C'est un objectif de code, il pilote la voie D et son résultat se vérifie d'un coup d'œil.
- **debian** avance dès le premier jour sur sa voie, sans gêner l'assistant, et fournit les données de J2 et J5.
- **Android** : une appli sur ton téléphone après A, le mot d'éveil ensuite, le PC après.
- Le socle Fleet n'est plus un préalable à ce que tu veux essayer tôt. Seules six de ses quinze tâches sont nécessaires avant J3.

Je ne donne pas de dates : sans le coût mesuré d'un jour de session, elles seraient inventées. Ordre de grandeur sur la voie assistant, avec la table de `dates.py` : Z + J0 + A font 15 jours de session sans imprévu, 25 à ×1,6 ; B en ajoute 8,5, soit 14 à ×1,6.

## À démarrer cette semaine (avant dimanche 14 h)

1. **Mesurer le forfait (J0-5, 2 points).** La ligne d'état qui envoie le pourcentage du forfait Max, avec le calcul « pourcentage par point fermé ». Elle touche les réglages de tes sessions Claude Code : la session prépare le fichier, tu le poses toi-même. Pour revenir en arrière, il suffit de le retirer.
2. **Voir les quatre projets dans l'assistant (J3-3 + branchement, 4 points).** Vérifier que les sessions de backup, Projet client A, Projet client B et debian remontent au tableau des agents déjà livré (`AgentHub`). Presque rien à écrire si le test passe ; s'il échoue, on sait tôt ce qui manque. Pour revenir en arrière, on révoque le jeton.
3. **debian T1 et T2 (5 points).** Geler prd-007 en l'état, clore la preuve #265 en « accepté tel quel », renouveler les secrets présentes dans git (geste de ta main, à faire quel que soit le plan), puis l'inventaire JSON de toutes les machines, en lecture seule.

À ne pas lancer cette semaine : l'écran Talia, l'appli Android, le socle Fleet. Ils demandent la mesure du point 1 et le correctif J0-1 (le « oui » vocal) d'abord.
Une économie possible tout de suite, à ta décision : espacer les réveils de l'auditeur, qui consomment du forfait même quand il n'y a rien.
