// The tasks: loading, filters, the board, the list, the overview.

// ---- tasks board ----
const PRIO = { 1: 'Critical', 2: 'High', 3: 'Normal', 4: 'Low', 5: 'Someday' };
const BICON = { due: icon('calendar'), load: icon('timer'), check: icon('square-check-big'), lock: icon('lock'), warn: icon('triangle-alert'), cal: icon('calendar-days') };
const boardPrefs = (() => { try { return JSON.parse(localStorage.getItem(LSK + 'talixio.board') || '{}'); } catch { return {}; } })();
const saveBoardPrefs = () => { try { localStorage.setItem(LSK + 'talixio.board', JSON.stringify(boardPrefs)); } catch {} };
const fmtH = h => h == null ? '' : h === 0 ? '0h' : h >= 7 && h % 7 === 0 ? `${h / 7}d` : h < 1 ? `${Math.round(h * 60)}m` : `${+h.toFixed(2)}h`;
const fmtDay = d => { if (!d) return ''; const t = new Date(d + 'T12:00:00'); return t.toLocaleDateString(LOCALE, { day: 'numeric', month: 'short', ...(t.getFullYear() !== new Date().getFullYear() ? { year: 'numeric' } : {}) }); };
const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const dueClass = c => { if (!c.due_date || c.status === 'done') return ''; const t = today(); if (c.due_date < t) return 'late'; const soon = new Date(); soon.setDate(soon.getDate() + 3); return c.due_date <= soon.toISOString().slice(0, 10) ? 'soon' : ''; };
const board = { cards: [], refs: {}, statuses: {} };

// The board view chosen now. A load still on its way when another view is chosen (the 30 s refresh, a quick second
// click) draws nothing: it used to draw its view over the newer one (1.70.0).
const boardMode = () => ['overall', 'calendar', 'today', 'week', 'list'].includes(boardPrefs.mode) ? boardPrefs.mode : 'board';
async function loadBoard() {
  if ([...document.querySelectorAll('#board-filters input, #board-filters select')].some(e => e.value && e.selectedIndex !== 0)) $('#board-filters').classList.add('open'); // a filter in use stays in sight on a phone
  if (!state.spaces.length) await loadSpaces();
  if (boardPrefs.space === undefined) boardPrefs.space = String(state.space);
  const sel = $('#board-space');
  sel.innerHTML = `<option value="">All spaces</option>` + state.spaces.filter(x => !x.archived || String(x.id) === boardPrefs.space).map(x => `<option value="${x.id}">${esc(x.name)}</option>`).join('');
  if (![...sel.options].some(o => o.value === boardPrefs.space)) boardPrefs.space = '0';
  sel.value = boardPrefs.space;
  sel.onchange = () => { boardPrefs.space = sel.value; boardPrefs.tag = ''; saveBoardPrefs(); loadBoard(); };
  const mode = boardMode();
  document.querySelectorAll('#view-board .seg button[data-mode]').forEach(b => { b.classList.toggle('on', b.dataset.mode === mode); b.setAttribute('aria-selected', b.dataset.mode === mode); b.onclick = () => { boardPrefs.mode = b.dataset.mode; saveBoardPrefs(); loadBoard(); }; });
  bindBoardFilters(mode);
  $('#board-new').onclick = () => openCard(null, { space: boardPrefs.space === '' ? state.space : +boardPrefs.space });
  $('#board-trash').onclick = showBoardTrash;
  $('#board-changes').onclick = showBoardChanges;
  const sp = boardPrefs.space === '' ? '' : `space=${boardPrefs.space}`;
  if (mode === 'overall') { const d = await api('api/board/portfolio'); if (boardMode() !== mode) return; await renderOverall(d); } // arbitration is across all spaces
  else if (mode === 'calendar') await renderCalendar();
  else if (mode === 'today') await renderToday();
  else if (mode === 'week') await renderWeek();
  else {
    const d = await api(`api/board?${sp}`);
    if (boardMode() !== mode) return;
    Object.assign(board, d);
    boardTags(d.tags || {});
    mode === 'list' ? renderTaskList() : renderBoard();
  }
  if (mode !== 'list') { listSel.clear(); $('#list-bulk')?.remove(); }
  sel.hidden = mode === 'overall';
  clearTimeout(loadBoard.t);
  loadBoard.t = setTimeout(() => { if (location.hash.startsWith('#board') && !listSel.size && !$('#card-dialog').open && !$('#move-sheet').open && !document.querySelector('.dragging, .qadd.typing, .qa-in:focus, #board.picking')) loadBoard().catch(() => {}); }, 30000);
}

