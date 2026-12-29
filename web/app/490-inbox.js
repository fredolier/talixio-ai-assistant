// To handle: approvals, questions, notifications, mail.

// ---- To handle (D6) ----
// Redesign D6 (ux-architecture.md §3.2-3.5, §5 row 4; the socle's shell.html): one page (#inbox) lists what
// waits for the user: approvals, agents' questions (the board's « Needs you »), mail to deal with (to answer, to do) and
// unread notifications, with tabs by kind and one badge on its entry (the phone bar's third tab). Each row opens its source
// (the chat, the session in Agents, the Mail view, the notification's link) and keeps the source's own actions, through
// the routes those pages call: nothing new on the server. The Notifications and Mail
// views stay, reachable here (the notifications' entry under this one, in More on a phone).
const IX = { tab: 'all', items: [], mailN: 0, mailAt: 0, sig: '', loading: null, team: false, teamN: 0, teamAt: 0, say: new Map(), saying: null };
const IX_TABS = [['all', 'Everything'], ['approvals', 'Approvals'], ['team', 'My agent team'], ['agents', 'Agent questions'], ['mail', 'Mail'], ['notifs', 'Notifications']];
const IX_KIND = { approvals: 'approval', team: 'team', agents: 'agent', mail: 'mail', notifs: 'notif' };
const IX_MAIL = ['reply', 'action']; // the mail to deal with; the rest stays in the Mail view
const inboxSig = () => [state.notifUnread || 0, state.pendingApprovals || 0, state.agentsNeed || 0].join(',');
function inboxBadge() {
  const b = $('#inbox-count'); if (!b) return;
  const n = (state.notifUnread || 0) + (state.pendingApprovals || 0) + (state.agentsNeed || 0) + (IX.mailN || 0) + (IX.teamN || 0);
  b.textContent = n > 99 ? '99+' : String(n); b.hidden = !n;
}
/** The mail count for the badge, at most every five minutes (the sorting itself runs every fifteen). */
function inboxMailCount() {
  if (!state.status || Date.now() - IX.mailAt < 300000) return;
  IX.mailAt = Date.now();
  api('api/mail').then(d => { IX.mailN = d.mailbox && d.enabled ? (d.emails || []).filter(m => m.status !== 'done' && IX_MAIL.includes(m.label)).length : 0; inboxBadge(); }).catch(() => {});
}
/**
 * My agent team's commands waiting for your yes (1.138.0): counted for the badge at most every two minutes, only once the
 * team is connected (Settings → My agent team). Its own requests expire after an hour: two minutes is a fair delay.
 */
function inboxTeamCount() {
  if (!state.status || Date.now() - IX.teamAt < 120000) return;
  IX.teamAt = Date.now();
  api('api/team').then(d => { IX.team = !!d.configured; IX.teamN = (d.approvals || []).length; inboxBadge(); inboxTeamTab(); }).catch(() => {});
}
function inboxTeamTab() { const b = $('#inbox-tab-team'); if (b) b.hidden = !(IX.teamN || IX.teamError || IX.tab === 'team'); // 1.317.0: only when it asks; its page is Agents → My team
  const a = $('#inbox-tab-agents'); if (a) a.hidden = tradeOff().includes('agents') && !state.agentsNeed; }
