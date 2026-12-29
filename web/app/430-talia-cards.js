// Talia: lists, decisions, gestures, what is held.

/**
 * 1.225.0 (lot 5 of docs/design/talia/presence.md): Talia's small light, on every view but hers and the chat's (which has
 * its own microphone): it shows her state; a touch speaks to her from where you are (the answer is said; its cards wait
 * on her screen, and a dot says so); with that dot, at rest, a touch opens her screen.
 */
function taliaMini(view) {
  const m = $('#talia-mini'); if (!m) return;
  m.hidden = ['talia', 'chat', 'projects'].includes(view); // where one speaks already
  if (view === 'talia') m.querySelector('.talia-mini-dot').hidden = true;
  taliaTuck();
  if (m.dataset.wired) return;
  m.dataset.wired = '1';
  document.addEventListener('scroll', taliaTuck, { capture: true, passive: true });
  window.addEventListener('resize', taliaTuck);
  new MutationObserver(taliaTuck).observe($('#talia-mini').parentElement, { childList: true, subtree: true });
  m.onclick = () => {
    const dot = m.querySelector('.talia-mini-dot');
    if (!dot.hidden && m.dataset.state === 'veille') { location.hash = '#talia'; return; }
    taliaToggle().catch(e => taliaSet('erreur', e.message));
  };
}
/** 1.235.0: on a phone, the small light slides into the edge while a button or a field is under it, and comes back after. */
function taliaTuck() {
  clearTimeout(taliaTuck.t);
  taliaTuck.t = setTimeout(() => {
    const m = $('#talia-mini'); if (!m || m.hidden) return;
    if (!isPhone()) { m.classList.remove('tucked'); return; }
    const w = m.offsetWidth, x = m.offsetLeft, y = m.offsetTop; // its place at rest: a transform does not change it
    const under = [[.1, .1], [.9, .1], [.5, .5], [.1, .9], [.9, .9], [.1, .5], [.5, .1], [.5, .9]].some(([a, b]) => document.elementsFromPoint(x + w * a, y + w * b)
      .some(e => !m.contains(e) && e.closest('button, a[href], input, select, textarea, summary, [role=button]')));
    m.classList.toggle('tucked', under);
  }, 120);
}
/**
 * 1.224.0 (lot 4 of docs/design/talia/presence.md): « For you » and « Objectives » as Talia's own lists, in a panel on her
 * screen, not other pages. « For you » is one list, the oldest first: requests (decision cards), agents' questions (one
 * line per option), gestures only you make. « Objectives »: those launched, where each is, « Stop » for one that runs.
 */
