// Projects: the conversation that steers every agent, the list of the missions beside it, where everything stands.

// ---- Projects (1.279.0, docs/design/projects.md) ----
// One page for everything entrusted, whoever carries it out (src/Automation/Missions.php gives one list with one vocabulary).
// Its conversation is a space of its own, never listed among the others: the chat's thread and message box are moved here
// while the page is shown, and put back after, so there is one conversation engine, not two. The address says what is open:
// #projects, #projects/p/<project>, #projects/m/<mission>, and /table after the first two; so the phone's back button closes a mission.
const PJ = { list: [], aside: [], at: 0, projects: [], t: 0, sig: {}, on: false, back: 0, moved: [], sel: '', room: '', table: false, say: new Map(), about: '', talking: false, meter: null };
const PJ_STATE = { wait: ['circle-question-mark', 'Question'], read: ['file-text', 'To read'], bad: ['circle-x', 'Stuck'], work: ['loader-circle', 'Under way'], done: ['check', 'Finished'], stop: ['square', 'Stopped'] };
const PJ_EVERY = 8000, PJ_DAY = 86400, PJ_ROOMS = 5;
const pjShown = () => $('#view-projects')?.hidden === false;
const pjPhone = matchMedia('(max-width:760px)');
const pjOf = id => PJ.list.find(m => m.id === id) || PJ.aside.find(m => m.id === id);
const pjHome = room => '#projects' + (room ? '/p/' + encodeURIComponent(room) : '');
const pjGo = id => { location.hash = id ? '#projects/m/' + encodeURIComponent(id) : pjHome(PJ.room) + (PJ.table && !pjPhone.matches ? '/table' : ''); };
/** The missions shown: all of them, or those of the project whose conversation is open. */
const pjMine = (list = PJ.list) => PJ.room ? list.filter(m => m.project.toLowerCase() === PJ.room.toLowerCase()) : list;
const pjMark = m => `<span class="pj-state ${m.state}">${icon(PJ_STATE[m.state][0])}<span>${esc(m.word)}</span></span>`;
/** One segment per step; nothing when whoever carries the mission out does not count them. */
function pjBar(m, max = 8) {
  if (!m.of) return '';
  const label = t('{a} of {b} steps done', { a: m.done, b: m.of });
  const seg = m.of <= max ? m.steps.map(s => s.state) : Array.from({ length: max }, (_, i) => i < Math.floor(m.done / m.of * max) ? 'done' : 'todo');
  return `<span class="pj-steps" role="img" aria-label="${esc(label)}">${seg.map(s => `<i class="${s === 'now' && m.state !== 'work' ? 'todo' : s}"></i>`).join('')}</span>`;
}

/** The chat's thread, requests, recorder and message box, moved into this page in their order. */
function pjEnter() {
  if (PJ.on) return;
  PJ.on = true; PJ.back = state.space;
  const nodes = ['paused', 'setup-model', 'thread', 'th-down', 'approvals', 'recorder', 'rec-saved', 'outbox', 'composer'].map(id => document.getElementById(id));
  PJ.moved = nodes.map(n => [n, n.nextSibling, n.parentNode]);
  $('#pj-foot').before(...nodes);
}
/** Opens the conversation of the page, or of one project (made the first time). @returns whether another one was open */
async function pjRoom(room) {
  let sp = state.projects;
  if (room) {
    sp = state.rooms.find(x => x.name.toLowerCase() === room.toLowerCase());
    if (!sp) { sp = (await post('api/projects/room', { project: room })).space; if (!state.rooms.some(x => x.id === sp.id)) state.rooms.push(sp); }
  }
  if (!PJ.on || PJ.room !== room || state.space === sp.id) return false;
  pjVoiceEnd(); pjAbout(''); await switchSpace(sp.id, { keepHash: true, passing: true });
  return state.space === sp.id;
}
function pjLeave() {
  clearTimeout(PJ.t);
  if (!PJ.on) return;
  pjVoiceEnd(); PJ.on = false; pjAbout('');
  for (const [n, next, home] of PJ.moved.reverse()) home.insertBefore(n, next);
  PJ.moved = [];
  switchSpace(PJ.back, { keepHash: true, passing: true }).catch(e => toast(e.message));
}

