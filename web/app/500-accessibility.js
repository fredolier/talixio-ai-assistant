// Pilotage's heading, the accessibility pass, one heading per page.

/** Pilotage (D10): the tabs in the mockup's order (what asks for an action first; the work sites keep
 *  the app's « Missions », audit 8.5's vocabulary, for the mockup's « Chantiers ») and a short « Knowledge » on a phone, the agents' settings (Autonomy, Notify me, Permissions, What I
 *  know) in one menu behind a sliders button, icons on the toolbar. The same elements move: ids, handlers and loaders stay. */
function pilotNext() {
  const view = $('#view-pilotage'), nav = view?.querySelector('.pilot-tabs'); if (!nav) return;
  for (const k of ['agents', 'chantiers', 'roles', 'kb']) nav.append(nav.querySelector(`.ptab[data-ptab=${k}]`));
  const kb = nav.querySelector('.ptab[data-ptab=kb] > span:first-child');
  kb.classList.add('ptab-long'); kb.insertAdjacentHTML('afterend', `<span class="ptab-short">${esc(t('Knowledge'))}</span>`);
  // the toolbar: New session, Objectives and Connect a machine stay; the four settings go in the menu
  const tools = $('#ab .ab-tools');
  $('#ab-new-btn').insertAdjacentHTML('afterbegin', icon('plus'));
  $('#ab-connect').insertAdjacentHTML('afterbegin', icon('monitor'));
  const label = t('Pilot settings: autonomy, notifications, permissions, what I know');
  tools.insertAdjacentHTML('beforeend', `<div class="ab-set"><button type="button" id="ab-set-btn" class="btn btn-quiet small ab-set-btn" aria-haspopup="true" aria-expanded="false" aria-controls="ab-set-menu" aria-label="${esc(label)}" title="${esc(label)}">${icon('sliders-horizontal')}</button>
    <div id="ab-set-menu" class="menu ab-set-menu" hidden></div></div>`);
  const btn = $('#ab-set-btn'), menu = $('#ab-set-menu');
  for (const [sel, name] of [['#ab-auto-btn', 'gauge'], ['#ab-know-btn', 'brain']]) { const b = $(sel); b.classList.add('menu-item'); b.insertAdjacentHTML('afterbegin', icon(name)); menu.append(b); }
  const [notify, perms] = tools.querySelectorAll(':scope > label.ab-notify');
  notify.insertAdjacentHTML('afterbegin', icon('bell')); perms.insertAdjacentHTML('afterbegin', icon('shield-check'));
  menu.append(notify, perms);
  const show = open => { menu.hidden = !open; btn.setAttribute('aria-expanded', String(open)); };
  btn.onclick = () => { show(menu.hidden); if (!menu.hidden) menu.querySelector('button, select')?.focus(); };
  // Autonomy and What I know open their pane: the menu shuts behind them
  for (const sel of ['#ab-auto-btn', '#ab-know-btn']) $(sel).addEventListener('click', () => show(false));
  menu.addEventListener('keydown', e => { if (e.key === 'Escape') { e.stopPropagation(); show(false); btn.focus(); } });
  btn.addEventListener('keydown', e => { if (e.key === 'Escape' && !menu.hidden) { e.stopPropagation(); show(false); } });
  document.addEventListener('click', e => { if (!menu.hidden && !e.target.closest('.ab-set')) show(false); });
}
pilotNext();

// ---- accessibility pass (D14) ----
/** Accessibility pass (D14). A skip link before the sidebar; the main landmark named after the page and
 *  aria-current on the entry that shows it, kept by route(); on a phone, More lights up when the page lives in it; the reader
 *  takes the focus when it opens, keeps Tab inside it and gives the focus back when it shuts; the one unnamed field gets its
 *  name, and the sign-in its focus. Ids, classes and handlers stay: this only adds attributes and listens. */