/* Filters shared by the Today, Board, List, Week and Month views: words, one tag, a priority floor; the board can also be sorted. */
const boardFiltered = () => !!(boardPrefs.q || boardPrefs.tag || boardPrefs.prio);
function cardMatches(c) {
  const P = boardPrefs;
  if (P.tag && !(c.tags || []).includes(P.tag)) return false;
  if (P.prio && c.priority > +P.prio) return false;
  if (P.q) {
    const hay = fold([c.code, c.title, c.body, c.location, ...(c.tags || []).map(x => '#' + x)].join(' '));
    if (!fold(P.q).split(/\s+/).filter(Boolean).every(w => hay.includes(w))) return false;
  }
  return true;
}
/** Agenda events have no tag or priority: they show only while those filters are off, and must match the words. */
function eventMatches(e) {
  if (boardPrefs.tag || boardPrefs.prio) return false;
  const hay = fold(`${e.title} ${e.location || ''}`);
  return fold(boardPrefs.q).split(/\s+/).filter(Boolean).every(w => hay.includes(w));
}
/** Keeps the cards that pass the filters, and says how many were left out. */
function filterCards(cards) {
  const shown = cards.filter(cardMatches);
  const cnt = $('#board-count');
  cnt.textContent = boardFiltered() ? t('{a} of {b} tasks', { a: shown.length, b: cards.length }) : '';
  return shown;
}
function sortCards(cards) {
  const k = boardPrefs.bsort, due = c => (c.due_date || c.start_date || '9999') + (c.start_time || '99');
  if (k === 'prio') return [...cards].sort((a, b) => a.priority - b.priority || due(a).localeCompare(due(b)));
  if (k === 'due') return [...cards].sort((a, b) => due(a).localeCompare(due(b)) || a.priority - b.priority);
  if (k === 'title') return [...cards].sort((a, b) => a.title.localeCompare(b.title, LOCALE));
  return cards;
}
/** Tag picker: type to find among all the tags (most used first), plus the few most used as one-click chips. */
function boardTags(counts) {
  const names = Object.keys(counts).sort((a, b) => counts[b] - counts[a] || a.localeCompare(b));
  $('#board-tag-list').innerHTML = names.map(x => `<option value="${esc(x)}">${counts[x]}</option>`).join('');
  boardTags.known = new Set(names);
  const top = $('#board-tag-top');
  top.innerHTML = boardPrefs.tag ? `<button type="button" class="tag on" data-tag="" title="Remove this filter">#<span class="no-i18n">${esc(boardPrefs.tag)}</span> ✕</button>`
    : names.slice(0, 5).map(x => `<button type="button" class="tag" data-tag="${esc(x)}">#<span class="no-i18n">${esc(x)}</span> <small>${counts[x]}</small></button>`).join('');
  top.querySelectorAll('[data-tag]').forEach(b => b.onclick = () => setBoardTag(b.dataset.tag));
}
const tagCounts = cards => { const n = {}; for (const c of cards) for (const x of c.tags || []) n[x] = (n[x] || 0) + 1; return n; };
function setBoardTag(tag) { boardPrefs.tag = String(tag || '').replace(/^#+/, '').trim().toLowerCase(); $('#board-tag').value = ''; saveBoardPrefs(); loadBoard(); }
function bindBoardFilters(mode) {
  const P = boardPrefs, q = $('#board-q'), tag = $('#board-tag'), prio = $('#board-prio'), sort = $('#board-sort');
  if (P.lprio && !P.prio) { P.prio = P.lprio; } delete P.lprio; // the list's own priority filter moved here
  $('#board-filters').hidden = mode === 'overall';
  sort.hidden = mode !== 'board';
  if (document.activeElement !== q) q.value = P.q || '';
  q.oninput = () => { clearTimeout(loadBoard.qt); loadBoard.qt = setTimeout(() => { P.q = q.value.trim(); saveBoardPrefs(); loadBoard(); }, 250); };
  tag.placeholder = P.tag ? t('# Other tag') : t('# Tag');
  tag.oninput = () => { const v = tag.value.replace(/^#+/, '').trim().toLowerCase(); if (boardTags.known?.has(v)) setBoardTag(v); };
  tag.onkeydown = e => { if (e.key === 'Enter' && tag.value.trim()) { e.preventDefault(); setBoardTag(tag.value); } else if (e.key === 'Escape') tag.value = ''; };
  prio.value = P.prio || ''; prio.onchange = () => { P.prio = prio.value; saveBoardPrefs(); loadBoard(); };
  sort.value = P.bsort || ''; sort.onchange = () => { P.bsort = sort.value; saveBoardPrefs(); loadBoard(); };
  $('#board-clear').hidden = !boardFiltered();
  $('#board-clear').onclick = () => { P.q = ''; P.tag = ''; P.prio = ''; q.value = ''; saveBoardPrefs(); loadBoard(); };
  $('#board-count').textContent = '';
}

function cardHtml(c, opts = {}) {
  const sp = spaceOf(c.space), waits = c.depends_on.filter(d => board.refs[d] && board.refs[d].status !== 'done' && !board.refs[d].deleted_at);
  const warn = c.warnings.filter(w => w.kind !== 'waiting' && w.kind !== 'overdue');
  const bits = [];
  if (c.start_time) bits.push(`<span class="kb ${dueClass(c)}" title="${esc(c.start_time)}${c.end_time ? '–' + esc(c.end_time) : ''}">${BICON.due}${fmtDay(c.start_date || c.due_date)} ${esc(c.start_time)}</span>`);
  else if (c.due_date) bits.push(`<span class="kb ${dueClass(c)}" title="${esc(t('Due {b}{c}', { b: c.due_date, c: c.start_date ? t(', starts') + ' ' + c.start_date : '' }))}">${BICON.due}${fmtDay(c.due_date)}</span>`);
  if (c.estimate_hours != null || c.spent_hours) bits.push(`<span class="kb${c.estimate_hours && c.spent_hours > c.estimate_hours ? ' late' : ''}" title="Workload${c.spent_hours ? ': ' + fmtH(c.spent_hours) + ' spent' : ''}${c.estimate_hours != null ? ' of ' + fmtH(c.estimate_hours) + ' planned' : ''}">${BICON.load}${c.spent_hours ? fmtH(c.spent_hours) + '/' : ''}${fmtH(c.estimate_hours) || '?'}</span>`);
  if (c.checklist.total) bits.push(`<span class="kb${c.checklist.done === c.checklist.total ? ' ok' : ''}" title="Checklist">${BICON.check}${c.checklist.done}/${c.checklist.total}</span>`);
  if (waits.length) bits.push(`<span class="kb wait" title="Waits for ${esc(waits.map(d => board.refs[d].code + ' ' + board.refs[d].title).join(', '))}">${BICON.lock}${esc(waits.map(d => board.refs[d].code).join(', '))}</span>`);
  if (warn.length) bits.push(`<span class="kb late" title="${esc(warn.map(w => w.text).join('\n'))}">${BICON.warn}</span>`);
  if (c.in_calendar) bits.push(`<span class="kb" title="Shown in your calendar">${BICON.cal}</span>`);
  return `<div class="kc-top"><span class="code">${esc(c.code)}</span>${opts.space ? `<span class="kc-space"><i style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i>${esc(sp.name)}</span>` : ''}<span class="prio p${c.priority}" title="P${c.priority} · ${PRIO[c.priority]}">P${c.priority}</span></div>
    <div class="kc-title">${esc(c.title)}</div>${bits.length ? `<div class="kc-meta">${bits.join('')}</div>` : ''}${c.tags.length ? `<div class="kc-tags">${c.tags.map(t => `<span>#${esc(t)}</span>`).join('')}</div>` : ''}`;
}

function renderBoard() {
  const root = $('#board'); root.className = 'board'; root.innerHTML = '';
  $('#board-summary').hidden = true;
  const all = boardPrefs.space === '', shown = sortCards(filterCards(board.cards));
  if (all && board.cards.length) {
    // one row per space, so each space's work stays readable side by side
    root.className = 'board lanes';
    const ids = [...new Set(shown.map(c => c.space))].sort((x, y) => state.spaces.findIndex(s => s.id === x) - state.spaces.findIndex(s => s.id === y));
    const hidden = new Set(boardPrefs.lanesHidden || []);
    for (const sid of ids) {
      const sp = spaceOf(sid), cards = shown.filter(c => c.space === sid);
      const open = cards.filter(c => c.status !== 'done'), load = open.reduce((a, c) => a + Math.max(0, (c.estimate_hours || 0) - (c.spent_hours || 0)), 0);
      const lane = document.createElement('section'); lane.className = 'klane' + (hidden.has(sid) ? ' folded' : ''); lane.dataset.space = sid;
      lane.innerHTML = `<button type="button" class="klane-h" title="Fold or unfold this space" aria-expanded="${!hidden.has(sid)}"><span class="chev" aria-hidden="true">▾</span><i style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i><b class="no-i18n">${esc(sp.name)}</b><span class="muted small">${t('{a} open', { a: open.length })}${load ? ' · ' + fmtH(Math.round(load * 4) / 4) : ''}</span></button><div class="klane-row"></div>`;
      lane.querySelector('.klane-h').onclick = () => { hidden.has(sid) ? hidden.delete(sid) : hidden.add(sid); boardPrefs.lanesHidden = [...hidden]; saveBoardPrefs(); lane.classList.toggle('folded'); lane.querySelector('.klane-h').setAttribute('aria-expanded', !hidden.has(sid)); };
      const row = lane.querySelector('.klane-row');
      for (const [st, label] of Object.entries(board.statuses)) row.append(boardCol(st, label, cards.filter(c => c.status === st), sid, root));
      root.append(lane);
    }
    if (!ids.length) root.append(Object.assign(document.createElement('p'), { className: 'muted', textContent: t('No task matches these filters.') }));
    return;
  }
  for (const [st, label] of Object.entries(board.statuses)) root.append(boardCol(st, label, shown.filter(c => c.status === st), all ? null : +boardPrefs.space, root));
  // 1.235.0: a phone shows one column at a time: the first time, the one in progress or to do, not an empty « Ideas »
  if (isPhone() && !board.aimed && shown.length) {
    board.aimed = true;
    const st = ['doing', 'todo', ...Object.keys(board.statuses)].find(s => shown.some(c => c.status === s)), col = root.querySelector(`.kcol[data-status="${st}"]`);
    if (col) root.scrollLeft += col.getBoundingClientRect().left - root.getBoundingClientRect().left - parseFloat(getComputedStyle(root).paddingLeft);
  }
  if (!board.cards.length) {
    $('#board-summary').hidden = false;
    $('#board-summary').innerHTML = '<p class="muted small">No tasks yet. Add one in a column, or ask in the chat: <q>add a task: repaint the kitchen before December, about 2 days</q>.</p>';
  }
}

/** One status column of the board (of one space's row when all spaces are shown). space: where tasks added or dropped here go. */
function boardCol(st, label, cards, space, root) {
  const load = cards.reduce((a, c) => a + (c.estimate_hours || 0), 0);
  const col = document.createElement('section');
  col.className = `kcol s-${st}`; col.dataset.status = st;
  col.innerHTML = `<header><b>${label}</b><span class="muted small">${cards.length}${load ? ' · ' + fmtH(load) : ''}</span></header><div class="kcards"></div>`;
  const list = col.querySelector('.kcards');
  for (const c of cards) {
    const el = document.createElement('article');
    el.className = `kcard p${c.priority}`; el.dataset.id = c.id; el.dataset.space = c.space; el.draggable = !coarse(); el.tabIndex = 0;
    el.innerHTML = cardHtml(c, { space: space == null }) + '<button type="button" class="icon-btn kmore" aria-label="More actions" title="More actions">⋯</button>';
    el.querySelector('.kmore').onclick = e => { e.stopPropagation(); openMoveSheet(c); };
    bindLongPress(el, () => openMoveSheet(c));
    el.onclick = () => openCard(c.id);
    el.onkeydown = e => { if (e.key === 'Enter' && e.target === el) openCard(c.id); };
    el.ondragstart = e => { el.classList.add('dragging'); e.dataTransfer.setData('text/plain', String(c.id)); e.dataTransfer.effectAllowed = 'move'; };
    el.ondragend = () => { el.classList.remove('dragging'); document.querySelectorAll('.kdrop').forEach(x => x.remove()); };
    list.append(el);
  }
  if (!cards.length) list.innerHTML = `<p class="kempty muted small">${st === 'idea' ? 'Ideas for later' : st === 'blocked' ? 'Nothing blocked' : st === 'done' ? 'Done in the last 2 weeks' : 'Nothing here'}</p>`;
  // drag and drop between and within columns (and between the rows of spaces)
  const marker = () => { let m = col.querySelector('.kdrop'); if (!m) { m = document.createElement('div'); m.className = 'kdrop'; } return m; };
  const beforeEl = y => [...list.querySelectorAll('.kcard:not(.dragging)')].find(k => { const r = k.getBoundingClientRect(); return y < r.top + r.height / 2; });
  col.ondragover = e => { e.preventDefault(); const b = beforeEl(e.clientY); const m = marker(); document.querySelectorAll('.kdrop').forEach(x => x !== m && x.remove()); b ? list.insertBefore(m, b) : list.append(m); };
  col.ondragleave = e => { if (!col.contains(e.relatedTarget)) col.querySelector('.kdrop')?.remove(); };
  col.ondrop = async e => {
    e.preventDefault();
    const id = +e.dataTransfer.getData('text/plain'); const b = beforeEl(e.clientY);
    col.querySelector('.kdrop')?.remove();
    if (!id) return;
    const c = board.cards.find(x => x.id === id);
    try {
      if (c && space != null && c.space !== space) { const r = await post(`api/board/${id}`, { space, version: c.version }); toast(t('{a} moved to {b}: now {c}', { a: c.code, b: spaceOf(space).name, c: r.card.code })); }
      await post(`api/board/${id}/move`, { status: st, before: b ? +b.dataset.id : null });
    } catch (err) { toast(err.message); }
    loadBoard();
  };
  if (space != null) col.append(quickAdd({ compact: true, placeholder: '+ Add a task', label: `Add a task to ${label}`, defaults: () => ({ space, status: st }),
    onAdded: () => loadBoard().then(() => root.querySelector(`${root.classList.contains('lanes') ? `.klane[data-space="${space}"] ` : ''}.kcol.s-${st} .qa-in`)?.focus()) }));
  return col;
}

/** List: every task as a row, with quick views, filters, grouping, and changes to several tasks at once. */
const listSel = new Set();
const LIST_VIEWS = { all: 'All', week: 'This week', urgent: 'Critical & high', waiting: 'Waiting', nodate: 'No date' };
const LIST_SORT = { code: 'Code', title: 'Title', space: 'Space', prio: 'Prio', due: 'Due', load: 'Load', status: 'Status' };
function listWaits(c) { return c.status === 'blocked' || c.depends_on.some(d => board.refs[d] && board.refs[d].status !== 'done' && !board.refs[d].deleted_at); }
function listDueGroup(c) {
  if (c.status === 'done') return 'Done';
  const d = c.due_date || c.start_date, t0 = today();
  if (!d) return 'No date';
  if (d < t0) return 'Overdue';
  if (d === t0) return 'Today';
  return d <= addDays(t0, 6) ? 'Next 7 days' : 'Later';
}
function renderTaskList() {
  const root = $('#board'); root.className = 'tlist'; root.innerHTML = '';
  $('#board-summary').hidden = true;
  const P = boardPrefs, all = P.space === '';
  P.lview = LIST_VIEWS[P.lview] ? P.lview : 'all'; P.lsort ||= 'due'; P.lgroup ||= 'due';
  const t0 = today(), week = addDays(t0, 6);
  const known = new Set(board.cards.map(c => c.id)); [...listSel].forEach(id => known.has(id) || listSel.delete(id));
  let cards = filterCards(board.cards).filter(c => {
    if (P.lstatus === 'open' || !P.lstatus) { if (c.status === 'done') return false; } else if (P.lstatus !== 'any' && c.status !== P.lstatus) return false;
    const d = c.due_date || c.start_date;
    return P.lview === 'week' ? c.status !== 'done' && d && d <= week
      : P.lview === 'urgent' ? c.priority <= 2 && c.status !== 'done'
      : P.lview === 'waiting' ? c.status !== 'done' && listWaits(c)
      : P.lview === 'nodate' ? !d && c.status !== 'done' : true;
  });
  const st = Object.keys(board.statuses), dir = P.ldesc ? -1 : 1;
  const key = {
    code: c => c.code, title: c => c.title.toLowerCase(), space: c => spaceOf(c.space).name.toLowerCase(), prio: c => c.priority,
    due: c => (c.due_date || c.start_date || '9999') + (c.start_time || '99'), load: c => c.estimate_hours ?? 1e9, status: c => st.indexOf(c.status),
  }[P.lsort] || (c => c.code);
  cards.sort((a, b) => { const x = key(a), y = key(b); return (x < y ? -1 : x > y ? 1 : a.priority - b.priority || a.id - b.id) * dir; });

  // toolbar: quick views, filters, grouping
  const bar = document.createElement('div'); bar.className = 'tl-bar';
  bar.innerHTML = `<div class="tl-views" role="group" aria-label="Quick views">${Object.entries(LIST_VIEWS).map(([k, v]) => `<button type="button" class="fchip${P.lview === k ? ' on' : ''}" data-v="${k}" aria-pressed="${P.lview === k}">${v}</button>`).join('')}</div>
    <div class="tl-filters">
      <label>Status <select class="small" data-f="lstatus"><option value="open">Not done</option><option value="any">All</option>${st.map(k => `<option value="${k}">${board.statuses[k]}</option>`).join('')}</select></label>
      <label>Group by <select class="small" data-f="lgroup"><option value="due">Due date</option><option value="status">Status</option><option value="space">Space</option><option value="prio">Priority</option><option value="none">Nothing</option></select></label>
    </div>`;
  bar.querySelectorAll('[data-v]').forEach(b => b.onclick = () => { P.lview = b.dataset.v; saveBoardPrefs(); renderTaskList(); });
  bar.querySelectorAll('select[data-f]').forEach(x => { x.value = P[x.dataset.f] || x.options[0].value; x.onchange = () => { P[x.dataset.f] = x.value; saveBoardPrefs(); renderTaskList(); }; });
  root.append(bar);
  root.append(quickAdd({ placeholder: 'Add a task: call Alex tomorrow 9am #sales', showSpace: all, defaults: () => ({ space: all ? state.space : +P.space }), onAdded: () => loadBoard().then(() => root.querySelector('.qa-in')?.focus()) }));

  const head = document.createElement('div'); head.className = 'tl-row tl-head' + (all ? '' : ' one');
  const allOn = cards.length && cards.every(c => listSel.has(c.id));
  head.innerHTML = `<span><input type="checkbox" aria-label="Select all shown"${allOn ? ' checked' : ''}></span>` + Object.entries(LIST_SORT).filter(([k]) => all || k !== 'space')
    .map(([k, v]) => `<button type="button" class="tl-sort c-${k}${P.lsort === k ? ' on' : ''}" data-s="${k}" aria-sort="${P.lsort === k ? (P.ldesc ? 'descending' : 'ascending') : 'none'}"><span>${v}</span>${P.lsort === k ? (P.ldesc ? ' ↓' : ' ↑') : ''}</button>`).join('');
  head.querySelector('input').onchange = e => { cards.forEach(c => e.target.checked ? listSel.add(c.id) : listSel.delete(c.id)); renderTaskList(); };
  head.querySelectorAll('[data-s]').forEach(b => b.onclick = () => { if (P.lsort === b.dataset.s) P.ldesc = !P.ldesc; else { P.lsort = b.dataset.s; P.ldesc = false; } saveBoardPrefs(); renderTaskList(); });
  const table = document.createElement('div'); table.className = 'tl-table'; table.setAttribute('role', 'list');
  table.append(head);

  const row = c => {
    const sp = spaceOf(c.space), el = document.createElement('div');
    el.className = `tl-row p${c.priority}${listSel.has(c.id) ? ' sel' : ''}${c.status === 'done' ? ' done' : ''}${all ? '' : ' one'}`; el.dataset.id = c.id; el.tabIndex = 0; el.setAttribute('role', 'listitem');
    const waits = listWaits(c), due = c.due_date || c.start_date;
    el.innerHTML = `<span><input type="checkbox" aria-label="Select ${esc(c.code)}"${listSel.has(c.id) ? ' checked' : ''}></span>
      <span class="c-code code">${esc(c.code)}</span>
      <span class="c-title"><b class="no-i18n">${esc(c.title)}</b>${waits && c.status !== 'blocked' ? `<span class="kb wait" title="Waits for another task">${BICON.lock}</span>` : ''}${c.tags.map(x => `<small class="no-i18n">#${esc(x)}</small>`).join('')}</span>
      ${all ? `<span class="c-space"><i style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i><span class="no-i18n">${esc(sp.name)}</span></span>` : ''}
      <span class="c-prio"><span class="prio p${c.priority}" title="${PRIO[c.priority]}">P${c.priority}</span></span>
      <span class="c-due ${dueClass(c)}">${due ? fmtDay(due) + (c.start_time ? ' ' + esc(c.start_time) : '') : '<span class="muted">—</span>'}</span>
      <span class="c-load">${c.estimate_hours != null || c.spent_hours ? (c.spent_hours ? fmtH(c.spent_hours) + '/' : '') + (fmtH(c.estimate_hours) || '?') : ''}</span>
      <span class="c-status"><select class="small" aria-label="Status of ${esc(c.code)}">${st.map(k => `<option value="${k}"${k === c.status ? ' selected' : ''}>${board.statuses[k]}</option>`).join('')}</select></span>`;
    const box = el.querySelector('input');
    box.onclick = e => e.stopPropagation();
    box.onchange = () => { box.checked ? listSel.add(c.id) : listSel.delete(c.id); el.classList.toggle('sel', box.checked); listBulk(); };
    const sel = el.querySelector('select');
    sel.onclick = e => e.stopPropagation();
    sel.onchange = async () => { try { await post(`api/board/${c.id}/move`, { status: sel.value }); } catch (e) { toast(e.message); } loadBoard(); };
    el.onclick = () => openCard(c.id);
    el.onkeydown = e => {
      if (e.target !== el) return;
      if (e.key === 'Enter') openCard(c.id);
      else if (e.key === 'x' || e.key === ' ') { e.preventDefault(); box.click(); box.onchange(); }
      else if (e.key === 'ArrowDown' || e.key === 'j') { e.preventDefault(); el.nextElementSibling?.focus?.(); }
      else if (e.key === 'ArrowUp' || e.key === 'k') { e.preventDefault(); el.previousElementSibling?.matches('.tl-row:not(.tl-head)') && el.previousElementSibling.focus(); }
    };
    return el;
  };
  const groupOf = {
    due: listDueGroup, status: c => board.statuses[c.status], space: c => spaceOf(c.space).name, prio: c => `P${c.priority} · ${PRIO[c.priority]}`, none: () => '',
  }[P.lgroup] || (() => '');
  const order = P.lgroup === 'due' ? ['Overdue', 'Today', 'Next 7 days', 'Later', 'No date', 'Done'] : null;
  const groups = new Map();
  for (const c of cards) { const g = groupOf(c); if (!groups.has(g)) groups.set(g, []); groups.get(g).push(c); }
  const names = order ? order.filter(g => groups.has(g)) : P.lgroup === 'status' ? st.map(k => board.statuses[k]).filter(g => groups.has(g)) : P.lgroup === 'prio' ? [...groups.keys()].sort() : [...groups.keys()];
  for (const g of names) {
    const list = groups.get(g);
    if (g) {
      const h = document.createElement('div'); h.className = 'tl-group' + (g === 'Overdue' ? ' late' : '');
      const load = list.reduce((a, c) => a + Math.max(0, (c.estimate_hours || 0) - (c.spent_hours || 0)), 0);
      h.innerHTML = `<b${P.lgroup === 'space' ? ' class="no-i18n"' : ''}>${esc(g)}</b><span class="muted small">${list.length}${load ? ' · ' + fmtH(Math.round(load * 4) / 4) : ''}</span>`;
      table.append(h);
    }
    list.forEach(c => table.append(row(c)));
  }
  root.append(table);
  if (!cards.length) root.append(Object.assign(document.createElement('p'), { className: 'muted tl-empty', textContent: board.cards.length ? t('No task matches these filters.') : t('No tasks yet.') }));
  listBulk();
}

/** The bar of actions on the selected rows of the list. */
function listBulk() {
  let bar = $('#list-bulk');
  if (!listSel.size) { bar?.remove(); return; }
  const P = boardPrefs;
  if (!bar) {
    bar = document.createElement('div'); bar.id = 'list-bulk'; bar.className = 'tl-bulk'; bar.setAttribute('role', 'toolbar'); bar.setAttribute('aria-label', 'Selected tasks');
    $('#view-board').append(bar);
  }
  bar.innerHTML = `<b class="tl-n"></b>
    <select class="small" data-b="status" aria-label="Set status"><option value="">Set status…</option>${Object.entries(board.statuses).map(([k, v]) => `<option value="${k}">${v}</option>`).join('')}</select>
    <label class="tl-date"><span>Reschedule</span> <input class="small" type="date" data-b="due" aria-label="New due date"></label>
    <select class="small" data-b="priority" aria-label="Priority"><option value="">Priority…</option>${Object.entries(PRIO).map(([k, v]) => `<option value="${k}">P${k} · ${v}</option>`).join('')}</select>
    <select class="small" data-b="space" aria-label="Move to space"><option value="">Move to space…</option>${state.spaces.filter(x => !x.archived).map(x => `<option value="${x.id}">${esc(x.name)}</option>`).join('')}</select>
    <form class="tl-tag"><input data-b="tag" placeholder="Add a tag" aria-label="Add a tag" autocomplete="off" size="9"><button class="btn small" type="submit">Add</button></form>
    <button type="button" class="btn small btn-quiet danger" data-b="trash">Move to trash</button>
    <button type="button" class="icon-btn" data-b="clear" aria-label="Clear the selection" title="Clear the selection (Esc)">✕</button>`;
  bar.querySelector('.tl-n').textContent = t('{a} selected', { a: listSel.size });
  const run = async (label, fn) => {
    const ids = [...listSel]; let ok = 0, err = '';
    bar.classList.add('busy');
    for (const id of ids) { const c = board.cards.find(x => x.id === id); if (!c) continue; try { await fn(c); ok++; } catch (e) { err = `${c.code}: ${e.message}`; } }
    bar.classList.remove('busy');
    if (err) toast(err); else toast(t(label, { a: ok }));
    return ids;
  };
  const upd = body => c => post(`api/board/${c.id}`, { ...body, version: c.version });
  const done = () => { listSel.clear(); loadBoard(); };
  bar.querySelector('[data-b=status]').onchange = async e => { const v = e.target.value; if (!v) return; await run('{a} task(s) updated', c => post(`api/board/${c.id}/move`, { status: v })); done(); };
  bar.querySelector('[data-b=priority]').onchange = async e => { const v = +e.target.value; if (!v) return; await run('{a} task(s) updated', upd({ priority: v })); done(); };
  bar.querySelector('[data-b=space]').onchange = async e => { const v = e.target.value; if (v === '') return; await run('{a} task(s) moved', upd({ space: +v })); done(); };
  bar.querySelector('[data-b=due]').onchange = async e => {
    const v = e.target.value; if (!v) return;
    await run('{a} task(s) rescheduled', c => upd({ due_date: v, ...(c.start_date && c.start_date > v ? { start_date: v } : {}) })(c)); done();
  };
  bar.querySelector('.tl-tag').onsubmit = async e => {
    e.preventDefault(); const v = bar.querySelector('[data-b=tag]').value.trim().replace(/^#/, ''); if (!v) return;
    await run('{a} task(s) updated', c => c.tags.includes(v) ? Promise.resolve() : upd({ tags: [...c.tags, v].join(', ') })(c)); done();
  };
  bar.querySelector('[data-b=trash]').onclick = async () => {
    const ids = await run('{a} task(s) moved to the trash', c => post(`api/board/${c.id}/delete`));
    listSel.clear(); loadBoard();
    toastAction(t('{a} task(s) moved to the trash', { a: ids.length }), 'Undo', async () => { for (const id of ids) { try { await post(`api/board/${id}/restore`); } catch {} } loadBoard(); });
  };
  bar.querySelector('[data-b=clear]').onclick = () => { listSel.clear(); renderTaskList(); };
}
document.addEventListener('keydown', e => {
  if (e.key === 'Escape' && listSel.size && !document.querySelector('dialog[open]') && location.hash.startsWith('#board')) { listSel.clear(); if (boardPrefs.mode === 'list') renderTaskList(); else $('#list-bulk')?.remove(); }
});

/** General's view: every open task, in the overall order you set; workload per space. */
async function renderOverall(d) {
  board.refs = d.refs;
  const root = $('#board'); root.className = 'overall'; root.innerHTML = '';
  const ranked = d.cards.filter(c => c.global_rank != null), rest = d.cards.filter(c => c.global_rank == null);
  const per = {};
  for (const c of d.cards) { const p = per[c.space] ||= { n: 0, h: 0, late: 0 }; p.n++; p.h += Math.max(0, (c.estimate_hours || 0) - (c.spent_hours || 0)); if (dueClass(c) === 'late') p.late++; }
  const sum = $('#board-summary'); sum.hidden = !d.cards.length;
  sum.innerHTML = Object.entries(per).map(([s, p]) => { const sp = spaceOf(+s); return `<span class="chip"><i class="space-dot" style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i>${esc(sp.name)}: ${p.n} open${p.h ? ' · ' + fmtH(Math.round(p.h * 4) / 4) + ' left' : ''}${p.late ? ` · <b class="late">${p.late} late</b>` : ''}</span>`; }).join('');
  const save = async ids => { try { await post('api/board/order', { ids }); } catch (e) { toast(e.message); } loadBoard(); };
  const row = (c, i) => {
    const el = document.createElement('div'); el.className = 'orow' + (i == null ? ' unranked' : ''); el.dataset.id = c.id;
    el.draggable = i != null;
    el.innerHTML = `${i != null ? `<span class="grip" title="Drag to reorder">⋮⋮</span><b class="rank">${i + 1}</b>` : ''}<div class="ocard kcard p${c.priority}">${cardHtml(c, { space: true })}</div>
      <span class="oacts">${i != null ? `<button type="button" class="icon-btn" data-a="up" title="Up" aria-label="Up">↑</button><button type="button" class="icon-btn" data-a="down" title="Down" aria-label="Down">↓</button><button type="button" class="icon-btn" data-a="out" title="Take out of the order" aria-label="Take out of the order">×</button>`
        : '<button type="button" class="btn small" data-a="in">Add to the order</button>'}</span>`;
    el.querySelector('.ocard').onclick = () => openCard(c.id);
    const ids = ranked.map(x => x.id);
    el.querySelector('[data-a=up]')?.addEventListener('click', () => { if (i > 0) { [ids[i - 1], ids[i]] = [ids[i], ids[i - 1]]; save(ids); } });
    el.querySelector('[data-a=down]')?.addEventListener('click', () => { if (i < ids.length - 1) { [ids[i + 1], ids[i]] = [ids[i], ids[i + 1]]; save(ids); } });
    el.querySelector('[data-a=out]')?.addEventListener('click', async () => { try { await post(`api/board/${c.id}/unrank`); } catch (e) { toast(e.message); } loadBoard(); });
    el.querySelector('[data-a=in]')?.addEventListener('click', () => save([...ids, c.id]));
    if (i != null) {
      el.ondragstart = e => { el.classList.add('dragging'); e.dataTransfer.setData('text/plain', String(c.id)); };
      el.ondragend = () => el.classList.remove('dragging');
      el.ondragover = e => { e.preventDefault(); el.classList.add('over'); };
      el.ondragleave = () => el.classList.remove('over');
      el.ondrop = e => { e.preventDefault(); const from = +e.dataTransfer.getData('text/plain'); const next = ids.filter(x => x !== from); next.splice(next.indexOf(c.id), 0, from); save(next); };
    }
    return el;
  };
  const h = (t, p) => { const x = document.createElement('div'); x.className = 'ohead'; x.innerHTML = `<b>${t}</b><span class="muted small">${p}</span>`; return x; };
  const ask = document.createElement('button'); ask.type = 'button'; ask.className = 'btn small'; ask.textContent = 'Ask the assistant for a proposal';
  ask.onclick = async () => { location.hash = '#chat'; if (state.space !== 0) await switchSpace(0); $('#input').value = 'Look at all my open tasks across spaces and propose an overall order (deadlines, dependencies, priorities, workload). Explain briefly, and set it only once I agree.'; autosize(); $('#input').focus(); };
  root.append(ask);
  root.append(h('Overall order', ranked.length ? 'What to do first, across your spaces. Drag, or use the arrows. The assistant in General can propose an order: ask it to arbitrate.' : 'Nothing ordered yet. Add tasks from below, or ask the assistant in General: <q>arbitrate my tasks across spaces</q>.'));
  ranked.forEach((c, i) => root.append(row(c, i)));
  if (rest.length) { root.append(h('Not in the order', `${rest.length} open tasks, by priority and due date`)); rest.forEach(c => root.append(row(c, null))); }
  if (!d.cards.length) root.append(Object.assign(document.createElement('p'), { className: 'muted', textContent: 'No open tasks.' }));
}