async function loadProjects() {
  const part = location.hash.split('/'), open = part[1] === 'm' ? decodeURIComponent(part[2] || '') : '';
  if (part[1] !== 'm') { PJ.table = part[part[1] === 'p' ? 3 : 1] === 'table' && !pjPhone.matches; PJ.room = part[1] === 'p' ? decodeURIComponent(part[2] || '') : ''; PJT.project = PJ.room; }
  if (!state.projects) await loadSpaces();
  const first = !PJ.on; if (first && !PJ.list.length) pjSkeleton();
  pjTabs(); pjSheet(false); $('#pj-talk').hidden = tradeOff().includes('talia');
  pjEnter(); PJ.sel = open; $('#pj-name').textContent = PJ.room || t('Projects'); $('#pj-name').classList.toggle('no-i18n', !!PJ.room);
  let opened = false;
  try { [opened] = await Promise.all([pjRoom(PJ.room), pjLoad()]); } catch (e) { toast(t(e.message)); location.hash = '#projects'; return; }
  if (!PJ.on) return; // left meanwhile
  if (PJ.sel === open) { if (open) await pjOpen(open); else pjClose(); } // otherwise the address moved on: the later call draws it
  if (opened && PJ.on) pjBrief();
}
async function pjLoad() {
  clearTimeout(PJ.t);
  try {
    const d = await api('api/projects');
    PJ.list = d.missions.filter(m => !m.aside); PJ.aside = d.missions.filter(m => m.aside); PJ.projects = d.projects; PJ.at = d.now; $('#pj-error').hidden = true;
    pjRender();
  } catch (e) { const b = $('#pj-error'); b.hidden = false; b.textContent = e.message; }
  finally { if (pjShown()) PJ.t = setTimeout(function again() { if (!pjShown()) return; if (document.hidden) PJ.t = setTimeout(again, PJ_EVERY); else pjLoad(); }, PJ_EVERY); }
}
/** Draws a part only when what it shows changed: nothing moves under the finger, a field being written keeps its text. */
function pjPart(id, data, draw) {
  const sig = JSON.stringify(data), box = document.getElementById(id); if (!box || PJ.sig[id] === sig) return;
  PJ.sig[id] = sig; draw(box);
}
function pjRender() {
  const mine = pjMine(), n = s => mine.filter(m => s.includes(m.state)).length;
  const say = [[n(['wait']), '1 question', '{n} questions'], [n(['read']), '1 to read', '{n} to read'], [n(['bad']), '1 stuck', '{n} stuck'], [n(['work']), '1 under way', '{n} under way']].filter(x => x[0]).map(([v, one, many]) => pN(one, many, v));
  $('#pj-sum').textContent = say.length ? say.join(' · ') : t(mine.length ? 'Nothing under way' : 'Nothing entrusted yet');
  pjPart('pj-groups', [PJ.list.map(m => [m.id, m.state, m.title, m.project, m.steps, pilotAgo(m.at)]), PJ.aside.map(m => m.id), PJ.sel, PJ.room, PJ.projects], pjGroups);
  pjBriefDraw(); pjTable();
  if (PJ.sel) pjPane(false);
}

