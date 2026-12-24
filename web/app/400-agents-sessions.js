// The agent board: objectives, a session's card and its thread.

// 1.57.0: the objectives, and the form for a new one (the same machines and folders as a new session)
const AB_GOAL_STATE = () => ({ starting: t('starting'), working: t('working'), checking: t('running the checks'), checked: t('waiting for the assistant\'s read'),
  needs_you: t('waits for you'), reporting: t('writing its report'), done: t('objective met'), paused: t('paused'), stopped: t('stopped'), failed: t('could not start') });
function abGoalRender() {
  const ms = AB.machines.filter(m => m.listening), sel = $('#ab-goal-machine'), cur = sel.value;
  $('#ab-goal-none').hidden = !!ms.length; $('#ab-goal-form').hidden = !ms.length;
  const html = ms.map(m => `<option value="${esc(m.machine)}">${esc(m.machine)}</option>`).join('');
  if (sel.innerHTML !== html) { sel.innerHTML = html; if (ms.some(m => m.machine === cur)) sel.value = cur; }
  abGoalFolders();
  const st = AB_GOAL_STATE();
  // the reply being written to what waits for you is kept across refreshes
  const typing = {}; document.querySelectorAll('#ab-goal-list .ab-goal-reply').forEach(x => { typing[x.dataset.gid] = x.value; });
  const focus = document.activeElement?.classList.contains('ab-goal-reply') ? document.activeElement.dataset.gid : null;
  $('#ab-goal-list').innerHTML = (AB.goals || []).map(g => {
    const cls = g.state === 'done' ? 'ok' : ['paused', 'needs_you', 'failed'].includes(g.state) ? 'warn' : g.active ? 'run' : '';
    const res = (g.result || []).map(r => `<li class="${r.ok ? 'ok' : 'bad'}"><span aria-hidden="true">${r.ok ? '✓' : '✗'}</span> <code class="no-i18n">${esc(r.cmd)}</code>
      <span class="muted">${esc(t('exit {code}', { code: r.code }))}</span>${r.out ? `<pre class="no-i18n">${esc(abTail(r.out, 300))}</pre>` : ''}</li>`).join('');
    const acts = [g.session && g.session !== '' ? `<button type="button" class="btn btn-quiet small" data-gact="open" data-sid="${esc(g.session)}">${esc(t('Open the session'))}</button>` : '',
      g.state === 'paused' || (g.state === 'needs_you' && !g.ask) ? `<button type="button" class="btn small" data-gact="resume" data-gid="${g.id}">${esc(t('Go on'))}</button>` : '',
      g.active || g.state === 'paused' ? `<button type="button" class="btn btn-quiet small" data-gact="stop" data-gid="${g.id}">${esc(t('Stop'))}</button>`
        : `<button type="button" class="btn btn-quiet small" data-gact="forget" data-gid="${g.id}">${esc(t('Forget'))}</button>`].join(' ');
    return `<div class="ab-goal-card ${cls}"><div class="ab-goal-top"><b class="no-i18n">${esc(g.title)}</b> <span class="ab-goal-st">${esc(st[g.state] || g.state)}</span></div>
      <div class="muted small"><span class="no-i18n">${esc(g.project)} · ${esc(g.machine)}</span> · ${esc(t('run {n} of {max}', { n: g.runs, max: g.max_runs }))}${g.checked ? ' · ' + esc(t('checked {ago}', { ago: pilotAgo(g.checked) })) : ''}</div>
      ${g.why ? `<div class="small ab-goal-why">${esc(t(g.why))}</div>` : ''}
      ${g.state === 'needs_you' && g.ask ? `<div class="ab-goal-ask small"><div><b>${esc(t('It asks ({level}):', { level: g.ask.level }))}</b> <span class="no-i18n">${esc(g.ask.question || g.ask.summary)}</span></div>
        <label class="ab-goal-col">${esc(t('Your reply (the assistant\'s proposal):'))}<textarea class="ab-goal-reply no-i18n" rows="2" data-gid="${g.id}">${esc(typing[g.id] ?? g.ask.text)}</textarea></label>
        <button type="button" class="btn small btn-primary" data-gact="send" data-gid="${g.id}">${esc(t('Send and go on'))}</button></div>` : ''}${res ? `<ul class="ab-goal-res small">${res}</ul>` : ''}<div class="ab-goal-acts">${acts}</div></div>`;
  }).join('');
  if (focus) document.querySelector(`#ab-goal-list .ab-goal-reply[data-gid="${focus}"]`)?.focus();
}
function abGoalFolders() {
  const m = AB.machines.find(x => x.machine === $('#ab-goal-machine').value), sel = $('#ab-goal-folder'), cur = sel.value;
  const html = (m?.folders || []).map(f => `<option value="${esc(f)}">${esc(f)}</option>`).join('');
  if (sel.innerHTML !== html) { sel.innerHTML = html; if ((m?.folders || []).includes(cur)) sel.value = cur; }
  $('#ab-goal-start').disabled = !m?.folders?.length;
}
const abJobState = j => ({ queued: t('waiting for the machine'), sent: t('starting'), started: t('started, not reporting yet'), failed: t('could not start') })[j.state] || j.state;
// a session that waits and says what it asks (1.252.0) shows it as its state
const abState = s => s.state === 'waiting' && s.question ? t('asks you a question') : AB_STATE()[s.state] || s.state;
const AB_STATE = () => ({ permission: t('asks for permission'), working: t('working'), waiting: t('finished its turn'), ready: t('started'), ended: t('ended'), stopped: t('stopped') });
// a preview line: the Markdown marks dropped, the end of the message kept (that is where the question is)
const abPlain = s => String(s || '').replace(/```[\s\S]*?```/g, ' ').replace(/^ {0,3}#{1,6}\s+/gm, '').replace(/[*_`>|]+/g, '').replace(/^\s*(?:[-+•]|\d+[.)])\s+/gm, '').replace(/\s+/g, ' ').trim();
const abTail = (s, n) => s.length > n ? '…' + s.slice(-n).replace(/^\S*\s/, '') : s;
const abMeta = s => [s.agent && s.agent !== 'claude-code' ? s.agent : '', s.machine].filter(Boolean).join(' · ');
// 1.53.0: what a permission request does, read by the board without a model: only a label, you still decide
const AB_WHY = () => ({ delete: t('it deletes files'), network: t('it reaches the network'), git: t('it pushes or rewrites git history'),
  install: t('it installs or removes packages'), script: t('it runs a script you cannot see here'), hidden: t('it runs code you cannot see here'),
  admin: t('it changes the system or other processes'), settings: t('it changes the agent’s own permissions'), deploy: t('it deploys or releases') });
function abSafety(s) {
  const [lvl, why] = String(s.safety || '').split(':');
  if (lvl === 'read') return `<span class="ab-safe">✓ ${esc(t('Read-only: safe to allow'))}</span>`;
  if (lvl === 'risk') return `<span class="ab-risk">⚠ ${esc(t('Check first: {why}', { why: AB_WHY()[why] || why }))}</span>`;
  return '';
}
function abJobCard(j) {
  return `<div class="ab-card ab-${esc(j.state)}${AB.sel === 'job:' + j.id ? ' on' : ''}" role="button" tabindex="0" data-ab="job:${j.id}">
    <span class="ab-c-top"><i class="ab-dot" aria-hidden="true"></i><b class="no-i18n">${esc(j.project)}</b><span class="ab-c-time muted small">${esc(pilotAgo(j.updated))}</span></span>
    <span class="ab-c-meta muted small"><span class="no-i18n">${esc(j.machine)}</span> · ${esc(abJobState(j))}${j.stopping ? ' · ' + esc(t('stopping')) : ''}</span>
    <span class="ab-c-text no-i18n">${esc(abTail(abPlain(j.state === 'failed' && j.log ? j.log : j.prompt), 160))}</span></div>`;
}
function abCard(s, col) {
  const st = abState(s), perm = s.state === 'permission';
  const text = col === 'need' ? abTail(abPlain(!perm && s.question || s.last_message), 170) : '';
  return `<div class="ab-card ab-${esc(s.state)}${AB.sel === s.id ? ' on' : ''}" role="button" tabindex="0" data-ab="${esc(s.id)}">
    <span class="ab-c-top"><i class="ab-dot" aria-hidden="true"></i><b class="no-i18n">${esc(abTitle(s))}</b><span class="ab-c-time muted small">${esc(pilotAgo(s.updated))}</span></span>
    <span class="ab-c-meta muted small"><span class="no-i18n">${esc(abMeta(s))}</span>${abMeta(s) ? ' · ' : ''}${esc(st)}${s.stopping ? ' · ' + esc(t('stopping')) : ''}${s.pending ? ' · ' + esc(pN('1 answer queued', '{n} answers queued', s.pending)) : ''}</span>
    ${perm ? `<code class="ab-c-cmd no-i18n">${esc(String(s.question || '').slice(0, 2000))}</code>${abSafety(s)}
      <span class="ab-c-acts"><button type="button" class="btn small btn-primary" data-cact="allow">${esc(t('Allow'))}</button><button type="button" class="btn btn-quiet small danger" data-cact="deny">${esc(t('Deny'))}</button></span>` : ''}
    ${!perm && text ? `<span class="ab-c-text no-i18n">${esc(text)}</span>` : ''}
    ${s.doing && s.state === 'working' ? `<span class="ab-c-doing muted no-i18n">${esc(s.doing)}</span>` : ''}
    ${s.suggested ? `<span class="ab-c-sug small">💡 ${esc(t('Suggested answer'))}</span>` : ''}</div>`;
}
function abRender() {
  // the session being read stays where it was clicked: marked seen, it would jump to Quiet under the pointer
  const colOf = s => AB.stick?.id === s.id && s.column === 'quiet' && s.state === 'waiting' ? AB.stick.col : s.column;
  $('#ab-cols').innerHTML = AB_COLS.map(([k, label]) => {
    const list = AB.sessions.filter(s => colOf(s) === k), jobs = AB.jobs.filter(j => (j.state === 'failed' ? 'need' : 'working') === k);
    const n = list.length + jobs.length;
    const none = k === 'need' ? t('Nothing waiting for you.') : t('Nothing here.');
    return `<section class="ab-col" data-col="${k}"><h4>${icon(AB_COL_ICONS[k])}${esc(t(label))} <span class="ab-n">${n || ''}</span></h4>${jobs.map(abJobCard).join('') + list.map(s => abCard(s, k)).join('') || `<p class="muted small ab-none">${esc(none)}</p>`}</section>`;
  }).join('');
}
function abOpenJob(id) {
  const j = AB.jobs.find(x => 'job:' + x.id === id), box = $('#ab-detail'); if (!j) return;
  box.dataset.id = id;
  const stop = j.state === 'failed' ? `<button type="button" class="btn btn-quiet small" data-abact="jforget">${esc(t('Forget'))}</button>`
    : `<button type="button" class="btn btn-quiet small danger" data-abact="stop">${esc(j.state === 'started' ? t('Stop') : t('Cancel'))}</button>`;
  box.innerHTML = `<div class="ab-d-top"><div class="ab-d-head"><button type="button" class="btn btn-quiet small ab-close" data-abact="close" aria-label="${esc(t('Close'))}"></button>
    <div class="ab-d-title"><h4 class="no-i18n">${esc(j.project)}</h4><span class="ab-d-meta muted small no-i18n">${esc([j.machine, j.cwd].join(' · '))}</span></div>
    <span class="ab-pill">${esc(abJobState(j))}</span><span class="ab-d-acts">${stop}</span></div></div>
    <div class="ab-thread"><div class="ab-ev ab-${esc(j.by)} ab-mine"><span class="ab-ev-meta muted small">${esc(j.by === 'assistant' ? t('Assistant') : t('You'))} · ${esc(abWhen(j.created))}</span><div class="ab-txt no-i18n">${esc(j.prompt)}</div></div>
    ${j.log ? `<p class="small">${esc(t('What the machine said:'))}</p><pre class="ab-log no-i18n">${esc(j.log)}</pre>` : ''}
    ${j.state === 'started' ? `<p class="muted small">${esc(t('Claude Code runs, but its hooks have not reported yet: are they in ~/.claude/settings.json on that machine?'))}</p>` : ''}</div>`;
  abPane('ab-detail');
  abRender();
}
// a time in the thread: the hour today, the day and hour before
const abWhen = ts => { const d = new Date(ts * 1000), today = new Date().toDateString() === d.toDateString();
  return today ? d.toLocaleTimeString(LOCALE, { hour: '2-digit', minute: '2-digit' }) : d.toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); };
