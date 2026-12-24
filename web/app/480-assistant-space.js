// The Assistant space: settings, memory, privacy, activity under one menu.

// ---- the Assistant space (D9) ----
// Redesign D9 (docs/design/redesign/maquettes/pages/assistant, ux-architecture.md §3.2-3.3): Settings,
// Memory, Privacy and Usage share one sub-navigation of two levels, the four pages then the current page's sections. The
// routes, views, ids and loaders stay: the sections only change page in the navigation. Library and memory (« Search and
// documents ») and Learning show under Memory, Security (« Sign-in and permissions ») under Privacy and the budget's limits
// under Usage, each still opening its own Settings section. Privacy and Usage keep their sections one under the other, the
// navigation scrolling to them. Settings › Essentials › Appearance gains the technical details.
const ASST = [
  { id: 'settings', title: 'Settings', items: [['essentials', 'Essentials', 'star'], ['model', 'Model', 'bot'], ['channels', 'Channels', 'bell'], ['accounts', 'Connected accounts', 'plug'],
    ['assistants', 'Other assistants', 'users'], ['system', 'System', 'monitor']].map(([id, title, ic]) => ({ id, title, icon: ic, view: 'settings', sec: id, href: '#settings/' + id })) },
  { id: 'memory', title: 'Memory', items: [...[['mind', 'Character and values', 'sparkles'], ['skills', 'Skills', 'list-checks'], ['scripts', 'Scripts', 'command'],
    ['digest', 'Conversation digest', 'list'], ['files', 'Memory files', 'file-text']].map(([id, title, ic]) => ({ id, title, icon: ic, view: 'memory', sec: id, href: '#memory/' + id })),
    { id: 'library', title: 'Search and documents', icon: 'search', view: 'settings', sec: 'library', href: '#settings/library' },
    { id: 'learning', title: 'Learning', icon: 'book-open', view: 'settings', sec: 'learning', href: '#settings/learning' }] },
  { id: 'privacy', title: 'Privacy', items: [['level', 'Level', 'gauge'], ['spaces', 'Spaces', 'layers'], ['masked', 'Masked data', 'eye-off'], ['flows', 'Where your data goes', 'globe'],
    ['security', 'Security', 'shield-check']].map(([id, title, ic]) => ({ id, title, icon: ic, view: 'privacy', sec: id, href: '#privacy/' + id }))
    .concat({ id: 'signin', title: 'Sign-in and permissions', icon: 'key-round', view: 'settings', sec: 'security', href: '#settings/security' },
      { id: 'journal', title: 'Journal', icon: 'history', view: 'privacy', sec: 'journal', href: '#privacy/journal' }) },
  { id: 'activity', title: 'Usage', items: [['spending', 'Spending', 'chart-column'], ['usage', 'Usage', 'activity'], ['problems', 'Model problems', 'triangle-alert'],
    ['tools', 'Tool calls', 'list']].map(([id, title, ic]) => ({ id, title, icon: ic, view: 'activity', sec: id, href: '#activity/' + id }))
    .concat({ id: 'budget', title: 'Budget limits', icon: 'sliders-horizontal', view: 'settings', sec: 'model', href: '#settings/budget' }) },
];
const ASST_NAV = { settings: '#set-nav', memory: '#mem-nav', privacy: '#pv-nav', activity: '#act-nav' };
state.asst = { sec: {}, info: { privacy: {}, activity: {} } };
const asstItems = () => ASST.flatMap(p => p.items.map(e => ({ ...e, page: p.id })));
/** The view shown (one of the four, or null), its page in the navigation and its current entry. */
function asstWhere() {
  const v = Object.keys(ASST_NAV).find(x => !$('#view-' + x).hidden); if (!v) return null;
  const sec = v === 'settings' ? state.setSection : v === 'memory' ? state.memSection : state.asst.sec[v] || ASST.find(p => p.id === v).items[0].sec;
  const e = asstItems().find(x => x.view === v && x.sec === sec && x.id !== 'budget');
  return { v, page: e ? e.page : v, id: e ? e.id : null, title: e ? e.title : '' };
}
/** An entry's word on its state, [dot class, text], from what the pages already know. */
function asstNote(e) {
  if (e.view === 'settings' && e.id !== 'budget') return setNotes()[e.sec] || null;
  if (e.view === 'memory') return memNotes()[e.sec] || null;
  const p = state.asst.info.privacy, a = state.asst.info.activity, pts = n => ['w', t('{n} points to review', { n })];
  return ({
    level: p.level ? ['', t(p.level)] : null, flows: p.issues ? pts(p.issues) : null, security: p.security ? pts(p.security) : null,
    journal: p.today ? ['', t(p.today === 1 ? '1 request' : '{n} requests', { n: p.today })] : null,
    spending: a.month ? ['', a.month] : null, problems: a.incidents ? pts(a.incidents) : null,
  })[e.id] || null;
}
/** Draws the sub-navigation of the view shown: the four pages, the current one open on its sections. */
function asstNav() {
  const w = asstWhere(); if (!w) return;
  const nav = $(ASST_NAV[w.v]); if (!nav) return;
  nav.innerHTML = ASST.map(p => {
    const cur = p.id === w.page;
    return `<a class="an-page${cur ? ' on' : ''}" href="#${p.id}" data-page="${p.id}"${cur ? ' aria-current="true"' : ''}>${icon(NAV_ICONS[p.id])}<span>${esc(t(p.title))}</span>${icon(cur ? 'chevron-down' : 'chevron-right', 'an-chev')}</a>`
      + (!cur ? '' : `<div class="an-secs">${p.items.filter(e => (e.id === w.id || !simpleHides(e.id)) && (e.id !== 'scripts' || !state.memInfo.scriptsOff) && (e.id !== 'assistants' || e.id === w.id || !state.status?.trade?.off.includes('assistants'))).map(e => {
        const on = e.id === w.id, n = asstNote(e);
        return `<a class="an-sec${on ? ' on' : ''}" href="${e.href}" data-a="${e.id}" ${e.view === w.v ? `data-sec="${e.sec}"` : `data-go="${e.id}"`}${on ? ' aria-current="page"' : ''}>${icon(e.icon)}<span class="sn-t">${esc(t(e.title))}${n?.[1] ? `<small class="no-i18n">${esc(n[1])}</small>` : ''}</span>${n?.[0] ? `<i class="dot ${n[0]}" title="${esc(n[1] || '')}"></i>` : ''}</a>`;
      }).join('')}</div>`);
  }).join('');
  nav.querySelectorAll('a').forEach(a => a.onclick = ev => {
    ev.preventDefault();
    if (a.dataset.page === 'settings' && w.v === 'settings') { showSection('home'); return; }
    asstGo(a.dataset.page ? ASST.find(p => p.id === a.dataset.page).items[0] : asstItems().find(x => x.id === a.dataset.a));
  });
  const crumb = document.querySelector(`#view-${w.v} .asst-crumb`); if (crumb) crumb.textContent = w.title ? t(w.title) : '';
  const head = document.querySelector(`#view-${w.v} .asst-page`); if (head) head.textContent = t(ASST.find(p => p.id === w.page).title);
  document.querySelectorAll('.rail a[data-view]').forEach(a => a.classList.toggle('active', a.dataset.view === w.page)); // Learning lights Memory
  asstChip(nav);
}
/** The bar's chips (below 1440 px): the current one brought into view sideways, the page itself not scrolled. */
function asstChip(nav) {
  const row = nav.querySelector('.an-secs'), on = row?.querySelector('.an-sec.on');
  if (row && on && row.scrollWidth > row.clientWidth) row.scrollLeft += on.getBoundingClientRect().left - row.getBoundingClientRect().left - (row.clientWidth - on.offsetWidth) / 2;
}
/** Opens an entry: its section when it is on the view shown, else its own route. */
function asstGo(e) {
  const v = asstWhere()?.v;
  if (e.id === 'budget') state.mb.tab = 'budget'; // the Model section opens on its Budget tab
  if (e.view !== v) { location.hash = e.href; return; }
  if (v === 'settings') { showSection(e.sec); if (e.id === 'budget') mbApplyTab(); }
  else if (v === 'memory') showMemSection(e.sec);
  else asstScroll(v, e.sec, true);
}
/** Privacy and Usage: the section's top at the top of the page, and the navigation says which one it is. */
function asstScroll(v, sec, move) {
  state.asst.sec[v] = sec;
  state.asst.pin = move ? sec : null; // a section asked for stays the current one while the page cannot scroll further
  if (move) document.getElementById(`asec-${v}-${sec}`)?.scrollIntoView({ block: 'start' });
  if (location.hash.split('/')[0] === '#' + v && location.hash !== `#${v}/${sec}`) history.replaceState(null, '', `#${v}/${sec}`);
  document.querySelectorAll(`${ASST_NAV[v]} .an-sec[data-sec]`).forEach(a => { const on = a.dataset.sec === sec; a.classList.toggle('on', on); if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); });
  asstChip($(ASST_NAV[v]));
  const crumb = document.querySelector(`#view-${v} .asst-crumb`), e = asstItems().find(x => x.view === v && x.sec === sec);
  if (crumb && e) crumb.textContent = t(e.title);
}
/** After Privacy or Usage loaded: their words in the navigation, and the section the address names. */
function asstLoaded(v, info) {
  state.asst.info[v] = info;
  const want = location.hash.split('/')[1], ids = ASST.find(p => p.id === v).items.filter(e => e.view === v).map(e => e.sec);
  state.asst.sec[v] = ids.includes(want) ? want : ids[0];
  asstNav();
  if (ids.includes(want)) asstScroll(v, want, true);
}
/** Privacy and Usage: their blocks become sections (a wrapper per section, the elements moved, never copied), beside the navigation. */
function asstWrap(v, starts) {
  const view = $('#view-' + v), head = view.querySelector('.page-head');
  const layout = document.createElement('div'); layout.className = 'set-layout asst-layout';
  layout.innerHTML = `<nav id="${ASST_NAV[v].slice(1)}" class="set-nav asst-nav" aria-label="${esc(t('Assistant'))}"></nav><div class="set-main"></div>`;
  const main = layout.querySelector('.set-main');
  let sec = null;
  for (const el of [...view.children].filter(x => x !== head)) {
    const s = starts.find(x => x[1] === el);
    if (s) {
      sec = document.createElement('section'); sec.className = 'asst-sec'; sec.id = `asec-${v}-${s[0]}`; sec.dataset.asec = s[0];
      if (s[2]) sec.insertAdjacentHTML('afterbegin', `<h3>${esc(t(s[2]))}</h3>`);
      main.append(sec);
    }
    (sec || main).append(el);
  }
  view.append(layout);
  let raf = 0;
  view.addEventListener('scroll', () => { // the section at the top of the page is the current one
    if (raf) return;
    raf = requestAnimationFrame(() => {
      raf = 0;
      if (state.asst.pin && view.scrollTop + view.clientHeight >= view.scrollHeight - 2) return; // the end of the page: the last sections cannot reach the top
      const top = view.getBoundingClientRect().top + head.offsetHeight + 24, secs = [...view.querySelectorAll('.asst-sec')];
      const cur = secs.filter(s => s.getBoundingClientRect().top <= top).pop() || secs[0];
      if (cur && cur.dataset.asec !== state.asst.sec[v]) asstScroll(v, cur.dataset.asec, false);
    });
  }, { passive: true });
}
function asstNext() {
  // the page head: the page's name, then the section's (a breadcrumb)
  for (const v of Object.keys(ASST_NAV)) {
    document.querySelector(`#view-${v} .page-head h2`).insertAdjacentHTML('afterend',
      `<p class="asst-path"><span class="asst-page">${esc(t(ASST.find(p => p.id === v).title))}</span>${icon('chevron-right', 'i-sm')}<span class="asst-crumb"></span></p>`);
  }
  for (const id of ['#set-nav', '#mem-nav']) $(id).classList.add('asst-nav');
  $('#view-settings .set-main').prepend($('#set-health'), $('#speed'), $('#doctor')); // the band to review sits above the section
  const h3 = v => [...$('#view-' + v).children].filter(x => x.tagName === 'H3');
  const p = h3('privacy'), a = h3('activity');
  asstWrap('privacy', [['level', $('#pv-level')], ['spaces', p[0]], ['masked', p[1]], ['flows', p[2]], ['security', p[3]], ['journal', p[4]]]);
  // the periodic checks are Automations' (D11, ux-architecture §5 row 10): automationsNext() moves them out of Usage
  asstWrap('activity', [['spending', $('#ai-gauge'), 'Spending'], ['usage', $('#usage'), 'Usage'], ['problems', a[0]], ['tools', a[1]]]);
  $('#pv-security').insertAdjacentHTML('afterend', `<p class="asst-link"><a class="btn small" href="#settings/security">${icon('key-round')}<span>${esc(t('Sign-in and permissions'))}</span></a></p>`);
  $('#budget').insertAdjacentHTML('afterend', `<p class="asst-link"><a class="btn small" href="#settings/budget" id="asst-budget">${icon('sliders-horizontal')}<span>${esc(t('Change the limits'))}</span></a></p>`);
  $('#asst-budget').onclick = e => { e.preventDefault(); asstGo(asstItems().find(x => x.id === 'budget')); };
  // Settings › Essentials › Appearance: the technical details, on this device
  $('#appearance-card .fields').insertAdjacentHTML('beforeend', `<div class="asst-ui"><label class="check"><input id="ui-tech" type="checkbox"> <span>${esc(t('Show technical details'))}</span></label>
    <p class="muted small">${esc(t('Model names, setting names and markers, for whoever runs the server.'))}</p></div>`);
  let tech = false; try { tech = localStorage.getItem(LSK + 'talixio.tech') === '1'; } catch {}
  document.documentElement.classList.toggle('show-tech', tech); $('#ui-tech').checked = tech;
  $('#ui-tech').onchange = e => {
    document.documentElement.classList.toggle('show-tech', e.target.checked);
    try { if (e.target.checked) localStorage.setItem(LSK + 'talixio.tech', '1'); else localStorage.removeItem(LSK + 'talixio.tech'); } catch {}
    if (state.status?.trade?.simple) location.reload(); // the settings and lists are drawn again, with or without
  };
}
asstNext();
automationsNext();