async function taliaList(kind) {
  const box = $('#talia-list'), items = $('#talia-list-items');
  if (!box.hidden && box.dataset.kind === kind) { taliaListClose(); return; }
  if (!$('#talia-thread').hidden) taliaThreadOpen(false);
  box.dataset.kind = kind; box.hidden = false;
  $('#talia-todo').setAttribute('aria-expanded', kind === 'todo' ? 'true' : 'false');
  $('#talia-goals').setAttribute('aria-expanded', kind === 'goals' ? 'true' : 'false');
  $('#talia-list-h').textContent = t(kind === 'todo' ? 'For you' : 'Objectives');
  const all = $('#talia-list-all');
  all.href = kind === 'todo' ? '#' + 'inbox' : '#projects';
  all.textContent = t(kind === 'todo' ? 'Everything in the inbox' : 'Everything in Projects');
  items.innerHTML = `<p class="muted">${esc(t('Loading…'))}</p>`;
  $('#talia-list-h').focus();
  try { await (kind === 'todo' ? taliaTodoList(items) : taliaGoalList(items)); }
  catch (e) { items.innerHTML = `<p class="muted">${esc(e.message)}</p>`; }
}
function taliaListClose() {
  const box = $('#talia-list'), kind = box.dataset.kind;
  box.hidden = true;
  for (const id of ['#talia-todo', '#talia-goals']) $(id).setAttribute('aria-expanded', 'false');
  $(kind === 'goals' ? '#talia-goals' : '#talia-todo').focus();
}
async function taliaTodoCount(n) {
  if (n == null) { try { n = (await api('api/talia/todo')).items.length; } catch { return; } }
  const b = $('#talia-todo-n'); b.textContent = n > 99 ? '99+' : String(n); b.hidden = !n;
}
async function taliaTodoList(box) {
  const { items } = await api('api/talia/todo');
  taliaTodoCount(items.length);
  box.textContent = '';
  if (!items.length) { box.innerHTML = `<p class="muted">${esc(t('Nothing waits for you.'))}</p>`; return; }
  const again = () => setTimeout(() => { if (!$('#talia-list').hidden && $('#talia-list').dataset.kind === 'todo') taliaTodoList(box).catch(() => {}); }, 1200);
  for (const it of items) {
    const a = document.createElement('article'); a.className = 'talia-past talia-todo-item'; a.dataset.kind = it.kind; a.dataset.about = `${it.kind}:${it[it.kind].id}`; if (it.kind === 'question') a.dataset.turn = it.question.seq;
    if (it.kind === 'approval') { a.innerHTML = `<p class="talia-past-said small">${esc(t('A request to approve'))}</p>`; taliaDecision(a, it.approval); }
    else if (it.kind === 'question') {
      a.innerHTML = `<p class="talia-past-said small no-i18n">${esc(it.question.project)}</p><p class="no-i18n">${esc(it.question.form ? '' : it.question.say)}</p>`;
      taliaOptions(a, it.question, again);
      if (it.question.kind === 'permission') a.insertAdjacentHTML('beforeend', `<a class="btn btn-quiet small" href="#agents">${esc(t('Open on the board'))}</a>`);
    } else if (it.kind === 'gesture') { a.classList.add('talia-only-you'); a.append(taliaGestureCard(it.gesture, again)); }
    box.append(a);
  }
}
async function taliaGoalList(box) {
  const [ag, jb] = await Promise.allSettled([api('api/agents'), api('api/jobs?brief=1')]);
  const st = AB_GOAL_STATE(), goals = ag.status === 'fulfilled' ? (ag.value.goals || []).slice(0, 12) : [];
  const dirs = jb.status === 'fulfilled' ? (jb.value.directives || []).slice(0, 8) : [];
  box.textContent = '';
  if (!goals.length && !dirs.length) { box.innerHTML = `<p class="muted">${esc(t('No objective yet: tell Talia what you want reached.'))}</p>`; return; }
  for (const g of goals) {
    const a = document.createElement('article'); a.className = 'talia-past talia-goal' + (g.active ? ' running' : '');
    const ok = (g.result || []).filter(r => r.ok).length, n = (g.result || []).length;
    a.innerHTML = `<div class="talia-goal-top"><b class="no-i18n">${esc(g.title)}</b><span class="talia-goal-st">${esc(st[g.state] || g.state)}</span></div>`
      + `<p class="talia-past-said small"><span class="no-i18n">${esc(g.project)}</span> · ${esc(t('run {n} of {max}', { n: g.runs, max: g.max_runs }))}${n ? ' · ' + esc(t('{ok} of {n} checks pass', { ok, n })) : ''}</p>`
      + (g.why ? `<p class="small no-i18n">${esc(String(g.why).slice(0, 240))}</p>` : '');
    if (g.active) {
      const stop = document.createElement('button'); stop.type = 'button'; stop.className = 'btn small'; stop.textContent = t('Stop');
      stop.onclick = async () => {
        stop.disabled = true;
        try { await post(`api/agents/goals/${g.id}/stop`); stop.replaceWith(Object.assign(document.createElement('p'), { className: 'small', textContent: t('Stopped.') })); }
        catch (e) { stop.disabled = false; toast(e.message); }
      };
      a.append(stop);
    }
    box.append(a);
  }
  for (const d of dirs) {
    const total = (d.workers || []).length, done = (d.workers || []).filter(w => ['done', 'failed', 'cancelled'].includes(w.status)).length;
    const a = document.createElement('article'); a.className = 'talia-past talia-goal' + (['running', 'finalizing'].includes(d.status) ? ' running' : '');
    a.innerHTML = `<div class="talia-goal-top"><b class="no-i18n">${esc(d.title)}</b><span class="talia-goal-st">${esc(t(d.status))}</span></div>`
      + `<p class="talia-past-said small">${esc(t('A team of roles'))}${total ? ' · ' + esc(t('{ok} of {n} done', { ok: done, n: total })) : ''}</p>`;
    box.append(a);
  }
}
function taliaCard(title, secs, html, cls = '', keep = null) {
  const card = document.createElement('div'); card.className = 'talia-card ' + cls;
  card.innerHTML = `<div class="talia-card-head"><b class="no-i18n">${esc(title)}</b>${secs == null ? '' : `<span class="muted small">${esc(t('{s} s', { s: (secs / 1000).toFixed(1) }))}</span>`}</div>${html}`;
  (talia.shown?.el || taliaShow()).append(card);
  if (keep) talia.shown.parts.push(keep);
  taliaFold(card);
  return card;
}
/** A table shows five rows, then « and N more » that unfolds. */
function taliaFold(box) {
  box.querySelectorAll('.mdcard-table tbody').forEach(tb => {
    const rows = [...tb.rows]; if (rows.length <= 6) return;
    rows.slice(5).forEach(r => { r.hidden = true; });
    const more = document.createElement('button'); more.type = 'button'; more.className = 'btn btn-quiet small talia-more';
    more.textContent = t('And {n} more', { n: rows.length - 5 });
    more.onclick = () => { rows.forEach(r => { r.hidden = false; }); more.remove(); };
    tb.closest('.mdcard').append(more);
  });
}
/**
 * A request that leaves the server (class B, 1.118.0): said « oui » aloud, it is confirmed here with a touch, one button
 * per answer (PRD R158, R268). Driving, the cards are hidden: it waits until you stop.
 */