// ---- the list beside the conversation (a sheet on a phone) ----
const pjOver = m => ['done', 'stop'].includes(m.state);
const pjRecent = m => m.at > Date.now() / 1000 - 2 * PJ_DAY;
function pjGroups(box) {
  const groups = [['Waiting for you', m => ['wait', 'read'].includes(m.state)], ['Stuck', m => m.state === 'bad'], ['Under way', m => m.state === 'work'], ['Ended since yesterday', m => pjOver(m) && pjRecent(m), true]];
  const row = m => `<li><a href="#projects/m/${encodeURIComponent(m.id)}" class="pj-row${m.id === PJ.sel ? ' on' : ''}"${m.id === PJ.sel ? ' aria-current="true"' : ''}>
      <span class="pj-ic ${m.state}">${icon(PJ_STATE[m.state][0])}<span class="sr-only">${esc(m.word)}</span></span><span class="pj-name no-i18n">${esc(!PJ.room && m.project || m.title)}</span><span class="pj-ago">${esc(pilotAgo(m.at))}</span>
      <span class="pj-where no-i18n">${esc(!PJ.room && m.project ? m.title : m.agent)}</span>${pjBar(m)}</a></li>`;
  const gone = pjMine(PJ.aside), off = gone.length && `<details class="pj-off"${box.querySelector('.pj-off')?.open ? ' open' : ''}><summary>${esc(t('Off the list'))} <span class="no-i18n">${gone.length}</span></summary><ul>${gone.map(row).join('')}</ul></details>`;
  box.innerHTML = pjRooms(box) + (groups.map(([label, of, tidy]) => {
    const list = pjMine().filter(of); if (!list.length) return '';
    return `<section><h3>${esc(t(label))}${tidy ? `<button type="button" class="btn btn-quiet small" title="${esc(t('Take the finished missions off the list. Nothing is deleted.'))}">${esc(t('Clean up'))}</button>` : ''}</h3><ul>${list.map(row).join('')}</ul></section>`;
  }).join('') || `<p class="pj-none">${esc(t('The missions you entrust show here, with where each one stands.'))}</p>`);
  if (off) box.insertAdjacentHTML('beforeend', off);
  const b = box.querySelector('h3 button'); if (b) b.onclick = () => pjTidy(b);
  const all = !PJ.sel && !PJ.room; $('#pj-all').classList.toggle('on', all); $('#pj-all').toggleAttribute('aria-current', all);
}
/** The projects, each with its own conversation: the first ones in sight, the others folded. The number is what waits for the person. */
function pjRooms(box) {
  if (!PJ.projects.length) return '';
  const row = p => {
    const on = PJ.room.toLowerCase() === p.toLowerCase(), n = PJ.list.filter(m => m.project === p && ['wait', 'read', 'bad'].includes(m.state)).length;
    return `<li><a href="${esc(pjHome(p))}" class="pj-room${on ? ' on' : ''}"${on && !PJ.sel ? ' aria-current="true"' : ''}>${icon('folder')}<span class="pj-name no-i18n">${esc(p)}</span>${n ? `<span class="pj-ago"><span aria-hidden="true">${n}</span><span class="sr-only">${esc(pN('1 waits for you', '{n} wait for you', n))}</span></span>` : ''}</a></li>`;
  };
  const near = PJ.projects.slice(0, PJ_ROOMS), rest = PJ.projects.slice(PJ_ROOMS), open = box.querySelector('.pj-others')?.open || rest.some(p => p.toLowerCase() === PJ.room.toLowerCase());
  return `<section class="pj-rooms"><h3>${esc(t('By project'))}</h3><ul>${near.map(row).join('')}</ul>${rest.length ? `<details class="pj-others"${open ? ' open' : ''}><summary>${esc(t('Other projects'))} <span class="no-i18n">${rest.length}</span></summary><ul>${rest.map(row).join('')}</ul></details>` : ''}</section>`;
}
/** The finished missions leave the list (in a project's conversation: its own), except the sessions still open; what was taken off can come back at once. */
async function pjTidy(b) {
  b.disabled = true;
  try {
    const r = await post('api/projects/tidy', { project: PJ.room });
    if (r.ids.length) toastAction(r.say, t('Undo'), () => post('api/projects/tidy', { back: r.ids }).then(x => { toast(x.say); return pjLoad(); }).catch(e => toast(e.message))); else toast(r.say);
    await pjLoad();
  } catch (e) { toast(e.message); } finally { b.disabled = false; }
}
function pjSkeleton() { $('#pj-groups').innerHTML = '<span class="skeleton line"></span><span class="skeleton line"></span><span class="skeleton line"></span>'; }
function pjSheet(open) {
  $('#pj-side').classList.toggle('open', open); $('#pj-scrim').hidden = !open; $('#pj-pick').setAttribute('aria-expanded', String(open));
  if (open) $('#pj-side').querySelector('a')?.focus();
}

