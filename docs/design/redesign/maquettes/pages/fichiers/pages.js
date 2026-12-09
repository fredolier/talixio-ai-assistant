/* Talixio — maquettes Fichiers, Contacts, Apps — coquille commune et bascules d'état (planches uniquement).
 * Charger APRÈS ../../socle/demo.js (qui crée la barre de démo) et avant ../../socle/icons.js.
 * - Injecte la barre latérale et la barre du bas (mêmes entrées que socle/shell.html, + Apps) selon <body data-page>.
 * - ?state=<nom> choisit l'état montré ; un sélecteur « État » est ajouté à la barre de démo.
 *   Tout élément [data-show="a b"] n'est visible que dans les états a et b.
 * - <body data-closed="empty …"> : états où l'inspecteur est fermé. <body data-no-apps="empty"> : états où l'entrée
 *   Apps disparaît de la barre (architecture §3.2 : masquée tant qu'aucune app n'existe).
 * Aucune requête, aucun script en ligne. */
(function () {
  var body = document.body, page = body.getAttribute('data-page');
  var q = new URLSearchParams(location.search);
  var icon = function (n, cls) { return '<svg class="i' + (cls ? ' ' + cls : '') + '" aria-hidden="true"><use href="#i-' + n + '"/></svg>'; };
  var cur = function (p) { return p === page ? ' aria-current="page"' : ''; };
  var item = function (p, hash, ic, label, extra) {
    return '<a class="nav-item" href="#' + hash + '" title="' + label + '"' + cur(p) + '>' + icon(ic) + '<span class="label">' + label + '</span>' + (extra || '') + '</a>';
  };

  var side = document.querySelector('[data-slot="sidebar"]');
  if (side) side.outerHTML =
    '<aside class="sidebar" aria-label="Navigation principale">' +
      '<button class="ctx" type="button" aria-haspopup="menu" aria-label="Assistant Talixio, espace Clients : changer">' +
        '<svg class="logo" aria-hidden="true"><use href="#logo-mark"/></svg>' +
        '<span class="ctx-text"><span class="ctx-name">Talixio</span><span class="ctx-space"><span class="space-dot"></span>Clients</span></span>' + icon('chevrons-up-down') +
      '</button>' +
      '<div class="side-actions">' +
        '<button class="btn btn-primary new-btn" type="button" aria-haspopup="menu" aria-label="Nouveau">' + icon('plus') + '<span class="label">Nouveau</span></button>' +
        '<button class="search-trigger" type="button" aria-label="Rechercher partout (⌘K)">' + icon('search') + '<span class="label">Rechercher</span><span class="kbd">⌘K</span></button>' +
      '</div>' +
      '<nav class="nav" aria-label="Sections">' +
        '<a class="nav-item primary-entry" href="#inbox" title="À traiter">' + icon('inbox') + '<span class="label">À traiter</span><span class="count strong" aria-label="3 éléments à traiter">3</span></a>' +
        '<div class="nav-group"><span class="nav-label">Travailler</span>' +
          item('chat', 'chat', 'message-square', 'Discussion') +
          item('board', 'board', 'square-check-big', 'Tâches', '<span class="meta">6</span>') +
          item('library', 'library', 'folder', 'Fichiers') +
          item('people', 'people', 'users', 'Contacts') +
          '<span data-apps-entry>' + item('apps', 'apps', 'layout-grid', 'Apps') + '</span>' +
        '</div>' +
        '<div class="nav-group"><span class="nav-label">Automatiser</span>' +
          item('tasks', 'tasks', 'workflow', 'Automatisations') +
          item('jobs', 'jobs', 'activity', 'Travaux', '<span class="meta" aria-label="2 en cours">' + icon('loader-circle', 'spin') + '2</span>') +
          item('pilotage', 'pilotage', 'gauge', 'Pilotage') +
        '</div>' +
        '<div class="nav-group"><span class="nav-label">Assistant</span>' +
          item('memory', 'memory', 'brain', 'Mémoire') +
          item('privacy', 'privacy', 'shield', 'Confidentialité') +
          item('activity', 'activity', 'chart-column', 'Utilisation') +
          item('settings', 'settings', 'settings', 'Réglages') +
        '</div>' +
      '</nav>' +
      '<div class="side-sep"></div>' +
      '<button class="account" type="button" aria-haspopup="menu" aria-label="Compte de Frédéric Martin ; tout fonctionne">' +
        '<span class="avatar">FM<span class="presence" title="Tout fonctionne"></span></span>' +
        '<span class="account-text"><b>Frédéric Martin</b><small>Martin Conseil</small></span>' + icon('chevrons-up-down') +
      '</button>' +
    '</aside>';

  // Barre du bas : Contacts et Apps viennent de la feuille « Plus » (architecture §3.5), qui s'allume alors.
  var tab = document.querySelector('[data-slot="tabbar"]');
  var more = page !== 'library';
  if (tab) tab.outerHTML =
    '<nav class="tabbar" aria-label="Navigation">' +
      '<a class="tabbar-item" href="#chat">' + icon('message-square') + 'Discussion</a>' +
      '<a class="tabbar-item" href="#board">' + icon('square-check-big') + 'Tâches</a>' +
      '<a class="tabbar-item" href="#inbox">' + icon('inbox') + '<span class="count strong" aria-label="3 éléments">3</span>À traiter</a>' +
      '<a class="tabbar-item" href="#library"' + (more ? '' : ' aria-current="page"') + '>' + icon('folder') + 'Fichiers</a>' +
      '<a class="tabbar-item" href="#more"' + (more ? ' aria-current="page" aria-label="Plus : ' + (page === 'people' ? 'Contacts' : 'Apps') + ' ouvert"' : '') + '>' + icon('layout-grid') + 'Plus</a>' +
    '</nav>';

  // États
  var app = document.querySelector('.app');
  var states = (body.getAttribute('data-states') || '').split(/\s+/).filter(Boolean);
  var closed = (body.getAttribute('data-closed') || '').split(/\s+/);
  var noApps = (body.getAttribute('data-no-apps') || '').split(/\s+/);
  var forced = q.get('inspector');
  function setState(s) {
    if (states.indexOf(s) < 0) s = states[0];
    app.setAttribute('data-state', s);
    document.querySelectorAll('[data-show]').forEach(function (el) {
      el.hidden = el.getAttribute('data-show').split(/\s+/).indexOf(s) < 0;
    });
    if (!forced) {
      app.classList.toggle('inspector-closed', closed.indexOf(s) >= 0);
      app.classList.remove('inspector-open');
    }
    // Cases cochées et lignes sélectionnées selon l'état : data-checked-in="select", data-selected-in="list grid"
    document.querySelectorAll('[data-checked-in]').forEach(function (el) {
      el.checked = el.getAttribute('data-checked-in').split(/\s+/).indexOf(s) >= 0;
    });
    document.querySelectorAll('[data-selected-in]').forEach(function (el) {
      el.setAttribute('aria-selected', el.getAttribute('data-selected-in').split(/\s+/).indexOf(s) >= 0 ? 'true' : 'false');
    });
    document.querySelectorAll('[data-apps-entry]').forEach(function (el) { el.hidden = noApps.indexOf(s) >= 0; });
    document.querySelectorAll('[data-inspector-toggle]').forEach(function (b) {
      var i = document.querySelector('.inspector');
      b.setAttribute('aria-pressed', i && getComputedStyle(i).display !== 'none' ? 'true' : 'false');
    });
    var sel = document.querySelector('.state-pick select'); if (sel) sel.value = s;
  }
  if (app && states.length) {
    setState(q.get('state') || states[0]);
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-go]');
      if (b) { e.preventDefault(); setState(b.getAttribute('data-go')); }
    });
    var bar = document.querySelector('.demo-bar');
    if (bar) {
      var lab = document.createElement('label');
      lab.className = 'select state-pick';
      lab.innerHTML = '<span class="sr-only">État montré</span><select aria-label="État montré">' +
        states.map(function (s) { return '<option value="' + s + '">' + (body.getAttribute('data-label-' + s) || s) + '</option>'; }).join('') +
        '</select>' + icon('chevron-down');
      bar.insertBefore(lab, bar.firstChild);
      lab.querySelector('select').value = app.getAttribute('data-state');
      lab.querySelector('select').addEventListener('change', function (e) { setState(e.target.value); });
    }
  }
  // Cases « partielles »
  document.querySelectorAll('input.indet').forEach(function (i) { i.indeterminate = true; });
})();