/** Called after every badge update: the inbox's badge follows, and the page reloads when a count it shows changed. */
function inboxChanged() {
  inboxBadge(); inboxMailCount(); inboxTeamCount();
  const v = $('#view-inbox');
  if (v && !v.hidden && !IX.loading && inboxSig() !== IX.sig) loadInbox().catch(() => {});
}
async function loadInbox() {
  IX.loading = (async () => {
    const got = await Promise.allSettled([api('api/approvals'), api('api/agents'), api('api/mail'), api('api/notifications'), api('api/team')]);
    if (got.slice(0, 4).every(g => g.status === 'rejected')) throw got[0].reason;
    const [ap, ag, ml, nt, tm] = got.map(g => g.status === 'fulfilled' ? g.value : null), items = [];
    IX.teamError = got[4].status === 'rejected' ? got[4].reason.message : '';
    if (tm) {
      IX.team = !!tm.configured; IX.teamN = (tm.approvals || []).length + (tm.library?.pending || 0); IX.teamAt = Date.now();
      for (const x of tm.approvals || []) items.push({ kind: 'team', id: x.id, ts: x.created, x });
      if (tm.library?.pending) items.push({ kind: 'team', id: 'reads', ts: Date.now() / 1000, x: { reads: tm.library.pending } }); // answered on the team's page
    }
    if (ap) { state.pendingApprovals = ap.approvals.length; for (const x of ap.approvals) items.push({ kind: 'approval', id: String(x.id), ts: x.created, x }); }
    if (ag) {
      const need = (ag.sessions || []).filter(s => s.column === 'need');
      for (const x of need) items.push({ kind: 'agent', id: x.id, ts: x.updated, x });
      if (need.length !== state.agentsNeed) { state.agentsNeed = need.length; setFleetBadge(); }
    }
    if (ml) {
      const list = ml.mailbox && ml.enabled ? (ml.emails || []).filter(m => m.status !== 'done' && IX_MAIL.includes(m.label)) : [];
      IX.mailN = list.length; IX.mailAt = Date.now();
      for (const x of list) items.push({ kind: 'mail', id: String(x.uid), ts: x.ts, x });
    }
    if (nt) { state.notifUnread = nt.unread; for (const x of nt.notifications.filter(n => !n.read_at)) items.push({ kind: 'notif', id: String(x.id), ts: x.created, x }); }
    const order = Object.values(IX_KIND);
    IX.items = items.sort((a, b) => order.indexOf(a.kind) - order.indexOf(b.kind) || b.ts - a.ts);
    setBadge();
  })();
  try { await IX.loading; } finally { IX.loading = null; IX.sig = inboxSig(); }
  inboxRender();
}
function inboxRender() {
  const counts = { all: IX.items.length };
  for (const [k, kind] of Object.entries(IX_KIND)) counts[k] = IX.items.filter(i => i.kind === kind).length;
  for (const b of document.querySelectorAll('#view-inbox [role=tab]')) {
    const on = b.dataset.ix === IX.tab;
    b.setAttribute('aria-selected', String(on)); b.tabIndex = on ? 0 : -1;
    b.querySelector('.count').textContent = counts[b.dataset.ix] || '';
  }
  $('#inbox-panel').setAttribute('aria-labelledby', 'inbox-tab-' + IX.tab);
  const shown = IX.tab === 'all' ? IX.items : IX.items.filter(i => i.kind === IX_KIND[IX.tab]);
  const list = $('#inbox-list'); list.innerHTML = '';
  for (const it of shown) list.append(inboxRow(it));
  inboxTeamTab(); inboxBulk();
  const err = $('#inbox-team-error'); err.hidden = !IX.teamError; err.textContent = IX.teamError ? t('My agent team: {e}', { e: IX.teamError }) : '';
  $('#inbox-empty').hidden = shown.length > 0;
  $('#inbox-all-read').hidden = !(state.notifUnread > 0);
}
/**
 * 1.235.0: several requests answered at once. The button opens the list of what will be done; only the requests on that
 * list go, in order, and the first failure stops there. The sensitive ones (class C of VoiceRules: commands, money,
 * installs, code) are never in it: they are approved one by one.
 */