function a11yNext() {
  const shell = $('#shell'), main = shell?.querySelector('main'); if (!main) return;
  main.tabIndex = -1;
  shell.insertAdjacentHTML('afterbegin', `<a class="skip-link" href="#">${esc(t('Skip to content'))}</a>`);
  shell.querySelector('.skip-link').addEventListener('click', e => { e.preventDefault(); main.focus(); });
  const phone = matchMedia('(max-width:760px)');
  const mark = () => {
    for (const a of document.querySelectorAll('.rail a')) { if (a.classList.contains('active')) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); }
    const view = main.querySelector(':scope > .view:not([hidden])'), v = view?.id.replace(/^view-/, '');
    const entry = document.querySelector(`.rail .nav a[data-view="${v}"]`) || document.querySelector(`.rail a[data-view="${v}"]`);
    const sub = view?.querySelector('.subtabs a.active');
    const name = (v === 'jobs' && sub ? sub : entry?.querySelector(':scope > span:not(.rail-badge)') || entry || view?.querySelector('h1, h2'))?.textContent.trim() || '';
    if (name) main.setAttribute('aria-label', name); else main.removeAttribute('aria-label');
    // on a phone the bar holds a few entries: the others live in More, which then shows where you are
    const more = $('#more-btn'), seen = [...document.querySelectorAll('.rail a.active')].some(a => a.getClientRects().length && !a.closest('#more-sheet'));
    more.classList.toggle('active', ['tasks', 'jobs', 'activity'].includes(v) || (phone.matches && !seen));
  };
  const routed = route;
  route = function () { const r = routed.apply(this, arguments); mark(); return r; };
  phone.addEventListener('change', mark);
  // the reader: an aside over the page, not a dialog, so the focus is moved and kept by hand
  const viewer = $('#viewer'); let from = null;
  viewer.tabIndex = -1;
  new MutationObserver(() => {
    const a = document.activeElement;
    if (!viewer.hidden) {
      if (viewer.contains(a)) return;
      from = a && a !== document.body ? { el: a, id: a.closest('[data-id]')?.dataset.id } : null;
      viewer.focus();
    } else if (from && (!a || a === document.body || viewer.contains(a))) {
      const el = from.el.isConnected ? from.el : from.id && document.querySelector(`#view-library .lib-row[data-id="${CSS.escape(from.id)}"]`);
      from = null; el?.focus();
    }
  }).observe(viewer, { attributes: true, attributeFilter: ['hidden'] });
  viewer.addEventListener('keydown', e => {
    if (e.key !== 'Tab') return;
    const stops = [...viewer.querySelectorAll('a[href], button, input, select, textarea, summary, iframe, audio[controls], video[controls], [tabindex]:not([tabindex="-1"]), [contenteditable]:not([contenteditable=false])')]
      .filter(x => !x.disabled && x.tabIndex >= 0 && x.checkVisibility({ visibilityProperty: true }) && !x.closest('[hidden], [inert]'));
    if (!stops.length) { e.preventDefault(); return; }
    const n = stops.length, at = document.activeElement, i = stops.indexOf(at);
    if (at === viewer || i >= 0) { e.preventDefault(); stops[at === viewer ? (e.shiftKey ? n - 1 : 0) : (i + (e.shiftKey ? n - 1 : 1)) % n].focus(); }
    // a stop the list does not know (a document's own): if Tab still left the reader, it comes back round
    else setTimeout(() => { if (!viewer.hidden && !viewer.contains(document.activeElement)) stops[e.shiftKey ? n - 1 : 0].focus(); });
  });
  // the sign-in shows after the script: its autofocus has gone by, so its field takes the focus here
  const login = showLogin;
  showLogin = function () { const r = login.apply(this, arguments); const f = [...document.querySelectorAll('#login input:not([type=hidden])')].find(x => x.getClientRects().length); if (f && !$('#login').contains(document.activeElement)) f.focus(); return r; };
  // Privacy's never-mask list: its summary is not its label, so the field is named once the table has drawn it
  const pii = loadPii;
  loadPii = async function () { try { return await pii.apply(this, arguments); } finally { $('#pii-never')?.setAttribute('aria-label', t('Never mask')); } };
}
a11yNext();
// ---- end of accessibility pass (D14) ----
// ---- cleanup (C2): the reader's backdrop, the page's heading ----
/** C2: the reader's darkened backdrop is a shadow, which no click can land on: a clear layer under the box takes the click,
 *  shuts the reader as Escape does (the a11y pass gives the focus back) and keeps it from the page behind. */
function readerScrim() {
  const viewer = $('#viewer'), scrim = document.createElement('div');
  scrim.className = 'viewer-scrim'; scrim.hidden = true;
  viewer.before(scrim);
  new MutationObserver(() => { scrim.hidden = viewer.hidden; }).observe(viewer, { attributes: true, attributeFilter: ['hidden'] });
  for (const type of ['pointerdown', 'mousedown', 'click']) scrim.addEventListener(type, e => { e.preventDefault(); e.stopPropagation(); if (type === 'click') closeViewer(); });
}
readerScrim();
/** C2: each page has one heading of level 1, out of sight (the pages' titles keep their h2 and their look): it reads the
 *  name the a11y pass gives main, and follows it. */
function pageHeading() {
  const main = $('#shell main'), h = document.createElement('h1');
  h.className = 'sr-only page-h1'; main.prepend(h);
  const name = () => { h.textContent = main.getAttribute('aria-label') || ''; };
  new MutationObserver(name).observe(main, { attributes: true, attributeFilter: ['aria-label'] }); name();
}
pageHeading();
// ---- end of cleanup (C2): the reader's backdrop, the page's heading ----
