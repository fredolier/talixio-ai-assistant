// Today: what waits for you, the agents at work, the day and its numbers, on one screen.

// ---- Today (1.236.0) ----
// One page (#home) made of what the others already know: the requests and questions of « To handle » (its rows, its
// buttons), the board of the coding sessions, the assistant's own missions, the agent team, the day's tasks and events.
// api/home answers from the database; the team and the calendar, which go through the network, are asked for afterwards
// and never hold the page. It reads itself again every 20 seconds while it is shown; a part is drawn again only when it
// changed, so that a button does not move under the finger.
const HM = { t: 0, sig: {}, team: null, teamAt: 0, events: null, eventsAt: 0, d: null, ag: null, ap: null };
const HM_ROWS = 3;
const homeShown = () => $('#view-home')?.hidden === false;
const homeClock = ts => new Date(ts * 1000).toLocaleTimeString(LOCALE, { hour: '2-digit', minute: '2-digit' });
const HM_FIRST = LSK + 'talixio.home.first';
const homeIsFirst = () => { try { return localStorage.getItem(HM_FIRST) === '1'; } catch { return false; } };
/** « Open the assistant here », chosen on this device: only when nothing else was asked for in the address. */
function homeFirst() {
  const q = new URLSearchParams(location.search), plain = !location.hash || (location.hash === '#chat' && q.get('source') === 'app');
  if (homeIsFirst() && plain && !q.has('action') && !q.has('share')) history.replaceState(null, '', location.pathname + location.search + '#home');
}
async function loadHome() {
  clearTimeout(HM.t);
  const got = await Promise.allSettled([api('api/home'), api('api/agents'), api('api/approvals')]);
  if (got.every(g => g.status === 'rejected')) { homeLater(); throw got[0].reason; }
  ['d', 'ag', 'ap'].forEach((k, i) => { if (got[i].status === 'fulfilled') HM[k] = got[i].value; });
  if (HM.ap) state.pendingApprovals = HM.ap.approvals.length;
  homeRender(); homeFirstSteps().catch(() => {});
  if (Date.now() - HM.teamAt > 60000) {
    HM.teamAt = Date.now();
    api('api/team/overview').then(d => { HM.team = d; homeRender(); }).catch(() => { HM.team = null; });
  }
  if (Date.now() - HM.eventsAt > 300000) {
    HM.eventsAt = Date.now(); const k = today();
    api(`api/board/calendar?from=${k}&to=${k}&events=1`).then(d => { HM.events = d.events || []; homeRender(); }).catch(() => {});
  }
  homeLater();
}
function homeLater() {
  clearTimeout(HM.t);
  HM.t = setTimeout(() => { if (homeShown()) { if (document.hidden) homeLater(); else loadHome().catch(() => {}); } }, 20000);
}
/** What waits for a yes or an answer, the oldest first; mail, notifications and the team's commands are counted beside. */
function homeWaiting() {
  const items = [...(HM.ap?.approvals || []).map(x => ({ kind: 'approval', id: String(x.id), ts: x.created, x })),
    ...(HM.ag?.sessions || []).filter(s => s.column === 'need').map(x => ({ kind: 'agent', id: x.id, ts: x.updated, x }))];
  return items.sort((a, b) => a.ts - b.ts);
}
/** Every agent at work, whoever runs it: coding sessions, the assistant's missions, the agent team. */
function homeAgents() {
  const out = (HM.ag?.sessions || []).filter(s => s.column === 'working').map(s => ({ name: abTitle(s), doing: plClip(s.doing || s.last_message, 140), at: s.updated, where: s.machine, open: () => inboxOpenAgent(s.id) }));
  for (const j of HM.d?.jobs || []) out.push({ name: j.title, queued: j.status === 'queued', doing: '', at: j.started || j.created, where: t('Mission'), open: () => pjGo('job-' + j.id) });
  for (const a of HM.team?.agents || []) if (a.status === 'working') out.push({ name: a.name, doing: a.role, at: Date.now() / 1000 - (a.silent_s || 0), where: t('My agent team'), open: () => { location.hash = '#inbox'; setTimeout(() => $('#inbox-tab-team')?.click(), 0); } });
  return out;
}
/** Draws a part of the page, only if what it shows changed. */
function homePart(id, data, draw) {
  const sig = JSON.stringify(data); if (HM.sig[id] === sig) return;
  HM.sig[id] = sig; draw($('#' + id));
}
function homeRender() {
  if (!$('#view-home') || !HM.d && !HM.ap && !HM.ag) return;
  const wait = homeWaiting(), agents = homeAgents(), busy = agents.filter(a => !a.queued).length, d = HM.d;
  const now = new Date();
  $('#home-title').textContent = now.toLocaleDateString(LOCALE, { weekday: 'long', day: 'numeric', month: 'long' });
  $('#home-say').textContent = [t(now.getHours() < 18 ? 'Good morning.' : 'Good evening.'),
    wait.length ? pN('1 thing waits for you.', '{n} things wait for you.', wait.length) : t('Nothing waits for you.'),
    busy ? pN('1 agent is working.', '{n} agents are working.', busy) : ''].filter(Boolean).join(' ');
  homeNumbers(d, busy);
  homeWaitingPart(wait);
  homePart('home-agents', agents.map(({ open, ...a }) => [a, pilotAgo(a.at)]), box => {
    $('#home-agents-n').textContent = agents.length || '';
    box.innerHTML = agents.length ? `<ul class="hm-agents">${agents.map((a, i) => `<li><button type="button" class="hm-agent${a.queued ? ' queued' : ''}" data-i="${i}"><b><i class="hm-dot" aria-hidden="true"></i><span class="no-i18n">${esc(a.name)}</span></b>
        ${a.doing ? `<span class="hm-doing no-i18n">${esc(a.doing)}</span>` : ''}<span class="hm-meta"><span class="no-i18n">${esc(a.where)}</span> · ${esc(a.queued ? t('Waits its turn') : pilotAgo(a.at))}</span></button></li>`).join('')}</ul>`
      : `<p class="hm-none">${esc(t('No agent is working right now.'))}</p>`;
    box.querySelectorAll('[data-i]').forEach(b => b.onclick = () => homeAgents()[+b.dataset.i]?.open());
  });
  if (d) { homeDay(d); homeDone(d); }
}
function homeNumbers(d, busy) {
  const u = HM.ag?.usage, pc = v => Math.round(v) + ' %', all = d ? d.tasks.done + d.tasks.today.length : 0, cells = [];
  if (d) cells.push({ go: 'day', n: `${d.tasks.done} / ${all}`, label: t('tasks done today'), bar: all ? d.tasks.done / all : 0 });
  cells.push({ go: '#pilotage', n: String(busy), label: t('agents at work') });
  if (u && u.week != null) cells.push({ go: '#pilotage', n: pc(u.week), label: u.elapsed != null ? t('of the Claude plan, {pct} of the week gone', { pct: u.elapsed + ' %' }) : t('of the Claude plan this week'), bar: u.week / 100, warn: u.ahead });
  const g = state.status?.gauge; if (g) { cells.splice(0, cells.length, ...cells.filter(c => c.go === 'day' || c.go === '#pilotage' && !tradeOff().includes('pilotage'))); if (g.used != null || !simpleOn()) cells.push(gaugeCell(g)); }
  if (d) {
    if (!g) cells.push({ go: '#activity', n: usdf(d.budget.today), label: d.budget.daily_limit > 0 ? t('spent today, of {max}', { max: usdf(d.budget.daily_limit) }) : t('spent today'), bar: d.budget.daily_limit > 0 ? d.budget.today / d.budget.daily_limit : null, warn: d.budget.state !== 'ok' });
    cells.push({ go: 'changes', n: String(d.changed), label: t('changed files not opened yet') });
  }
  homePart('home-nums', cells, box => {
    box.innerHTML = cells.map((c, i) => `<li><button type="button" class="hm-num${c.warn ? ' warn' : ''}" data-i="${i}"><b class="no-i18n">${esc(c.n)}</b><span>${esc(c.label)}</span>${c.bar != null ? `<span class="hm-bar" aria-hidden="true"><i style="width:${Math.round(Math.min(1, c.bar) * 100)}%"></i></span>` : ''}</button></li>`).join('');
    box.querySelectorAll('[data-i]').forEach(b => b.onclick = () => homeGo(cells[+b.dataset.i].go));
  });
}
function homeGo(to) {
  if (to === 'changes') { paletteGo('library').then(() => showLibRecent()); return; }
  if (to === 'day') { boardPrefs.mode = 'today'; location.hash = '#board'; return; }
  location.hash = to;
}
function homeWaitingPart(wait) {
  const rest = [IX.teamN ? pN('1 request from my agent team', '{n} requests from my agent team', IX.teamN) : '', IX.mailN ? pN('1 mail to deal with', '{n} mails to deal with', IX.mailN) : '',
    state.notifUnread ? pN('1 unread notification', '{n} unread notifications', state.notifUnread) : ''].filter(Boolean);
  homePart('home-wait', [wait, rest], box => {
    $('#home-wait-n').textContent = wait.length || '';
    box.innerHTML = wait.length ? '<ul class="inbox-list"></ul>' : `<p class="hm-none">${esc(t('Nothing waits for your yes or your answer.'))}</p>`;
    for (const it of wait.slice(0, HM_ROWS)) box.firstChild.append(inboxRow(it));
    const more = [wait.length > HM_ROWS ? pN('1 more request', '{n} more requests', wait.length - HM_ROWS) : '', ...rest].filter(Boolean);
    if (more.length) box.insertAdjacentHTML('beforeend', `<p class="hm-more">${esc(t('Also: {list}.', { list: more.join(', ') }))}</p>`);
  });
}
/** The day: what is late, then events and tasks by the hour, then the tasks without one. */
function homeDay(d) {
  const k = today(), items = [];
  for (const e of HM.events || []) {
    const s = new Date(e.start * 1000), end = (e.end || e.start) * 1000;
    if (!e.all_day && (end < Date.now() || isoDay(s) > k)) continue; // over, or tomorrow's
    items.push({ at: e.all_day ? '' : isoDay(s) < k ? '00:00' : homeClock(e.start), text: e.title, event: true });
  }
  for (const c of d.tasks.today) items.push({ at: c.start_time || '', text: c.title, card: c });
  items.sort((a, b) => (a.at ? 0 : 1) - (b.at ? 0 : 1) || a.at.localeCompare(b.at));
  const late = d.tasks.late.map(c => ({ at: fmtDay(c.due_date), text: c.title, card: c, late: true })), list = [...late, ...items];
  homePart('home-day', [list, d.tasks.late_count], box => {
    const row = i => `<li>${i.card ? `<button type="button" class="tck" data-done="${i.card.id}" aria-label="${esc(t('Mark as done'))}: ${esc(i.text)}" title="${esc(t('Mark as done'))}"></button>` : icon('calendar')}
      ${i.at ? `<span class="hm-when no-i18n${i.late ? ' late' : ''}">${esc(i.at)}</span>` : ''}${i.card ? `<button type="button" class="hm-what no-i18n" data-card="${i.card.id}">${esc(i.text)}</button>` : `<span class="hm-what no-i18n">${esc(i.text)}</span>`}</li>`;
    box.innerHTML = (list.length ? `<ul class="hm-list">${list.map(row).join('')}</ul>` : `<p class="hm-none">${esc(t('Nothing planned for today.'))}</p>`)
      + (d.tasks.late_count > late.length ? `<p class="hm-more">${esc(pN('1 more late task', '{n} more late tasks', d.tasks.late_count - late.length))}</p>` : '');
    box.querySelectorAll('[data-card]').forEach(b => b.onclick = () => openCard(+b.dataset.card));
    box.querySelectorAll('[data-done]').forEach(b => b.onclick = async () => {
      b.disabled = true; b.closest('li').classList.add('gone');
      const id = b.dataset.done, was = list.find(i => i.card && i.card.id === +id).card.status;
      try {
        await post(`api/board/${id}/move`, { status: 'done' });
        toastAction(t('Task done.'), t('Undo'), () => post(`api/board/${id}/move`, { status: was }).then(loadHome).catch(e => toast(e.message)));
      } catch (e) { toast(e.message); HM.sig['home-day'] = ''; }
      loadHome().catch(e => toast(e.message));
    });
  });
}
/** What was finished today, and what runs next. */
function homeDone(d) {
  homePart('home-done', [d.finished, d.routines], box => {
    const row = (at, text, href, ic) => `<li>${icon(ic)}<span class="hm-when no-i18n">${esc(homeClock(at))}</span><a class="hm-what no-i18n" href="${href}">${esc(text)}</a></li>`;
    box.closest('.hm-sec').hidden = !d.finished.length && !d.routines.length;
    box.innerHTML = `<ul class="hm-list">${d.finished.map(j => row(j.finished, j.title, '#projects/m/job-' + j.id, j.status === 'done' ? 'circle-check-big' : 'circle-x')).join('')}${d.routines.map(r => row(r.next_run, r.title || plClip(r.prompt, 80), '#tasks/t' + r.id, 'clock')).join('')}</ul>`;
  });
}
function homeNext() {
  const sec = document.createElement('section'); sec.id = 'view-home'; sec.className = 'view page home-page'; sec.hidden = true; sec.setAttribute('aria-labelledby', 'home-title');
  const part = (id, title, link = '', label = '') => `<section class="hm-sec" aria-labelledby="${id}-h"><header><h3 id="${id}-h">${esc(t(title))} <span id="${id}-n" class="count no-i18n"></span></h3>${link ? `<a class="btn btn-quiet small" href="${link}">${esc(t(label))}</a>` : ''}</header><div id="${id}"></div></section>`;
  sec.innerHTML = `<header class="hm-head"><h2 id="home-title" class="no-i18n"></h2><p id="home-say" class="hm-say" role="status"></p></header>
    <ul id="home-nums" class="hm-nums" aria-label="${esc(t('Today’s numbers'))}"></ul>
    <div class="hm-cols"><div class="hm-col">${part('home-wait', 'Waiting for you', '#inbox', 'See all')}${part('home-agents', 'Your agents, live', '#pilotage', 'Agent board')}</div>
      <div class="hm-col">${part('home-day', 'Your day', '#board', 'Tasks')}${part('home-done', 'Finished today, and next')}</div></div>
    <label class="hm-foot"><input type="checkbox" id="home-first"> <span>${esc(t('Open the assistant on this page, on this device'))}</span></label>`;
  $('#view-notifications').after(sec);
  VIEWS.home = loadHome;
  $('#home-first').checked = homeIsFirst();
  $('#home-first').onchange = e => { try { localStorage.setItem(HM_FIRST, e.target.checked ? '1' : '0'); } catch {} toast(t('Saved.')); };
  // the entry: first of the sidebar; a tile of More on a phone
  const a = Object.assign(document.createElement('a'), { id: 'nav-home', href: '#home', innerHTML: `${icon('house')}<span>${esc(t('Today'))}</span>` }); a.dataset.view = 'home';
  $('#nav-inbox').before(a);
  const m = Object.assign(document.createElement('a'), { href: '#home', className: 'only-mobile', innerHTML: `${icon('house')}<span>${esc(t('Today'))}</span>` }); m.dataset.view = 'home';
  $('#more-sheet a[data-view=talia]').before(m);
  document.addEventListener('visibilitychange', () => { if (!document.hidden && homeShown()) loadHome().catch(() => {}); });
  applyRail($('#shell').classList.contains('collapsed'));
}
homeNext();
// ---- end of Today ----