function inboxBulk() {
  const box = $('#inbox-bulk'), all = IX.items.filter(i => i.kind === 'approval'), easy = all.filter(i => i.x.class !== 'C');
  box.hidden = !(['all', 'approvals'].includes(IX.tab) && easy.length > 1);
  if (box.hidden) { IX.bulk = null; return; }
  if (IX.bulk && !IX.bulk.every(id => easy.some(i => i.id === id))) IX.bulk = null; // one was answered meanwhile: read the list again
  const listed = IX.bulk && easy.filter(i => IX.bulk.includes(i.id));
  box.innerHTML = listed
    ? `<p><b>${esc(t('These {n} actions will be done now:', { n: listed.length }))}</b></p><ol>${listed.map(i => `<li class="no-i18n">${esc(apText(i.x).title)}</li>`).join('')}</ol>
      ${all.length > easy.length ? `<p class="muted small">${esc(t('Commands, money and installs are approved one by one.'))}</p>` : ''}
      <div class="ix-bulk-acts"><button class="btn small" type="button" data-b="no">${esc(t('Cancel'))}</button><button class="btn small btn-primary" type="button" data-b="yes">${icon('check')}${esc(t('Approve all {n}', { n: listed.length }))}</button></div>`
    : `<div class="ix-bulk-acts"><span>${esc(t('{n} requests wait for your yes.', { n: easy.length }))}</span><button class="btn small" type="button" data-b="open">${icon('list-checks')}${esc(t('Approve them together…'))}</button></div>`;
  box.querySelectorAll('[data-b]').forEach(b => b.onclick = async () => {
    if (b.dataset.b === 'open') { IX.bulk = easy.map(i => i.id); inboxBulk(); $('#inbox-bulk [data-b=yes]').focus(); return; }
    if (b.dataset.b === 'no') { IX.bulk = null; inboxBulk(); $('#inbox-bulk [data-b=open]').focus(); return; }
    const ids = IX.bulk; IX.bulk = null; let n = 0;
    box.querySelectorAll('button').forEach(x => x.disabled = true);
    try { for (const id of ids) { const r = await post(`api/approvals/${id}/approve`); appendMessages(r.messages); n++; } toast(t('{n} approved', { n })); }
    catch (e) { toast(t('{n} approved, then: {e}', { n, e: e.message })); }
    await loadApprovals(); await loadInbox().catch(e => toast(e.message));
  });
}
const ixStatus = (cls, ic, label) => `<span class="ix-status${cls ? ' ' + cls : ''}">${icon(ic)}${esc(label)}</span>`;
const ixTime = ts => `<time datetime="${new Date(ts * 1000).toISOString()}">${esc(fmtTime(ts))}</time>`;
function inboxRow(it) {
  const { kind, x } = it, li = document.createElement('li');
  li.className = 'ix-row'; li.dataset.kind = kind; li.dataset.id = it.id;
  const row = (ic, href, title, sub, meta, acts) => `<span class="ix-ic" aria-hidden="true">${icon(ic)}</span>
    <div class="ix-main"><a class="ix-title no-i18n" href="${esc(href)}">${esc(title)}</a>${sub ? `<div class="ix-sub">${sub}</div>` : ''}<div class="ix-meta">${meta}</div></div>
    <div class="ix-acts">${acts}</div>`;
  const btn = (a, label, cls = '', ic = '') => `<button class="btn small${cls ? ' ' + cls : ''}" type="button" data-a="${a}">${ic ? icon(ic) : ''}${esc(label)}</button>`;
  if (kind === 'approval') { // the chat's card (loadApprovals), as a row: the same request, the same three answers
    const site = ['fetch_url', 'browser_open'].includes(x.tool) ? siteOf(x.args_decoded?.url || '') : '';
    const always = site ? t('Always allow {site}', { site }) : x.tool === 'web_search' ? t('Always allow web search')
      : x.routine_title ? t('Always allow for the routine "{title}"', { title: x.routine_title }) : '';
    const args = x.args_decoded && Object.keys(x.args_decoded).length && !['fetch_url', 'browser_open', 'web_search'].includes(x.tool)
      ? `<details class="what-args"><summary>${esc(t('Show the details'))}</summary><pre class="no-i18n">${esc(JSON.stringify(x.args_decoded, null, 2))}</pre></details>` : '';
    const say = apText(x);
    li.innerHTML = row('hand', '#chat', say.title, (say.body ? `<div class="ix-body no-i18n">${esc(say.body.replace(/\n\s*\n+/g, '\n'))}</div>` : '') + args, ixStatus('waiting', 'hand', t('Waiting for approval')) + ixTime(x.created),
      (always ? btn('always', always, 'btn-quiet') : '') + btn('reject', t('Reject')) + btn('approve', t('Approve'), 'btn-primary', 'check'));
  } else if (kind === 'team' && x.reads) {
    li.innerHTML = row('bot', '#agents/team', pN('My agent team asks to read a file', 'My agent team asks to read {n} files', x.reads), '', ixStatus('wait', 'hand', t('Needs you')), '');
  } else if (kind === 'team') { // 1.138.0: a command of my agent team that waits for your yes; what the agent wrote is data
    const prog = x.program.split('/').pop();
    const sub = `<pre class="no-i18n">${esc(x.program + '\n' + JSON.stringify(x.args, null, 1))}</pre>`
      + (x.reason ? `<div class="no-i18n">${esc(t('The agent says:'))} « ${esc(x.reason)} »</div>` : '');
    const meta = ixStatus('waiting', 'hand', t('Waits for your yes')) + `<span class="no-i18n">${esc(x.via || x.agent)}</span>` + ixTime(x.created);
    li.innerHTML = row('bot', '#inbox', t('Run {program}', { program: prog }), sub, meta, btn('refuse', t('Refuse')) + btn('approve', t('Approve'), 'btn-primary', 'check'));
  } else if (kind === 'agent') { // a session of the board's « Needs you »: a permission is answered here, a question too, by one of its options or in your words (1.238.0)
    const perm = x.state === 'permission', told = !perm && x.asks === false, q = perm ? null : abPlainAsk(x), draft = IX.say.get(x.id);
    const sub = perm ? `<code class="no-i18n">${esc(String(x.question || '').slice(0, 400))}</code> ${abSafety(x)}` : `<span class="no-i18n${q.plain ? ' ask-said' : ''}">${esc(q.ask)}</span>`;
    const meta = ixStatus(told ? '' : 'waiting', perm ? 'hand' : 'bot', perm ? t('Asks for permission') : told ? t('To read: it asks nothing') : t('Waits for your answer'))
      + (abMeta(x) ? `<span class="no-i18n">${esc(abMeta(x))}</span>` : '') + `<span>${esc(pilotAgo(x.updated))}</span>`;
    li.innerHTML = row('bot', '#agents', abTitle(x), sub, meta, perm ? btn('open', t('Open'), 'btn-quiet') + btn('deny', t('Deny')) + btn('allow', t('Allow'), 'btn-primary', 'check')
      : btn('open', t('Open'), 'btn-quiet') + btn('write', t(q.opts.length || q.form ? 'Another answer' : 'Reply'), q.opts.length || q.form || told ? '' : 'btn-primary', 'message-square') + (told ? btn('seen', t('Mark as read'), 'btn-primary', 'check') : ''));
    if (q?.context) li.querySelector('.ix-sub').insertAdjacentHTML('beforebegin', askContext(q.context));
    if (q?.points?.length) li.querySelector('.ix-meta').insertAdjacentHTML('beforebegin', askPoints(q.points));
    if (x.see) li.querySelector('.ix-meta').before(askSee(x.id));
    if (q?.opts.length) li.querySelector('.ix-meta').insertAdjacentHTML('beforebegin', `<div class="ix-opts" role="group" aria-label="${esc(t('Answer with one of its options:'))}">${q.opts.map(([k, v]) =>
      `<button type="button" class="btn${k === q.best ? ' best' : ''}" data-say="${esc(q.plain ? k : k + ') ' + v)}"><b class="no-i18n">${esc(k.slice(-1))}</b><span class="no-i18n">${esc(v)}</span>${k === q.best ? `<em>${esc(t('recommended'))}</em>` : ''}</button>`).join('')}</div>`);
    if (q?.form) li.querySelector('.ix-acts').before(askForm(x.id, x.seq, q.form, r => { toast(abHeard(r)); AB.rev = -1; inboxAgain(); }));
    li.querySelectorAll('[data-say]').forEach(b => b.onclick = () => inboxAct(it, 'reply', b, b.dataset.say));
    if (draft !== undefined) inboxWrite(it, li, draft);
  } else if (kind === 'mail') { // the Mail view's row (loadMail): the same answers
    const sub = `<span class="no-i18n">${esc(x.sender)}</span> · <span class="no-i18n">${esc(x.summary || x.snippet.slice(0, 160))}</span>`;
    const meta = ixStatus('', 'mail', t(MAIL_LABELS[x.label])) + (x.due ? ixStatus('waiting', 'clock', t('Due {d}', { d: x.due })) : '') + `<span>${esc(fmtDate(x.ts))}</span>`;
    li.innerHTML = row('mail', '#mail', x.subject, sub, meta, (x.label === 'reply' ? btn('draft', t('Prepare a reply')) : '') + btn('task', t('→ Task')) + btn('done', t('Done'), 'btn-primary', 'check'));
    li.querySelector('[data-a=task]').title = t('Make it a task on the board');
  } else { // an unread notification: its link opens it (and marks it read, as in Notifications)
    const sp = x.space ? state.spaces.find(s => s.id === x.space) : null;
    const meta = (sp ? `<span class="ix-space no-i18n"><i style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i>${esc(sp.name)}</span>` : '') + ixTime(x.created);
    li.innerHTML = row('bell', x.url || '#notifications', x.title, `<span class="no-i18n">${esc(abTail(abPlain(x.body), 220))}</span>`, meta, btn('read', t('Mark as read')));
  }
  li.querySelector('a.ix-title').addEventListener('click', e => {
    if (kind === 'agent') { e.preventDefault(); inboxOpenAgent(x.id); }
    if (kind === 'notif') post('api/notifications/read', { id: x.id }).then(r => { state.notifUnread = r.unread; setBadge(); }).catch(() => {});
  });
  for (const b of li.querySelectorAll('.ix-acts [data-a]')) b.onclick = () => inboxAct(it, b.dataset.a, b);
  return li;
}
function inboxOpenAgent(id) {
  const m = pjShown() && PJ.list.find(x => x.open === id); if (m) { pjGo(m.id); return; } // its conversation is on this page
  paletteGo('agents').then(() => abOpen(id));
}
/** 1.238.0: the answer is written in the row itself; what is being written survives a redraw of the list. */
function inboxWrite(it, li, text = '') {
  const id = it.x.id; IX.say.set(id, text);
  li.querySelector('[data-a=write]').hidden = true;
  const f = document.createElement('form'); f.className = 'ix-write';
  f.innerHTML = `<textarea rows="2" aria-label="${esc(t('Reply to this session…'))}" placeholder="${esc(t('Reply to this session…'))}"></textarea><button class="btn btn-primary" type="submit">${esc(t('Send'))}</button>`;
  const ta = f.firstChild; ta.value = text;
  ta.oninput = () => IX.say.set(id, ta.value);
  ta.onkeydown = e => {
    if (e.key === 'Escape') { IX.say.delete(id); f.remove(); const b = li.querySelector('[data-a=write]'); b.hidden = false; b.focus(); }
    else if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && matchMedia('(pointer: fine)').matches) { e.preventDefault(); f.requestSubmit(); }
  };
  f.onsubmit = e => { e.preventDefault(); if (ta.value.trim()) inboxAct(it, 'reply', f.lastChild, ta.value.trim()); };
  li.querySelector('.ix-acts').before(f);
  if (IX.saying === id) requestAnimationFrame(() => { if (document.activeElement === document.body) ta.focus(); });
  ta.onfocus = () => { IX.saying = id; }; ta.onblur = () => { if (ta.isConnected) IX.saying = null; };
}
async function inboxAct(it, a, b, text = '') {
  const { kind, x } = it, row = b.closest('.ix-row');
  if (kind === 'agent' && a === 'open') { inboxOpenAgent(x.id); return; }
  if (kind === 'agent' && a === 'write') { IX.saying = x.id; inboxWrite(it, row); row.querySelector('.ix-write textarea').focus(); row.querySelector('.ix-write').scrollIntoView({ block: 'center' }); return; }
  if (kind === 'mail' && a === 'task') { // as in the Mail view: the board's card editor, filled from the mail
    openCard(null, { space: state.space, title: x.subject, due_date: x.due || '', links: [{ type: 'email', ref: x.uid, label: x.subject }],
      body: `From ${x.sender} <${x.email}>, ${new Date(x.ts * 1000).toLocaleDateString(LOCALE)}${x.summary ? '\n\n' + x.summary : ''}` });
    return;
  }
  if (kind === 'mail' && a === 'draft') { // as in the Mail view: the request, written in the chat of General
    location.hash = '#chat'; if (state.space) await switchSpace(0);
    $('#input').value = `Prepare a reply to the email from ${x.sender} "${x.subject}" (uid ${x.uid}) and save it as a draft. `; autosize(); $('#input').focus();
    return;
  }
  row.querySelectorAll('.ix-acts button, .ix-opts button, .ix-write button').forEach(y => y.disabled = true);
  try {
    if (kind === 'team') {
      const r = await post(`api/team/approvals/${encodeURIComponent(x.id)}`, { decision: a });
      toast(t(r.state === 'refused' ? 'Refused: the command does not run.' : 'Approved: the command runs.'));
    } else if (kind === 'approval') {
      const r = await post(`api/approvals/${x.id}/${a}`); appendMessages(r.messages); presenceBeat(); toast(t(a === 'reject' ? 'Rejected' : 'Approved'));
      await loadApprovals(); // the chat's card goes too
    } else if (kind === 'agent' && a === 'seen') { await post(`api/agents/s/${encodeURIComponent(x.id)}/seen`, {}); AB.rev = -1;
    } else if (kind === 'agent') {
      const r = await post(`api/agents/s/${encodeURIComponent(x.id)}/${a}`, { ...(text ? { text } : {}), seq: x.seq }); IX.say.delete(x.id);
      toast(r.next ? t('Noted. The next question is there.') : abHeard(r));
      AB.rev = -1;
    } else if (kind === 'mail') await post(`api/mail/${x.uid}/done`);
    else { const r = await post('api/notifications/read', { id: x.id }); state.notifUnread = r.unread; }
  } catch (e) { toast(e.message); }
  await inboxAgain();
}
const abHeard = r => r.listening ? t('Sent to the session.') : t('Queued: if the terminal already shows its own prompt, answer there.');
/** The page these rows are on, drawn again. */
function inboxAgain() { return (pjShown() ? pjLoad() : $('#view-home')?.hidden === false ? loadHome() : loadInbox()).catch(e => toast(e.message)); }
function inboxNext() {
  const sec = document.createElement('section');
  sec.id = 'view-inbox'; sec.className = 'view page inbox-page'; sec.hidden = true; sec.setAttribute('aria-labelledby', 'inbox-title');
  sec.innerHTML = `<header class="inbox-head"><h2 id="inbox-title"></h2><div class="tabs" role="tablist">${IX_TABS.map(([k, label]) =>
      `<button class="tab" role="tab" type="button" id="inbox-tab-${k}" data-ix="${k}" aria-controls="inbox-panel" aria-selected="${k === 'all'}" tabindex="${k === 'all' ? 0 : -1}"><span>${esc(t(label))}</span><span class="count no-i18n"></span></button>`).join('')}</div></header>
    <p class="inbox-intro">${esc(t('What waits for you, in every space: approvals, agents’ questions, mail to deal with and unread notifications. Each one opens where it comes from.'))}</p>
    <div id="inbox-panel" role="tabpanel" aria-labelledby="inbox-tab-all"><p id="inbox-team-error" class="inbox-intro no-i18n" role="status" hidden></p><div id="inbox-bulk" class="inbox-bulk" hidden></div><ul id="inbox-list" class="inbox-list"></ul>
      <div id="inbox-empty" class="empty" hidden><span class="tile">${icon('inbox')}</span><div class="empty-title">${esc(t('Nothing to handle'))}</div>
        <p class="empty-text">${esc(t('When the assistant or an agent needs you, it shows here.'))}</p><a class="btn small" href="#notifications">${icon('history')}${esc(t('All notifications'))}</a></div></div>
    <p class="inbox-foot"><a href="#notifications">${esc(t('All notifications'))}</a><a href="#mail">${esc(t('All mail'))}</a><a href="#agents">${esc(t('Agent board'))}</a>
      <button id="inbox-all-read" class="btn btn-quiet small" type="button" hidden>${icon('check')}${esc(t('Mark all read'))}</button></p>`;
  sec.querySelector('h2').textContent = t('To handle');
  sec.querySelector('[role=tablist]').setAttribute('aria-label', t('Filter'));
  $('#view-notifications').after(sec);
  VIEWS.inbox = loadInbox;
  const tabs = [...sec.querySelectorAll('[role=tab]')];
  const pick = b => { IX.tab = b.dataset.ix; inboxRender(); b.focus(); };
  for (const b of tabs) b.onclick = () => pick(b);
  sec.querySelector('[role=tablist]').addEventListener('keydown', e => { // the tabs' arrows (WAI-ARIA tabs, automatic activation)
    const i = tabs.indexOf(document.activeElement); if (i < 0) return;
    const j = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[e.key];
    if (j === undefined) return;
    e.preventDefault(); pick(tabs[(j + tabs.length) % tabs.length]);
  });
  $('#inbox-all-read').onclick = async () => { try { const r = await post('api/notifications/read'); state.notifUnread = r.unread; await loadInbox(); } catch (e) { toast(e.message); } };
  // the entry: first of the sidebar, the phone bar's third tab; Notifications under it (in More on a phone)
  const a = Object.assign(document.createElement('a'), { id: 'nav-inbox', href: '#inbox', innerHTML: `${icon('inbox')}<span></span><b id="inbox-count" class="rail-badge" hidden></b>` });
  a.dataset.view = 'inbox'; a.querySelector('span').textContent = t('To handle');
  $('.rail .nav a[data-view=notifications]').before(a);
  const m = Object.assign(document.createElement('a'), { href: '#notifications', className: 'only-mobile', textContent: t('Notifications') }); m.dataset.view = 'notifications';
  $('#more-sheet a[data-view=mail]').after(m);
  // 1.235.0: on a phone, More is a sheet of tiles, each with its icon, the most used first
  const sheet = $('#more-sheet'), end = $('#more-install');
  for (const v of ['talia', 'projects', 'tasks', 'agents', 'mail', 'people', 'apps', 'notifications', 'activity', 'memory', 'privacy', 'settings', 'account']) {
    const e = sheet.querySelector(`a[data-view=${v}]`); if (!e) continue;
    const s = e.querySelector('span') || Object.assign(document.createElement('span'), { textContent: e.textContent });
    e.textContent = ''; e.insertAdjacentHTML('afterbegin', icon(NAV_ICONS[v])); e.append(s); end.before(e);
  }
  // every badge update reaches this one (unread notifications, approvals, agents)
  const was = { setBadge, setFleetBadge };
  setBadge = () => { was.setBadge(); inboxChanged(); };
  setFleetBadge = () => { was.setFleetBadge(); inboxChanged(); };
  applyRail($('#shell').classList.contains('collapsed')); // its name as a tooltip on the icon rail
}
inboxNext();
// ---- end of To handle (D6) ----