async function abOpen(id, quiet) {
  if (!quiet || AB.sel !== id) AB.stick = null;
  AB.sel = id;
  if (id.startsWith('job:')) { abOpenJob(id); return; }
  const box = $('#ab-detail');
  const pane0 = AB.pane;
  let d; try { d = await api(`api/agents/s/${encodeURIComponent(id)}/thread`); } catch (e) { if (!quiet) toast(e.message); return; }
  if (AB.sel !== id || AB.pane !== pane0) return; // another session or a tool was opened meanwhile
  const s = d.session, who = { agent: abTitle(s), you: t('You'), assistant: t('Assistant') };
  if (!quiet) AB.stick = { id, col: s.column };
  const kind = { started: t('started from the board'), stop: t('asked to stop'), stopped: t('stopped'), prompt: t('typed in the session'), permission: t('asks for permission'), notice: t('notice'), message: '', end: t('session ended'), reopened: t('resumed from the board'), queued: t('queued'), delivered: t('delivered'), file: t('sent a file') };
  const SYS = ['permission', 'notice', 'end', 'stop', 'stopped'];
  const body = e => {
    if (e.kind === 'file') {
      let f = {}; try { f = JSON.parse(e.text) || {}; } catch {}
      const fid = +f.file || 0, name = String(f.name || 'file');
      return `<div class="ab-file"><span class="ab-file-name no-i18n">📄 ${esc(name)}</span> <span class="muted small no-i18n">${esc(fmtSize(+f.size || 0))} · ${esc(f.folder || '')}</span>
        <span><a class="btn small" href="api/files/${fid}/view/${encodeURIComponent(name)}" target="_blank" rel="noopener">${esc(t('Open'))}</a> <a class="btn btn-quiet small" href="api/files/${fid}/file/${encodeURIComponent(name)}?download=1" download="${esc(name)}">${esc(t('Download'))}</a></span></div>`;
    }
    if (e.kind === 'permission') return `<code class="no-i18n">${esc(e.text)}</code>`;
    if (e.who === 'agent' && e.kind === 'message') return `<div class="ab-md no-i18n">${md(e.text)}</div>`; // what the agent wrote, formatted (md escapes it first)
    return e.text ? `<div class="ab-txt no-i18n">${esc(e.text)}</div>` : '';
  };
  // 1.49.1: one bubble per reply sent from here: "queued" gives way to "delivered" once the session has it, and the
  // echo Claude Code sends back (the hook's feedback, seen as a prompt; kept by boards before 1.49.1) is not shown again
  const done = d.events.filter(e => e.kind === 'delivered').map(e => e.who + '\n' + e.text);
  const evs = d.events.filter(e => {
    if (e.kind === 'prompt' && e.text.includes('Message from the user, sent from Talixio:')) return false;
    if (e.kind !== 'queued') return true;
    const i = done.indexOf(e.who + '\n' + e.text); if (i < 0) return true;
    done.splice(i, 1); return false;
  });
  const thread = evs.map(e => {
    const sys = SYS.includes(e.kind), mine = !sys && (e.who === 'you' || e.who === 'assistant');
    return `<div class="ab-ev ab-${esc(e.who)} ab-k-${esc(e.kind)}${sys ? ' ab-sys' : mine ? ' ab-mine' : ''}"><span class="ab-ev-meta muted small">${esc(who[e.who] || e.who)}${kind[e.kind] ? ' · ' + esc(kind[e.kind]) : ''} · ${esc(abWhen(e.ts))}</span>${body(e)}</div>`;
  }).join('');
  const st = abState(s), over = ['ended', 'stopped'].includes(s.state);
  const others = AB.sessions.filter(x => x.column === 'need' && x.id !== s.id).length;
  const head = `<div class="ab-d-head"><button type="button" class="btn btn-quiet small ab-close" data-abact="close" aria-label="${esc(t('Close'))}"></button>
    <div class="ab-d-title"><h4 class="no-i18n">${esc(abTitle(s))}</h4><span class="ab-d-meta muted small no-i18n" title="${esc(s.cwd || '')}">${esc([abMeta(s), s.cwd].filter(Boolean).join(' · '))}</span></div>
    <span class="ab-pill ab-${esc(s.state)}">${esc(st)}</span>${s.listening ? `<span class="ab-live">${esc(t('listening'))}</span>` : ''}
    <span class="ab-d-acts">${others ? `<button type="button" class="btn small ab-next" data-abact="next">${esc(pN('Next: 1 waiting', 'Next: {n} waiting', others))}</button>` : ''}${over ? '' : `<button type="button" class="btn btn-quiet small danger" data-abact="stop"${s.stopping ? ' disabled' : ''}>${esc(s.stopping ? t('Stopping…') : t('Stop'))}</button>`}
      <details class="ab-more"><summary class="btn btn-quiet small" aria-label="${esc(t('More'))}">⋯</summary><div class="ab-more-menu">
        <button type="button" class="btn btn-quiet small" data-abact="seen">${esc(t('Mark as seen'))}</button><button type="button" class="btn btn-quiet small danger" data-abact="forget">${esc(t('Forget'))}</button></div></details></span></div>`;
  const rules = s.rules || [];
  const perm = s.state === 'permission' ? `<div class="ab-perm"><b>${esc(t('Permission asked'))}</b><code class="no-i18n">${esc(s.question)}</code>${abSafety(s)}
    <span><button type="button" class="btn small btn-primary" data-abact="allow">${esc(t('Allow'))}</button> ${rules.length ? `<button type="button" class="btn small" data-abact="always">${esc(t('Always allow'))}</button> ` : ''}<button type="button" class="btn btn-quiet small danger" data-abact="deny">${esc(t('Deny'))}</button></span>
    ${rules.length ? `<span class="ab-rules muted small">${esc(t('Always allow saves this rule in the project’s .claude/settings.local.json, and Claude Code stops asking:'))} ${rules.map(r => `<code class="no-i18n">${esc(r)}</code>`).join(' ')}</span>` : ''}</div>` : '';
  const fresh = !box.querySelector('.ab-dock') || box.dataset.id !== id || over !== !box.querySelector('#ab-reply');
  if (fresh) {
    box.dataset.id = id;
    box.innerHTML = `<div class="ab-d-top"></div><div class="ab-thread"></div><div class="ab-dock"><div class="ab-dock-top"></div>${over ? `<p class="muted small">${esc(s.state === 'stopped' ? t('This session was stopped.') : t('This session has ended.'))}</p>${s.agent === 'claude-code' && (s.state === 'ended' || s.job) ? `<div class="ab-reopen"><button type="button" class="btn small btn-primary" data-abact="reopen">${esc(t('Resume and re-read'))}</button>
        <span class="muted small">${esc(t('The assistant reads where it stopped and proposes what to do next. Your answer continues this same session on its machine (the listener must run there).'))}</span></div>` : ''}${abFleetGo(s)}`
      : `<div class="ab-compose"><textarea id="ab-reply" rows="1" placeholder="${esc(t('Reply to this session…'))}"></textarea><button type="button" class="btn small btn-primary" data-abact="send">${esc(t('Send'))}</button></div>${s.agent === 'claude-code' && !s.job ? `<p class="ab-relay-note muted small">${esc(t('Claude Code takes this as a message passed on by its hook, not as typed in its window: for a sensitive step (a push, a change in another project) it may ask you to confirm there.'))}</p>` : ''}${s.agent === 'fleet' ? `<p class="ab-relay-note muted small">${esc(t('A session of your agent team: it reads your reply within seconds when it asks you something, at the end of its turn otherwise. Without an answer it ends after a while (30 minutes, unless the project says otherwise); its branch stays.'))}</p>` : ''}`}</div>`;
  }
  const pct = x => Math.round(x.confidence * 100) + '%';
  const sug = d.suggestion ? `<div class="ab-sug"><b>💡 ${esc(d.suggestion.kind === 'next' ? t('Suggested next step') : t('Suggested answer'))}</b> <span class="muted small no-i18n">${esc(d.suggestion.level)} · ${esc(pct(d.suggestion))}</span>
    ${d.suggestion.summary ? `<div class="ab-sug-sum no-i18n">${esc(d.suggestion.summary)}</div>` : ''}<div class="no-i18n">${esc(d.suggestion.answer)}</div>${d.suggestion.rationale ? `<div class="muted small no-i18n">${esc(d.suggestion.rationale)}</div>` : ''}
    ${d.suggestion.why ? `<div class="muted small">${esc(t('Not sent by itself:'))} <span class="no-i18n">${esc(d.suggestion.why)}</span></div>` : ''}
    <span><button type="button" class="btn small" data-abact="sendsug" data-text="${esc(d.suggestion.answer)}">${esc(t('Send this answer'))}</button> <button type="button" class="btn btn-quiet small" data-abact="usesug" data-text="${esc(d.suggestion.answer)}">${esc(t('Edit it first'))}</button></span></div>` : '';
  const opts = s.state === 'waiting' ? abOptions(s.last_message) : [];
  const optBox = opts.length ? `<div class="ab-opts"><span class="muted small">${esc(t('Answer with one of its options:'))}</span> ${opts.map(([k, v]) =>
    `<button type="button" class="btn small ab-opt" data-abact="sendsug" data-text="${esc(k + ') ' + v)}" title="${esc(v)}"><b class="no-i18n">${esc(k)}</b> <span class="no-i18n">${esc(v.length > 48 ? v.slice(0, 47) + '…' : v)}</span></button>`).join(' ')}</div>` : '';
  const judge = (d.judge || []).map(j => `<div class="ab-judge"><span class="small">${esc(t('The assistant answered by itself:'))}</span> <span class="no-i18n">${esc(j.answer)}</span> <span class="muted small no-i18n">${esc(j.level)} · ${esc(pct(j))}</span>
    <span><span class="muted small">${esc(t('Was this the right call?'))}</span> <button type="button" class="btn small" data-abact="judge" data-ok="1" data-did="${esc(j.id)}">${esc(t('Yes'))}</button> <button type="button" class="btn small danger" data-abact="judge" data-ok="0" data-did="${esc(j.id)}">${esc(t('No, that was wrong'))}</button></span></div>`).join('');
  const more = box.querySelector('.ab-more')?.open; // a refresh keeps the ⋯ menu as it was
  box.querySelector('.ab-d-top').innerHTML = head;
  if (more) box.querySelector('.ab-more').open = true;
  box.querySelector('.ab-dock-top').innerHTML = perm + sug + optBox + judge; // the reply box is kept: a refresh never drops what is being typed
  const th = box.querySelector('.ab-thread'), atEnd = th.scrollHeight - th.scrollTop - th.clientHeight < 60;
  const html = thread || `<p class="muted small">${esc(t('Nothing yet.'))}</p>`;
  if (th.dataset.html !== html) { th.innerHTML = html; th.dataset.html = html; if (fresh || atEnd) th.scrollTop = th.scrollHeight; }
  abPane('ab-detail');
  abRender();
  if (!quiet && s.column === 'need' && s.state === 'waiting') post(`api/agents/s/${encodeURIComponent(id)}/seen`, {}).catch(() => {});
}
/** 1.160.0: a Fleet session's project (its folder /fleet/<project>) and the branch it pushed, read from its last message. */
function abFleetBranch(s) {
  if (!s || s.agent !== 'fleet') return null;
  const b = /pushed to (fleet\/[A-Za-z0-9][A-Za-z0-9._-]{0,79})/.exec(s.last_message || ''), p = /^\/fleet\/([A-Za-z0-9][A-Za-z0-9._-]{0,59})$/.exec(s.cwd || '');
  return b && p ? { branch: b[1], project: p[1] } : null;
}
function abFleetGo(s) {
  const g = abFleetBranch(s); if (!g) return '';
  return `<div class="ab-reopen ab-fleet-go"><label class="small" for="ab-fleet-brief">${esc(t('Go on with the branch {branch}', { branch: g.branch }))}</label>
    <textarea id="ab-fleet-brief" rows="2" maxlength="8000" placeholder="${esc(t('What the next session should do (remarks after your review, a next step)…'))}"></textarea>
    <span><button type="button" class="btn small btn-primary" data-abact="fleetgo">${esc(t('Start a session on this branch'))}</button> <span class="muted small">${esc(t('A new session of your agent team reads the branch\'s last commits and this brief, then pushes the branch again.'))}</span></span></div>`;
}
// while the Agents tab is on screen, the 4-second poll keeps the board live
function abVisible() { return !$('#view-pilotage').hidden && $('.ptab[data-ptab="agents"]')?.getAttribute('aria-selected') === 'true' && !document.hidden; }

async function pilotAgents() {
  abTeam(true);
  abWire(); if (!AB.pane) abPane('ab-empty'); requestAnimationFrame(abFit); abRefresh().catch(e => toast(e.message)); // the relay's cockpit under the board went in 1.45.0
}
// the Pilotage menu badge + the Agents-subtab badge: sessions in « Needs you » (1.43.0)
function setFleetBadge() {
  const n = state.agentsNeed || 0, txt = n > 99 ? '99+' : String(n);
  for (const sel of ['#pilot-rail-badge', '#pilot-tab-agents']) {
    const el = $(sel); if (!el) continue; el.hidden = !n; el.textContent = n ? txt : '';
  }
}