// ---- where everything stands, said at the end of the conversation when the page opens ----
/**
 * News came while the page is read. For who reads the end, where everything stands says it, up to date: in its place when nothing was
 * said since, under the news otherwise. For who reads higher up or is writing an answer, the news
 * stays a message under it. What is on the screen never moves: a button leads to what came.
 */
function pjNews(follow) {
  const b = document.getElementById('pj-brief'), th = $('#thread'), news = th.lastElementChild;
  if (!PJ.on || PJ.table || news?.dataset.channel !== 'mission') return;
  if (!follow || b?.contains(document.activeElement)) { $('#th-down').hidden = false; return; }
  if (b?.nextElementSibling === news) thKeep(() => { b.before(news); news.hidden = true; });
  else thKeep(() => pjBriefPut());
  $('#th-down').hidden = document.getElementById('pj-brief').getBoundingClientRect().top < th.getBoundingClientRect().bottom - TH_NEAR;
  state.follow = thAtEnd(th);
}
/** The page opens: where everything stands is what one reads first. */
function pjBrief() {
  const b = pjBriefPut(), th = $('#thread');
  thGo(Math.max(0, b.offsetTop - th.offsetTop - 16)); state.follow = thAtEnd(th);
}
/** Put at the end of the thread: what is written after goes under it, and it stays up to date where it is. */
function pjBriefPut() {
  let b = document.getElementById('pj-brief');
  if (!b) { b = document.createElement('section'); b.id = 'pj-brief'; b.className = 'pj-brief'; b.setAttribute('aria-label', t('Where everything stands')); }
  delete PJ.sig['pj-brief']; $('#empty')?.remove();
  const th = $('#thread'), last = th.lastElementChild === b ? b.previousElementSibling : th.lastElementChild;
  if (last?.dataset.channel === 'mission') last.hidden = true; // the news nobody answered: where everything stands says it, up to date
  th.append(b); pjBriefDraw();
  return b;
}
function pjBriefDraw() {
  if (!PJ.at) return; // the list has not arrived: nothing is said about it
  const mine = pjMine(), by = s => mine.filter(m => m.state === s), wait = by('wait'), h = new Date().getHours();
  const lines = [...by('read').slice(0, 4), ...by('bad').slice(0, 4), ...by('work').slice(0, 4), ...by('done').filter(pjRecent).slice(0, 3)];
  morningLoad(pjBriefDraw); gapsLoad(pjBriefDraw);
  const writing = document.activeElement?.matches('#pj-brief textarea') && document.activeElement.closest('.pj-ask')?.dataset.id;
  if (writing && wait.some(m => m.id === writing)) return; // an answer is being written: the rest catches up once it is sent
  thKeep(() => pjPart('pj-brief', [morningOf(), gapsOf(), aloneOf(), morningElsewhere(), wait.map(m => [m.id, m.at, m.title]), lines.map(m => [m.id, m.state, m.title, m.note]), new Date().toDateString(), h < 18, mine.length > 0, PJ.room], box => {
    const day = new Date().toLocaleDateString(LOCALE, { weekday: 'long', day: 'numeric', month: 'long' });
    if (!mine.length) {
      box.innerHTML = `<p class="pj-day">${esc(day)}</p><h3>${esc(t('What would you like to entrust?'))}</h3>
        <p class="pj-lead">${esc(t('Say it in your own words, several subjects at once if you like. Each one goes to an agent, you follow them all here, and their questions come back to you.'))}</p>
        <div class="pj-ideas">${['Compare three offers and give me a table', 'Prepare a one-page note on a subject', 'Find what is missing before a deadline'].map(x => `<button type="button" class="btn small">${esc(t(x))}</button>`).join('')}</div>`;
      box.querySelectorAll('.pj-ideas button').forEach(b => b.onclick = () => { $('#input').value = b.textContent + ' : '; autosize(); $('#input').focus(); });
      gapsDraw(box);
      return;
    }
    box.innerHTML = `<p class="pj-day">${esc(day)}</p><h3>${esc(t(h < 18 ? 'Good morning. Here is where everything stands.' : 'Good evening. Here is where everything stands.'))}</h3><div class="pj-asks"></div>
      ${lines.length ? `<ul class="pj-lines">${lines.map(m => `<li data-mark="${esc(m.id)}"><a href="#projects/m/${encodeURIComponent(m.id)}">${pjMark(m)}<span class="pj-line no-i18n"><b>${esc(m.title)}</b>${m.note && m.state !== 'work' ? `<span>${esc(m.note)}</span>` : ''}</span></a></li>`).join('')}</ul>` : ''}`;
    const asks = box.querySelector('.pj-asks');
    for (const m of wait) asks.append(pjAsk(m));
    if (!wait.length) asks.remove();
    morningDraw(box); aloneDraw(box); gapsDraw(box);
  }));
}
/** One question, answered where it is read: an agent's session as in To handle (its options, its permissions), or an objective's. */
function pjAsk(m) {
  const box = document.createElement('div'); box.className = 'pj-ask'; box.dataset.id = box.dataset.mark = m.id;
  if (m.session) {
    const list = Object.assign(document.createElement('ul'), { className: 'inbox-list' });
    list.append(inboxRow({ kind: 'agent', id: m.session.id, ts: m.at, x: m.session })); box.append(list); return box;
  }
  const head = `<p class="pj-ask-of no-i18n">${esc([m.project, m.agent].filter(Boolean).join(' · '))}</p><h4 class="no-i18n">${esc(m.title)}</h4>${m.note ? `<p class="no-i18n">${esc(m.note)}</p>` : ''}`;
  if (m.link) { box.innerHTML = `${head}<div class="pj-ask-acts"><a class="btn btn-primary small" href="${esc(m.link)}">${esc(t('Look and decide'))}</a></div>`; return box; }
  box.innerHTML = `${head}<form><textarea rows="3" class="no-i18n" aria-label="${esc(t('Your answer'))}"></textarea><div class="pj-ask-acts"><button class="btn btn-primary small" type="submit">${esc(t('Send'))}</button></div></form>`;
  const ta = box.querySelector('textarea'); ta.value = PJ.say.get(m.id) ?? m.ask?.text ?? '';
  ta.oninput = () => PJ.say.set(m.id, ta.value);
  box.querySelector('form').onsubmit = e => { e.preventDefault(); pjAct(m.id, 'answer', ta.value, e.submitter).then(ok => { if (ok) PJ.say.delete(m.id); }); };
  return box;
}

