/* Talixio — maquette Tâches — bascules de planche et rendu des vues Semaine et Mois depuis des données de démo.
 * Hors design : à ne pas reprendre tel quel dans l'appli (qui a déjà ses chargeurs renderWeek / renderCalendar).
 * Paramètres : ?mode=today|board|list|week|month · ?state=empty|loading · ?inspector=open|closed (demo.js).
 * Aucune requête, aucun script en ligne. Chargé AVANT demo.js. */
(function () {
  var q = new URLSearchParams(location.search);
  var MODES = ['today', 'board', 'list', 'week', 'month'];
  var root = document.getElementById('tk'), app = document.getElementById('app');
  var mode = MODES.indexOf(q.get('mode')) >= 0 ? q.get('mode') : 'today';
  var state = q.get('state');

  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function icon(name, cls) {
    var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    s.setAttribute('class', 'i ' + (cls || 'i-sm')); s.setAttribute('aria-hidden', 'true');
    var u = document.createElementNS('http://www.w3.org/2000/svg', 'use'); u.setAttribute('href', '#i-' + name); s.appendChild(u);
    return s;
  }

  /* ---------- Vue courante ---------- */
  function setMode(m) {
    mode = m;
    root.setAttribute('data-mode', m);
    root.setAttribute('data-state', state || '');
    document.querySelectorAll('[data-panel]').forEach(function (p) {
      var k = p.getAttribute('data-panel');
      p.hidden = state ? k !== state : k !== m;
    });
    document.querySelectorAll('.tk-only').forEach(function (n) { n.hidden = !!state || n.getAttribute('data-for') !== m; });
    document.querySelectorAll('[data-mode-tab]').forEach(function (t) {
      var on = t.getAttribute('data-mode-tab') === m;
      t.setAttribute('aria-selected', on ? 'true' : 'false'); t.tabIndex = on ? 0 : -1;
    });
    if (history.replaceState) { var u = new URLSearchParams(location.search); u.set('mode', m); try { history.replaceState(null, '', '?' + u.toString()); } catch (e) {} }
  }
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-mode-tab]');
    if (t) { setMode(t.getAttribute('data-mode-tab')); return; }
    // Tableau sur téléphone : une colonne à la fois, choisie dans la rangée d'en-têtes
    var h = e.target.closest('.tk-colhead');
    if (h) {
      document.querySelectorAll('.tk-colhead').forEach(function (x) { x.setAttribute('aria-pressed', x === h ? 'true' : 'false'); });
      h.closest('.tk-board').setAttribute('data-show', h.getAttribute('data-status'));
      return;
    }
    // Rangée d'espace : replier / déplier
    var lh = e.target.closest('.tk-lane-head');
    if (lh) { var lane = lh.closest('.tk-lane'), f = lane.classList.toggle('is-folded'); lh.setAttribute('aria-expanded', f ? 'false' : 'true'); return; }
    // Ouvrir une tâche : la fiche s'affiche dans l'inspecteur (toujours CLI-14 dans la maquette)
    var o = e.target.closest('[data-open]');
    if (o && !e.target.closest('button, input, label, a')) {
      document.querySelectorAll('.is-selected[data-open], [data-open].is-current').forEach(function (x) { x.classList.remove('is-selected', 'is-current'); x.removeAttribute('aria-current'); });
      o.classList.add(o.tagName === 'TR' ? 'is-current' : 'is-selected'); o.setAttribute('aria-current', 'true');
      app.classList.add('inspector-open'); app.classList.remove('inspector-closed');
      document.querySelectorAll('[data-inspector-toggle]').forEach(function (b) { b.setAttribute('aria-pressed', 'true'); });
    }
  });
  // Liste : le nombre de lignes cochées alimente la barre d'actions
  document.addEventListener('change', function (e) {
    if (!e.target.closest('.tk-table')) return;
    var boxes = document.querySelectorAll('.tk-table tbody input[type=checkbox]'), n = 0;
    boxes.forEach(function (b) { b.closest('tr').setAttribute('aria-selected', b.checked ? 'true' : 'false'); if (b.checked) n++; });
    document.getElementById('tk-bulk-n').textContent = n + (n > 1 ? ' sélectionnées' : ' sélectionnée');
    document.querySelector('.tk-bulk').hidden = !n;
  });

  /* ---------- Données de démo : semaine du 7 au 13 décembre 2026 (aujourd'hui = jeudi 10, 11:20) ---------- */
  var WEEK = [['lun.', 7], ['mar.', 8], ['mer.', 9], ['jeu.', 10], ['ven.', 11], ['sam.', 12], ['dim.', 13]];
  var TODAY = 3, FROM = 8, TO = 19; // grille de 08:00 à 19:00, une rangée = 15 min
  var BLOCKS = [
    { d: 0, s: '09:00', e: '09:30', t: "Point d'équipe", ev: 1 },
    { d: 0, s: '14:00', e: '16:00', t: "ATL-5 Maquettes de l'écran d'accueil", sp: 5 },
    { d: 1, s: '10:00', e: '12:00', t: 'CLI-9 Facture Boulangerie Roux', sp: 1, done: 1 },
    { d: 1, s: '15:00', e: '16:00', t: 'Appel Garage Lemoine', ev: 1 },
    { d: 2, s: '09:30', e: '11:00', t: 'ATL-3 Cahier des charges v2', sp: 5 },
    { d: 2, s: '14:00', e: '15:00', t: 'CLI-14 Devis révisé Verdier', sp: 1 },
    { d: 3, s: '09:00', e: '09:30', t: "Point d'équipe", ev: 1 },
    { d: 3, s: '10:00', e: '11:00', t: 'ATL-8 Revue du budget', sp: 5, done: 1 },
    { d: 3, s: '12:30', e: '13:30', t: 'Déjeuner avec Paul Ferrand', ev: 1 },
    { d: 3, s: '14:00', e: '14:45', t: 'CLI-16 Point Verdier', sp: 1 },
    { d: 3, s: '16:00', e: '17:30', t: 'CLI-14 Devis révisé Verdier', sp: 1, sel: 1 },
    { d: 4, s: '09:00', e: '10:00', t: "CLI-15 Ordre du jour Verdier", sp: 1 },
    { d: 4, s: '11:00', e: '12:00', t: 'GEN-21 Déclarer la TVA', sp: 4 },
    { d: 4, s: '14:00', e: '17:00', t: "ATL-5 Maquettes de l'écran d'accueil", sp: 5 }
  ];
  var BOOKED = ['2 h 30', '3 h', '2 h 30', '3 h 15', '5 h', '', ''];
  var DUE = { 1: [['CLI-11', 'late']], 2: [['GEN-19', 'late']] };
  var TRAY = [
    { c: 'CLI-11', t: 'Relancer Atelier Ferrand sur le devis', sp: 1, due: 'mar. 8', late: 1, h: '30 min', p: 'P2' },
    { c: 'GEN-19', t: "Renouveler l'assurance RC Pro", sp: 4, due: 'mer. 9', late: 1, h: '1 h' },
    { c: 'ATL-3', t: 'Valider le cahier des charges v2', sp: 5, due: 'auj.', h: '1 h', p: 'P1' }
  ];
  var NODATE = [
    { c: 'ATL-9', t: 'Rédiger la note de cadrage', sp: 5, h: '2 h' },
    { c: 'GEN-22', t: 'Trier les reçus de déplacement', sp: 4, h: '30 min' }
  ];
  var row = function (hhmm) { var p = hhmm.split(':'); return (+p[0] - FROM) * 4 + Math.round(+p[1] / 15) + 1; };

  function trayItem(it) {
    var li = el('li', 'tk-tray-item tk-sp' + it.sp); li.tabIndex = 0; li.draggable = true;
    var meta = el('span', 'tk-meta');
    meta.appendChild(el('span', 'tk-code', it.c));
    if (it.due) meta.appendChild(el('span', it.late ? 'tk-late' : '', it.due));
    meta.appendChild(el('span', '', it.h));
    if (it.p) meta.appendChild(el('span', 'badge ' + (it.p === 'P1' ? 'badge-danger' : 'badge-warning'), it.p));
    var grip = icon('grip-vertical', 'i-sm tk-grip'); li.appendChild(grip);
    var txt = el('span', 'tk-tray-text'); txt.appendChild(el('span', 'tk-tray-title', it.t)); txt.appendChild(meta); li.appendChild(txt);
    var b = el('button', 'btn btn-quiet btn-icon small'); b.type = 'button'; b.setAttribute('aria-label', 'Réserver un créneau pour ' + it.c); b.appendChild(icon('clock')); li.appendChild(b);
    return li;
  }
  function renderWeek() {
    var tray = document.getElementById('tk-tray'), nd = document.getElementById('tk-tray-nodate');
    TRAY.forEach(function (it) { tray.appendChild(trayItem(it)); });
    NODATE.forEach(function (it) { nd.appendChild(trayItem(it)); });
    var strip = document.getElementById('tk-strip');
    WEEK.forEach(function (w, i) {
      var b = el('button', i === TODAY ? 'is-on is-today' : ''); b.type = 'button'; b.setAttribute('aria-pressed', i === TODAY ? 'true' : 'false');
      b.setAttribute('aria-label', w[0] + ' ' + w[1] + ' décembre' + (BOOKED[i] ? ', ' + BOOKED[i] + ' réservées' : ''));
      b.appendChild(el('small', '', w[0].charAt(0).toUpperCase())); b.appendChild(el('b', '', String(w[1])));
      b.appendChild(el('span', 'tk-strip-dot' + (BOOKED[i] ? '' : ' is-off')));
      strip.appendChild(b);
    });
    var wk = document.getElementById('tk-wk');
    var head = el('div', 'tk-wk-grid tk-wk-head');
    head.appendChild(el('div', 'tk-wk-corner'));
    WEEK.forEach(function (w, i) {
      var h = el('div', 'tk-wk-dh' + (i === TODAY ? ' is-today is-focus' : '') + (i > 4 ? ' is-weekend' : ''));
      var dn = el('div', 'tk-wk-dn'); dn.appendChild(el('span', '', w[0])); dn.appendChild(el('b', '', String(w[1])));
      if (BOOKED[i]) dn.appendChild(el('small', '', BOOKED[i]));
      h.appendChild(dn);
      (DUE[i] || []).forEach(function (d) { var c = el('button', 'tk-wk-due' + (d[1] === 'late' ? ' is-late' : '')); c.type = 'button'; c.appendChild(icon('calendar')); c.title = 'Échéance ' + d[0] + (d[1] === 'late' ? ' (en retard)' : ''); c.setAttribute('aria-label', c.title); c.appendChild(document.createTextNode(d[0])); h.appendChild(c); });
      head.appendChild(h);
    });
    wk.appendChild(head);
    var sc = el('div', 'tk-wk-scroll'), body = el('div', 'tk-wk-grid tk-wk-body');
    var hours = el('div', 'tk-wk-hours');
    for (var hr = FROM; hr < TO; hr++) { var s = el('span', '', (hr < 10 ? '0' : '') + hr + ':00'); s.style.gridRow = ((hr - FROM) * 4 + 1) + ' / span 4'; hours.appendChild(s); }
    body.appendChild(hours);
    WEEK.forEach(function (w, i) {
      var col = el('div', 'tk-wk-col' + (i === TODAY ? ' is-today is-focus' : '') + (i > 4 ? ' is-weekend' : ''));
      BLOCKS.filter(function (b) { return b.d === i; }).forEach(function (b) {
        var n = el('div', 'tk-blk' + (b.ev ? ' is-event' : ' tk-sp' + b.sp) + (b.done ? ' is-done' : '') + (b.sel ? ' is-selected' : ''));
        var span = row(b.e) - row(b.s);
        if (span <= 2) n.classList.add('is-short');
        n.style.gridRow = row(b.s) + ' / ' + row(b.e);
        n.appendChild(el('b', '', b.t)); n.appendChild(el('small', '', b.s + '–' + b.e + (b.ev ? ' · agenda' : '')));
        if (!b.ev) { n.tabIndex = 0; n.setAttribute('data-open', ''); }
        col.appendChild(n);
      });
      if (i === TODAY) { var now = el('div', 'tk-now'); now.style.gridRow = row('11:15') + ' / span 1'; now.setAttribute('aria-label', 'Maintenant, 11:20'); col.appendChild(now); }
      body.appendChild(col);
    });
    sc.appendChild(body); wk.appendChild(sc);
  }

  /* ---------- Données de démo : décembre 2026 (grille du lundi 30 novembre au dimanche 3 janvier) ---------- */
  var M = {
    3: [{ t: "ATL-2 Choisir l'hébergeur", sp: 5, done: 1 }],
    7: [{ h: '09:00', t: "Point d'équipe", ev: 1 }, { h: '14:00', t: 'ATL-5 Maquettes', sp: 5 }],
    8: [{ t: 'CLI-11 Relancer Atelier Ferrand', sp: 1, late: 1 }, { h: '10:00', t: 'CLI-9 Facture Roux', sp: 1, done: 1 }, { h: '15:00', t: 'Appel Garage Lemoine', ev: 1 }],
    9: [{ t: 'GEN-19 Assurance RC Pro', sp: 4, late: 1 }, { h: '09:30', t: 'ATL-3 Cahier des charges', sp: 5 }, { h: '14:00', t: 'CLI-14 Devis Verdier', sp: 1 }],
    10: [{ h: '09:00', t: "Point d'équipe", ev: 1 }, { h: '10:00', t: 'ATL-8 Revue du budget', sp: 5, done: 1 }, { h: '14:00', t: 'CLI-16 Point Verdier', sp: 1 }, { h: '16:00', t: 'CLI-14 Devis Verdier', sp: 1 }, { t: 'ATL-3 Cahier des charges', sp: 5 }],
    11: [{ h: '09:00', t: 'CLI-15 Ordre du jour', sp: 1 }, { h: '11:00', t: 'GEN-21 TVA de novembre', sp: 4 }, { h: '14:00', t: 'ATL-5 Maquettes', sp: 5 }],
    14: [{ t: 'ATL-7 Ateliers utilisateurs', sp: 5 }, { t: 'CLI-12 Contrat Lemoine', sp: 1 }, { t: 'GEN-23 Train pour Lyon', sp: 4 }],
    16: [{ t: "ATL-5 Maquettes de l'accueil", sp: 5 }],
    17: [{ h: '10:00', t: 'Comité Atlas', ev: 1 }],
    18: [{ h: '08:12', t: 'Train Paris → Lyon', ev: 1 }],
    22: [{ t: 'CLI-18 Bilan annuel clients', sp: 1 }],
    24: [{ t: 'Fermeture du cabinet', ev: 1 }], 25: [{ t: 'Fermeture du cabinet', ev: 1 }],
    31: [{ t: "GEN-26 Clôture de l'exercice", sp: 4 }]
  };
  var DOW = ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'], DOWL = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
  function chip(it) {
    var c = el('button', 'tk-mchip' + (it.ev ? ' is-event' : ' tk-sp' + it.sp) + (it.done ? ' is-done' : '') + (it.late ? ' is-late' : ''));
    c.type = 'button';
    if (it.h) c.appendChild(el('span', 'tk-mtime', it.h));
    c.appendChild(el('span', 'tk-mtext', it.t));
    if (!it.ev) c.setAttribute('data-open', '');
    if (it.t.indexOf('CLI-14') === 0 && it.h === '16:00') c.classList.add('is-selected');
    return c;
  }
  function renderMonth() {
    var g = document.getElementById('tk-mgrid');
    var hr = el('div', 'tk-mrow tk-mdow'); hr.setAttribute('role', 'row');
    DOW.forEach(function (d) { var h = el('div', '', d); h.setAttribute('role', 'columnheader'); hr.appendChild(h); });
    g.appendChild(hr);
    var dates = [30];
    for (var i = 1; i <= 31; i++) dates.push(i);
    for (var j = 1; j <= 3; j++) dates.push(100 + j);
    for (var w = 0; w < 5; w++) {
      var r = el('div', 'tk-mrow'); r.setAttribute('role', 'row');
      for (var k = 0; k < 7; k++) {
        var n = dates[w * 7 + k], other = n === 30 && w === 0 || n > 100, num = n > 100 ? n - 100 : n;
        var cell = el('div', 'tk-mday' + (other ? ' is-other' : '') + (!other && num === 10 ? ' is-today' : '') + (k > 4 ? ' is-weekend' : ''));
        cell.setAttribute('role', 'gridcell');
        var lab = el('span', 'tk-mnum', num === 1 && !other ? '1 déc.' : (n > 100 && num === 1 ? '1 janv.' : String(num)));
        cell.appendChild(lab);
        var items = other ? [] : (M[num] || []);
        items.slice(0, 3).forEach(function (it) { cell.appendChild(chip(it)); });
        if (items.length > 3) { var more = el('button', 'tk-mmore', '+' + (items.length - 3) + ' de plus'); more.type = 'button'; cell.appendChild(more); }
        r.appendChild(cell);
      }
      g.appendChild(r);
    }
    // Téléphone : agenda par jour, en retard d'abord, puis à partir d'aujourd'hui
    var L = document.getElementById('tk-mlist');
    var late = el('section', 'tk-mlday is-late');
    late.appendChild(el('h3', '', 'En retard'));
    late.appendChild(chip(M[8][0])); late.appendChild(chip(M[9][0]));
    L.appendChild(late);
    [10, 11, 14, 16, 17, 18, 22].forEach(function (d) {
      var s = el('section', 'tk-mlday' + (d === 10 ? ' is-today' : ''));
      var wd = DOWL[(d + 0) % 7 === 0 ? 0 : ((d - 7) % 7 + 7) % 7];
      s.appendChild(el('h3', '', (d === 10 ? "Aujourd'hui · " : '') + wd + ' ' + d + ' décembre'));
      M[d].filter(function (it) { return !it.late; }).forEach(function (it) { s.appendChild(chip(it)); });
      L.appendChild(s);
    });
  }

  renderWeek();
  renderMonth();
  setMode(mode);

  // Inspecteur : sans ?inspector, la fiche est ouverte sur bureau pour Aujourd'hui et Liste (la sélection est visible)
  if (!q.has('inspector') && !state && innerWidth >= 1280 && (mode === 'today' || mode === 'list')) app.classList.add('inspector-open');
  if (state) document.querySelectorAll('.is-selected, .is-current').forEach(function (x) { x.classList.remove('is-selected', 'is-current'); });
})();
