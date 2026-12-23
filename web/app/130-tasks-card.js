// One task: the move sheet, the card's dialog.

/** The move sheet: status, date, and a few actions, reachable without drag and drop. */
async function openMoveSheet(c) {
  const dlg = $('#move-sheet'), t0 = today(), labels = STATUS_LABEL();
  const doing = (board.cards || []).filter(x => x.status === 'doing' && x.space === c.space && x.id !== c.id).length;
  dlg.innerHTML = `<form method="dialog" class="ms">
    <div class="ms-grab" aria-hidden="true"></div>
    <div class="ms-head"><div><span class="muted small no-i18n">${esc(c.code)} · ${esc(spaceOf(c.space).name)}</span><strong class="no-i18n">${esc(c.title)}</strong></div><button type="submit" class="icon-btn" aria-label="Close" title="Close">✕</button></div>
    <h4>Move to</h4>
    <div class="ms-st">${Object.entries(labels).map(([k, v]) => `<button type="button" class="ms-opt s-${k}${k === c.status ? ' on' : ''}" data-st="${k}"${k === c.status ? ' aria-current="true"' : ''}><i></i><span>${esc(v)}</span>${k === c.status ? '<em>✓ current</em>' : k === 'doing' && doing >= 3 ? `<em class="warn">${doing} already in progress</em>` : ''}</button>`).join('')}</div>
    <h4>Reschedule</h4>
    <div class="ms-dates">${[['Today', t0], ['Tomorrow', addDays(t0, 1)], ['Next week', nextMonday()]].map(([l, k]) => `<button type="button" class="dpill${(c.due_date || c.start_date) === k ? ' on' : ''}" data-day="${k}">${l}</button>`).join('')}
      <label class="dpill ms-pick">Pick…<input type="date" value="${esc(c.due_date || c.start_date || '')}" aria-label="Pick a date"></label>${c.due_date || c.start_date ? '<button type="button" class="dpill" data-day="">No date</button>' : ''}</div>
    <div class="ms-acts"><button type="button" class="btn small btn-quiet" data-a="open">Open</button><button type="button" class="btn small btn-quiet" data-a="dup">Duplicate</button><span class="spacer"></span><button type="button" class="btn small btn-quiet danger" data-a="trash">Trash</button></div>
  </form>`;
  const done = () => { dlg.close(); loadBoard(); };
  dlg.querySelectorAll('[data-st]').forEach(b => b.onclick = async () => {
    if (b.dataset.st === c.status) return dlg.close();
    try { await post(`api/board/${c.id}/move`, { status: b.dataset.st }); toast(`${c.code}: ${labels[b.dataset.st]}`); } catch (e) { toast(e.message); }
    done();
  });
  const day = async k => { try { await rescheduleCard(c, k); } catch (e) { toast(e.message); } done(); };
  dlg.querySelectorAll('[data-day]').forEach(b => b.onclick = () => day(b.dataset.day || null));
  const pick = dlg.querySelector('.ms-pick input');
  pick.onchange = () => { if (/^\d{4}-\d{2}-\d{2}$/.test(pick.value)) day(pick.value); };
  dlg.querySelector('.ms-pick').onclick = e => { if (e.target === pick) return; e.preventDefault(); try { pick.showPicker(); } catch { pick.focus(); } };
  dlg.querySelector('[data-a=open]').onclick = () => { dlg.close(); openCard(c.id); };
  dlg.querySelector('[data-a=dup]').onclick = async () => {
    try {
      const { card: f } = await api(`api/board/${c.id}`);
      const body = { space: f.space, title: `${f.title} ${t('(copy)')}`, body: f.body, priority: f.priority, tags: f.tags, status: f.status === 'done' ? 'todo' : f.status };
      for (const k of ['estimate_hours', 'start_date', 'due_date', 'start_time', 'end_time']) if (f[k] != null && f[k] !== '') body[k] = f[k];
      const { card } = await post('api/board', body); toast(`${card.code} added`);
    } catch (e) { toast(e.message); }
    done();
  };
  dlg.querySelector('[data-a=trash]').onclick = async () => {
    try { await post(`api/board/${c.id}/delete`); toastAction(`${c.code} moved to the trash`, 'Restore', async () => { try { await post(`api/board/${c.id}/restore`); toast('Restored'); loadBoard(); } catch (e) { toast(e.message); } }); } catch (e) { toast(e.message); }
    done();
  };
  dlg.onclick = e => { if (e.target === dlg) dlg.close(); };
  dlg.showModal();
  dlg.querySelector('.ms-opt.on, .ms-opt')?.focus();
}

