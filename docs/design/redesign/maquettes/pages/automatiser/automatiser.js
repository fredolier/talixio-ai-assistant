/* Talixio — maquettes du groupe « Automatiser » — script commun des planches (hors design, ne pas reprendre tel quel).
 * - injecte la barre latérale et la barre du bas (identiques à socle/shell.html), entrée courante = <body data-current> ;
 * - ?state=empty|loading : état vide / chargement (éléments [data-show] et [data-hide]) ;
 * - onglets de page : [role=tab][data-tab] ; ?tab=<nom> ouvre l'onglet ; les éléments [data-for-tab="a b"] suivent ;
 * - ?agent=open : sur téléphone, le détail de l'agent remplace la liste (sinon : toucher une carte, « Retour »).
 * Aucune requête, aucun script en ligne (CSP script-src 'self'). À charger AVANT socle/demo.js. */
(function () {
  var q = new URLSearchParams(location.search), root = document.documentElement, body = document.body;
  var cur = body.getAttribute('data-current') || '';
  var ico = function (n, cls) { return '<svg class="i' + (cls ? ' ' + cls : '') + '" aria-hidden="true"><use href="#i-' + n + '"/></svg>'; };
  var item = function (view, icon, label, extra) {
    return '<a class="nav-item" href="#' + view + '" title="' + label + '"' + (view === cur ? ' aria-current="page"' : '') + '>' + ico(icon) +
      '<span class="label">' + label + '</span>' + (extra || '') + '</a>';
  };

  // ---------- Barre latérale ----------
  var side = document.querySelector('[data-shell="sidebar"]');
  if (side) {
    side.innerHTML =
      '<button class="ctx" type="button" aria-haspopup="menu" aria-label="Assistant Talixio, espace Clients : changer">' +
        '<svg class="logo" aria-hidden="true"><use href="#logo-mark"/></svg>' +
        '<span class="ctx-text"><span class="ctx-name">Talixio</span><span class="ctx-space"><span class="space-dot"></span>Clients</span></span>' + ico('chevrons-up-down') +
      '</button>' +
      '<div class="side-actions">' +
        '<button class="btn btn-primary new-btn" type="button" aria-haspopup="menu" aria-label="Nouveau">' + ico('plus') + '<span class="label">Nouveau</span></button>' +
        '<button class="search-trigger" type="button" aria-label="Rechercher partout (⌘K)">' + ico('search') + '<span class="label">Rechercher</span><span class="kbd">⌘K</span></button>' +
      '</div>' +
      '<nav class="nav" aria-label="Sections">' +
        '<a class="nav-item primary-entry" href="#inbox" title="À traiter">' + ico('inbox') + '<span class="label">À traiter</span><span class="count strong" aria-label="5 éléments à traiter">5</span></a>' +
        '<div class="nav-group"><span class="nav-label">Travailler</span>' +
          item('chat', 'message-square', 'Discussion') + item('board', 'square-check-big', 'Tâches', '<span class="meta">6</span>') +
          item('library', 'folder', 'Fichiers') + item('people', 'users', 'Contacts') + '</div>' +
        '<div class="nav-group"><span class="nav-label">Automatiser</span>' +
          item('tasks', 'workflow', 'Automatisations') +
          item('jobs', 'activity', 'Travaux', '<span class="meta" aria-label="2 en cours">' + ico('loader-circle', 'spin') + '2</span>') +
          item('pilotage', 'gauge', 'Pilotage') + '</div>' +
        '<div class="nav-group"><span class="nav-label">Assistant</span>' +
          item('memory', 'brain', 'Mémoire') + item('privacy', 'shield', 'Confidentialité') +
          item('activity', 'chart-column', 'Utilisation') + item('settings', 'settings', 'Réglages') + '</div>' +
      '</nav>' +
      '<div class="side-sep"></div>' +
      '<button class="account" type="button" aria-haspopup="menu" aria-label="Compte de Frédéric Martin ; tout fonctionne">' +
        '<span class="avatar">FM<span class="presence" title="Tout fonctionne"></span></span>' +
        '<span class="account-text"><b>Frédéric Martin</b><small>Martin Conseil</small></span>' + ico('chevrons-up-down') +
      '</button>';
  }

  // ---------- Barre du bas (téléphone) : ces vues viennent de la feuille « Plus », qui s'allume ----------
  var bar = document.querySelector('[data-shell="tabbar"]');
  if (bar) {
    var more = ['tasks', 'jobs', 'pilotage', 'more'].indexOf(cur) >= 0;
    bar.innerHTML =
      '<a class="tabbar-item" href="#chat">' + ico('message-square') + 'Discussion</a>' +
      '<a class="tabbar-item" href="#board">' + ico('square-check-big') + 'Tâches</a>' +
      '<a class="tabbar-item" href="#inbox">' + ico('inbox') + '<span class="count strong" aria-label="5 éléments">5</span>À traiter</a>' +
      '<a class="tabbar-item" href="#library">' + ico('folder') + 'Fichiers</a>' +
      '<a class="tabbar-item" href="plus.html"' + (more ? ' aria-current="page"' : '') + '>' + ico('layout-grid') + 'Plus</a>';
  }

  // ---------- États : rempli (défaut), vide, chargement ----------
  var st = q.get('state');
  if (st === 'empty' || st === 'loading') {
    root.setAttribute('data-state', st);
    var app = document.querySelector('.app.inspector-always');
    if (app) app.classList.add('inspector-closed');
  }

  // ---------- Onglets de page : panneaux et éléments liés ----------
  function activate(name) {
    var tab = document.querySelector('[role="tab"][data-tab="' + name + '"]');
    if (!tab) return;
    tab.closest('[role="tablist"]').querySelectorAll('[role="tab"]').forEach(function (t) {
      var on = t === tab;
      t.setAttribute('aria-selected', on ? 'true' : 'false'); t.tabIndex = on ? 0 : -1;
    });
    document.querySelectorAll('[data-for-tab]').forEach(function (el) {
      el.classList.toggle('au-off', el.getAttribute('data-for-tab').split(' ').indexOf(name) < 0);
    });
    root.setAttribute('data-tab', name);
  }
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[role="tab"][data-tab]');
    if (t) { activate(t.getAttribute('data-tab')); return; }
    var card = e.target.closest('[data-agent]');
    var board = document.querySelector('.au-board');
    if (card && board && !e.target.closest('button')) {
      board.querySelectorAll('[data-agent]').forEach(function (c) { c.setAttribute('aria-current', c === card ? 'true' : 'false'); });
      board.classList.add('show-detail');
    }
    if (e.target.closest('[data-board-back]') && board) board.classList.remove('show-detail');
  });
  var first = document.querySelector('[role="tab"][data-tab][aria-selected="true"]');
  activate(q.get('tab') || (first && first.getAttribute('data-tab')) || '');
  if (q.get('agent') === 'open') { var b = document.querySelector('.au-board'); if (b) b.classList.add('show-detail'); }

  // ---------- Barre de démo : bascule d'état (ajoutée après celle du socle) ----------
  addEventListener('load', function () {
    var d = document.querySelector('.demo-bar'); if (!d) return;
    var seg = document.createElement('div');
    seg.className = 'seg'; seg.setAttribute('role', 'group'); seg.setAttribute('aria-label', 'État de la planche');
    [['', 'Rempli'], ['empty', 'Vide'], ['loading', 'Chargement']].forEach(function (s) {
      var b = document.createElement('button');
      b.type = 'button'; b.textContent = s[1]; b.setAttribute('aria-pressed', (st || '') === s[0] ? 'true' : 'false');
      b.addEventListener('click', function () {
        var p = new URLSearchParams(location.search);
        if (s[0]) p.set('state', s[0]); else p.delete('state');
        var tab = root.getAttribute('data-tab'); if (tab) p.set('tab', tab);
        location.search = p.toString();
      });
      seg.appendChild(b);
    });
    d.insertBefore(seg, d.firstChild);
  });
})();
