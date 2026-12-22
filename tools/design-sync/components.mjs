// The components of the design system, in display order. The markup is the application's own (web/public/app.js and
// app.html): when a component changes there, change it here, then run build.mjs. The names in the previews are invented.
// { name, group, height, width?: layout width, view?: the ancestor the application's rules need, doc, html }

export const icon = (n, cls = '') => `<svg class="i${cls ? ' ' + cls : ''}" aria-hidden="true"><use href="#i-${n}"/></svg>`;
const row = html => `<div class="ds-row">${html}</div>`;
const col = html => `<div class="ds-col">${html}</div>`;
const orb = state => `<button class="talia-orb" type="button" aria-label="Parler" data-state="${state}"><span class="talia-halo" aria-hidden="true"></span><span class="talia-ring" aria-hidden="true"></span><span class="talia-ring talia-ring-2" aria-hidden="true"></span><span class="talia-arc" aria-hidden="true"></span><span class="talia-core" aria-hidden="true"></span></button>`;
const nav = (ic, label, extra = '', on = false) => `<a href="#"${on ? ' class="active" aria-current="page"' : ''}>${icon(ic)}<span>${label}</span>${extra}</a>`;
const kcard = (code, p, title, tag, extra = '') => `<article class="kcard p${p}" tabindex="0"><div class="kc-top"><span class="code">${code}</span><span class="prio p${p}">P${p}</span></div><div class="kc-title">${title}</div>${extra}<div class="kc-tags"><span>#${tag}</span></div></article>`;
const kcol = (cls, label, n, cards) => `<section class="kcol ${cls}"><header><b>${label}</b><span class="muted small">${n}</span></header><div class="kcards">${cards}</div></section>`;
const decide = (how, line, what, detail, buttons) => `<div class="talia-card talia-answer"><div class="talia-decide" data-how="${how}"><p class="talia-how"><span class="talia-pill" aria-hidden="true"></span>${line}</p><p class="talia-what">${what}</p>${detail ? `<p class="talia-detail">${detail}</p>` : ''}<div class="talia-confirm">${buttons}</div></div></div>`;

