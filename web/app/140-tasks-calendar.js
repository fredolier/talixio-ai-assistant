// The month, the calendar's link, the trash, the recent changes.

/** Month grid (a list of days on phones): tasks on their due date (and start), your calendar's events if wanted. */
async function renderCalendar() {
  const iso = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  const now = new Date();
  if (!/^\d{4}-\d{2}$/.test(boardPrefs.month || '')) boardPrefs.month = iso(now).slice(0, 7);
  const [y, mo] = boardPrefs.month.split('-').map(Number);
  const first = new Date(y, mo - 1, 1), last = new Date(y, mo, 0);
  const gridStart = new Date(first); gridStart.setDate(1 - ((first.getDay() + 6) % 7));
  const gridEnd = new Date(last); gridEnd.setDate(last.getDate() + (7 - ((last.getDay() + 6) % 7) - 1));
  const sp = boardPrefs.space === '' ? '' : `&space=${boardPrefs.space}`;
  const d = await api(`api/board/calendar?from=${iso(gridStart)}&to=${iso(gridEnd)}${sp}${boardPrefs.agenda ? '&events=1' : ''}`);
  if (boardMode() !== 'calendar') return;
  board.refs = board.refs || {};
  boardTags(tagCounts(d.cards)); d.cards = filterCards(d.cards); if (boardFiltered()) d.events = (d.events || []).filter(eventMatches);
  const root = $('#board'); root.className = 'calendar'; root.innerHTML = '';
  $('#board-summary').hidden = true;
  const bar = document.createElement('div'); bar.className = 'cal-bar';
  bar.innerHTML = `<button type="button" class="icon-btn" data-m="-1" aria-label="Previous month">‹</button><b>${first.toLocaleDateString(LOCALE, { month: 'long', year: 'numeric' })}</b>
    <button type="button" class="icon-btn" data-m="1" aria-label="Next month">›</button><button type="button" class="btn small btn-quiet" data-m="0">Today</button>
    <label class="small"><input type="checkbox" id="cal-agenda"${boardPrefs.agenda ? ' checked' : ''}${d.calendar ? '' : ' disabled'}> Show my agenda</label>
    <span class="spacer"></span><button type="button" class="btn small" id="cal-link">${BICON.cal} Calendar link</button>`;
  bar.querySelectorAll('[data-m]').forEach(b => b.onclick = () => {
    const k = +b.dataset.m; const t = k ? new Date(y, mo - 1 + k, 1) : now; boardPrefs.month = iso(t).slice(0, 7); saveBoardPrefs(); loadBoard();
  });
  bar.querySelector('#cal-agenda').onchange = e => { boardPrefs.agenda = e.target.checked; saveBoardPrefs(); loadBoard(); };
  bar.querySelector('#cal-link').onclick = () => showCalendarLink(d.google ? 'Google Calendar' : d.outlook ? 'Outlook' : '');
  root.append(bar);
  if (d.events_error) root.append(Object.assign(document.createElement('p'), { className: 'muted small', textContent: 'Your agenda could not be read: ' + d.events_error }));
  // what goes on each day
  const days = {};
  const put = (day, item) => (days[day] ||= []).push(item);
  for (const c of d.cards) {
    if (c.start_time) { put(c.start_date || c.due_date, { c, kind: 'slot', time: c.start_time }); if (c.due_date && c.start_date && c.due_date !== c.start_date) put(c.due_date, { c, kind: 'due' }); continue; }
    if (c.due_date) put(c.due_date, { c, kind: 'due' });
    if (c.start_date && c.start_date !== c.due_date) put(c.start_date, { c, kind: 'start' });
  }
  for (const e of d.events) {
    const s = new Date(e.start * 1000), en = new Date((e.end || e.start) * 1000 - (e.all_day ? 1000 : 0));
    for (const t = new Date(s.getFullYear(), s.getMonth(), s.getDate()); t <= en; t.setDate(t.getDate() + 1)) put(iso(t), { e, time: e.all_day ? '' : s.toLocaleTimeString(LOCALE, { hour: '2-digit', minute: '2-digit' }) });
  }
  const t0 = iso(now);
  const chip = it => {
    if (it.e) return `<div class="cal-ev" title="${esc(it.e.title)}${it.e.location ? ' · ' + esc(it.e.location) : ''}">${it.time ? `<span>${it.time}</span> ` : ''}${esc(it.e.title)}</div>`;
    const c = it.c, s = spaceOf(c.space), late = it.kind !== 'start' && c.status !== 'done' && (c.due_date || c.start_date) < t0;
    const hours = c.start_time ? c.start_time + (c.end_time ? '–' + c.end_time : '') : '';
    return `<div class="cal-task p${c.priority}${c.status === 'done' ? ' done' : ''}${late ? ' late' : ''}${it.kind === 'start' ? ' start' : ''}" data-id="${c.id}" draggable="${it.kind !== 'start'}" style="--sp:${esc(s.color || 'var(--muted-foreground)')}"
      title="${esc(c.code)} ${esc(c.title)} · ${it.kind === 'start' ? 'starts' : it.kind === 'slot' ? esc(hours) : 'due'}${c.in_calendar ? ' · in your calendar' : ''}">${it.kind === 'start' ? '▸ ' : ''}${it.kind === 'slot' ? `<span>${esc(c.start_time)}</span> ` : ''}<b>${esc(c.code)}</b> ${esc(c.title)}</div>`;
  };
  const sortDay = list => list.sort((a, b) => (a.time ? 0 : 1) - (b.time ? 0 : 1) || (a.time || '').localeCompare(b.time || '') || (a.e ? 0 : 1) - (b.e ? 0 : 1) || (a.c && b.c ? a.c.priority - b.c.priority : 0));
  const narrow = matchMedia('(max-width: 760px)').matches;
  if (narrow) { // agenda: days with something, from the start of the month (or today)
    const list = document.createElement('div'); list.className = 'cal-list';
    const late = d.cards.filter(c => c.due_date && c.due_date < t0 && c.status !== 'done');
    if (late.length && boardPrefs.month === t0.slice(0, 7)) list.innerHTML = `<h4 class="late">Overdue</h4>` + late.map(c => chip({ c, kind: 'due' })).join('');
    for (const t = new Date(first); t <= last; t.setDate(t.getDate() + 1)) {
      const k = iso(t); if (!days[k] || (k < t0 && boardPrefs.month === t0.slice(0, 7))) continue;
      list.innerHTML += `<h4${k === t0 ? ' class="today"' : ''}>${t.toLocaleDateString(LOCALE, { weekday: 'long', day: 'numeric', month: 'long' })}</h4>` + sortDay(days[k]).map(chip).join('');
    }
    if (!list.innerHTML) list.innerHTML = '<p class="muted">Nothing dated this month.</p>';
    root.append(list);
  } else {
    const grid = document.createElement('div'); grid.className = 'cal-grid';
    grid.innerHTML = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map(n => `<div class="cal-dow">${n}</div>`).join('');
    for (const t = new Date(gridStart); t <= gridEnd; t.setDate(t.getDate() + 1)) {
      const k = iso(t), cell = document.createElement('div');
      cell.className = 'cal-day' + (t.getMonth() !== mo - 1 ? ' other' : '') + (k === t0 ? ' today' : '') + ((t.getDay() + 6) % 7 > 4 ? ' weekend' : '');
      cell.dataset.day = k;
      cell.innerHTML = `<span class="cal-num">${t.getDate()}</span>` + sortDay(days[k] || []).map(chip).join('');
      cell.ondragover = e => { e.preventDefault(); cell.classList.add('over'); };
      cell.ondragleave = () => cell.classList.remove('over');
      cell.ondrop = async e => {
        e.preventDefault(); cell.classList.remove('over');
        const id = +e.dataTransfer.getData('text/plain'); const c = d.cards.find(x => x.id === id); if (!c) return;
        try { if (!await rescheduleCard(c, k)) return; } catch (err) { toast(err.message); }
        loadBoard();
      };
      cell.onclick = e => { if (e.target === cell || e.target.classList.contains('cal-num')) openCard(null, { space: boardPrefs.space === '' ? state.space : +boardPrefs.space, due_date: k }); };
      grid.append(cell);
    }
    root.append(grid);
  }
  root.querySelectorAll('.cal-task').forEach(el => {
    el.onclick = () => openCard(+el.dataset.id);
    el.ondragstart = e => e.dataTransfer.setData('text/plain', el.dataset.id);
  });
}

