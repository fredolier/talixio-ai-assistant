/* Talixio — maquettes de l'espace Assistant (Réglages, Mémoire, Confidentialité, Utilisation).
 * Construit la coquille commune (barre latérale, sous-navigation, barre du bas), gère la section ouverte (hash),
 * la recherche de réglage, l'enregistrement (barre « modifications non enregistrées »), les toasts et le graphique.
 * Paramètres de planche : ?theme=dark · ?tech=1 · ?shot=1 (demo.js) · ?m=list (mobile : la liste) ·
 * ?state=dirty|error|saved|empty · ?q=texte (recherche pré-remplie). Aucun réseau, aucun script en ligne. */
(function () {
  'use strict';
  var q = new URLSearchParams(location.search);
  var app = document.querySelector('.app');
  var PAGE = app.getAttribute('data-page');
  var mobile = window.matchMedia('(max-width: 760px)');
  var ico = function (n, cls) { return '<svg class="i' + (cls ? ' ' + cls : '') + '" aria-hidden="true"><use href="#i-' + n + '"/></svg>'; };
  var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };

  /* ---------- Plan de l'espace Assistant (ux-architecture.md §3.2) ---------- */
  // [id, libellé, icône, état court, avertissement ?]
  var PAGES = [
    { id: 'reglages', file: 'reglages.html', route: '#settings', label: 'Réglages', icon: 'settings', sections: [
      ['essentiel', 'Essentiel', 'star', 'Talixio · Europe/Paris'],
      ['modele', 'Modèle', 'bot', 'Mistral AI · Europe'],
      ['canaux', 'Canaux', 'bell', '2 actifs'],
      ['comptes', 'Comptes', 'plug', '4 connectés'],
      ['assistants', 'Autres assistants', 'users', '1 associé · 2 non lus'],
      ['systeme', 'Système', 'monitor', 'Mise à jour disponible', true]] },
    { id: 'memoire', file: 'memoire.html', route: '#memory', label: 'Mémoire', icon: 'brain', sections: [
      ['caractere', 'Caractère', 'user', '14 convictions établies'],
      ['savoir-faire', 'Savoir-faire', 'list-checks', '9 savoir-faire'],
      ['scripts', 'Scripts', 'command', '1 à approuver', true],
      ['condense', 'Condensé', 'list', 'Mis à jour ce matin'],
      ['fichiers', 'Fichiers', 'file-text', '4 fichiers'],
      ['recherche', 'Recherche', 'search', '3 812 messages'],
      ['apprentissage', 'Apprentissage', 'sparkles', '3 sur 4 actifs']] },
    { id: 'confidentialite', file: 'confidentialite.html', route: '#privacy', label: 'Confidentialité', icon: 'shield', sections: [
      ['niveau', 'Niveau', 'gauge', 'Entreprise'],
      ['espaces', 'Espaces', 'layers', '4 espaces'],
      ['masquees', 'Données masquées', 'eye-off', '1 284 valeurs'],
      ['flux', 'Flux', 'globe', '2 points à regarder', true],
      ['securite', 'Sécurité', 'lock', 'Double validation désactivée', true],
      ['journal', 'Journal', 'history', '214 envois aujourd’hui']] },
    { id: 'utilisation', file: 'utilisation.html', route: '#activity', label: 'Utilisation', icon: 'chart-column', sections: [
      ['depenses', 'Dépenses', 'chart-column', '8,07 € ce mois-ci'],
      ['usage', 'Usage', 'activity', '1 482 appels sur 30 jours'],
      ['problemes', 'Problèmes de modèle', 'triangle-alert', '3 ce mois-ci'],
      ['outils', 'Appels d’outils', 'list', '38 aujourd’hui'],
      ['budget', 'Budget', 'sliders-horizontal', '13 % du mois']] }
  ];
  var page = PAGES.filter(function (p) { return p.id === PAGE; })[0];

  /* ---------- Index de recherche (tous les réglages de l'espace, libellés réels de Settings.php) ---------- */
  // [libellé, page, section, clé de ligne (data-k) ou '', mots-clés]
  var INDEX = [
    ['Nom de l’assistant', 'reglages', 'essentiel', 'name', 'talixio prénom'],
    ['Langue de l’interface', 'reglages', 'essentiel', 'lang', 'français anglais'],
    ['Fuseau horaire', 'reglages', 'essentiel', 'tz', 'heure paris rappels agenda'],
    ['Adresse publique', 'reglages', 'essentiel', 'url', 'lien partage https domaine'],
    ['Rappel la veille d’une échéance', 'reglages', 'essentiel', 'remind', 'tâches heure'],
    ['Tâches dans mon agenda', 'reglages', 'essentiel', 'taskcal', 'google outlook calendrier'],
    ['Thème', 'reglages', 'essentiel', 'theme', 'clair sombre apparence'],
    ['Installer l’app', 'reglages', 'essentiel', 'install', 'pwa téléphone appareil'],
    ['Fournisseur du modèle', 'reglages', 'modele', 'provider', 'ia claude mistral gemini openai'],
    ['Clé API du fournisseur européen', 'reglages', 'modele', 'key', 'cle token mistral'],
    ['Europe uniquement (verrou)', 'reglages', 'modele', 'eu', 'rgpd souverain lock'],
    ['Modèles rapide, standard, approfondi', 'reglages', 'modele', 'tiers', 'niveau deep fast'],
    ['Comptes IA des espaces', 'reglages', 'modele', 'accounts', 'abonnement claude pro'],
    ['Modèle plus solide si besoin', 'reglages', 'modele', 'escalate', 'avancé'],
    ['Outils envoyés au modèle', 'reglages', 'modele', 'tools', 'avancé tokens'],
    ['Transcription', 'reglages', 'modele', 'transcribe', 'voix audio whisper réunion'],
    ['Canaux utilisés', 'reglages', 'canaux', 'channels', 'notification push mail telegram signal ntfy'],
    ['Canaux par type de notification', 'reglages', 'canaux', 'routes', 'validations rappels sécurité'],
    ['Notifications sans contenu', 'reglages', 'canaux', 'neutral', 'discret'],
    ['E-mail de l’assistant (SMTP, IMAP)', 'reglages', 'canaux', 'smtp', 'serveur mail ovh'],
    ['Telegram', 'reglages', 'canaux', 'telegram', 'bot token'],
    ['Votre boîte mail', 'reglages', 'comptes', 'mailbox', 'imap tri des mails outlook'],
    ['Agenda (Google, Outlook, CalDAV)', 'reglages', 'comptes', 'calendar', 'calendrier ical'],
    ['Spotify', 'reglages', 'comptes', 'spotify', 'musique'],
    ['Droit français et européen (Légifrance)', 'reglages', 'comptes', 'law', 'piste judilibre eurlex'],
    ['Connecteurs (MCP)', 'reglages', 'comptes', 'mcp', 'github notion outils'],
    ['Assistants associés', 'reglages', 'assistants', 'peers', 'fédération invitation'],
    ['Ce que je partage (condensé du jour)', 'reglages', 'assistants', 'share', 'digest'],
    ['Mise à jour', 'reglages', 'systeme', 'update', 'version'],
    ['Sauvegardes gardées', 'reglages', 'systeme', 'backup', 'backup nuit'],
    ['Installer les mises à jour la nuit', 'reglages', 'systeme', 'autoupdate', 'automatique'],
    ['Déménager vers un autre serveur', 'reglages', 'systeme', 'transfer', 'transfert code'],
    ['Caractère et valeurs', 'memoire', 'caractere', '', 'convictions portrait'],
    ['Savoir-faire', 'memoire', 'savoir-faire', '', 'compétences procédures skills'],
    ['Scripts Python', 'memoire', 'scripts', '', 'python code approuver'],
    ['Condensé de la conversation', 'memoire', 'condense', '', 'résumé historique digest'],
    ['Fichiers de mémoire', 'memoire', 'fichiers', '', 'user.md memory.md soul heartbeat'],
    ['Rechercher dans vos échanges', 'memoire', 'recherche', 'history', 'historique conversation'],
    ['Recherche sur le web', 'memoire', 'recherche', 'websearch', 'brave tavily searxng'],
    ['Recherche par le sens', 'memoire', 'recherche', 'embeddings', 'vecteurs embeddings ollama'],
    ['Classement des nouveaux documents', 'memoire', 'recherche', 'filing', 'bibliothèque dossier'],
    ['Lire les images et les PDF scannés', 'memoire', 'recherche', 'vision', 'ocr'],
    ['Apprendre des tâches', 'memoire', 'apprentissage', 'learn', 'savoir-faire'],
    ['Graphe de connaissances', 'memoire', 'apprentissage', 'graph', 'personnes sociétés'],
    ['Niveau de confidentialité', 'confidentialite', 'niveau', '', 'local entreprise personnel'],
    ['Confidentialité des espaces', 'confidentialite', 'espaces', '', 'interne confidentiel secret'],
    ['Masquer les données personnelles', 'confidentialite', 'masquees', 'pii', 'pseudonymisation rgpd'],
    ['Ne jamais masquer', 'confidentialite', 'masquees', 'never', 'exceptions'],
    ['Ce qui sort du serveur', 'confidentialite', 'flux', '', 'services extérieurs'],
    ['Mot de passe de l’app', 'confidentialite', 'securite', 'password', 'connexion'],
    ['Connexion en deux étapes', 'confidentialite', 'securite', 'totp', 'double authentification code'],
    ['Actions sans validation', 'confidentialite', 'securite', 'auto', 'permissions approuver'],
    ['Commandes (bac à sable)', 'confidentialite', 'securite', 'shell', 'terminal python'],
    ['Sites de confiance', 'confidentialite', 'securite', 'trusted', 'navigateur web'],
    ['Sites bloqués', 'confidentialite', 'securite', 'blocked', 'navigateur web'],
    ['Journal des envois', 'confidentialite', 'journal', '', 'requêtes sortantes'],
    ['Dépenses', 'utilisation', 'depenses', '', 'coût euros factures'],
    ['Factures réelles', 'utilisation', 'depenses', 'bills', 'facture calibration'],
    ['Appels au modèle et volume', 'utilisation', 'usage', '', 'tokens'],
    ['Problèmes de modèle', 'utilisation', 'problemes', '', 'incidents erreurs'],
    ['Appels d’outils', 'utilisation', 'outils', '', 'journal actions'],
    ['Budget du jour', 'utilisation', 'budget', 'daily', 'plafond limite'],
    ['Budget du mois', 'utilisation', 'budget', 'monthly', 'plafond limite'],
    ['Plafond par travail', 'utilisation', 'budget', 'jobcap', 'mission sous-agent'],
    ['Travaux en parallèle', 'utilisation', 'budget', 'parallel', 'sous-agents'],
    ['Taux euro-dollar', 'utilisation', 'budget', 'rate', 'change devise']
  ];

  /* ---------- Coquille : barre latérale, sous-navigation, barre du bas ---------- */
  var navItem = function (href, icon, label, current, extra) {
    return '<a class="nav-item" href="' + href + '" title="' + label + '"' + (current ? ' aria-current="page"' : '') + '>' + ico(icon) + '<span class="label">' + label + '</span>' + (extra || '') + '</a>';
  };
  var side = document.querySelector('.sidebar');
  side.innerHTML =
    '<button class="ctx" type="button" aria-haspopup="menu" aria-label="Assistant Talixio, espace Clients : changer">' +
      '<svg class="logo" aria-hidden="true"><use href="#logo-mark"/></svg>' +
      '<span class="ctx-text"><span class="ctx-name">Talixio</span><span class="ctx-space"><span class="space-dot"></span>Clients</span></span>' + ico('chevrons-up-down') + '</button>' +
    '<div class="side-actions">' +
      '<button class="btn btn-primary new-btn" type="button" aria-haspopup="menu" aria-label="Nouveau">' + ico('plus') + '<span class="label">Nouveau</span></button>' +
      '<button class="search-trigger" type="button" aria-label="Rechercher partout (⌘K)">' + ico('search') + '<span class="label">Rechercher</span><span class="kbd">⌘K</span></button></div>' +
    '<nav class="nav" aria-label="Sections">' +
      '<a class="nav-item primary-entry" href="#inbox" title="À traiter">' + ico('inbox') + '<span class="label">À traiter</span><span class="count strong" aria-label="3 éléments à traiter">3</span></a>' +
      '<div class="nav-group"><span class="nav-label">Travailler</span>' +
        navItem('../../socle/discussion.html', 'message-square', 'Discussion') + navItem('#board', 'square-check-big', 'Tâches', false, '<span class="meta">6</span>') +
        navItem('#library', 'folder', 'Fichiers') + navItem('#people', 'users', 'Contacts') + '</div>' +
      '<div class="nav-group"><span class="nav-label">Automatiser</span>' +
        navItem('#tasks', 'workflow', 'Automatisations') + navItem('#jobs', 'activity', 'Travaux') + navItem('#pilotage', 'gauge', 'Pilotage') + '</div>' +
      '<div class="nav-group"><span class="nav-label">Assistant</span>' +
        ['memoire', 'confidentialite', 'utilisation', 'reglages'].map(function (id) {
          var p = PAGES.filter(function (x) { return x.id === id; })[0];
          return navItem(p.file, p.icon, p.label, id === PAGE);
        }).join('') + '</div>' +
    '</nav><div class="side-sep"></div>' +
    '<button class="account" type="button" aria-haspopup="menu" aria-label="Compte de Frédéric Martin ; tout fonctionne">' +
      '<span class="avatar">FM<span class="presence" title="Tout fonctionne"></span></span>' +
      '<span class="account-text"><b>Frédéric Martin</b><small>Martin Conseil</small></span>' + ico('chevrons-up-down') + '</button>';

  var tabbar = document.querySelector('.tabbar');
  tabbar.innerHTML =
    '<a class="tabbar-item" href="../../socle/discussion.html">' + ico('message-square') + 'Discussion</a>' +
    '<a class="tabbar-item" href="#board">' + ico('square-check-big') + 'Tâches</a>' +
    '<a class="tabbar-item" href="../../socle/shell.html">' + ico('inbox') + '<span class="count strong" aria-label="3 éléments">3</span>À traiter</a>' +
    '<a class="tabbar-item" href="#library">' + ico('folder') + 'Fichiers</a>' +
    '<a class="tabbar-item" href="#more" aria-current="page">' + ico('layout-grid') + 'Plus</a>';

  var snav = document.querySelector('.asst-nav');
  snav.innerHTML =
    '<div class="asst-find input-group" role="search">' + ico('search') +
      '<input class="input" type="search" id="find" data-nosave placeholder="Chercher un réglage" aria-label="Chercher un réglage dans Réglages, Mémoire, Confidentialité et Utilisation" autocomplete="off"><span class="kbd desktop-only" aria-hidden="true">/</span></div>' +
    PAGES.map(function (p) {
      var cur = p.id === PAGE;
      return '<div class="sn-group' + (cur ? ' is-current' : '') + '">' +
        '<a class="sn-page" href="' + p.file + '"' + (cur ? ' aria-current="true"' : '') + '>' + ico(p.icon) + '<span class="grow">' + p.label + '</span>' +
          '<span class="tech">' + p.route + '</span>' + ico(cur ? 'chevron-down' : 'chevron-right', 'chev') + '</a>' +
        '<ul class="sn-list" aria-label="' + p.label + '">' + p.sections.map(function (s) {
          return '<li><a class="sn-item" href="' + (cur ? '' : p.file) + '#' + s[0] + '" data-sec="' + s[0] + '">' + ico(s[2]) +
            '<span class="sn-t"><span class="truncate">' + s[1] + '</span><small class="truncate' + (s[4] ? ' warn' : '') + '">' + s[3] + '</small></span>' +
            (s[4] ? '<span class="sn-dot" role="img" aria-label="À regarder"></span>' : '') + ico('chevron-right', 'sn-go mobile-only') + '</a></li>';
        }).join('') + '</ul></div>';
    }).join('');

  /* ---------- Section ouverte, liste / détail sur mobile ---------- */
  var asst = document.querySelector('.asst');
  var crumb = document.querySelector('[data-crumb]');
  var sub = document.querySelector('[data-sub]');
  function sections() { return Array.prototype.slice.call(document.querySelectorAll('.asst-sec')); }
  function setMode(m) {
    asst.setAttribute('data-mview', m);
    document.querySelector('[data-back]').hidden = m !== 'detail';
    if (m === 'list') { crumb.textContent = 'Assistant'; sub.textContent = 'Réglages, mémoire, confidentialité, utilisation'; }
    else if (!asst.classList.contains('is-finding')) crumbFor(current);
  }
  function crumbFor(id) {
    var meta = page.sections.filter(function (s) { return s[0] === id; })[0];
    crumb.textContent = meta ? meta[1] : '';
    sub.textContent = page.label;
    document.title = 'Talixio — ' + page.label + ' · ' + (meta ? meta[1] : '');
  }
  var current = null;
  function show(id, flashKey) {
    var secs = sections();
    var sec = secs.filter(function (s) { return s.id === id; })[0] || secs[0];
    current = sec.id;
    clearFind();
    secs.forEach(function (s) { s.hidden = s !== sec; });
    crumbFor(sec.id);
    snav.querySelectorAll('.is-current .sn-item').forEach(function (a) {
      if (a.getAttribute('data-sec') === sec.id) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    // l'identifiant de section est aussi une ancre : le navigateur y défile tout seul ; on remet en haut
    var scroller = document.querySelector('.asst-body');
    scroller.scrollTop = 0;
    if (!flashKey) requestAnimationFrame(function () { scroller.scrollTop = 0; });
    if (flashKey) {
      var row = sec.querySelector('[data-k="' + flashKey + '"]');
      if (row) { row.classList.add('is-target'); row.scrollIntoView({ block: 'center' }); setTimeout(function () { row.classList.remove('is-target'); }, 2400); }
    }
  }
  function route() {
    var h = decodeURIComponent(location.hash.slice(1)).split('/');
    show(h[0], h[1]);
    if (mobile.matches && h[0]) setMode('detail');
  }
  addEventListener('hashchange', route);
  addEventListener('load', function () { if (!location.hash.split('/')[1]) document.querySelector('.asst-body').scrollTop = 0; });
  document.querySelector('[data-back]').addEventListener('click', function () { setMode('list'); });
  snav.addEventListener('click', function (e) {
    var a = e.target.closest('.is-current .sn-item');
    if (a && location.hash === '#' + a.getAttribute('data-sec')) { e.preventDefault(); show(current); if (mobile.matches) setMode('detail'); }
  });

  /* ---------- Recherche de réglage ---------- */
  var find = document.getElementById('find');
  var results = document.getElementById('find-results');
  var fold = function (s) { return s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
  function clearFind() { find.value = ''; results.hidden = true; asst.classList.remove('is-finding'); }
  function runFind() {
    var v = find.value.trim();
    if (!v) { results.hidden = true; asst.classList.remove('is-finding'); crumbFor(current); return; }
    if (mobile.matches) setMode('detail');
    var f = fold(v), words = f.split(/\s+/);
    var hits = INDEX.filter(function (r) { var hay = fold(r[0] + ' ' + r[4]); return words.every(function (w) { return hay.indexOf(w) >= 0; }); });
    asst.classList.add('is-finding'); results.hidden = false;
    crumb.textContent = 'Recherche'; sub.textContent = 'Tout l’espace Assistant';
    var mark = function (label) {
      var i = fold(label).indexOf(words[0]);
      return i < 0 ? esc(label) : esc(label.slice(0, i)) + '<mark>' + esc(label.slice(i, i + words[0].length)) + '</mark>' + esc(label.slice(i + words[0].length));
    };
    if (!hits.length) {
      results.innerHTML = '<div class="empty"><span class="tile">' + ico('search') + '</span><p class="empty-title">Aucun réglage ne correspond</p>' +
        '<p class="empty-text">Rien pour « ' + esc(v) + ' » dans Réglages, Mémoire, Confidentialité et Utilisation. Essayez « clé », « Telegram » ou « budget ».</p>' +
        '<div class="btn-group"><button class="btn" type="button" data-clear>Effacer la recherche</button><a class="btn btn-primary" href="../../socle/discussion.html">' + ico('message-square') + 'Demander à l’assistant</a></div></div>';
    } else {
      var html = '<div class="sec-head"><div class="grow"><h2 class="page-title">' + hits.length + ' résultat' + (hits.length > 1 ? 's' : '') + ' pour « ' + esc(v) + ' »</h2>' +
        '<p class="sec-desc">Dans tout l’espace Assistant. Échap pour revenir.</p></div><button class="btn" type="button" data-clear>Effacer</button></div>';
      PAGES.forEach(function (p) {
        var mine = hits.filter(function (r) { return r[1] === p.id; });
        if (!mine.length) return;
        html += '<section class="card find-group"><header class="find-head">' + ico(p.icon) + '<h3>' + p.label + '</h3><span class="count">' + mine.length + '</span></header>' +
          mine.map(function (r) {
            var sec = p.sections.filter(function (s) { return s[0] === r[2]; })[0];
            return '<a class="row-link find-hit" href="' + (p.id === PAGE ? '' : p.file) + '#' + r[2] + (r[3] ? '/' + r[3] : '') + '">' + ico(sec[2]) +
              '<span class="txt"><b>' + mark(r[0]) + '</b><small>' + p.label + ' › ' + sec[1] + '</small></span>' + ico('chevron-right') + '</a>';
          }).join('') + '</section>';
      });
      results.innerHTML = html;
    }
  }
  find.addEventListener('input', runFind);
  find.addEventListener('keydown', function (e) { if (e.key === 'Escape') { clearFind(); show(current); } });
  results.addEventListener('click', function (e) {
    if (e.target.closest('[data-clear]')) { clearFind(); show(current); find.focus(); return; }
    var a = e.target.closest('.find-hit');
    if (a && a.getAttribute('href').charAt(0) === '#' && location.hash === a.getAttribute('href')) { e.preventDefault(); route(); }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) { e.preventDefault(); find.focus(); }
  });

  /* ---------- Enregistrement : une seule barre pour toute la page ---------- */
  var body = document.querySelector('.asst-body');
  var bar = document.getElementById('savebar');
  var state = document.querySelector('[data-save-state]');
  var controls = function () { return Array.prototype.slice.call(body.querySelectorAll('input, select, textarea')).filter(function (c) { return !c.hasAttribute('data-nosave') && c.type !== 'search'; }); };
  var changed = function (c) {
    if (c.type === 'checkbox' || c.type === 'radio') return c.checked !== c.defaultChecked;
    if (c.tagName === 'SELECT') return Array.prototype.some.call(c.options, function (o) { return o.selected !== o.defaultSelected; });
    return c.value !== c.defaultValue;
  };
  function refresh(error) {
    var n = controls().filter(changed).length;
    bar.hidden = !n && !error;
    bar.classList.toggle('is-error', !!error);
    bar.querySelector('[data-save-text]').textContent = error ? 'Impossible d’enregistrer : 1 champ à corriger' : n === 1 ? '1 modification non enregistrée' : n + ' modifications non enregistrées';
    bar.querySelector('[data-save-icon] use').setAttribute('href', error ? '#i-circle-alert' : '#i-pencil');
    state.innerHTML = n ? ico('pencil', 'i-sm') + (n === 1 ? '1 modification' : n + ' modifications') : ico('check', 'i-sm') + 'Tout est enregistré';
  }
  body.addEventListener('input', function (e) { if (!e.target.hasAttribute('data-nosave')) refresh(); });
  body.addEventListener('change', function (e) { if (!e.target.hasAttribute('data-nosave')) refresh(); });
  bar.querySelector('[data-cancel]').addEventListener('click', function () {
    controls().forEach(function (c) {
      if (c.type === 'checkbox' || c.type === 'radio') c.checked = c.defaultChecked;
      else if (c.tagName === 'SELECT') Array.prototype.forEach.call(c.options, function (o) { o.selected = o.defaultSelected; });
      else c.value = c.defaultValue;
    });
    body.querySelectorAll('[aria-invalid="true"]').forEach(function (c) { c.removeAttribute('aria-invalid'); });
    body.querySelectorAll('[data-demo-error-text]').forEach(function (x) { x.hidden = true; });
    refresh();
  });
  bar.querySelector('[data-save]').addEventListener('click', function () {
    controls().forEach(function (c) {
      if (c.type === 'checkbox' || c.type === 'radio') c.defaultChecked = c.checked;
      else if (c.tagName === 'SELECT') Array.prototype.forEach.call(c.options, function (o) { o.defaultSelected = o.selected; });
      else c.defaultValue = c.value;
    });
    refresh();
    toast('success', 'circle-check-big', 'Enregistré', 'Les changements s’appliquent tout de suite.');
  });

  /* ---------- Toasts ---------- */
  var toaster = document.createElement('div');
  toaster.className = 'toaster'; toaster.setAttribute('aria-live', 'polite');
  document.body.appendChild(toaster);
  function toast(kind, icon, title, text, action) {
    var t = document.createElement('div');
    t.className = 'toast ' + kind; t.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    t.innerHTML = ico(icon) + '<div class="toast-body"><div class="toast-title">' + title + '</div><div class="toast-text">' + text + '</div>' + (action ? '<button class="btn small" type="button">' + action + '</button>' : '') + '</div>' +
      '<button class="btn btn-quiet btn-icon small" type="button" aria-label="Fermer">' + ico('x') + '</button>';
    t.querySelector('[aria-label="Fermer"]').addEventListener('click', function () { t.remove(); });
    toaster.appendChild(t);
    if (!q.has('shot')) setTimeout(function () { t.remove(); }, 5000);
  }

  /* ---------- Graphique des dépenses (Utilisation) : barres, axe unique, légende, info-bulle ---------- */
  // Dépense estimée par jour (€), du samedi 7 novembre au dimanche 6 décembre 2026 (aujourd'hui, en cours).
  var SPEND = [0.38, 0.22, 1.64, 1.92, 1.48, 2.06, 1.31, 0.41, 0.18, 1.77, 2.21, 1.59, 2.94, 1.36, 0.29, 0.25, 1.88, 1.71, 2.12, 1.66, 1.24, 0.47, 0.20, 1.95, 1.58, 2.31, 1.83, 1.42, 0.51, 0.42];
  var CAP = 3;
  var eur = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });
  var dayFmt = new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' });
  var tickFmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short' });
  function renderChart(wrap) {
    var svgNS = 'http://www.w3.org/2000/svg';
    var W = Math.max(280, wrap.clientWidth), H = 220, L = 44, R = 8, T = 12, B = 28;
    var n = SPEND.length, band = (W - L - R) / n, bw = Math.max(3, Math.min(18, band - 2));
    var yMax = 3.5, y = function (v) { return T + (H - T - B) * (1 - v / yMax); };
    var days = SPEND.map(function (_, i) { return new Date(2026, 10, 7 + i); });
    var s = '<svg class="chart" width="' + W + '" height="' + H + '" viewBox="0 0 ' + W + ' ' + H + '" role="img" tabindex="0" aria-label="Dépense estimée par jour sur 30 jours, de 0,18 € à 2,94 €. Flèches gauche et droite pour lire chaque jour.">';
    [0, 1, 2, 3].forEach(function (v) {
      s += '<line class="grid" x1="' + L + '" x2="' + (W - R) + '" y1="' + y(v) + '" y2="' + y(v) + '"/>' +
        '<text class="ylab" x="' + (L - 8) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + v + ' €</text>';
    });
    SPEND.forEach(function (v, i) {
      var x = L + i * band + (band - bw) / 2, top = y(v), base = y(0), r = Math.min(3, bw / 2, base - top);
      s += '<path class="bar' + (i === n - 1 ? ' today' : '') + '" data-i="' + i + '" d="M' + x + ' ' + base + 'V' + (top + r) + 'Q' + x + ' ' + top + ' ' + (x + r) + ' ' + top +
        'H' + (x + bw - r) + 'Q' + (x + bw) + ' ' + top + ' ' + (x + bw) + ' ' + (top + r) + 'V' + base + 'Z"/>';
      if ((i % 7 === 0 && i < n - 4) || i === n - 1) {
        var lab = i === n - 1 ? 'Auj.' : tickFmt.format(days[i]);
        s += '<text class="xlab" x="' + (L + i * band + band / 2) + '" y="' + (H - 8) + '" text-anchor="middle">' + lab + '</text>';
      }
    });
    s += '<line class="cap" x1="' + L + '" x2="' + (W - R) + '" y1="' + y(CAP) + '" y2="' + y(CAP) + '"/>';
    s += '<line class="base" x1="' + L + '" x2="' + (W - R) + '" y1="' + y(0) + '" y2="' + y(0) + '"/>';
    SPEND.forEach(function (_, i) { s += '<rect class="hit" data-i="' + i + '" x="' + (L + i * band) + '" y="' + T + '" width="' + band + '" height="' + (H - T - B) + '"/>'; });
    s += '</svg><div class="chart-tip" hidden></div>';
    wrap.innerHTML = s;
    var svg = wrap.querySelector('svg'), tip = wrap.querySelector('.chart-tip'), active = -1;
    function at(i) {
      wrap.querySelectorAll('.bar.is-hot').forEach(function (b) { b.classList.remove('is-hot'); });
      if (i < 0) { tip.hidden = true; active = wrap.tipAt = -1; return; }
      active = wrap.tipAt = i;
      var v = SPEND[i], bar = wrap.querySelector('.bar[data-i="' + i + '"]');
      bar.classList.add('is-hot');
      // répartition par niveau (même proportion que le tableau « Ce mois-ci par niveau »)
      var parts = [['Rapide', 0.12], ['Standard', 0.58], ['Approfondi', 0.30]];
      tip.innerHTML = '';
      var val = document.createElement('b'); val.className = 'tip-val'; val.textContent = eur.format(v) + (i === n - 1 ? ' (en cours)' : '');
      var date = document.createElement('span'); date.className = 'tip-date'; date.textContent = dayFmt.format(days[i]);
      tip.appendChild(val); tip.appendChild(date);
      parts.forEach(function (p) {
        var row = document.createElement('span'); row.className = 'tip-row';
        var k = document.createElement('span'); k.textContent = p[0];
        var vv = document.createElement('span'); vv.className = 'num'; vv.textContent = eur.format(v * p[1]);
        row.appendChild(k); row.appendChild(vv); tip.appendChild(row);
      });
      tip.hidden = false;
      var bx = L + i * band + band / 2, tw = tip.offsetWidth;
      tip.style.left = Math.max(0, Math.min(W - tw, bx - tw / 2)) + 'px';
      tip.style.top = Math.max(0, y(v) - tip.offsetHeight - 8) + 'px';
    }
    wrap.chartAt = at;
    // un nouveau dessin (redimensionnement) garde l'info-bulle ouverte sur le même jour
    if (wrap.tipAt >= 0) at(wrap.tipAt);
    wrap.querySelectorAll('.hit').forEach(function (h) {
      h.addEventListener('pointerenter', function () { at(+h.getAttribute('data-i')); });
    });
    svg.addEventListener('pointerleave', function () { at(-1); });
    svg.addEventListener('blur', function () { at(-1); });
    svg.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); at(Math.max(0, Math.min(n - 1, (active < 0 ? n : active) + (e.key === 'ArrowRight' ? 1 : -1)))); }
      if (e.key === 'Escape') at(-1);
    });
    svg.addEventListener('focus', function () { if (active < 0) at(n - 1); });
  }
  var chartWrap = document.querySelector('[data-chart]');
  if (chartWrap) {
    var tbody = document.querySelector('[data-chart-table]');
    if (tbody) tbody.innerHTML = SPEND.map(function (v, i) { return '<tr><td>' + dayFmt.format(new Date(2026, 10, 7 + i)) + '</td><td class="num">' + eur.format(v) + '</td></tr>'; }).reverse().join('');
    var draw = function () { if (chartWrap.offsetParent) renderChart(chartWrap); };
    addEventListener('resize', draw);
    addEventListener('hashchange', draw);
    chartWrap.drawChart = draw;
  }

  /* ---------- Démarrage et états de planche ---------- */
  var st = q.get('state');
  if (st === 'empty') app.classList.add('is-empty');
  route();
  if (chartWrap) chartWrap.drawChart();
  if (q.get('tip') && chartWrap && chartWrap.chartAt) chartWrap.chartAt(+q.get('tip'));
  if (st === 'dirty' || st === 'error') {
    body.querySelectorAll('[data-demo-dirty]').forEach(function (c) {
      if (c.type === 'checkbox') c.checked = !c.checked;
      else if (c.tagName === 'SELECT') c.value = c.getAttribute('data-demo-dirty');
      else c.value = c.getAttribute('data-demo-dirty');
    });
  }
  if (st === 'error') {
    body.querySelectorAll('[data-demo-error]').forEach(function (c) { c.setAttribute('aria-invalid', 'true'); });
    body.querySelectorAll('[data-demo-error-text]').forEach(function (x) { x.hidden = false; });
    refresh(true);
    toast('error', 'circle-alert', 'Réglages non enregistrés', 'Mistral AI refuse cette clé (erreur 401). Rien n’a été changé.', 'Voir le champ');
  } else refresh();
  if (st === 'saved') toast('success', 'circle-check-big', 'Enregistré', 'Les changements s’appliquent tout de suite.');
  if (q.get('q')) { find.value = q.get('q'); runFind(); }
  if (mobile.matches) setMode(q.get('m') === 'list' && !q.get('q') ? 'list' : 'detail');
  else document.querySelector('[data-back]').hidden = true;
  mobile.addEventListener('change', function () { setMode('detail'); });
})();