function taliaConfirm(card, id) {
  const row = document.createElement('div'); row.className = 'talia-confirm';
  // 1.223.0 (lot 3): after the « yes », the main button says the gesture that is left
  row.innerHTML = `<button type="button" class="btn btn-primary" data-d="approve">${esc(t('Tap to confirm'))} <span class="no-i18n">#${id}</span></button><button type="button" class="btn" data-d="reject">${esc(t('Refuse'))}</button>`;
  row.querySelectorAll('button').forEach(b => b.onclick = async () => {
    row.querySelectorAll('button').forEach(x => { x.disabled = true; });
    try {
      const r = await post(`api/approvals/${id}/${b.dataset.d}`);
      row.textContent = String(r.message || t(b.dataset.d === 'reject' ? 'Rejected' : 'Approved')).split('\n')[0];
      if (b.dataset.d === 'approve') taliaDone();
    } catch (e) { row.textContent = e.message; }
  });
  card.append(row);
}
/**
 * A session's question read as a card (1.119.0, J3-5): one button per option, the recommended one first in colour (R268).
 * A touch sends the letter to the session as your answer, as on the board. next: what shows the question after this one.
 */
function taliaOptions(card, q, next = null) {
  card.insertAdjacentHTML('beforeend', q.form ? askContext(q.context) : askPoints(q.points)); // a form says each question's own points; alone, the context is in what is said
  if (q.see) card.append(askSee(q.id));
  if (q.form) { card.append(askForm(q.id, q.seq, q.form, next)); return; }
  const opts = Object.entries(q.options || {});
  if (q.kind !== 'question' || !opts.length) return;
  // 1.223.0 (lot 3): one line per option, full width, its letter in a pill (said by its words, the letter stays on screen);
  // the chosen one stays lit, the others fade, then the answer is written under them
  const row = document.createElement('div'); row.className = 'talia-confirm talia-opts-list';
  for (const [k, v] of opts) {
    const b = document.createElement('button'); b.type = 'button'; b.className = 'talia-opt' + (k === q.recommended ? ' talia-opt-rec' : '');
    b.innerHTML = `<span class="talia-opt-k no-i18n" aria-hidden="true">${esc(k.slice(-1))}</span><span class="no-i18n">${esc(v)}</span>${k === q.recommended ? `<span class="talia-opt-tag">${esc(t('Recommended'))}</span>` : ''}`;
    b.setAttribute('aria-label', `${k.slice(-1)}: ${v}`);
    b.onclick = async () => {
      row.querySelectorAll('button').forEach(x => { x.disabled = true; x.classList.toggle('chosen', x === b); });
      const note = document.createElement('p'); note.className = 'small talia-opt-note'; row.after(note);
      try { const r = await post(`api/agents/s/${encodeURIComponent(q.id)}/reply`, { text: k, seq: q.seq }); note.textContent = r.next ? t('Noted. The next question is there.') : t('Sent to the session: {text}', { text: v }); if (r.next) next?.(); }
      catch (e) { note.textContent = e.message; }
    };
    row.append(b);
  }
  card.append(row);
}
/**
 * 1.223.0 (lot 3): a request read back, as a decision card: how to say yes, written (never a class letter); what, in one
 * sentence; what will leave, on a calm surface; a button that names the action. In the app only (c): no approve button,
 * one that opens the app's approvals.
 */