async function showCalendarLink(google) {
  const { url } = await api('api/board/ics');
  $('#bs-title').textContent = 'Tasks in your calendar';
  $('#bs-list').innerHTML = `<p class="small">Tasks with <b>Show in my calendar</b> ticked appear as all-day events, from their start to their due date. The others stay here.</p>
    ${google ? `<p class="small">${esc(google)} is connected: they are added there automatically and kept up to date.</p>` : ''}
    <p class="small">${google ? 'For another calendar app' : 'To see them in your calendar app'} (Google, Apple, Outlook…), subscribe to this private link. Anyone with it can read those tasks: keep it to yourself.</p>
    <div class="row"><input id="ics-url" readonly value="${esc(url)}" style="flex:1;min-width:0"><button type="button" class="btn small" id="ics-copy">Copy</button></div>
    <p class="muted small">Google Calendar: Other calendars → + → From URL. Subscribed calendars refresh every few hours. <button type="button" class="btn small btn-quiet" id="ics-reset">Make a new link</button> (the old one stops working)</p>`;
  $('#ics-copy').onclick = () => copyText($('#ics-url').value);
  $('#ics-reset').onclick = async () => { if (!confirm('Make a new link? Calendars subscribed to the old one will stop updating.')) return; await post('api/board/ics'); showCalendarLink(google); };
  $('#bs-close').onclick = () => $('#board-side').close();
  if (!$('#board-side').open) $('#board-side').showModal();
}