let cardRte = null;
/** Open a task (id) or a new one (prefill: {space, status}). */
async function openCard(id, prefill = {}) {
  const dlg = $('#card-dialog');
  if (!cardRte) cardRte = mdField($('#cd-rte'), { label: t('Description'), hint: t('Details, steps, links… Type / for a list, a check box, a table'), folder: () => spaceOf(+$('#cd-space').value)?.folder || '/Notes' });
  let d = { card: { space: prefill.space ?? state.space, status: prefill.status || 'todo', priority: 3, title: prefill.title || '', body: prefill.body || '', due_date: prefill.due_date || null,
    tags: [], links: prefill.links || [], depends_on: [], blocks: [], in_calendar: 0 }, can_invite: true, history: [], time: [], depends_on: [], blocks: [] };
  if (id) { try { d = await api(`api/board/${id}`); } catch (e) { toast(e.message); return; } }
  const c = d.card, isNew = !id;
  let deps = d.depends_on.slice();
  $('#cd-code').textContent = isNew ? 'New task' : c.code;
  $('#cd-space').innerHTML = state.spaces.filter(x => !x.archived || x.id === c.space).map(x => `<option value="${x.id}">${esc(x.name)}</option>`).join('');
  $('#cd-space').value = String(c.space);
  $('#cd-space').title = 'Space';
  $('#cd-title').value = c.title;
  $('#cd-status').innerHTML = Object.entries(board.statuses && Object.keys(board.statuses).length ? board.statuses : { idea: 'Ideas', todo: 'To do', doing: 'In progress', blocked: 'Blocked', done: 'Done' }).map(([k, v]) => `<option value="${k}">${v}</option>`).join('');
  $('#cd-status').value = c.status; $('#cd-priority').value = String(c.priority);
  $('#cd-start').value = c.start_date || ''; $('#cd-due').value = c.due_date || '';
  $('#cd-from').value = c.start_time || ''; $('#cd-to').value = c.end_time || '';
  $('#cd-from').onchange = () => { // a time makes it a meeting: one hour by default, shown in the calendar
    const f = $('#cd-from').value; if (!f) return;
    if (!$('#cd-to').value) { const [h, m] = f.split(':').map(Number); $('#cd-to').value = `${String(Math.min(h + 1, 23)).padStart(2, '0')}:${String(h >= 23 ? 59 : m).padStart(2, '0')}`; }
    if (!c.start_time) $('#cd-cal').checked = true;
    if (!$('#cd-start').value && !$('#cd-due').value) $('#cd-due').value = today();
  };
  $('#cd-estimate').value = c.estimate_hours != null ? fmtH(c.estimate_hours) : '';
  $('#cd-cal').checked = !!c.in_calendar;
  $('#cd-tags').value = (c.tags || []).join(', ');
  $('#cd-guests').value = (c.attendees || []).join(', '); $('#cd-loc').value = c.location || '';
  // meeting invitations, by email (Outlook, Gmail, Apple Calendar... show Accept / Decline)
  const sent = c.invited?.to?.length ? c.invited : null;
  const paintInvite = () => {
    const guests = $('#cd-guests').value.trim();
    $('#cd-invite').hidden = !guests && !sent;
    const changed = sent && (c.invite_state === 'outdated' || guests !== (c.attendees || []).join(', ') || $('#cd-loc').value !== (c.location || '')
      || $('#cd-title').value !== c.title || ['start', 'due', 'from', 'to'].some(k => $('#cd-' + k).value !== (c[{ start: 'start_date', due: 'due_date', from: 'start_time', to: 'end_time' }[k]] || '')));
    $('#cd-invite-state').textContent = !d.can_invite ? t('To send invitations, connect your mailbox in Settings.')
      : !sent ? t('Not invited yet: they get an invitation to accept in their calendar (Outlook, Gmail, Apple…).')
      : changed ? t('Changed since the invitations: send them the update.')
      : t('Invitations sent on {a} to {b}.', { a: new Date(sent.at * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }), b: sent.to.join(', ') });
    $('#cd-invite-send').textContent = !sent ? t('Send the invitations') : changed ? t('Send the update') : t('Send again');
    $('#cd-invite-send').disabled = !d.can_invite || !guests;
    $('#cd-invite-cancel').hidden = !sent || !d.can_invite;
  };
  ['cd-guests', 'cd-loc', 'cd-title', 'cd-start', 'cd-due', 'cd-from', 'cd-to'].forEach(i => $('#' + i).oninput = paintInvite);
  $('#cd-invite-send').onclick = async () => {
    if (!$('#cd-start').value && !$('#cd-due').value) { toast(t('An invitation needs a date.')); return; }
    try {
      let id = c.id;
      if (isNew) id = (await post('api/board', formBody())).card.id; // saved first: the guests get what is shown
      else await post(`api/board/${c.id}`, { ...formBody(), version: c.version });
      const r = await post(`api/board/${id}/invite`, {});
      toast(r.result); close(); loadBoard();
    } catch (err) { toast(err.message); }
  };
  $('#cd-invite-cancel').onclick = async () => {
    if (!confirm(t('Tell the {a} guest(s) that the meeting is cancelled?', { a: sent.to.length }))) return;
    try { const r = await post(`api/board/${c.id}/invite`, { cancel: true }); toast(r.result); close(); loadBoard(); } catch (err) { toast(err.message); }
  };
  cardRte.value = c.body || '';
  const warn = (c.warnings || []);
  $('#cd-warn').hidden = !warn.length; $('#cd-warn').innerHTML = warn.map(w => `<div>${BICON.warn}<span>${esc(w.text)}</span></div>`).join('');
  const paintDeps = () => {
    $('#cd-deps').innerHTML = deps.map(x => { const sp = spaceOf(x.space); return `<span class="dep${x.status === 'done' ? ' done' : ''}" title="${esc(sp.name)} · ${esc(board.statuses?.[x.status] || x.status)}"><i style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i><b>${esc(x.code)}</b> ${esc(x.title)}${x.status === 'done' ? ' ✓' : ''}<button type="button" data-id="${x.id}" aria-label="Remove">×</button></span>`; }).join('') || '<span class="muted small">Nothing: it can start any time.</span>';
    $('#cd-deps').querySelectorAll('button').forEach(b => b.onclick = () => { deps = deps.filter(x => x.id !== +b.dataset.id); paintDeps(); });
  };
  paintDeps();
  $('#cd-blocks').innerHTML = (d.blocks.length ? 'Blocks: ' + d.blocks.map(x => `<b>${esc(x.code)}</b> ${esc(x.title)}`).join(', ') : '')
    + (c.links?.length ? `<div class="cd-links">${c.links.map(l => l.type === 'email' ? `<a href="#mail">✉ ${esc(l.label || 'email')}</a>` : l.type === 'file' ? `<a href="#" class="cite" data-file="${+l.ref}">${CITE_SVG}${esc(l.label || 'document')}</a>` : `<span>${esc(l.label || '')}</span>`).join('')}</div>` : '');
  $('#cd-blocks').querySelector('a[href="#mail"]')?.addEventListener('click', () => dlg.close());
  // dependency search
  const q = $('#cd-dep-q'), hits = $('#cd-dep-hits'); q.value = ''; hits.hidden = true;
  q.oninput = () => { clearTimeout(q.t); q.t = setTimeout(async () => {
    const term = q.value.trim(); if (!term) { hits.hidden = true; return; }
    try {
      const { cards } = await api('api/board/find?q=' + encodeURIComponent(term));
      const list = cards.filter(x => x.id !== c.id && !deps.some(y => y.id === x.id) && !x.deleted_at);
      hits.innerHTML = list.length ? list.map(x => `<button type="button" data-id="${x.id}"><b>${esc(x.code)}</b> ${esc(x.title)} <span class="muted small">${esc(spaceOf(x.space).name)}</span></button>`).join('') : '<p class="muted small">No task found.</p>';
      hits.hidden = false;
      hits.querySelectorAll('button').forEach(b => b.onclick = () => { deps.push(list.find(x => x.id === +b.dataset.id)); paintDeps(); q.value = ''; hits.hidden = true; q.focus(); });
    } catch {}
  }, 200); };
  q.onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); hits.querySelector('button')?.click(); } if (e.key === 'Escape') { e.stopPropagation(); hits.hidden = true; } };
  // time and history (existing tasks)
  $('#cd-time').hidden = $('#cd-history').hidden = $('#cd-delete').hidden = isNew;
  const paintTime = (card, entries) => {
    $('#cd-time-sum').textContent = card.spent_hours || card.estimate_hours ? `· ${fmtH(card.spent_hours) || '0h'}${card.estimate_hours ? ' of ' + fmtH(card.estimate_hours) : ''}` : '';
    $('#cd-time-list').innerHTML = entries.map(t => `<div class="trow"><span>${fmtDay(t.day)}</span><b>${fmtH(+t.hours)}</b><span class="muted">${esc(t.note)}</span><button type="button" class="icon-btn" data-t="${t.id}" aria-label="Remove">×</button></div>`).join('');
    $('#cd-time-list').querySelectorAll('[data-t]').forEach(b => b.onclick = async () => { await post(`api/board/time/${b.dataset.t}/delete`); const r = await api(`api/board/${c.id}`); paintTime(r.card, r.time); });
  };
  if (!isNew) {
    paintTime(c, d.time);
    $('#cd-time-day').value = today(); $('#cd-time-h').value = ''; $('#cd-time-note').value = '';
    $('#cd-time-add').onclick = async () => {
      try { await post(`api/board/${c.id}/time`, { hours: $('#cd-time-h').value, day: $('#cd-time-day').value, note: $('#cd-time-note').value }); const r = await api(`api/board/${c.id}`); paintTime(r.card, r.time); $('#cd-time-h').value = $('#cd-time-note').value = ''; c.version = r.card.version; }
      catch (e) { toast(e.message); }
    };
    $('#cd-history-list').innerHTML = d.history.map(h => `<div class="hrow"><span class="muted small">${new Date(h.ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}</span><span>${esc(h.what)}</span><span class="muted small">${esc(h.who)}</span>${h.can_undo ? `<button type="button" class="btn small btn-quiet" data-h="${h.id}">Undo</button>` : '<span></span>'}</div>`).join('');
    $('#cd-history-list').querySelectorAll('[data-h]').forEach(b => b.onclick = async () => { try { await post(`api/board/undo/${b.dataset.h}`); toast('Undone'); dlg.close(); loadBoard(); openCard(c.id); } catch (e) { toast(e.message); } });
  }
  $('#cd-time').open = false; $('#cd-history').open = false;
  const close = () => { dlg.close(); };
  $('#cd-close').onclick = $('#cd-cancel').onclick = close;
  $('#cd-delete').dataset.confirm = ''; $('#cd-delete').textContent = 'Move to trash';
  $('#cd-delete').onclick = async e => {
    const b = e.currentTarget;
    if (b.dataset.confirm !== '1' && c.blocks?.length) { b.dataset.confirm = '1'; b.textContent = `${c.blocks.length} task(s) wait for it: delete anyway?`; return; }
    if (sent && d.can_invite && confirm(t('Also tell the {a} guest(s) that the meeting is cancelled?', { a: sent.to.length }))) {
      try { await post(`api/board/${c.id}/invite`, { cancel: true }); } catch (err) { toast(err.message); return; }
    }
    try { const r = await post(`api/board/${c.id}/delete`); close(); toast(`${c.code} moved to the trash` + (r.waiting.length ? ` (${r.waiting.join(', ')} waited for it)` : '')); loadBoard(); } catch (err) { toast(err.message); }
  };
  const formBody = () => ({ title: $('#cd-title').value, body: cardRte.value.trim(), status: $('#cd-status').value, priority: +$('#cd-priority').value, start_date: $('#cd-start').value,
    due_date: $('#cd-due').value, start_time: $('#cd-from').value, end_time: $('#cd-from').value ? $('#cd-to').value : '', estimate_hours: $('#cd-estimate').value.trim(), in_calendar: $('#cd-cal').checked, tags: $('#cd-tags').value,
    attendees: $('#cd-guests').value, location: $('#cd-loc').value,
    space: +$('#cd-space').value, depends_on: deps.map(x => x.id), ...(isNew && c.links?.length ? { links: c.links } : {}) });
  $('#card-form').onsubmit = async e => {
    e.preventDefault();
    const body = formBody();
    try {
      if (isNew) { const r = await post('api/board', body); toast(`${r.card.code} added`); }
      else await post(`api/board/${c.id}`, { ...body, version: c.version });
      close(); loadBoard();
    } catch (err) {
      if (err.status === 409) { if (confirm(err.message + '\n\nReload it? (your changes in this window will be lost)')) { close(); openCard(c.id); } }
      else toast(err.message);
    }
  };
  paintInvite();
  dlg.showModal();
  if (isNew) $('#cd-title').focus(); else dlg.focus(); // no keyboard popping up on phones
}
