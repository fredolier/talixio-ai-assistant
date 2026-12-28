// The command palette, New, the icons of each page.

// ---- palette and New (D4) ----
// Redesign D4 (ux-architecture.md §3.4, socle « side-actions »): « + New » and « Search ⌘K » at the top of
// the sidebar (in More on a phone), the ⌘K / Ctrl+K palette (TalixioUI.command, ui.js) and the New menu. Both only navigate
// and do what the views' own buttons do (the board's « + New task », Files' « New note » — an empty note in /Notes, opened
// in the editor — and upload, People's « New contact », the space editor): nothing is sent or removed from here.
const PALETTE_VIEWS = [['home', 'Today', 'home day agents live numbers'], ['chat', 'Chat', 'conversation message'], ['inbox', 'To handle', 'inbox approvals agents questions waiting'], ['notifications', 'Notifications', 'inbox to handle'], ['board', 'Tasks', 'board kanban todo'],
  ['library', 'Files', 'library documents'], ['people', 'People', 'contacts'], ['mail', 'Mail', 'email inbox'], ['projects', 'Projects', 'missions agents objectives delegate'], ['tasks', 'Automations', 'routines schedules reminders'],
  ['jobs', 'Background work', 'background jobs missions'], ['agents', 'Agents', 'pilotage sessions machines repositories roles director board'], ['apps', 'Apps', 'applications'], ['memory', 'Memory', 'remember'], ['rules', "Agents' rights", 'rules autonomy permissions allow git push questions'],
  ['privacy', 'Privacy', 'confidentiality masking'], ['activity', 'Usage', 'activity costs budget'], ['account', 'My account', 'sign-in devices password passkeys language theme sign out'], ['settings', 'Settings', 'preferences configuration']];