async function showBoardTrash() {
  const { cards } = await api('api/board/trash');
  $('#bs-title').textContent = 'Trash';
  $('#bs-list').innerHTML = cards.length ? '<p class="muted small">Deleted tasks stay here for 30 days.</p>' + cards.map(c => `<div class="hrow"><b>${esc(c.code)}</b><span>${esc(c.title)}</span><span class="muted small">${new Date(c.deleted_at * 1000).toLocaleDateString(LOCALE)}</span><button type="button" class="btn small" data-id="${c.id}">Restore</button></div>`).join('')
    : '<p class="muted">The trash is empty.</p>';
  $('#bs-list').querySelectorAll('[data-id]').forEach(b => b.onclick = async () => { try { await post(`api/board/${b.dataset.id}/restore`); toast('Restored'); showBoardTrash(); loadBoard(); } catch (e) { toast(e.message); } });
  $('#bs-close').onclick = () => $('#board-side').close();
  if (!$('#board-side').open) $('#board-side').showModal();
}

async function showBoardChanges() {
  const { changes } = await api('api/board/recent' + (boardPrefs.space !== '' ? '?space=' + boardPrefs.space : ''));
  $('#bs-title').textContent = 'Recent changes';
  $('#bs-list').innerHTML = changes.length ? changes.map(h => `<div class="hrow"><span class="muted small">${new Date(h.ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}</span><span><a href="#board" data-id="${h.card}"><b>${esc(h.code)}</b></a> ${esc(h.what)}</span><span class="muted small">${esc(h.who)}</span><span></span></div>`).join('')
    : '<p class="muted">No changes yet.</p>';
  $('#bs-list').querySelectorAll('a[data-id]').forEach(a => a.onclick = e => { e.preventDefault(); $('#board-side').close(); openCard(+a.dataset.id); });
  $('#bs-close').onclick = () => $('#board-side').close();
  if (!$('#board-side').open) $('#board-side').showModal();
}