function taliaDecision(card, a) {
  const how = { a: t('Say yes · can be undone for 10 s'), b: t('Say yes, then tap the card'), c: t('In the app only') }[a.how] || '';
  const box = document.createElement('div'); box.className = 'talia-decide'; box.dataset.how = a.how;
  box.innerHTML = `<p class="talia-how"><span class="talia-pill" aria-hidden="true"></span>${esc(how)}</p><p class="talia-what no-i18n">${esc(a.what)}</p>`
    + (a.detail ? `<p class="talia-detail no-i18n">${esc(a.detail)}</p>` : '');
  const row = document.createElement('div'); row.className = 'talia-confirm';
  if (a.how === 'c') {
    const go = document.createElement('a'); go.className = 'btn'; go.href = '#chat'; go.textContent = t('Open in the app'); row.append(go);
  } else {
    const short = a.what.length > 48 ? a.what.slice(0, 47) + '…' : a.what;
    row.innerHTML = `<button type="button" class="btn btn-primary" data-d="approve"></button><button type="button" class="btn" data-d="reject">${esc(t('Refuse'))}</button>`;
    row.firstChild.textContent = t('Yes: {what}', { what: short });
    row.querySelectorAll('button').forEach(b => b.onclick = async () => {
      row.querySelectorAll('button').forEach(x => { x.disabled = true; });
      try { const r = await post(`api/approvals/${a.id}/${b.dataset.d}`); row.textContent = String(r.message || t(b.dataset.d === 'reject' ? 'Rejected' : 'Approved')).split('\n')[0]; if (b.dataset.d === 'approve') taliaDone(); taliaTodoCount(); }
      catch (e) { row.textContent = e.message; }
    });
  }
  box.append(row);
  card.append(box);
}
/**
 * 1.223.0 (lot 3): what was just approved aloud and is held: its ring of ten seconds, emptying, « say stop to cancel »,
 * and a Cancel button. At the end, « Gone ahead. »; cancelled, what the server says (« nothing went out »).
 */