export const components = [
  { name: 'Button', group: 'Actions', height: 180, doc: `L’action. Une seule action principale par zone, nommée par son verbe exact (« Approuver et envoyer », pas « OK »).

- \`.btn\` : contour, l’action ordinaire. \`.btn-primary\` : l’action principale. \`.btn-secondary\` : fond gris. \`.btn-quiet\` : sans contour, pour les barres d’outils. \`.btn-destructive\` : suppression, à la place du principal. \`.btn-link\` : lien.
- Hauteurs : 36 px par défaut, \`.small\` 28, \`.large\` 44 (au doigt). Aucune autre.
- \`.btn-icon\` : carré, avec un \`aria-label\`.
- Le libellé ne passe jamais à la ligne ; l’icône se place avant lui.`,
    html: col(row(`<button class="btn btn-primary" type="button">${icon('send')}Approuver et envoyer</button><button class="btn" type="button">${icon('pencil')}Modifier</button><button class="btn btn-secondary" type="button">Secondaire</button><button class="btn btn-quiet" type="button">Annuler</button><button class="btn btn-destructive" type="button">${icon('trash')}Supprimer</button><button class="btn btn-link" type="button">Voir l’historique</button>`)
      + row(`<button class="btn btn-primary small" type="button">Enregistrer</button><button class="btn small" type="button">Réessayer</button><button class="btn btn-icon small" type="button" aria-label="Copier">${icon('copy', 'i-sm')}</button><button class="btn btn-icon" type="button" aria-label="Rechercher">${icon('search')}</button><button class="btn" type="button" disabled>Désactivé</button>`)
      + row(`<button class="btn btn-primary large" type="button">Continuer</button><button class="btn large" type="button">Plus tard</button>`)) },

  { name: 'Field', group: 'Formulaires', height: 360, view: 'form', doc: `Un champ avec son libellé, son aide et son erreur, dans \`.field\`.

- Le libellé est toujours visible ; le texte indicatif ne le remplace pas.
- L’aide va dans \`.help\`, l’erreur dans \`.err\`, avec \`aria-invalid="true"\` sur le champ. L’erreur dit quoi corriger.
- Le contour est \`input\`, à 3:1 au moins ; le focus le remplace par \`ring\`.
- Un champ et un \`select\` ont la même hauteur partout : 36 px, 28 px avec la classe \`small\` (ligne de tableau, barre d’outils), 44 px sur téléphone. Une page les place et règle leur largeur, rien d’autre.`,
    html: `<div class="ds-grid"><div class="field"><label for="f1">Nom de l’espace</label><input id="f1" value="Clients"><p class="help">Il apparaît dans la barre latérale.</p></div>
<div class="field"><label for="f2">Modèle</label><select id="f2"><option>Équilibré (recommandé)</option><option>Rapide</option></select></div>
<div class="field"><label for="f3">Adresse d’envoi</label><input id="f3" value="c.verdier@exemple" aria-invalid="true" aria-describedby="f3e"><p class="err" id="f3e">Il manque la fin de l’adresse (par exemple .fr).</p></div>
<div class="field"><label for="f4">Consigne pour l’assistant</label><textarea id="f4" rows="2">Toujours vouvoyer les clients.</textarea></div></div>` },

  { name: 'Choice', group: 'Formulaires', height: 150, doc: `Case, bouton radio et interrupteur.

- Case (\`label.check\`) : plusieurs choix, ou un accord avant d’envoyer. Radio (\`label.radio\`) : un choix parmi deux à cinq.
- Interrupteur (\`label.switch\`, \`role="switch"\`) : un réglage qui prend effet tout de suite. \`.between\` place le libellé à gauche.
- Le libellé entier est cliquable.`,
    html: `<div class="ds-grid"><div class="ds-col"><label class="check"><input type="checkbox" checked><span>Me prévenir quand un travail échoue</span></label><label class="check"><input type="checkbox"><span>Résumer mes mails chaque matin</span></label></div>
<div class="ds-col" role="radiogroup" aria-label="Niveau"><label class="radio"><input type="radio" name="l" checked><span>Interne</span></label><label class="radio"><input type="radio" name="l"><span>Confidentiel</span></label></div>
<div class="ds-col"><label class="switch"><input type="checkbox" role="switch" checked>Synchroniser l’agenda</label><label class="switch"><input type="checkbox" role="switch">Détails techniques</label></div></div>` },

  { name: 'Segmented', group: 'Navigation', height: 72, doc: `Deux à cinq vues d’un même contenu, ou un filtre court : \`.seg\` avec des boutons.

- Le choix en cours porte \`aria-pressed="true"\` (ou \`.on\`).
- Au-delà de cinq choix, ou pour changer de sujet, prendre des onglets.`,
    html: row(`<div class="seg" role="group" aria-label="Afficher"><button type="button" aria-pressed="true">Toutes</button><button type="button" aria-pressed="false">Non lues</button></div><div class="seg" role="group" aria-label="Période"><button type="button" aria-pressed="false">Jour</button><button type="button" aria-pressed="true">Semaine</button><button type="button" aria-pressed="false">Mois</button></div>`) },

  { name: 'Tabs', group: 'Navigation', height: 80, doc: `Les parties d’une page : \`.tabs\` > \`.tab\`, avec \`role="tablist"\` et \`role="tab"\`.

- L’onglet ouvert porte \`aria-selected="true"\` : texte plein et trait de 2 px en \`foreground\`, pas en couleur de marque.
- Les flèches déplacent le focus (\`TalixioUI\`, dans le bundle).`,
    html: `<div class="tabs" role="tablist" aria-label="Pilotage"><button class="tab" role="tab" aria-selected="true">Objectifs</button><button class="tab" role="tab" aria-selected="false" tabindex="-1">Agents</button><button class="tab" role="tab" aria-selected="false" tabindex="-1">Autonomie</button><button class="tab" role="tab" aria-selected="false" tabindex="-1">Budget</button></div>` },

  { name: 'Sidebar', group: 'Navigation', height: 640, width: 800, doc: `La navigation de l’application sur ordinateur : assistant et espace en haut, « Nouveau » et recherche, puis les vues par groupe, le compte en bas. Dans \`.shell > nav.rail\`.

- L’entrée ouverte porte \`.active\` et \`aria-current="page"\` : un cadre clair, pas un aplat de couleur.
- Un compteur \`.rail-badge\` n’apparaît que s’il y a quelque chose à faire.
- 248 px de large, 64 px repliée (\`.shell.collapsed\`, d’office entre 761 et 1279 px). Sur téléphone, une barre de cinq entrées en bas.`,
    html: `<div class="shell" style="height:640px;grid-template-columns:var(--sidebar-w) 1fr"><nav class="rail" aria-label="Sections"><div class="brand"><button class="mark" type="button" aria-label="Changer d’assistant"><svg class="logo" aria-hidden="true"><use href="#logo-mark"/></svg></button><span id="brand-name">Talixio</span></div>
<div class="rail-space-head"><button class="rail-space" type="button" aria-haspopup="menu"><i class="space-dot" aria-hidden="true" style="background:var(--brand)"></i><span class="rail-space-name">Général</span>${icon('chevron-down', 'chev')}</button></div>
<div class="side-actions"><button class="btn btn-primary new-btn" type="button">${icon('plus')}<span class="label">Nouveau</span></button><button class="search-trigger" type="button">${icon('search')}<span class="label">Rechercher</span><span class="kbd" aria-hidden="true">Ctrl K</span></button></div>
<div class="nav"><div class="nav-group primary">${nav('inbox', 'À traiter', '<b class="rail-badge">2</b>')}${nav('bell', 'Notifications')}</div><div class="nav-group"><span class="nav-label">Travailler</span>${nav('message-square', 'Chat', '', true)}${nav('square-check-big', 'Tâches')}${nav('folder', 'Fichiers')}${nav('users', 'Contacts')}${nav('mail', 'Mails')}</div><div class="nav-group"><span class="nav-label">Automatiser</span>${nav('workflow', 'Automatisations')}${nav('gauge', 'Pilotage')}${nav('layers', 'Apps')}</div></div></nav><main></main></div>` },

  { name: 'Badge', group: 'Information', height: 110, doc: `Un état ou un compte, en un ou deux mots.

- \`.badge\` seul est un compteur (rouge : non lu, en attente).
- \`.badge-brand\` en cours, \`.badge-success\` terminé, \`.badge-warning\` à vous, \`.badge-danger\` échec ou retard, \`.badge-neutral\` le reste.
- La couleur ne parle jamais seule : le mot dit l’état.
- \`.chip\` : une précision neutre (canal, étiquette). \`.kbd\` : une touche.`,
    html: col(row(`<span class="badge">3</span><span class="badge-brand">En cours</span><span class="badge-success">Terminé</span><span class="badge-warning">À vous</span><span class="badge-danger">Échec</span><span class="badge-neutral">Traité</span>`) + row(`<span class="chip">Telegram</span><span class="chip schedule">Chaque matin</span><span class="kbd">Ctrl K</span>`)) },

  { name: 'Card', group: 'Information', height: 210, doc: `Un objet et ses actions : \`.card\`, avec au besoin \`.card-head\`, \`.card-title\` et \`.card-foot\`.

- Fond \`card\`, filet \`border\`, coin \`r\`, ombre \`shadow-xs\`. Pas de bord coloré.
- \`.interactive\` quand la carte entière s’ouvre : filet et ombre plus marqués au survol.
- Pas de carte dans une carte.`,
    html: `<div class="ds-grid"><div class="card"><div class="card-head"><span class="card-title" style="flex:1">Briefing du matin</span><span class="badge-success">Actif</span></div><p class="muted small" style="margin:0">Agenda, mails à traiter et tâches du jour, chaque jour ouvré à 8 h.</p><div class="card-foot"><button class="btn btn-quiet small" type="button">Suspendre</button><span class="spacer"></span><button class="btn small" type="button">Modifier</button></div></div>
<a class="card interactive" href="#" style="text-decoration:none"><div class="card-head"><span class="card-title" style="flex:1">Suivi des devis</span>${icon('chevron-right')}</div><p class="muted small" style="margin:0">Quatre devis en attente de réponse, dont un depuis plus de quinze jours.</p></a></div>` },

  { name: 'DataCard', group: 'Information', height: 404, doc: `Un chiffre, une courbe ou un petit tableau rendu par l’assistant dans une réponse (bloc \`card\`).

- Une seule idée par carte : un titre court, la valeur, puis l’écart ou une note.
- \`.mdcard-number\`, \`.mdcard-line\` ou \`.mdcard-table\`. La courbe n’a qu’une série, en \`brand\`.
- Sur l’écran de Talia, la carte perd son cadre et le chiffre passe à 32 px.`,
    html: `<div class="ds-grid"><div class="mdcard mdcard-number"><div class="mdcard-title">Factures à encaisser</div><div class="mdcard-value">12 480<span class="mdcard-unit">€</span></div><div class="mdcard-delta">+ 1 200 € cette semaine</div><div class="mdcard-note">5 factures, dont 1 en retard</div></div>
<div class="mdcard mdcard-line"><div class="mdcard-title">Vues du site</div><svg class="mdcard-svg" viewBox="0 0 300 90" preserveAspectRatio="none" role="img" aria-label="Vues du site : 1er déc. → 21 déc."><polygon class="mdcard-area" points="0,90 0,76 60,66 120,70 180,42 240,34 300,10 300,90"/><polyline points="0,76 60,66 120,70 180,42 240,34 300,10" fill="none" vector-effect="non-scaling-stroke"/></svg><div class="mdcard-axis"><span>1er déc.</span><span>40 – 310</span><span>21 déc.</span></div></div>
<div class="mdcard mdcard-table" style="grid-column:1/-1;max-width:none"><div class="mdcard-title">Devis en attente</div><div class="table-wrap"><table><thead><tr><th>Client</th><th>Montant</th></tr></thead><tbody><tr><td>Maison Verdier</td><td>3 200 €</td></tr><tr><td>Atelier Ferrand</td><td>1 850 €</td></tr></tbody></table></div></div></div>` },

  { name: 'Table', group: 'Information', height: 190, doc: `Des lignes comparables : \`.table-wrap > table.table\`.

- En-têtes en minuscules avec une majuscule au début, 13 px, \`muted-foreground\`. Toutes les colonnes ont la même couleur de texte. Les nombres s’alignent à droite.
- La ligne choisie porte \`aria-selected="true"\` (fond \`brand-soft\`).
- Le tableau défile dans son cadre, jamais la page.`,
    html: `<div class="table-wrap"><table class="table"><thead><tr><th>Travail</th><th>État</th><th>Dernière exécution</th><th style="text-align:right">Coût</th></tr></thead><tbody><tr aria-selected="true"><td>Briefing du matin</td><td><span class="badge-success">Terminé</span></td><td>Aujourd’hui, 08:02</td><td style="text-align:right">0,04 €</td></tr><tr><td>Veille presse</td><td><span class="badge-brand">En cours</span></td><td>Il y a 4 min</td><td style="text-align:right">0,12 €</td></tr><tr><td>Import de l’agenda</td><td><span class="badge-danger">Échec</span></td><td>Hier, 18:30</td><td style="text-align:right">—</td></tr></tbody></table></div>` },

  { name: 'Empty', group: 'États', height: 270, doc: `Une liste vide : une vignette, un titre, une phrase, au plus une action.

- La phrase dit ce qui apparaîtra ici, ou comment commencer. Pas d’excuse, pas d’humour.`,
    html: `<div class="empty"><span class="tile">${icon('inbox')}</span><h3 class="empty-title">Rien à traiter</h3><p class="empty-text">Quand l’assistant aura besoin de votre accord, ce sera ici.</p><div class="btn-group"><button class="btn" type="button">Voir l’historique</button></div></div>` },

  { name: 'Loading', group: 'États', height: 110, doc: `L’attente : \`.skeleton\` à la forme du contenu, \`.progress\` quand l’avancement est connu.

- \`.skeleton.title\`, \`.line\` et \`.circle\`. Le balayage s’arrête si le système demande moins d’animations.
- \`.progress\` porte \`role="progressbar"\` et ses valeurs.`,
    html: `<div class="ds-grid"><div class="ds-col"><span class="skeleton title"></span><span class="skeleton line" style="width:90%"></span><span class="skeleton line" style="width:70%"></span></div><div class="ds-col"><span class="small muted">Étape 3 sur 5</span><div class="progress" role="progressbar" aria-label="Étape 3 sur 5" aria-valuenow="60" aria-valuemin="0" aria-valuemax="100"><span style="width:60%"></span></div></div></div>` },

  { name: 'Banner', group: 'États', height: 190, doc: `Un état qui touche toute l’application : hors ligne, compte qui expire, nouvelle version.

- \`.banner\`, \`.banner.warning\` ou \`.banner.danger\`. Une phrase, une action au plus.
- Dans l’application il flotte en haut de la fenêtre ; ici il est posé dans la page.`,
    html: col(['warning', 'danger', ''].map((k, i) => `<div class="banner ${k}" style="position:static;transform:none;width:fit-content">${icon(['triangle-alert', 'circle-alert', 'info'][i])}<span>${['Votre compte de messagerie expire dans 3 jours.', 'Hors ligne : les messages partiront au retour du réseau.', 'Une nouvelle version est installée.'][i]}</span>${['<button class="btn small" type="button">Renouveler</button>', '', '<button class="btn small" type="button">Recharger</button>'][i]}</div>`).join('')) },

  { name: 'Toast', group: 'États', height: 184, doc: `Le résultat d’une action, en bas à droite, quelques secondes : \`TalixioUI.toast(texte, { title, kind })\`.

- \`kind\` : \`success\` ou \`error\`. Une erreur reste 8 s, les autres 4 s.
- Jamais pour une question ni pour ce qui doit être relu plus tard.`,
    html: `<div class="toaster" style="position:static">${[['success', 'circle-check-big', 'Mail envoyé à Claire Verdier', 'Copie rangée dans Clients.'], ['error', 'circle-alert', 'Import de l’agenda impossible', 'La connexion au compte a expiré.']].map(([k, i, a, b]) => `<div class="toast ${k}">${icon(i)}<div class="toast-body"><div class="toast-title">${a}</div><div class="toast-text">${b}</div></div></div>`).join('')}</div>` },

  { name: 'Menu', group: 'Surcouches', height: 240, doc: `Des actions sur un objet : \`.menu\` > \`.menu-item\`, avec \`role="menu"\` et \`role="menuitem"\`.

- \`.menu-label\` titre un groupe, \`hr.menu-sep\` les sépare. \`.danger\` pour une suppression, en dernier.
- \`aria-checked\` et \`.check-mark\` pour un choix. Les flèches, Début et Fin déplacent le focus.`,
    html: `<div class="menu" role="menu" aria-label="Actions" style="width:var(--w-menu)"><span class="menu-label">Discussion</span><button class="menu-item" role="menuitem" type="button">${icon('pencil')}Renommer</button><button class="menu-item" role="menuitem" type="button" data-active>${icon('square-check-big')}Créer une tâche</button><button class="menu-item" role="menuitemcheckbox" aria-checked="true" type="button">${icon('bell')}Notifications${icon('check', 'check-mark')}</button><hr class="menu-sep"><button class="menu-item danger" role="menuitem" type="button">${icon('trash')}Supprimer</button></div>` },

  { name: 'Popover', group: 'Surcouches', height: 130, doc: `Une explication ou un petit réglage, sous le bouton qui l’ouvre ; l’infobulle nomme un bouton sans libellé.

- \`.popover\` : attribut \`popover\` et \`popovertarget\` sur le bouton ; \`TalixioUI\` le place.
- \`.tooltip\` : poser \`data-tooltip="Archiver"\` sur le bouton, qui garde son \`aria-label\`. Rien d’indispensable dans une infobulle.`,
    html: `<div class="ds-row" style="align-items:flex-start"><div class="popover"><p class="popover-title">Niveau interne</p><p class="popover-text">Les noms et adresses sont masqués avant tout envoi au modèle.</p></div><span class="tooltip" style="position:static">Rechercher partout <span class="kbd">Ctrl K</span></span></div>` },

  { name: 'Dialog', group: 'Surcouches', height: 260, doc: `Une décision qui arrête le travail : \`<dialog class="dialog">\` avec \`.dialog-head\`, \`.dialog-desc\`, \`.dialog-body\` et \`.dialog-foot\`.

- Le titre pose la question, le bouton répond avec le même verbe (« Déconnecter »).
- « Annuler » à gauche, l’action à droite. Échap ferme ; le focus reste dans le dialogue.
- Sur téléphone, un choix court prend \`dialog.sheet\`, ancré en bas.`,
    html: `<dialog class="dialog" open aria-labelledby="dt" style="position:static;margin:0"><div class="dialog-head"><h3 class="dialog-title" id="dt">Déconnecter ce compte ?</h3><button class="btn btn-quiet btn-icon small" type="button" aria-label="Fermer">${icon('x')}</button></div><p class="dialog-desc">L’assistant ne lira plus cet agenda. Les rendez-vous déjà importés restent.</p><div class="dialog-body"><label class="check"><input type="checkbox"><span>Supprimer aussi les rendez-vous importés</span></label></div><div class="dialog-foot"><button class="btn" type="button">Annuler</button><button class="btn btn-destructive" type="button">Déconnecter</button></div></dialog>` },

  { name: 'Message', group: 'Discussion', height: 244, view: 'chat', doc: `Un échange : la demande dans une bulle grise à droite, la réponse en texte plein à gauche.

- Dans \`.chat-view .thread\`. La réponse n’a ni bulle ni fond : elle se lit comme un document, en \`text-4\`, sur 720 px au plus. Sur une fenêtre large, le logo se place dans la marge.
- Sous la réponse : l’heure et ce qui a quitté le serveur (\`.trace-btn\`), toujours visible.`,
    html: `<div class="thread"><div class="msg user"><div class="bubble">Prépare le rendez-vous de jeudi avec Claire Verdier.</div><div class="meta"><span>21:26</span></div></div><div class="msg assistant"><svg class="logo msg-logo" aria-hidden="true"><use href="#logo-mark"/></svg><div class="bubble"><p>La note est prête. Trois points à aborder : <strong>le devis de novembre</strong>, le délai de livraison et la remise demandée.</p></div><div class="meta"><span>21:26</span><button type="button" class="trace-btn"><span class="tp local">${icon('server')}<span>Resté sur le serveur</span></span></button></div></div></div>` },

  { name: 'Composer', group: 'Discussion', height: 130, view: 'chat', doc: `La saisie : le texte en haut, les outils dessous, « Envoyer » au bout. Dans \`.chat-view\`.

- \`data-level="confidential"\` ou \`"secret"\` : le bord change de couleur et passe à 2 px, pour qu’on sache où l’on écrit.
- Pendant une réponse, « Envoyer » devient « Arrêter » (\`.stop\`, au même endroit).`,
    html: `<form class="composer" data-level="internal"><div class="composer-row"><button id="attach" class="btn btn-quiet icon" type="button" aria-label="Joindre un fichier">${icon('paperclip')}</button><button id="mic" class="btn btn-quiet icon" type="button" aria-label="Note vocale">${icon('audio-lines')}</button><button class="btn btn-quiet icon dictate-btn" type="button" aria-label="Dicter">${icon('mic')}</button><textarea id="input" rows="1" placeholder="Écrire à Talixio…" aria-label="Message"></textarea><button id="send" class="btn btn-primary icon" type="button" aria-label="Envoyer">${icon('arrow-up')}</button></div></form>` },

  { name: 'ApprovalCard', group: 'Discussion', height: 228, view: 'chat', doc: `Ce que l’assistant demande avant d’agir. La carte la plus importante du produit. Dans \`.chat-view .approvals\`.

- Dans l’ordre : le statut, la question en une phrase, le contenu exact de ce qui partira, les actions.
- « Refuser » puis « Valider » en principal. Sur téléphone, le principal passe en premier, en pleine largeur.
- Rien ne part tant que la carte n’a pas de réponse, et elle ne se ferme pas seule.`,
    html: `<div class="approvals"><div class="approval card"><div class="approval-head"><span class="label status status-waiting">${icon('hand')}En attente de validation</span><span class="approval-age">21:26</span></div><div class="what">Envoyer un mail à Claire Verdier : Devis de décembre</div><details class="what-args"><summary>Voir le détail</summary><pre>Bonjour Claire, voici le devis.</pre></details><div class="actions approval-actions"><button class="btn" type="button">Refuser</button><button class="btn btn-primary" type="button">${icon('check')}Valider</button></div></div></div>` },

  { name: 'TaskCard', group: 'Tâches', height: 300, view: 'board', doc: `Une tâche et sa colonne, dans \`#view-board .board\` : \`.kcol\` > \`.kcards\` > \`.kcard\`.

- En haut le code et la priorité, puis le titre, puis les étiquettes. P1 en \`status-failed\`, P2 en \`status-waiting\`, le reste neutre.
- La pastille de la colonne porte la couleur de l’état. « Bloquée » est ambre, jamais rouge : le rouge dit « en retard ».`,
    html: `<div id="board" class="board" style="min-height:0">${kcol('s-todo', 'À faire', 2, kcard('GEN-1', 1, 'Relancer le devis', 'devis') + kcard('GEN-2', 3, 'Préparer le comité', 'réunion'))}${kcol('s-doing', 'En cours', 1, kcard('GEN-3', 2, 'Rédiger la page d’accueil', 'site'))}${kcol('s-blocked', 'Bloquée', 0, '<p class="kempty muted small">Rien de bloqué</p>')}${kcol('s-done', 'Terminé', 1, kcard('GEN-4', 4, 'Renouveler le domaine', 'site'))}</div>` },

  { name: 'TaliaLight', group: 'Talia', height: 300, view: 'talia', doc: `La présence de Talia : une lumière dont la couleur dit qui parle et dont la forme dit l’état. \`.talia-orb\` avec \`data-state\`, dans \`.talia-page\`.

- \`veille\` respire. \`ecoute\` prend la couleur du texte et l’anneau suit le micro (\`--talia-level\`, de 0 à 1). \`pense\` se rassemble, un arc tourne. \`parle\` émet deux ondes. \`attend\` passe à l’ambre : c’est à vous. \`erreur\` s’éteint, le contour reste.
- Chaque état se reconnaît aussi sans couleur et sans mouvement.
- L’écran de Talia est sombre par défaut. Une seule lumière par écran.`,
    html: `<div class="ds-orbs">${[['veille', 'Veille'], ['ecoute', 'Écoute'], ['pense', 'Réfléchit'], ['parle', 'Parle'], ['attend', 'Attend votre réponse'], ['erreur', 'Erreur']].map(([s, l]) => `<div>${orb(s)}<p class="talia-state">${l}</p></div>`).join('')}</div>` },

  { name: 'TaliaDecision', group: 'Talia', height: 460, view: 'talia', doc: `Une décision lisible à voix haute et à l’écran : comment répondre, quoi, ce qui part, puis un bouton qui nomme l’action.

- \`data-how="a"\` : dire oui suffit, annulable 10 s (pastille pleine). \`"b"\` : dire oui puis toucher (pastille ambre vide). \`"c"\` : dans l’appli seulement (pastille grise vide, pas de bouton d’accord).
- La lettre de la classe ne s’affiche jamais : la phrase la remplace.
- Après un oui, \`.talia-hold\` se vide pendant dix secondes ; « stop » annule.`,
    html: `<div class="ds-col">${decide('a', 'Dis oui · annulable 10 s', 'Ajouter « Rappeler la banque » aux tâches', '', '<button type="button" class="btn btn-primary">Oui : ajouter la tâche</button><button type="button" class="btn">Refuser</button>')}${decide('b', 'Dis oui, puis touche la carte', 'Envoyer un mail à Claire Verdier : Devis', 'Bonjour Claire, voici le devis.', '<button type="button" class="btn btn-primary">Oui : envoyer le mail</button><button type="button" class="btn">Refuser</button>')}</div>` },

  { name: 'Icons', group: 'Icônes', height: 1340, doc: `Les icônes de l’application : un sous-ensemble de Lucide (licence ISC), en trait de 2 px.

- \`<svg class="i" aria-hidden="true"><use href="#i-inbox"/></svg>\` : 16 px, \`.i-sm\` 14, \`.i-lg\` 20. La couleur est celle du texte.
- Le bundle pose le sprite dans la page. Une icône seule demande un \`aria-label\` sur son bouton.
- Pas d’emoji à la place d’une icône. Une icône manquante s’ajoute dans \`web/vendor-src/lucide/build-icons.mjs\`.`,
    html: '<div class="ds-icons" id="icons"></div>',
    script: `document.querySelectorAll('symbol[id^="i-"]').forEach(function (s) { var d = document.createElement('div'); d.innerHTML = '<svg class="i i-lg" aria-hidden="true"><use href="#' + s.id + '"/></svg><span></span>'; d.lastChild.textContent = s.id.slice(2); document.getElementById('icons').append(d); });` },
];