/** Goes to a view (unless it is the one shown), then resolves once the router has run. */
const paletteGo = v => new Promise(r => {
  if ((location.hash.slice(1).split('/')[0] || 'chat') === v) return r();
  addEventListener('hashchange', () => setTimeout(r), { once: true });
  location.hash = '#' + v;
});
/** The create actions, the same in the New menu and in the palette. */
const NEW_ACTIONS = () => [
  { id: 'new:message', label: t('New message'), icon: 'message-square-plus', keywords: 'New message chat write', run: () => paletteGo('chat').then(() => $('#input').focus()) },
  { id: 'new:task', label: t('New task'), icon: 'square-check-big', keywords: 'New task todo card', run: () => paletteGo('board').then(() => $('#board-new').click()) },
  { id: 'new:note', label: t('New note'), icon: 'file-text', keywords: 'New note file document', run: () => paletteGo('library').then(() => newNote()) },
  { id: 'new:file', label: t('New file…'), icon: 'file', keywords: 'New file table csv text document draft assistant', run: () => paletteGo('library').then(() => newFileDialog()) },
  { id: 'new:upload', label: t('Upload files'), icon: 'upload', keywords: 'Upload files import', run: () => paletteGo('library').then(() => $('#lib-upload-input').click()) },
  { id: 'new:contact', label: t('New contact'), icon: 'user-plus', keywords: 'New contact person people', run: () => paletteGo('people').then(() => $('#people-new').click()) },
  { id: 'new:space', label: t('New space'), icon: 'layers', keywords: 'New space project', run: () => openSpaceEditor(null) },
];
let paletteUi = null;
const palette = () => paletteUi || (paletteUi = window.TalixioUI?.command({
  id: 'palette', label: t('Search everywhere'), placeholder: t('Search or jump to…'), empty: t('No results'), close: t('Close'),
  groups: () => [
    { label: t('Go to'), items: PALETTE_VIEWS.filter(([v]) => !tradeOff().includes(v)).map(([v, label, kw]) => ({ id: 'go:' + v, label: t(label), icon: icon(NAV_ICONS[v] || 'arrow-right'), keywords: `${label} ${v} ${kw}`, run: () => paletteGo(v) })) },
    { label: t('My agent team'), items: AB.team?.configured ? [{ id: 'team', label: t('My agent team'), icon: icon('bot'), keywords: 'fleet flotte équipe agents team version', run: () => { location.hash = '#agents/team'; } },
      { id: 'team:update', label: t('Update my agent team'), icon: icon('download'), keywords: 'update upgrade mise à jour mettre à jour flotte fleet équipe version', run: () => { location.hash = '#agents/team'; } }] : [] },
    { label: t('Create'), items: NEW_ACTIONS().filter(a => a.id !== 'new:contact' || !tradeOff().includes('people')).map(a => ({ ...a, icon: icon(a.icon) })) },
    { label: t('Conversations'), limit: 5, items: (state.spaces || []).filter(sp => !sp.archived && sp.slug).map(sp => ({ id: 'space:' + sp.slug, label: sp.id ? sp.name : (state.status?.name || sp.name),
      raw: true, icon: icon('message-square'), keywords: 'chat conversation space', run: () => { location.hash = '#chat/' + sp.slug; } })) },
    { label: t('Settings'), limit: 4, items: SET_SECTIONS.filter(([id]) => !simpleHides(id)).filter(([id]) => id !== 'assistants' || !state.status?.trade?.off.includes('assistants')).map(([id, title]) => ({ id: 'settings:' + id, label: t(title), hint: t('Settings'), icon: icon('settings'), keywords: `${title} ${id} settings`, run: () => { location.hash = '#settings/' + id; } })) },
  ],
}));
function paletteNext() {
  const mac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent), keys = mac ? '⌘K' : 'Ctrl K';
  const box = document.createElement('div'); box.className = 'side-actions';
  box.innerHTML = `<button id="new-btn" class="btn btn-primary new-btn" type="button" aria-haspopup="menu" aria-expanded="false" aria-controls="new-menu">${icon('plus')}<span class="label"></span></button>`
    + `<div id="new-menu" class="menu new-menu" role="menu" hidden></div>`
    + `<button id="search-trigger" class="search-trigger" type="button" aria-haspopup="dialog" aria-keyshortcuts="Meta+K Control+K">${icon('search')}<span class="label"></span><span class="kbd no-i18n" aria-hidden="true"></span></button>`;
  const nb = box.querySelector('#new-btn'), menu = box.querySelector('#new-menu'), st = box.querySelector('#search-trigger');
  nb.querySelector('.label').textContent = t('New'); nb.setAttribute('aria-label', t('New')); nb.dataset.name = t('New');
  menu.setAttribute('aria-label', t('New'));
  st.querySelector('.label').textContent = t('Search'); st.querySelector('.kbd').textContent = keys;
  st.setAttribute('aria-label', t('Search everywhere ({k})', { k: keys })); st.dataset.name = st.getAttribute('aria-label');
  $('.rail .rail-space-head').after(box);
  // the New menu: the create actions
  for (const a of NEW_ACTIONS()) {
    const b = Object.assign(document.createElement('button'), { type: 'button', className: 'menu-item', innerHTML: icon(a.icon) + '<span></span>' });
    b.setAttribute('role', 'menuitem'); b.dataset.id = a.id; b.lastChild.textContent = a.label;
    b.onclick = () => { closeNew(false); a.run(); };
    menu.append(b);
  }
  let from = null;
  const closeNew = (back = true) => {
    if (menu.hidden) return;
    menu.hidden = true; nb.setAttribute('aria-expanded', 'false');
    if (back && from?.isConnected && from.getClientRects().length) from.focus();
    from = null;
  };
  const openNew = opener => { from = opener; menu.hidden = false; nb.setAttribute('aria-expanded', 'true'); menu.querySelector('[role=menuitem]').focus(); };
  nb.onclick = e => { e.stopPropagation(); if (menu.hidden) openNew(nb); else closeNew(); };
  st.onclick = () => palette()?.open(st);
  document.addEventListener('click', e => { if (!menu.hidden && !e.target.closest?.('#new-menu, #new-btn, #more-new')) closeNew(false); });
  menu.addEventListener('keydown', e => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeNew(); } });
  menu.addEventListener('focusout', e => { if (e.relatedTarget && !menu.contains(e.relatedTarget)) closeNew(false); });
  // on a phone the sidebar is the bottom bar: Search and New are the first entries of More
  const more = $('#more-sheet');
  const item = (id, ic, label) => { const b = Object.assign(document.createElement('button'), { id, type: 'button', className: 'menu-item more-item only-mobile', innerHTML: icon(ic) + '<span></span>' }); b.lastChild.textContent = label; return b; };
  const ms = item('more-search', 'search', t('Search')), mn = item('more-new', 'plus', t('New'));
  more.prepend(ms, mn);
  ms.onclick = e => { e.stopPropagation(); closeMore(); palette()?.open($('#more-btn')); };
  mn.onclick = e => { e.stopPropagation(); closeMore(); openNew($('#more-btn')); };
  // ⌘K / Ctrl+K anywhere opens or closes the palette (not over another dialog)
  document.addEventListener('keydown', e => {
    if (!(e.metaKey || e.ctrlKey) || e.altKey || e.shiftKey || (e.key || '').toLowerCase() !== 'k' || e.isComposing) return;
    if (document.querySelector('dialog[open]:not(#palette)')) return;
    const p = palette(); if (!p) return;
    e.preventDefault(); closeNew(false); closeMore();
    p.toggle(document.activeElement);
  });
  applyRail($('#shell').classList.contains('collapsed')); // the two buttons' names as tooltips on the icon rail
}
// ---- end of palette and New (D4) ----
// ---- cleanup (C2) ----
/** C2: the shell's and the task editor's pictures come from the sprite, like every other icon; app.html draws none. */
function markupIcons() {
  $('#assistant-btn').insertAdjacentHTML('beforeend', icon('chevron-down'));
  $('#rail-toggle').insertAdjacentHTML('beforeend', icon('panel-left-close')); // turned round when the sidebar is folded (app.css)
  $('#rail-space-btn .rail-space-name').insertAdjacentHTML('afterend', icon('chevron-down', 'chev'));
  $('#account-btn .account-who').insertAdjacentHTML('afterend', icon('chevron-up', 'chev'));
  $('#logout').insertAdjacentHTML('afterbegin', icon('log-out'));
  $('#cd-close').insertAdjacentHTML('beforeend', icon('x'));
}
markupIcons();
// ---- end of cleanup (C2) ----
shellNext();
paletteNext();
/** D5 (docs/design/redesign/maquettes/socle/discussion.html): the chat's bar and composer take Lucide icons (app.html has
 * none of its own since 1.88.0). Send's icon is sendMode()'s. */
