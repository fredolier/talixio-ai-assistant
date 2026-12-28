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
function inboxTeamTab() { const b = $('#inbox-tab-team'); if (b) b.hidden = !IX.team;
  const a = $('#inbox-tab-agents'); if (a) a.hidden = tradeOff().includes('agents') && !state.agentsNeed; }
/** Called after every badge update: the inbox's badge follows, and the page reloads when a count it shows changed. */
function inboxChanged() {
  inboxBadge(); inboxMailCount(); inboxTeamCount();
  const v = $('#view-inbox');
  if (v && !v.hidden && !IX.loading && inboxSig() !== IX.sig) loadInbox().catch(() => {});
}
async function loadInbox() {
  if (location.hash === '#inbox/team') { IX.tab = 'team'; history.replaceState(null, '', '#inbox'); } // a notification's address
  IX.loading = (async () => {
    const got = await Promise.allSettled([api('api/approvals'), api('api/agents'), api('api/mail'), api('api/notifications'), api('api/team')]);
    if (got.slice(0, 4).every(g => g.status === 'rejected')) throw got[0].reason;
    const [ap, ag, ml, nt, tm] = got.map(g => g.status === 'fulfilled' ? g.value : null), items = [];
    IX.teamError = got[4].status === 'rejected' ? got[4].reason.message : '';
    if (tm) {
      IX.team = !!tm.configured; IX.teamN = (tm.approvals || []).length + (tm.library?.pending || 0); IX.teamAt = Date.now(); IX.missions = tm.missions || []; IX.library = tm.library || null;
      for (const x of tm.approvals || []) items.push({ kind: 'team', id: x.id, ts: x.created, x });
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
  inboxTeamTab(); teamMore(); inboxBulk();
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
/**
 * 1.135.0 (PRD J7): under the team's requests, how the team is doing (the master's own synthesis, computed there without a
 * model), its missions, the agents' improvement notebook (accepted or refused here, by the person only) and the monthly
 * review (five closed missions drawn at random, to check that what was claimed holds). Everything an agent wrote is data.
 */
function teamMore() {
  const box = $('#team-more'); if (!box) return;
  box.hidden = !(IX.tab === 'team' && IX.team);
  if (box.hidden) return;
  if (!IX.audit || Date.now() - IX.auditAt > 60000) {
    IX.auditAt = Date.now();
    api('api/team/audit').then(d => { IX.audit = d; teamMoreRender(); }).catch(e => { IX.audit = { error: e.message }; teamMoreRender(); });
    api('api/team/grants').then(d => { IX.gate = d; teamMoreRender(); }).catch(e => { IX.gate = { error: e.message }; teamMoreRender(); });
    api('api/team/teams').then(d => { IX.teams = d; teamMoreRender(); }).catch(e => { IX.teams = { error: e.message }; teamMoreRender(); });
  }
  teamMoreRender();
}
/**
 * 1.216.0 (agent-network 0.53.0, the audit of the audit): figures, not opinions. The dashboard per role and version (30
 * days: missions, share achieved, retries, tokens and minutes a mission, the real tokens against the role's estimate);
 * the A/B trials of a new version of a team role, adopted or dropped by the person; the reviewer's score on drills.
 */
function teamAuditHtml(tm) {
  if (!tm || tm.error) return '';
  const d = tm.dashboard || {}, dr = tm.drills || {}, nf = x => Number(x).toLocaleString(), pc = v => v == null ? '—' : v + ' %';
  const eur = (v, partial) => v == null ? '—' : `≈ ${Number(v).toLocaleString(LOCALE, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} €${partial ? '*' : ''}`;
  const diff = { 'harder than estimated': t('Harder than estimated'), 'easier than estimated': t('Easier than estimated'), 'as estimated': t('As estimated') };
  const rows = (d.roles || []).map(r => `<tr><td class="no-i18n">${esc(r.role)}</td><td class="no-i18n">${esc(r.version)}</td><td class="num">${r.missions}</td><td class="num">${r.achieved_pct} %</td>
    <td class="num">${r.retries}</td><td class="num">${nf(r.tokens_per_mission)}${r.estimate != null ? ` / ${nf(r.estimate)}` : ''}</td><td class="num">${r.minutes_per_mission}</td>
    <td class="num">${eur(r.eur_per_mission, r.eur_partial)}</td><td>${esc(diff[r.difficulty] || '')}</td></tr>`).join('');
  const teamRows = (d.teams || []).map(x => `<tr><td class="no-i18n">#${x.proposal} ${esc(x.objective)}</td><td class="num">${x.missions}</td><td class="num">${x.achieved_pct} %</td><td class="num">${x.retries}</td>
    <td class="num">${nf(x.tokens)}</td><td class="num">${x.minutes}</td><td class="num">${eur(x.eur, x.eur_partial)}</td></tr>`).join('');
  const side = s => esc(t('{m} missions, {p} % achieved, {r} retries, {k} tokens a mission', { m: s.missions, p: s.achieved_pct, r: s.retries, k: nf(s.tokens_per_mission) }));
  const trial = x => `<li class="team-item" data-trial="${esc(x.name.replace(/^team\//, ''))}"><div class="team-line"><b class="no-i18n">${esc(x.name)}</b><span class="chip">${esc(t('A/B trial'))}</span></div>
    <div class="team-text">${esc(t('In force:'))} ${side(x.a)}</div><div class="team-text">${esc(t('New version:'))} ${side(x.b)}</div>
    <div class="team-acts"><button class="btn small" type="button" data-x="drop">${esc(t('Keep the version in force'))}</button>
      <button class="btn small btn-primary" type="button" data-x="${x.a.missions >= x.needed && x.b.missions >= x.needed ? 'adopt' : 'force'}">${icon('check')}${esc(t(x.a.missions >= x.needed && x.b.missions >= x.needed ? 'Adopt the new version' : 'Adopt it now'))}</button></div></li>`;
  const score = s => `<li class="no-i18n">${esc(t('Reviewer version {v}: caught {c} of {n} planted defects ({p}), named {k}; {f} false alarms on {o} clean proposals ({q}).',
    { v: s.version || '?', c: s.caught, n: s.defective, p: pc(s.detection_pct), k: s.named, f: s.false_alarms, o: s.clean, q: pc(s.false_alarm_pct) }))}</li>`;
  return `<h3 class="team-h">${esc(t('The team in figures (30 days)'))}</h3>
    ${rows ? `<div class="team-table"><table><thead><tr><th>${esc(t('Role'))}</th><th>${esc(t('Version'))}</th><th class="num">${esc(t('Missions'))}</th><th class="num">${esc(t('Achieved'))}</th>
      <th class="num">${esc(t('Retries'))}</th><th class="num">${esc(t('Tokens a mission (estimated)'))}</th><th class="num">${esc(t('Minutes a mission'))}</th><th class="num">${esc(t('Cost a mission'))}</th><th>${esc(t('Difficulty'))}</th></tr></thead><tbody>${rows}</tbody></table></div>
      ${teamRows ? `<div class="team-table"><table><thead><tr><th>${esc(t('Team'))}</th><th class="num">${esc(t('Missions'))}</th><th class="num">${esc(t('Achieved'))}</th><th class="num">${esc(t('Retries'))}</th>
        <th class="num">${esc(t('Tokens'))}</th><th class="num">${esc(t('Minutes'))}</th><th class="num">${esc(t('Cost'))}</th></tr></thead><tbody>${teamRows}</tbody></table></div>` : ''}
      <p class="muted small">${esc(t('Costs are estimates: each model\'s tokens at the price of what it cost the team over 30 days. * : a model without a known price is left out.'))}</p>`
      : `<p class="muted small">${esc(t('No figures yet: they come as the team works.'))}</p>`}
    ${(d.trials || []).length ? `<p class="muted small">${esc(t('A new version of a team role runs beside the one in force until you keep one. Give it a few missions on each side first.'))}</p><ul class="team-list">${d.trials.map(trial).join('')}</ul>` : ''}
    <h3 class="team-h">${esc(t('The reviewer, tested'))}</h3>
    <p class="muted small">${esc(t('A drill is a proposal with a planted defect, or none, that the reviewer cannot tell from a real one. It is never applied.'))}</p>
    ${(dr.scores || []).length ? `<ul class="team-roles">${dr.scores.map(score).join('')}</ul>` : ''}
    ${dr.waiting ? `<p class="muted small">${esc(t('{n} drill(s) waiting for the reviewer.', { n: dr.waiting }))}</p>` : ''}
    <p><button id="team-drill" class="btn small" type="button">${esc(t('Run a drill'))}</button></p>
    <h3 class="team-h">${esc(t('The auditors, tested'))}</h3>
    <p class="muted small">${esc(t('An auditor drill gives an auditor the figures of a made-up branch with one agent to stop planted, or none: does it name the right one, and only that one?'))}</p>
    ${(dr.auditors || []).length ? `<ul class="team-roles">${dr.auditors.map(s => `<li class="no-i18n">${esc(t('Auditor version {v}: caught {c} of {n} planted agents ({p}); {f} false alarms in {o} cases ({q}).',
      { v: s.version || '?', c: s.caught, n: s.planted, p: pc(s.detection_pct), f: s.false_alarms, o: s.cases, q: pc(s.false_alarm_pct) }))}</li>`).join('')}</ul>` : ''}
    ${dr.auditors_waiting ? `<p class="muted small">${esc(t('{n} drill(s) waiting for an auditor.', { n: dr.auditors_waiting }))}</p>` : ''}
    <p><button id="team-drill-auditor" class="btn small" type="button">${esc(t('Run an auditor drill'))}</button></p>`;
}
function teamMoreRender() {
  const box = $('#team-more'); if (!box || box.hidden) return;
  const a = IX.audit, au = a?.audit, notes = a?.improvements || [], open = notes.filter(p => p.state === 'proposed'), done = notes.filter(p => p.state !== 'proposed').slice(0, 10);
  const head = (id, label, n) => `<h3 id="${id}" class="team-h">${esc(t(label))}${n ? ` <span class="count no-i18n">${n}</span>` : ''}</h3>`;
  const agents = (au?.agents || []).map(x => `<tr><td class="no-i18n">${esc(x.name)}${x.variant ? ` <span class="chip">${esc(x.variant)}</span>` : ''}</td><td class="no-i18n">${esc(x.role)}</td>
    <td class="no-i18n">${esc(x.status)}</td><td class="num">${x.tokens}</td><td class="num">${x.achieved}</td><td class="num">${x.impossible}</td><td class="num">${x.errors}</td></tr>`).join('');
  const mission = m => `<li class="team-item"><div class="team-line"><span class="chip">${esc(m.state)}</span><span class="no-i18n">${esc(m.objective)}</span></div>
    <div class="ix-meta"><span>${esc(t('{n} tokens', { n: m.tokens_spent }))}</span>${m.created ? ixTime(m.created) : ''}</div>
    ${m.result ? `<div class="team-text no-i18n">${esc(m.result)}</div>` : ''}${m.evidence ? `<div class="team-text no-i18n"><b>${esc(t('Evidence:'))}</b> ${esc(m.evidence)}</div>` : ''}
    ${(m.thread || []).length ? `<details class="what-args"><summary>${esc(t('The master\'s thread'))}</summary><pre class="no-i18n">${esc(m.thread.join('\n'))}</pre></details>` : ''}</li>`;
  const note = p => `<li class="team-item" data-id="${p.id}"><div class="team-line"><code class="no-i18n">${esc(p.target)}</code><span class="no-i18n">${esc(p.agent)}</span>${p.created ? ixTime(p.created) : ''}</div>
    <div class="team-text no-i18n">${esc(p.proposal)}</div><div class="team-text no-i18n muted"><b>${esc(t('What it saw:'))}</b> ${esc(p.evidence)}</div>
    ${p.state === 'proposed' ? `<div class="team-acts"><button class="btn small" type="button" data-a="refuse">${esc(t('Refuse'))}</button><button class="btn small btn-primary" type="button" data-a="accept">${icon('check')}${esc(t('Accept'))}</button></div>`
      : `<div class="ix-meta"><span class="chip">${esc(t(p.state === 'accepted' ? 'Accepted' : 'Refused'))}</span></div>`}</li>`;
  const rv = IX.review, md = a?.models, nf = x => Number(x).toLocaleString(), cap = (v, used) => `<span class="no-i18n">${nf(used)}${v == null ? '' : ' / ' + nf(v)}</span>`;
  // 1.145.0: the master's routes over several models, in their order of preference, with each one's region and daily caps
  const route = r => `<li class="team-item"><div class="team-line"><b class="no-i18n">${esc(r.name)}</b>${r.europe_only ? `<span class="chip">${esc(t('Europe only'))}</span>` : ''}</div>
    <div class="team-table"><table><thead><tr><th>#</th><th>${esc(t('Model'))}</th><th>${esc(t('Region'))}</th><th class="num">${esc(t('Calls today'))}</th><th class="num">${esc(t('Tokens today'))}</th><th>${esc(t('State'))}</th></tr></thead><tbody>
    ${r.models.map((m, i) => `<tr><td class="num">${i + 1}</td><td class="no-i18n">${esc(m.alias)}</td><td>${esc(t(m.europe ? 'Europe' : 'Outside Europe'))}</td>
      <td class="num">${cap(m.calls_per_day, m.calls_today)}</td><td class="num">${cap(m.tokens_per_day, m.tokens_today)}</td>
      <td>${r.europe_only && !m.europe ? `<span class="chip">${esc(t('Skipped: outside Europe'))}</span>` : m.at_cap ? `<span class="chip team-cap">${esc(t('At its daily cap'))}</span>` : `<span class="chip">${esc(t('Available'))}</span>`}</td></tr>`).join('')}
    </tbody></table></div></li>`;
  // 1.200.0 (PRD J3-4): the library's read gate: one token per agent or role, its folders, read or ask; requests waiting; the journal
  const gt = IX.gate, when = ts => new Date(ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  const grantLi = g => `<li class="team-item" data-grant="${g.id}"><div class="team-line"><b class="no-i18n">${esc(g.name)}</b><span class="chip">${esc(t(g.mode === 'ask' ? 'Asks for each file' : 'Reads at once'))}</span>
    ${g.revoked ? `<span class="chip">${esc(t('Revoked'))}</span>` : ''}<code class="no-i18n">${esc(g.folders.join(', '))}</code></div>
    <div class="ix-meta"><span>${esc(t('Read {n} times.', { n: g.reads }))}</span>${g.used ? `<span>${esc(t('Last read: {when}.', { when: when(g.used) }))}</span>` : ''}</div>
    ${g.revoked ? '' : `<div class="team-acts"><button class="btn small" type="button" data-revoke="${g.id}">${esc(t('Revoke'))}</button></div>`}</li>`;
  const readLi = r => `<li class="team-item" data-read="${r.id}"><div class="team-line"><b class="no-i18n">${esc(r.agent)}</b><span class="no-i18n">${esc(r.what)}</span>${ixTime(r.at)}</div>
    ${r.state === 'pending' ? `<div class="team-acts"><button class="btn small" type="button" data-d="refuse">${esc(t('Refuse'))}</button><button class="btn small btn-primary" type="button" data-d="approve">${icon('check')}${esc(t('Allow for 7 days'))}</button></div>`
      : `<div class="ix-meta"><span class="chip">${esc({ served: t('Served'), refused: t('Refused'), approved: t('Allowed'), denied: t('Refused') }[r.state] || r.state)}</span>${r.kind === 'search' ? `<span>${esc(t('{n} results', { n: r.n }))}</span>` : ''}</div>`}</li>`;
  const gateHtml = `${head('team-h-library', 'Your library, as the team\'s memory', (gt?.pending || []).length)}
    <p class="muted small">${esc(t('Each agent or role of the team reads with its own token: only its folders, Internal content only (a Confidential or Secret space stays out), read only, masked as stored. « Asks for each file » waits for your yes before each new file.'))}</p>
    ${IX.library?.legacy ? `<p class="muted small">${esc(t('The token in Settings → My agent team also reads {folder}, at once.', { folder: IX.library.folder }))}</p>` : ''}
    ${gt?.error ? `<p class="inbox-intro no-i18n" role="status">${esc(gt.error)}</p>` : ''}
    ${(gt?.pending || []).length ? `<ul class="team-list">${gt.pending.map(readLi).join('')}</ul>` : ''}
    ${(gt?.grants || []).length ? `<ul class="team-list">${gt.grants.map(grantLi).join('')}</ul>` : `<p class="muted small">${esc(t('No agent has its own token yet.'))}</p>`}
    <form class="team-grant" id="team-grant"><label>${esc(t('Agent or role'))}<input name="name" required maxlength="60" autocomplete="off" placeholder="assistant/archivist"></label>
      <label>${esc(t('Mode'))}<select name="mode"><option value="read">${esc(t('Reads at once'))}</option><option value="ask">${esc(t('Asks for each file'))}</option></select></label>
      <label class="team-grant-wide">${esc(t('Folders, one per line'))}<textarea name="folders" rows="2" required maxlength="900" placeholder="/Talixio"></textarea></label>
      <div class="team-acts"><button class="btn small btn-primary" type="submit">${esc(t('Make its token'))}</button></div></form>
    ${IX.gateToken ? `<p class="muted small" role="status">${esc(t('Its token, shown once: give it to that role on the master as ASSISTANT_LIBRARY_TOKEN.'))} <code class="team-token no-i18n">${esc(IX.gateToken)}</code></p>` : ''}
    ${(gt?.reads || []).length ? `<details class="what-args"><summary>${esc(t('Last reads ({n})', { n: gt.reads.length }))}</summary><ul class="team-list">${gt.reads.map(readLi).join('')}</ul></details>` : ''}`;
  // 1.216.0: the team factory: the team proposes its roles (architect), a reviewer checks, the person approves or refuses here
  const tm = IX.teams, tps = (tm?.proposals || []).filter(p => !p.drill), topen = tps.filter(p => p.state === 'proposed'), tdone = tps.filter(p => p.state !== 'proposed').slice(0, 5);
  const troleLi = r => `<li><b class="no-i18n">team/${esc(r.name)}</b> <span class="no-i18n">${esc(r.description)}</span>
    <div class="ix-meta">${r.commands.length ? `<span>${esc(t('Commands: {list}', { list: r.commands.join(', ') }))}</span>` : `<span>${esc(t('No command'))}</span>`}
      ${r.from ? `<span>${esc(t('From the role {role}, whose secrets it keeps for the commands they share', { role: r.from }))}</span>` : ''}${r.model ? `<span>${esc(t('Model: {m}', { m: r.model }))}</span>` : ''}
      ${r.budget_tokens ? `<span>${esc(t('{n} tokens a mission', { n: nf(r.budget_tokens) }))}</span>` : ''}</div>
    <details class="what-args"><summary>${esc(t('Its instructions'))}</summary><pre class="no-i18n">${esc(r.instructions)}</pre></details></li>`;
  const tprop = p => `<li class="team-item" data-team="${p.id}"><div class="team-line"><b class="no-i18n">#${p.id}</b><span class="no-i18n">${esc(p.objective)}</span><span class="no-i18n">${esc(p.agent)}</span>${p.created ? ixTime(p.created) : ''}</div>
    <div class="team-text no-i18n muted">${esc(p.reason)}</div>
    ${p.roles.length ? `<ul class="team-roles">${p.roles.map(troleLi).join('')}</ul>` : ''}
    ${p.retire.length ? `<div class="team-text">${esc(t('Retires: {list}', { list: p.retire.map(n => 'team/' + n).join(', ') }))}</div>` : ''}
    ${p.review.verdict ? `<div class="team-text"><span class="chip">${esc(t(p.review.verdict === 'ok' ? 'Reviewed: nothing blocks' : 'Reviewed: concerns'))}</span> <span class="no-i18n">${esc(p.review.by)}</span></div><div class="team-text no-i18n">${esc(p.review.note)}</div>`
      : p.state === 'proposed' ? `<div class="team-text"><span class="chip">${esc(t('Not reviewed yet'))}</span></div>` : ''}
    ${p.problems.length ? `<div class="team-text"><b>${esc(t('Cannot be applied as it is:'))}</b> <span class="no-i18n">${esc(p.problems.join('; '))}</span></div>` : ''}
    ${p.state === 'proposed' ? `<div class="team-acts"><button class="btn small" type="button" data-t="refuse">${esc(t('Refuse'))}</button>${p.problems.length ? ''
      : `<button class="btn small btn-primary" type="button" data-t="${p.review.verdict ? 'approve' : 'force'}">${icon('check')}${esc(t(p.review.verdict ? 'Approve the team' : 'Approve without review'))}</button>`}</div>`
      : `<div class="ix-meta"><span class="chip">${esc(t(p.state === 'approved' ? 'Approved' : 'Refused'))}</span></div>`}</li>`;
  const teamsHtml = `${head('team-h-teams', 'Team proposals', topen.length)}
    <p class="muted small">${esc(t('The team composes itself: its architect proposes roles from those installed, its reviewer checks, you decide. A role only uses commands already installed and brings no new right. Ask in the chat: « compose l\'équipe pour … ».'))}</p>
    ${tm?.error ? `<p class="inbox-intro no-i18n" role="status">${esc(tm.error)}</p>` : ''}
    ${topen.length || tdone.length ? `<ul class="team-list">${topen.concat(tdone).map(tprop).join('')}</ul>` : tm && !tm.error ? `<p class="muted small">${esc(t('No team proposal yet.'))}</p>` : ''}
    ${(tm?.roles || []).length ? `<details class="what-args"><summary>${esc(t('Team roles in force ({n})', { n: tm.roles.length }))}</summary><ul class="team-roles">${tm.roles.map(r => `<li><b class="no-i18n">${esc(r.name)}</b> <span class="chip">${esc(t('version {v}', { v: r.version }))}</span> <span class="no-i18n">${esc(r.role.description)}</span>
      <div class="ix-meta">${Object.entries(r.agents || {}).map(([k, v]) => `<span class="no-i18n">${esc(k)}: ${v}</span>`).join('')}</div></li>`).join('')}</ul></details>` : ''}
    ${teamAuditHtml(tm)}`;
  // 1.272.0: its version first: at the bottom of this long page, nobody found it
  box.innerHTML = `${head('team-h-version', 'The team\'s version')}
    <div id="team-update"></div>
    ${teamsHtml}
    ${head('team-h-audit', 'How the team is doing')}
    ${a?.error ? `<p class="inbox-intro no-i18n" role="status">${esc(a.error)}</p>` : !au ? `<p class="muted small">${esc(t('Loading…'))}</p>`
      : `<pre class="team-summary no-i18n">${esc(au.summary)}</pre>${agents ? `<details class="what-args"><summary>${esc(t('Each agent ({n})', { n: au.agents.length }))}</summary>
      <div class="team-table"><table><thead><tr><th>${esc(t('Agent'))}</th><th>${esc(t('Role'))}</th><th>${esc(t('State'))}</th><th class="num">${esc(t('Tokens'))}</th><th class="num">${esc(t('Done'))}</th><th class="num">${esc(t('Impossible'))}</th><th class="num">${esc(t('Errors'))}</th></tr></thead><tbody>${agents}</tbody></table></div></details>` : ''}`}
    ${head('team-h-routes', 'Models and routes', (md?.routes || []).length)}
    <p class="muted small">${esc(t('A route tries its models in order: the first one allowed and under its daily cap answers. A Europe-only route never sends to a model outside Europe.'))}</p>
    ${!md ? '' : md.error ? `<p class="inbox-intro no-i18n" role="status">${esc(md.error)}</p>` : (md.routes || []).length ? `<ul class="team-list">${md.routes.map(route).join('')}</ul>`
      : `<p class="muted small">${esc(t('No route yet: every agent uses its own model (default: {m}). Routes are set in the master\'s configuration.', { m: md.default || '—' }))}</p>`}
    ${head('team-h-code', 'Code sessions')}
    <p class="muted small">${esc(t('A Claude Code session on one of the team\'s projects, in a disposable container: it works on a branch fleet/… and pushes only that branch; merging stays yours. It shows in Agents.'))}</p>
    <form class="team-code" id="team-code"><label>${esc(t('Project'))}<input name="project" required maxlength="60" autocomplete="off" placeholder="demo"></label>
      <label>${esc(t('Branch to go on with (optional)'))}<input name="branch" maxlength="90" autocomplete="off" placeholder="fleet/…"></label>
      <label class="team-code-brief">${esc(t('Brief'))}<textarea name="brief" rows="3" required maxlength="8000" placeholder="${esc(t('What the session should do, tests included…'))}"></textarea></label>
      <div class="team-acts"><button class="btn small btn-primary" type="submit">${esc(t('Start the session'))}</button></div></form>
    ${gateHtml}
    ${head('team-h-missions', 'Missions', (IX.missions || []).length)}
    ${(IX.missions || []).length ? `<ul class="team-list">${IX.missions.map(mission).join('')}</ul>` : `<p class="muted small">${esc(t('No mission yet. Ask in the chat: « give my agent team a mission… ».'))}</p>`}
    ${head('team-h-notes', 'Improvement notebook', open.length)}
    <p class="muted small">${esc(t('The agents propose changes to their roles, tools or the way the team works. Accepting writes your decision; you apply the change yourself.'))}</p>
    ${open.length || done.length ? `<ul class="team-list">${open.concat(done).map(note).join('')}</ul>` : `<p class="muted small">${esc(t('No proposal yet.'))}</p>`}
    ${head('team-h-review', 'Monthly review')}
    <p class="muted small">${esc(t('Five missions closed this month, drawn at random: check that what was claimed holds.'))}</p>
    <p><button id="team-review" class="btn small" type="button">${icon('refresh-cw')}${esc(t(rv ? 'Draw again' : 'Draw five missions'))}</button></p>
    ${rv?.error ? `<p class="inbox-intro no-i18n" role="status">${esc(rv.error)}</p>` : rv ? (rv.drawn.length ? `<ul class="team-list">${rv.drawn.map(mission).join('')}</ul>` : `<p class="muted small">${esc(t('No mission closed in the last 30 days.'))}</p>`) : ''}`;
  for (const li of box.querySelectorAll('.team-item[data-id]')) for (const b of li.querySelectorAll('[data-a]')) b.onclick = async () => {
    b.disabled = true;
    try { await post(`api/team/improvements/${li.dataset.id}`, { decision: b.dataset.a }); toast(t('Recorded')); IX.audit = null; teamMore(); } catch (e) { toast(e.message); b.disabled = false; }
  };
  for (const li of box.querySelectorAll('.team-item[data-team]')) for (const b of li.querySelectorAll('[data-t]')) b.onclick = async () => {
    b.disabled = true;
    try {
      await post(`api/team/teams/${li.dataset.team}`, { decision: b.dataset.t === 'refuse' ? 'refuse' : 'approve', force: b.dataset.t === 'force' });
      toast(t(b.dataset.t === 'refuse' ? 'Refused' : 'Approved: its roles are offered to the team now.')); IX.auditAt = 0; teamMore();
    } catch (e) { toast(e.message); b.disabled = false; }
  };
  for (const li of box.querySelectorAll('.team-item[data-trial]')) for (const b of li.querySelectorAll('[data-x]')) b.onclick = async () => {
    b.disabled = true;
    try {
      await post(`api/team/trials/${li.dataset.trial}`, { decision: b.dataset.x === 'drop' ? 'drop' : 'adopt', force: b.dataset.x === 'force' });
      toast(t('Recorded')); IX.auditAt = 0; teamMore();
    } catch (e) { toast(e.message); b.disabled = false; }
  };
  teamUpdateLoad();
  const audBtn = $('#team-drill-auditor');
  if (audBtn) audBtn.onclick = async () => {
    audBtn.disabled = true;
    try { await post('api/team/drills', { for: 'auditor' }); toast(t('Drill given to the team: its score shows once reviewed.')); IX.auditAt = 0; teamMore(); } catch (e) { toast(e.message); audBtn.disabled = false; }
  };
  const drillBtn = $('#team-drill');
  if (drillBtn) drillBtn.onclick = async () => {
    drillBtn.disabled = true;
    try { await post('api/team/drills', {}); toast(t('Drill given to the team: its score shows once reviewed.')); IX.auditAt = 0; teamMore(); } catch (e) { toast(e.message); drillBtn.disabled = false; }
  };
  $('#team-code').onsubmit = async e => {
    e.preventDefault(); const f = e.target, b = f.querySelector('[type=submit]'); b.disabled = true;
    try {
      await post('api/team/code', { project: f.project.value, branch: f.branch.value, brief: f.brief.value });
      toast(t('Given to the team: the session shows in Agents when it starts.')); f.reset(); loadInbox().catch(() => {});
    } catch (err) { toast(err.message); } finally { b.disabled = false; }
  };
  for (const b of box.querySelectorAll('[data-revoke]')) b.onclick = async () => {
    b.disabled = true;
    try { await post(`api/team/grants/${b.dataset.revoke}/revoke`, {}); toast(t('Revoked')); IX.auditAt = 0; teamMore(); } catch (e) { toast(e.message); b.disabled = false; }
  };
  for (const li of box.querySelectorAll('.team-item[data-read]')) for (const b of li.querySelectorAll('[data-d]')) b.onclick = async () => {
    b.disabled = true;
    try { await post(`api/team/reads/${li.dataset.read}`, { decision: b.dataset.d }); toast(t('Recorded')); IX.auditAt = 0; teamMore(); loadInbox().catch(() => {}); } catch (e) { toast(e.message); b.disabled = false; }
  };
  $('#team-grant').onsubmit = async e => {
    e.preventDefault(); const f = e.target, b = f.querySelector('[type=submit]'); b.disabled = true;
    try { const r = await post('api/team/grants', { name: f.elements.name.value, mode: f.elements.mode.value, folders: f.folders.value }); IX.gateToken = r.token; IX.auditAt = 0; teamMore(); }
    catch (err) { toast(err.message); b.disabled = false; }
  };
  $('#team-review').onclick = async () => { try { IX.review = await api('api/team/review'); } catch (e) { IX.review = { error: e.message }; } teamMoreRender(); };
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
    <div id="inbox-panel" role="tabpanel" aria-labelledby="inbox-tab-all"><p id="inbox-team-error" class="inbox-intro no-i18n" role="status" hidden></p><div id="inbox-bulk" class="inbox-bulk" hidden></div><ul id="inbox-list" class="inbox-list"></ul><div id="team-more" class="team-more" hidden></div>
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