/** The ancestors that the application's scoped rules need. */
export const views = {
  form: h => `<div class="card set-card">${h}</div>`,
  chat: h => `<div class="view chat-view" style="height:auto">${h}</div>`,
  board: h => `<div id="view-board" class="view page board-page" style="height:auto;padding:0">${h}</div>`,
  talia: h => `<div class="view page talia-page" style="height:auto;padding:0;overflow:visible">${h}</div>`,
};

/** The previews' own layout, not part of the system. */
export const previewCss = `body{padding:16px;height:auto} html{height:auto}
.ds-row{display:flex;flex-wrap:wrap;gap:12px;align-items:center}.ds-col{display:flex;flex-direction:column;gap:14px;min-width:0}
.ds-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:20px;align-items:start}
.ds-orbs{display:grid;grid-template-columns:repeat(6,1fr);gap:12px;padding:40px 0 0;text-align:center}.ds-orbs .talia-orb{width:72px;height:72px}.ds-orbs p{margin:36px 0 0}
.ds-icons{display:grid;grid-template-columns:repeat(auto-fill,minmax(112px,1fr));gap:16px 8px;text-align:center;font-size:12px;color:var(--muted-foreground)}.ds-icons svg{color:var(--foreground)}.ds-icons span{display:block;margin-top:6px;overflow-wrap:anywhere}`;