/** A decision, sent to whoever carries the mission out. @returns whether it went through */
async function pjAct(id, act, text = '', b = null) {
  if (b) b.disabled = true;
  try {
    const r = await post(`api/projects/missions/${encodeURIComponent(id)}/${act}`, { text });
    toast(r.say); refreshStatus();
    await pjLoad();
    if (act === 'aside') { if (PJ.sel === id) pjGo(''); toastAction(r.say, t('Undo'), () => pjAct(id, 'back')); } else if (r.id !== id) pjGo(r.id); else if (PJ.sel === id) await pjOpen(id);
    return true;
  } catch (e) { toast(e.message); return false; } finally { if (b) b.disabled = false; }
}

/** The message under way is about one mission: its title goes with it (send() asks pjSaid). */
function pjAbout(id) {
  PJ.about = id; const box = $('#pj-about'), m = pjOf(id); if (!box) return;
  box.hidden = !m; if (!m) return;
  box.innerHTML = `<span>${esc(t('About:'))} <b class="no-i18n">${esc(m.title)}</b></span><button type="button" class="btn btn-quiet icon small" aria-label="${esc(t('Write about everything'))}" title="${esc(t('Write about everything'))}">${icon('x')}</button>`;
  box.querySelector('button').onclick = () => { pjAbout(''); $('#input').focus(); };
}
function pjSaid(text) {
  const m = PJ.on && PJ.about ? pjOf(PJ.about) : null;
  if (PJ.on && PJ.table) { PJ.table = false; history.replaceState(null, '', PJ.sel ? location.hash : pjHome(PJ.room)); pjTabs(); }
  if (!m || !text) return text;
  pjAbout(''); return `« ${m.title} » : ${text}`;
}