const CHAT_ICONS = { 'capture-btn': 'plus', 'chat-search-btn': 'search', attach: 'paperclip', mic: 'audio-lines' };
function chatNext() {
  for (const [id, name] of Object.entries(CHAT_ICONS)) { const b = document.getElementById(id); b.querySelector('svg')?.remove(); b.insertAdjacentHTML('afterbegin', icon(name)); }
  const d = $('#composer .dictate-btn'); d.textContent = ''; d.insertAdjacentHTML('afterbegin', icon('mic'));
  $('#privacy-badge').insertAdjacentHTML('afterbegin', BADGE_SVG); // C2: app.html has no drawing of its own here either
  $('#space-btn .space-text').insertAdjacentHTML('afterend', icon('chevron-down', 'chev'));
  sendMode(state.sending);
}
chatNext();

/** Files (D8): the library toolbar and the reader take the sprite icons; ids, labels and handlers stay. */
function libNext() {
  const swap = (sel, name) => document.querySelectorAll(sel).forEach(b => { const old = b.querySelector(':scope > svg'); if (old) old.outerHTML = icon(name); else b.insertAdjacentHTML('afterbegin', icon(name)); });
  for (const [sel, name] of [['#lib-tree-btn', 'panel-left'], ['#lib-back', 'chevron-left'], ['#lib-up', 'chevron-up'], ['#lib-search-toggle', 'search'],
    ['#lib-search .lib-search-go', 'search'], ['.lib-views [data-view=details]', 'list'], ['.lib-views [data-view=list]', 'menu'], ['.lib-views [data-view=tiles]', 'layout-grid'],
    ['#lib-prev-btn', 'panel-right'], ['#lib-changes', 'history'], ['#lib-view-btn', 'sliders-horizontal'], ['#lib-folder-menu', 'ellipsis-vertical'], ['#comm-more', 'ellipsis-vertical'], ['#viewer-close', 'x'], ['#viewer-fs', 'maximize'], ['#viewer-assist-btn', 'sparkles'],
    ['#viewer-ask', 'message-square'], ['#viewer-download', 'download'], ['#viewer-share', 'link'], ['#viewer-refs-btn', 'list-checks']]) swap(sel, name);
  for (const sel of ['#lib-add', '#lib-sel-clear']) { // a text glyph (＋, ✕) becomes the icon; the label span stays
    const b = $(sel), glyph = [...b.childNodes].find(n => n.nodeType === 3 && /[＋✕]/.test(n.data));
    if (glyph) glyph.replaceWith(document.createRange().createContextualFragment(icon(sel === '#lib-add' ? 'plus' : 'x')));
  }
}
libNext();
peopleNext(); mailNext(); // D12: People and Mail as a list and a detail

/** Sign-in (D13): the « T. » mark of the sprite in place of the old drawn one. */
function loginNext() { $('#login .mark').innerHTML = '<svg class="logo" aria-hidden="true"><use href="#logo-mark"/></svg>'; }
// 1.101.0: the menu's mark is the logo too (app.html names no sprite icon); an assistant of a fleet shows its badge instead
if (!$('#brand-mark').classList.contains('avatar')) $('#brand-mark').innerHTML = '<svg class="logo" aria-hidden="true"><use href="#logo-mark"/></svg>';
loginNext();
appsNext();