async function taliaHeld() {
  let held = [];
  try { held = (await api('api/approvals')).held || []; } catch { return; }
  const now = Date.now() / 1000;
  for (const h of held.filter(x => +x.hold_until > now)) {
    const left = Math.max(0, +h.hold_until - now);
    const card = taliaCard(t('Approved by voice'), null, `<p class="no-i18n">${esc(String(h.summary).split('\n')[0])}</p><div class="talia-hold" role="progressbar" aria-label="${esc(t('Time left to cancel'))}"><i></i></div><p class="small talia-hold-say">${esc(t('Say « stop » to cancel.'))}</p>`, 'talia-held');
    if (talia.shown) talia.shown.held = true;
    const bar = card.querySelector('.talia-hold i');
    bar.style.animationDuration = left.toFixed(2) + 's';
    const row = document.createElement('div'); row.className = 'talia-confirm';
    const cancel = document.createElement('button'); cancel.type = 'button'; cancel.className = 'btn'; cancel.textContent = t('Cancel');
    row.append(cancel); card.append(row);
    const end = setTimeout(() => { card.querySelector('.talia-hold-say').textContent = t('Gone ahead.'); row.remove(); card.querySelector('.talia-hold').remove(); taliaDone(); }, left * 1000);
    card.addEventListener('talia-stopped', e => { clearTimeout(end); card.querySelector('.talia-hold-say').textContent = e.detail || t('Stopped.'); row.remove(); card.querySelector('.talia-hold')?.remove(); });
    cancel.onclick = async () => {
      clearTimeout(end); cancel.disabled = true;
      let say = t('Stopped.');
      try { say = (await post('api/talia/stop', {})).say || say; } catch {}
      card.querySelector('.talia-hold-say').textContent = say; row.remove(); card.querySelector('.talia-hold')?.remove();
    };
  }
}
/**
 * A gesture only you make (1.129.0, J3-6): what, where, the exact command to copy, the pipeline's link; « Done » or « Drop ».
 * Nothing here runs it.
 */
function taliaGestureCard(g, onClose) {
  const box = document.createElement('div'); box.className = 'talia-gesture'; box.dataset.id = g.id;
  const kinds = { push: t('Push'), merge: t('Merge'), label: t('Label'), deploy: t('Deploy'), script: t('Script'), other: t('Gesture') };
  const where = [g.machine, g.project].filter(Boolean).join(' · ');
  const link = /^https?:\/\//i.test(g.link || '') ? `<a class="no-i18n" href="${esc(g.link)}" target="_blank" rel="noopener noreferrer">${esc(g.link)}</a>` : '';
  box.innerHTML = `<div class="talia-card-head"><b class="no-i18n">${esc(g.title)}</b><span class="chip">${esc(kinds[g.kind] || kinds.other)}</span></div>`
    + (where ? `<p class="muted small no-i18n">${esc(where)}</p>` : '')
    + (g.command ? `<pre class="talia-gesture-cmd no-i18n"><code>${esc(g.command)}</code></pre>` : '')
    + (link ? `<p class="small">${link}</p>` : '')
    + (g.on && +g.due > Date.now() / 1000 ? `<p class="small">${esc(t('Reminded when « {name} » receives an event', { name: g.on }))}</p>` : '')
    + (g.source ? `<p class="muted small">${esc(t('Prepared by {who}', { who: g.source }))}</p>` : '');
  const row = document.createElement('div'); row.className = 'talia-confirm';
  if (g.command) {
    const c = document.createElement('button'); c.type = 'button'; c.className = 'btn'; c.textContent = t('Copy the command');
    c.onclick = async () => { try { await navigator.clipboard.writeText(g.command); toast(t('Copied')); } catch { toast(t('Copy did not work in this browser.')); } };
    row.append(c);
  }
  for (const [d, label, cls] of [['done', t('Done'), 'btn btn-primary'], ['drop', t('Not to do'), 'btn btn-quiet']]) {
    const b = document.createElement('button'); b.type = 'button'; b.className = cls; b.textContent = label;
    b.onclick = async () => {
      row.querySelectorAll('button').forEach(x => { x.disabled = true; });
      try { await post(`api/gestures/${g.id}/${d}`); row.textContent = d === 'done' ? t('Marked done.') : t('Set aside.'); if (d === 'done') taliaDone(); onClose?.(); }
      catch (e) { row.textContent = e.message; }
    };
    row.append(b);
  }
  box.append(row);
  return box;
}
/** The gestures that wait, on Talia's screen (hidden when none). */
async function taliaGestures() {
  const r = await api('api/gestures');
  const list = $('#talia-gesture-list'); list.textContent = '';
  for (const g of r.waiting || []) list.append(taliaGestureCard(g, () => setTimeout(() => taliaGestures().catch(() => {}), 800)));
  $('#talia-gestures').hidden = !(r.waiting || []).length;
}
