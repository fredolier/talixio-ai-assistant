// The frame: the menu, the page the address asks for (#people, #assistant/anna, #settings/ai…), and the state it is drawn from.
let state = null;
/** The menu: three places, and under two of them the pages of a computer's sidebar. A phone shows the three. */
const NAV = [
  { id: 'people', label: 'People here', icon: 'users', pages: [['people', 'People here', 'users']] },
  { id: 'server', label: 'Server', icon: 'server', pages: [['server', 'Status', 'gauge'], ['services', 'Services', 'layers'], ['updates', 'Updates', 'download'], ['activity', 'Activity', 'activity']] },
  { id: 'settings', label: 'Settings', icon: 'settings', pages: [['settings', 'General', 'sliders-horizontal'], ['security', 'Security', 'shield'], ['store', 'Store', 'layout-grid']] },
];
/** page name => { nav: its entry in the menu, html(arg), open(arg) once when it opens, list(arg): the list beside it }. The files add theirs. */
const PAGES = {};
/** What a button or a row does, by its data-act; what a field does when it changes, by its data-set; a form, by its data-form. */
const ACTS = {}, SETS = {}, FORMS = {};

const where = () => { const [page, ...arg] = decodeURIComponent(location.hash.slice(1)).split('/'); return PAGES[page] ? [page, arg.join('/')] : ['people', '']; };

async function start() {
  $('#gate').hidden = true;
  await load();
  $('#app').hidden = false;
  route();
  clearInterval(start.t); start.t = setInterval(() => load().catch(() => {}), 20000);
}
async function load() {
  state = await api('api/state');
  followJob();
  draw();
}

function route() {
  if (!state) return;
  const [page, arg] = where();
  draw(true);
  Promise.resolve(PAGES[page].open?.(arg)).catch(e => toast(e.message));
}
addEventListener('hashchange', route);

/** Draws the page again. What did not change stays as it is, and nothing moves under a field being typed in. */
function draw(moved = false) {
  if (!state) return;
  const [page, arg] = where(), p = PAGES[page], nav = p.nav || page, list = p.list ? p.list(arg) : '';
  drawNav(nav);
  put($('#list'), list, moved); $('#list').hidden = !list;
  $('#view').classList.toggle('adm-split', !!list); $('#view').classList.toggle('adm-detail', !!list && page !== 'people');
  put($('#notice'), noticeHtml(page)); put($('#page'), p.html(arg), moved);
  if (moved) { $('#pane').scrollTop = 0; document.title = ($('#page h2')?.textContent || t('Talixio admin')) + ' · Talixio'; }
}
function put(el, html, force = false) {
  if (el.drawn === html) return;
  const typing = document.activeElement;
  if (!force && el.contains(typing) && typing.matches('input,select,textarea')) return;
  const open = [...el.querySelectorAll('details[open][data-key]')].map(d => d.dataset.key);
  el.innerHTML = html; el.drawn = html;
  if (!force) for (const k of open) { const d = el.querySelector(`details[data-key="${k}"]`); if (d) d.open = true; }
}
function drawNav(nav) {
  const link = ([id, label, ic], on, badge) => `<a href="#${id}"${on ? ' class="active" aria-current="page"' : ''}>${icon(ic)}<span>${say(label)}</span>${badge ? `<span class="rail-badge">${badge}</span>` : ''}</a>`;
  const bad = people().filter(p => p.level === 'bad').length;
  put($('#side'), NAV.map((g, n) => `<div class="nav-group${n ? '' : ' primary'}">${n ? `<div class="nav-label">${say(g.label)}</div>` : ''}${g.pages.map(x => link(x, x[0] === nav, x[0] === 'people' && bad)).join('')}</div>`).join(''), true);
  put($('#tabbar'), NAV.map(g => link([g.id, g.label, g.icon], g.pages.some(x => x[0] === nav), g.id === 'people' && bad)).join(''), true);
}

// ---- one handler for the clicks, the fields and the forms of every page ----
/** Runs what was asked with its button held, says what went wrong, then reads the server again. */
async function doing(el, what) {
  if (el) el.disabled = true;
  try { await what(); } catch (e) { toast(e.message); $('#page').drawn = null; } // drawn again: a refused switch goes back
  if (el) el.disabled = false;
  await load().catch(() => {});
}
$('#app').addEventListener('click', e => {
  const b = e.target.closest('button[data-act]');
  if (b && ACTS[b.dataset.act]) doing(b, () => ACTS[b.dataset.act](b.dataset.id, b));
});
$('#app').addEventListener('change', e => {
  const f = e.target.closest('[data-set]');
  if (f) { const value = f.type === 'checkbox' ? f.checked : f.value; f.blur(); doing(f, () => SETS[f.dataset.set](f.dataset.id, value, f)); }
});
$('#app').addEventListener('submit', e => {
  const f = e.target.closest('form[data-form]'); if (!f) return;
  e.preventDefault(); document.activeElement.blur();
  doing(f.querySelector('[type=submit]'), () => FORMS[f.dataset.form](f));
});
ACTS.logout = async () => { await api('api/logout', {}); location.reload(); };