function pjTabs() {
  $('#view-projects').classList.toggle('tabled', PJ.table); $('#pj-table').hidden = !PJ.table;
  document.querySelectorAll('#pj-switch button').forEach(b => { const on = (b.dataset.pj === 'table') === PJ.table; b.classList.toggle('on', on); b.setAttribute('aria-pressed', String(on)); });
  if (PJ.table) pjTable();
}
function projectsNext() {
  const sec = document.createElement('section');
  sec.id = 'view-projects'; sec.className = 'view projects-view'; sec.hidden = true; sec.setAttribute('aria-labelledby', 'pj-title');
  sec.innerHTML = `<div id="pj-scrim" class="pj-scrim" hidden></div>
    <aside id="pj-side" class="pj-side" aria-label="${esc(t('Missions'))}"><h2>${esc(t('Projects'))}</h2><a id="pj-all" class="pj-all" href="#projects">${esc(t('All the missions'))}</a><div id="pj-groups" class="pj-groups"></div></aside>
    <div id="pj-mid" class="pj-mid chat-view">
      <header class="pj-bar"><button id="pj-pick" class="pj-pick" type="button" aria-haspopup="true" aria-expanded="false" aria-controls="pj-side"><span id="pj-title" class="pj-title"><span id="pj-name">${esc(t('Projects'))}</span>${icon('chevron-down')}</span><span id="pj-sum" class="pj-sum"></span></button>
        <div id="pj-switch" class="seg" role="group" aria-label="${esc(t('What the page shows'))}"><button type="button" data-pj="talk">${esc(t('Conversation'))}</button><button type="button" data-pj="table">${esc(t('Table'))}</button></div></header>
      <p id="pj-error" class="pj-error error" role="status" hidden></p>
      <div id="pj-table" class="pj-table" hidden></div>
      <div id="pj-foot" class="pj-foot"><p>${esc(t('Nothing is sent, published or deleted without your agreement.'))}</p></div>
    </div>
    <aside id="pj-pane" class="pj-pane" aria-label="${esc(t('Mission'))}" tabindex="-1" hidden></aside>`;
  $('#view-agents').before(sec);
  VIEWS.projects = loadProjects; pjVoiceSetup();
  $('#composer').insertAdjacentHTML('afterbegin', '<div id="pj-about" class="pj-about" hidden></div>');
  $('#pj-pick').onclick = () => pjSheet(!$('#pj-side').classList.contains('open'));
  $('#pj-scrim').onclick = () => { pjSheet(false); $('#pj-pick').focus(); };
  $('#pj-switch').onclick = e => { const b = e.target.closest('button'); if (!b) return; PJ.table = b.dataset.pj === 'table'; if (location.hash.startsWith('#projects/m/')) pjTabs(); else pjGo(''); };
  sec.addEventListener('keydown', e => {
    if (e.key !== 'Escape' || e.defaultPrevented || e.target.closest('textarea, input, select')) return;
    if ($('#pj-side').classList.contains('open')) { pjSheet(false); $('#pj-pick').focus(); } else if (PJ.sel) pjGo('');
  });
  $('#pj-side').addEventListener('click', e => { if (e.target.closest('a')) pjSheet(false); });
}
