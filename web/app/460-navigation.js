// The address (route), your other assistants, the account menu, the menu on the left.

const VIEWS = { chat: null, notifications: loadNotifications, board: loadBoard, library: loadLibrary, commons: loadCommons, tasks: loadTasks, mail: loadMail, people: loadPeople, colleagues: loadColleagues, account: loadAccount, jobs: loadJobs, apps: loadApps, memory: loadMemory, settings: loadSettings, activity: loadActivity, privacy: loadPrivacy, agents: loadAgentsPage, talia: loadTalia };
function route() {
  const fm = location.hash.match(/^#file\/(\d+)(?:\/p(\d+))?$/); // a document link from a mail
  if (fm) { openCited(+fm[1], +fm[2] || 0); return; }
  if (/^#chat\/_projects\b/.test(location.hash)) history.replaceState(null, '', '#projects/talk'); // a notice's address
  if (location.hash === '#inbox/team') history.replaceState(null, '', '#agents/team'); // its address before 1.317.0: notices
  if (/^#pilotage\b/.test(location.hash)) history.replaceState(null, '', '#agents'); // its address before 1.287.0: notices, bookmarks
  const h = location.hash.slice(1) === 'channels' ? 'settings' : location.hash.slice(1).split('/')[0];
  const v = (h in VIEWS) ? h : 'chat';
  for (const k of Object.keys(VIEWS)) $('#view-' + k).hidden = k !== v;
  document.querySelectorAll('.rail a').forEach(a => a.classList.toggle('active', a.dataset.view === v));
  if (v === 'jobs') document.querySelector('.rail .nav a[data-view=projects]')?.classList.add('active');
  if (v === 'rules') document.querySelector('.rail .nav a[data-view=agents]')?.classList.add('active');
  if (v === 'commons') document.querySelector('.rail a[data-view=library]')?.classList.add('active');
  $('#more-btn').classList.toggle('active', ['tasks', 'projects', 'agents', 'rules', 'activity', 'talia', 'home', 'colleagues', 'account'].includes(v));
  taliaMini(v);
  if (document.documentElement.classList.contains('talia-dark') !== (v === 'talia')) { // 1.220.0: Talia's screen is dark unless the light theme is chosen
    document.documentElement.classList.toggle('talia-dark', v === 'talia'); applyTheme();
  }
  closeMore();
  if (v !== 'library') closeViewer();
  if (v !== 'commons') commLeave();
  if (v === 'library') commSwitch('library');
  if (v !== 'board') { clearTimeout(loadBoard.t); }
  if (v !== 'projects') pjLeave(); // the chat's thread and message box go home
  VIEWS[v]?.().catch(e => toast(e.message));
  if (v === 'chat') {
    const slug = (location.hash.match(/^#chat\/([\w-]+)/) || [])[1];
    const sp = slug && state.spaces.find(x => x.slug === slug);
    if (sp && sp.id !== state.space) switchSpace(sp.id, { keepHash: true });
    setTimeout(() => thFollow(true), 0);
  }
}

/** An assistant's badge: the initials of its identifier ("fred-pro" → FP) on a colour of its own, the same everywhere. */
function avatarOf(id) {
  const letters = String(id || '?').split(/[-_.\s]+/).filter(Boolean).slice(0, 2).map(w => w[0].toUpperCase()).join('') || '?';
  let h = 0; for (const ch of String(id)) h = (h * 31 + ch.codePointAt(0)) % 360;
  return { letters, hue: h };
}
const avatarHtml = id => { const a = avatarOf(id); return `<span class="avatar no-i18n" style="--h:${a.hue}" aria-hidden="true">${esc(a.letters)}</span>`; };
const whoHtml = a => `<span class="who"><span class="name no-i18n">${esc(a.name)}</span><span class="aid no-i18n">${esc(a.id)}</span></span>`;
/** The person's other assistants (linked in the admin page): opened signed in, in this tab. The badge shows which one this is. */
function renderAssistants(list = [], me = {}) {
  const mark = $('#brand-mark');
  if (me.id) {
    const a = avatarOf(me.id); mark.classList.add('avatar'); mark.style.setProperty('--h', a.hue); mark.textContent = a.letters;
    mark.title = `${me.name} (${me.id})`;
  }
  mark.disabled = !list.length;
  if (list.length) mark.title = `${me.name || state.status?.name || ''}${me.id ? ` (${me.id})` : ''} · ${t('Switch assistant')}`;
  if (JSON.stringify(list) === JSON.stringify(state.assistants || [])) return;
  state.assistants = list;
  $('#assistant-btn').hidden = !list.length;
  const box = $('#more-assistants'); box.hidden = !list.length;
  box.innerHTML = list.map(a => `<button class="btn" type="button" data-to="${esc(a.id)}">${avatarHtml(a.id)}<span>${esc(t('Open'))} <span class="no-i18n">${esc(a.name)}</span> <span class="muted small no-i18n">${esc(a.id)}</span></span></button>`).join('');
  box.querySelectorAll('[data-to]').forEach(b => b.onclick = () => openAssistant(b.dataset.to));
}
// 1.100.0: one sign-in for all of them. This device keeps, for this assistant, its linked ones (the sign-in page offers
// to come in through one already signed in), and, for the server's root page (Fleet::portal), the assistants it opened.
function rememberAssistants(list = [], me = {}) {
  if (!me.id) return;
  try {
    localStorage.setItem(LSK + 'talixio.links', JSON.stringify({ me: me.id, list: list.map(a => ({ id: a.id, name: a.name, url: a.url })) }));
    let v = JSON.parse(localStorage.getItem('talixio.visited') || '[]'); if (!Array.isArray(v)) v = [];
    const url = location.origin + BASE + '/', old = v.find(a => a && a.id === me.id);
    if (old && old.name === me.name && old.url === url && Date.now() - (old.at || 0) < 3600e3) return;
    v = [{ id: me.id, name: me.name || me.id, url, at: Date.now() }, ...v.filter(a => a && a.id !== me.id)].slice(0, 20);
    localStorage.setItem('talixio.visited', JSON.stringify(v));
  } catch {}
}
// 1.102.0: opened from the QR code another device shows (#pair=<code>): the code is taken off the address at once (not
// kept in the history), then offered on the sign-in page as « Connect this device ».
let pairToken = (location.hash.match(/^#pair=([A-Za-z0-9_-]{20,200})$/) || [])[1] || '';
if (pairToken) history.replaceState(null, '', location.pathname + location.search);
function renderLoginPair() {
  const on = !!pairToken;
  $('#login-pair').hidden = !on; $('#login-form').classList.toggle('pairing', on);
  if (on) setTimeout(() => $('#pair-go').focus());
}
$('#pair-no').onclick = () => { pairToken = ''; renderLoginPair(); $('#password').focus(); };
$('#pair-go').onclick = async () => {
  $('#login-error').textContent = '';
  const btn = $('#pair-go'); btn.disabled = true;
  try {
    await post('api/pair', { token: pairToken });
    pairToken = ''; renderLoginPair();
    await start(); if (!previewId) handleLaunch();
    if (!pwa.standalone) banner(t('This device is connected. Install the app to open it from the home screen?'), t('Install'), () => { banner(''); install(); });
    else offerPasskey();
  } catch (err) {
    $('#login-error').textContent = err.message;
    if (err.status === 401 || err.status === 429) { pairToken = ''; renderLoginPair(); }
  } finally { btn.disabled = false; }
};
/** On the sign-in page: come in through another of the person's assistants, signed in there (it sends a ticket back). */
function renderLoginVia() {
  const box = $('#login-via'); if (!box) return;
  let k = null; try { k = JSON.parse(localStorage.getItem(LSK + 'talixio.links') || 'null'); } catch {}
  const links = (k && k.me && Array.isArray(k.list) ? k.list : []).map(a => {
    try { const u = new URL(String(a.url || '')); if (!/^https?:$/.test(u.protocol)) return null; u.search = '?go=' + encodeURIComponent(k.me); u.hash = ''; return { ...a, href: u.href }; } catch { return null; }
  }).filter(Boolean);
  box.hidden = !links.length;
  box.innerHTML = links.length ? `<p class="muted">${esc(t('Signed in to another of your assistants? Come in through it:'))}</p>`
    + links.map(a => `<a class="btn" href="${esc(a.href)}">${avatarHtml(a.id)}<span class="no-i18n">${esc(a.name || a.id)}</span></a>`).join('') : '';
}
async function openAssistant(id) {
  try { location.href = (await post('api/assistants/go', { to: id })).url; } catch (e) { toast(e.message); }
}
$('#assistant-btn').onclick = $('#brand-mark').onclick = e => {
  e.stopPropagation();
  const menu = $('#assistant-menu'), btn = $('#assistant-btn');
  if (!menu.hidden) { menu.hidden = true; btn.setAttribute('aria-expanded', 'false'); return; }
  const me = state.status?.assistant || {}, cur = { id: me.id || '', name: me.name || state.status?.name || '' };
  menu.innerHTML = `<button class="space-item current" role="menuitem" type="button" aria-current="true" disabled>${cur.id ? avatarHtml(cur.id) : ''}${whoHtml(cur)}</button>`
    + (state.assistants || []).map(a => `<button class="space-item" role="menuitem" type="button" data-to="${esc(a.id)}">${avatarHtml(a.id)}${whoHtml(a)}</button>`).join('');
  menu.querySelectorAll('[data-to]').forEach(b => b.onclick = () => { menu.hidden = true; openAssistant(b.dataset.to); });
  menu.hidden = false; btn.setAttribute('aria-expanded', 'true');
};
document.addEventListener('click', e => { if (!e.target.closest('.brand')) { $('#assistant-menu').hidden = true; $('#assistant-btn').setAttribute('aria-expanded', 'false'); } });

// ---- the account menu, bottom-left of the rail: who you are, plus the settings that belong to you, not to a space ----
function langPref() { try { return localStorage.getItem(LSK + 'talixio.lang') || ''; } catch { return ''; } }
function setLang(v) { try { if (v) localStorage.setItem(LSK + 'talixio.lang', v); else localStorage.removeItem(LSK + 'talixio.lang'); } catch {} location.reload(); }
const THEME_LABEL = { '': 'System', light: 'Light', dark: 'Dark' };
const LANG_LABEL = { '': 'Automatic', fr: 'Français', en: 'English' };
/** The chip: the assistant you are signed in as. The brand at the top switches assistants; this is the same identity, down where an account lives. */
function renderAccount() {
  const me = state.status?.assistant || {}, name = me.name || state.status?.name || 'Talixio';
  const a = avatarOf(me.id || name);
  const av = $('#account-av'); if (av) { av.textContent = a.letters; av.style.setProperty('--h', a.hue); }
  const nm = $('#account-name'); if (nm) nm.textContent = name;
  const btn = $('#account-btn'); if (btn) btn.title = t('Account and settings');
  $('#more-colleagues').hidden = !state.status?.colleagues; $('#more-colleagues').textContent = orgName(); // on a phone, the manager's page is under More
}
// the account menu's icons: the sidebar's own for the pages it opens (NAV_ICONS)
const accountIcon = { account: 'user', colleagues: 'users', settings: 'settings', usage: 'chart-column', lang: 'languages', theme: 'sun', install: 'download', help: 'circle-help', logout: 'log-out',
  back: 'chevron-left', check: 'check' };
function accountRow(name, label, { hint = '', value = '', cls = '', attrs = '' } = {}) {
  return `<button class="space-item${cls ? ' ' + cls : ''}" role="menuitem" type="button"${attrs}>`
    + `<span class="ai-ic" aria-hidden="true">${accountIcon[name] ? icon(accountIcon[name]) : ''}</span>`
    + `<span class="ai-label">${esc(t(label))}</span>`
    + (value ? `<span class="ai-value no-i18n">${esc(value)}</span>` : '')
    + (hint ? `<span class="ai-hint no-i18n">${esc(hint)}</span>` : '')
    + '</button>';
}
function closeAccountMenu() { const m = $('#account-menu'); if (m) m.hidden = true; $('#account-btn')?.setAttribute('aria-expanded', 'false'); }
function openAccountMenu() {
  const menu = $('#account-menu');
  const installable = !$('#install-btn').hidden;
  menu.innerHTML =
    accountRow('account', 'My account', { attrs: ' data-go="account"' })
    + (state.status?.colleagues ? accountRow('colleagues', orgName(), { attrs: ' data-go="colleagues"' }) : '')
    + accountRow('settings', 'Settings', { attrs: ' data-go="settings"' })
    + accountRow('usage', 'Usage', { value: state.status?.gauge?.used != null ? gaugePct(state.status.gauge) + ' %' : '', attrs: ' data-go="activity"' })
    + '<hr>'
    + accountRow('lang', 'Language', { value: t(LANG_LABEL[langPref()]), attrs: ' data-sub="lang"' })
    + accountRow('theme', 'Theme', { value: t(THEME_LABEL[themePref().mode || '']), attrs: ' data-act="theme"' })
    + (installable ? '<hr>' + accountRow('install', 'Install app', { attrs: ' data-act="install"' }) : '')
    + '<hr>'
    + accountRow('help', 'Get help', { attrs: ' data-go="library"' })
    + accountRow('logout', 'Sign out', { cls: 'danger', attrs: ' data-act="logout"' });
  menu.querySelectorAll('[data-go]').forEach(b => b.onclick = () => { closeAccountMenu(); location.hash = '#' + b.dataset.go; });
  menu.querySelector('[data-act=install]')?.addEventListener('click', () => { closeAccountMenu(); $('#install-btn').click(); });
  menu.querySelector('[data-act=logout]')?.addEventListener('click', () => { closeAccountMenu(); $('#logout').click(); });
  menu.querySelector('[data-act=theme]')?.addEventListener('click', e => {
    e.stopPropagation();
    const order = ['', 'light', 'dark'], next = order[(order.indexOf(themePref().mode || '') + 1) % order.length];
    saveTheme({ ...themePref(), mode: next });
    openAccountMenu(); // keep the menu open so you see the theme change under the pointer
  });
  menu.querySelector('[data-sub=lang]')?.addEventListener('click', e => { e.stopPropagation(); openLangMenu(); });
  menu.hidden = false; $('#account-btn').setAttribute('aria-expanded', 'true');
}
function openLangMenu() {
  const menu = $('#account-menu'), cur = langPref();
  const opt = (v, label) => `<button class="space-item" role="menuitemradio" type="button" aria-checked="${cur === v}" data-lang="${v}">`
    + `<span class="ai-ic" aria-hidden="true">${cur === v ? icon(accountIcon.check) : ''}</span>`
    + `<span class="ai-label no-i18n">${esc(t(label))}</span></button>`;
  menu.innerHTML = accountRow('back', 'Language', { cls: 'ai-head', attrs: ' data-back="1"' })
    + '<hr>' + opt('', LANG_LABEL['']) + opt('fr', LANG_LABEL.fr) + opt('en', LANG_LABEL.en);
  menu.querySelector('[data-back]')?.addEventListener('click', e => { e.stopPropagation(); openAccountMenu(); });
  menu.querySelectorAll('[data-lang]').forEach(b => b.onclick = () => { if (b.dataset.lang === cur) { closeAccountMenu(); return; } setLang(b.dataset.lang); });
}
$('#account-btn').onclick = e => {
  e.stopPropagation();
  if (!$('#account-menu').hidden) { closeAccountMenu(); return; }
  openAccountMenu();
};
document.addEventListener('click', e => { if (!e.target.closest('.account')) closeAccountMenu(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('#account-menu').hidden) { closeAccountMenu(); $('#account-btn').focus(); } });

/** 1.249.1: another assistant, whose access was just renewed, wants to open this one: the person says whether it was them. */
async function askLink(a) {
  if (askLink.on) return; // the status comes back every minute
  askLink.on = true;
  try {
    const allow = confirm(t('Let “{name}” open this assistant without signing in again? Its access was just renewed. Accept only if you are the one who did it.', { name: a.name }));
    await post('api/assistants/confirm', { allow });
  } catch (e) { toast(e.message); } finally { askLink.on = false; }
}

async function refreshStatus(known) { // known: the answer the start already has
  try {
    state.statusAt = Date.now();
    const s = state.status = known || await api('api/status');
    const bn = $('#brand-name'), shown = lookOrg() || s.name; bn.textContent = bn.title = shown; bn.classList.toggle('long', shown.length > 14); document.title = shown;
    tradeStatus(s.trade); houseApply();
    renderAssistants(s.assistants, s.assistant);
    rememberAssistants(s.assistants, s.assistant);
    if (s.link_ask) askLink(s.link_ask);
    renderAccount();
    const ch = Object.entries(s.channels).filter(([, on]) => on).map(([k]) => k[0].toUpperCase() + k.slice(1)).join(', ');
    const b = s.budget, lim = b.daily_limit > 0 ? ' · ' + t('{a} of {b} today', { a: usdf(b.today), b: usdf(b.daily_limit) }) : '';
    $('#chat-sub').textContent = simpleOn() ? '' : `${shortModel(s.model)} · ${ch}${lim}${b.state === 'low' ? ' · budget low' : b.state === 'blocked' ? ' · budget reached' : ''}`;
    const st = $('#status'); st.className = 'status ' + (s.worker_online ? 'on' : 'off');
    st.querySelector('span').textContent = s.worker_online ? 'Running' : 'Worker offline';
    st.title = s.worker_online ? 'Background worker is running: schedules and chat apps work.' : 'Background worker is not running: schedules and Telegram are paused. Check: systemctl status talixio-worker';
    for (const el of [$('#app-version'), $('#more-version')]) { el.textContent = 'Talixio ' + s.version; el.title = s.version_label; }
    if (s.notifications_unread !== state.notifUnread) { state.notifUnread = s.notifications_unread; setBadge(); if (!$('#view-notifications').hidden) loadNotifications(); }
    if (typeof s.missions_wait === 'number') pjBadge(s.missions_wait);
    if (typeof s.agents_need === 'number' && s.agents_need !== state.agentsNeed) { state.agentsNeed = s.agents_need; setFleetBadge(); }
    $('#setup-model').hidden = !s.model_problem;
    $('#setup-model').querySelectorAll('[data-eu]').forEach(e => { e.hidden = (e.dataset.eu === 'yes') !== s.eu_model; });
    $('#setup-claude').hidden = !s.claude_code || s.eu_model;
    if (JSON.stringify(s.paused || null) !== $('#paused').dataset.p) { $('#paused').dataset.p = JSON.stringify(s.paused || null); renderPaused(s.paused); }
    updateDirBar(s.directives || []);
  } catch {}
}

function showLogin() { $('#shell').hidden = true; $('#login').hidden = false; clearInterval(state.pollTimer); renderLoginVia(); renderLoginPair(); renderLoginPasskey(); }

// ---- the menu on the left folds down to its icons ----
function railCollapsed() {
  let v = null; try { v = localStorage.getItem(LSK + 'talixio.rail'); } catch {}
  return v ? v === 'icons' : innerWidth < 1100; // narrow desktop windows start folded
}
function applyRail(collapsed) {
  $('#shell').classList.toggle('collapsed', collapsed);
  const t = $('#rail-toggle'); const label = collapsed ? 'Expand the menu' : 'Collapse the menu';
  t.title = label; t.setAttribute('aria-label', label); t.setAttribute('aria-expanded', String(!collapsed));
  // names stay reachable as tooltips and for screen readers
  document.querySelectorAll('.rail a, #logout').forEach(a => { const n = a.querySelector('span')?.textContent || ''; if (collapsed) a.title = n; else a.removeAttribute('title'); a.setAttribute('aria-label', n); });
  document.querySelectorAll('.side-actions > button[data-name]').forEach(b => { if (collapsed) b.dataset.tooltip = b.dataset.name; else delete b.dataset.tooltip; }); // D4
}
$('#rail-toggle').onclick = () => {
  const c = !$('#shell').classList.contains('collapsed');
  try { localStorage.setItem(LSK + 'talixio.rail', c ? 'icons' : 'full'); } catch {}
  applyRail(c);
};
// 1.75.0 (redesign D3): the shell (docs/design/redesign/maquettes/socle). The same rail, its ids and links kept: a Lucide
// icon before each entry (app.html has no drawing of its own since 1.88.0), the
// entries in labelled groups, Automations, Memory, Privacy, Usage and Settings as entries of their own (More is the phone's
// fifth tab only), and Agents in More on a phone. Icons only from 761 to 1279 px, whatever the toggle says.
const NAV_ICONS = { home: 'house', inbox: 'inbox', chat: 'message-square', board: 'square-check-big', library: 'folder', apps: 'layers', notifications: 'bell', mail: 'mail', people: 'users',
  projects: 'target', agents: 'bot', tasks: 'workflow', jobs: 'activity', activity: 'chart-column', memory: 'brain', rules: 'hand', privacy: 'shield', settings: 'settings', talia: 'audio-lines', account: accountIcon.account };
function shellNext() {
  const rail = $('.rail'), more = rail.querySelector('.more-wrap');
  const entry = v => rail.querySelector(`:scope > a[data-view=${v}]`);
  const make = (v, label) => Object.assign(document.createElement('a'), { href: '#' + v, innerHTML: `<span>${esc(t(label))}</span>` });
  const group = (label, views) => {
    const g = document.createElement('div'); g.className = 'nav-group';
    if (label) g.innerHTML = `<span class="nav-label">${esc(t(label))}</span>`; else g.classList.add('primary');
    for (const [v, made] of views) { const a = entry(v) || made; a.dataset.view = v; g.append(a); }
    return g;
  };
  const nav = document.createElement('div'); nav.className = 'nav';
  nav.append(group('', [['notifications']]),
    group('Work', [['chat'], ['board'], ['library'], ['people'], ['mail'], ['apps']]),
    group('Delegate', [['projects', make('projects', 'Projects')], ['tasks', make('tasks', 'Automations')], ['agents']]),
    group('Assistant', [['memory', make('memory', 'Memory')], ['privacy', make('privacy', 'Privacy')], ['activity', make('activity', 'Usage')], ['talia', make('talia', 'Talia')], ['settings', make('settings', 'Settings')]]));
  rail.insertBefore(nav, more);
  for (const a of nav.querySelectorAll('a[data-view]')) a.insertAdjacentHTML('afterbegin', icon(NAV_ICONS[a.dataset.view]));
  $('#more-btn').insertAdjacentHTML('afterbegin', icon('layout-grid'));
  for (const el of [nav.querySelector('a[data-view=projects]'), $('#more-btn'), $('#more-sheet a[data-view=projects]')]) el.insertAdjacentHTML('beforeend', '<b class="rail-badge pj-wait-n" hidden></b>');
  const ag = Object.assign(make('agents', 'Agents'), { className: 'only-mobile' }); ag.dataset.view = 'agents'; ag.textContent = t('Agents');
  $('#more-sheet a[data-view=activity]').after(ag);
  const narrow = matchMedia('(max-width:1279px)'), fit = () => applyRail(narrow.matches || railCollapsed());
  narrow.addEventListener?.('change', fit);
  fit();
}
