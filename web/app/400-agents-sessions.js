// The agent board: objectives, a session's card and its thread.

// 1.57.0: the objectives, and the form for a new one (the same machines and folders as a new session)
const AB_GOAL_STATE = () => ({ starting: t('starting'), working: t('working'), checking: t('running the checks'), checked: t('waiting for the assistant\'s read'),
  needs_you: t('waits for you'), reporting: t('writing its report'), reviewing: t('reviewed by another session'), merging: t('waiting for its merge'), done: t('objective met'), paused: t('paused'), stopped: t('stopped'), failed: t('could not start') });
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
// my agent team gives its own name as the machine's: said once, in words
const abMeta = s => s.agent === 'fleet' ? t('agent team') : [s.agent && s.agent !== 'claude-code' ? s.agent : '', s.machine].filter(Boolean).join(' · ');
const abOver = s => ['ended', 'stopped'].includes(s.state);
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
  const text = col === 'need' ? (s.plain ? abPlainAsk(s).ask : abTail(abPlain(!perm && s.question || s.last_message), 170)) : '';
  const branch = abOver(s) ? abFleetBranch(s)?.branch : ''; // what tells two finished sessions of one project apart
  const said = s.state === 'working' ? abSince(s) : esc(st);
  return `<div class="ab-card ab-${esc(s.state)}${AB.sel === s.id ? ' on' : ''}" role="button" tabindex="0" data-ab="${esc(s.id)}">
    <span class="ab-c-top"><i class="ab-dot" aria-hidden="true"></i><b class="no-i18n">${esc(abTitle(s))}</b><span class="ab-c-time muted small">${esc(pilotAgo(s.updated))}</span></span>
    <span class="ab-c-meta muted small"><span class="no-i18n">${esc(abMeta(s))}</span>${abMeta(s) ? ' · ' : ''}${said}${branch ? ` · <span class="no-i18n">${esc(branch)}</span>` : ''}${s.stopping ? ' · ' + esc(t('stopping')) : ''}${s.pending ? ' · ' + esc(pN('1 answer queued', '{n} answers queued', s.pending)) : ''}</span>
    ${perm ? `<code class="ab-c-cmd no-i18n">${esc(String(s.question || '').slice(0, 2000))}</code>${abSafety(s)}
      <span class="ab-c-acts"><button type="button" class="btn small btn-primary" data-cact="allow">${esc(t('Allow'))}</button><button type="button" class="btn btn-quiet small danger" data-cact="deny">${esc(t('Deny'))}</button></span>` : ''}
    ${!perm && text ? `<span class="ab-c-text no-i18n">${esc(text)}</span>` : ''}
    ${s.doing && s.state === 'working' ? `<span class="ab-c-doing muted no-i18n">${esc(s.doing)}</span>` : ''}
    ${s.suggested ? `<span class="ab-c-sug small">💡 ${esc(t('Suggested answer'))}</span>` : ''}</div>`;
}
const AB_VISITS = 100; // sessions whose last line seen is remembered
const AB_OLD_S = 3600; // finished for longer than this, a session is folded
function abRender() {
  // the session being read stays where it was clicked: marked seen, it would jump to Quiet under the pointer
  const colOf = s => AB.stick?.id === s.id && s.column === 'quiet' && s.state === 'waiting' ? AB.stick.col : s.column;
  $('#ab-cols').innerHTML = AB_COLS.map(([k, label]) => {
    const list = AB.sessions.filter(s => colOf(s) === k), jobs = AB.jobs.filter(j => (j.state === 'failed' ? 'need' : 'working') === k);
    const n = list.length + jobs.length;
    const none = k === 'need' ? t('Nothing waiting for you.') : t('Nothing here.');
    // the sessions long over are folded under one line, unless one of them is open
    const old = list.filter(s => abOver(s) && Date.now() / 1000 - s.updated > AB_OLD_S), live = list.filter(s => !old.includes(s));
    const past = old.length ? `<details class="ab-old"${AB.old || old.some(s => s.id === AB.sel) ? ' open' : ''}><summary class="small">${esc(pN('1 finished session', '{n} finished sessions', old.length))}</summary>${old.map(s => abCard(s, k)).join('')}</details>` : '';
    return `<section class="ab-col" data-col="${k}"><h4>${icon(AB_COL_ICONS[k])}${esc(t(label))} <span class="ab-n">${n || ''}</span></h4>${jobs.map(abJobCard).join('') + live.map(s => abCard(s, k)).join('') + past || `<p class="muted small ab-none">${esc(none)}</p>`}</section>`;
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
  const s = d.session;
  if (!quiet) AB.stick = { id, col: s.column };
  const st = abState(s), over = abOver(s);
  const others = AB.sessions.filter(x => x.column === 'need' && x.id !== s.id).length;
  const head = `<div class="ab-d-head"><button type="button" class="btn btn-quiet small ab-close" data-abact="close" aria-label="${esc(t('Close'))}"></button>
    <div class="ab-d-title"><h4 class="no-i18n">${esc(abTitle(s))}</h4><span class="ab-d-meta muted small no-i18n" title="${esc(s.cwd || '')}">${esc([abMeta(s), s.agent === 'fleet' ? '' : s.cwd].filter(Boolean).join(' · '))}</span></div>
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
    box.innerHTML = `<div class="ab-d-top"></div><div class="ab-thread"></div><div class="ab-dock"><button type="button" class="btn small ab-down" data-abact="down" hidden></button><div class="ab-busy" hidden></div><div class="ab-dock-top"></div>${over ? `<p class="ab-ended"><b>${esc(s.state === 'stopped' ? t('This session was stopped.') : t('This session has ended.'))}</b> ${esc(t('It will not read any message.'))}</p>${abCanReopen(s) ? `<div class="ab-reopen"><button type="button" class="btn btn-primary" data-abact="reopen">${icon('refresh-cw')}${esc(t('Reopen and go on'))}</button>
        <span class="muted small">${esc(t('The assistant reads where it stopped and proposes what to do next. Your answer continues this same session on its machine (the listener must run there).'))}</span></div>` : ''}${abFleetGo(s)}`
      : `<p class="ab-to">${pjAvatar(abTitle(s))}<label for="ab-reply">${esc(t('You are writing to'))} <b class="no-i18n">${esc(abTitle(s))}</b></label><button type="button" class="btn btn-quiet small ab-alone" data-abact="alone">${esc(t('Let it go on alone…'))}</button></p><div class="ab-compose"><textarea id="ab-reply" rows="1" placeholder="${esc(t('Reply to this session…'))}"></textarea><button type="button" class="btn small btn-primary" data-abact="send">${esc(t('Send'))}</button></div><p class="ab-keys muted small">${esc(t('Enter sends, Shift + Enter starts a new line.'))}</p>${s.agent === 'claude-code' && !s.job ? `<p class="ab-relay-note muted small">${esc(t('Claude Code takes this as a message passed on by its hook, not as typed in its window: for a sensitive step (a push, a change in another project) it may ask you to confirm there.'))}</p>` : ''}${s.agent === 'fleet' ? '<p class="ab-relay-note muted small"></p>' : ''}`}</div>`;
    const ta = box.querySelector('#ab-reply'), kept = AB.drafts.get(id); if (ta && kept) { ta.value = kept; ta.dispatchEvent(new Event('input', { bubbles: true })); }
    AB.last = abVisit(id);
  }
  const pct = x => Math.round(x.confidence * 100) + '%';
  const trial = d.suggestion ? abTrial(d.suggestion.sources) : null;
  const sug0 = d.suggestion?.answer ? `<div class="ab-sug"><b>💡 ${esc(d.suggestion.kind === 'next' ? t('Suggested next step') : t('Suggested answer'))}</b> <span class="muted small no-i18n">${esc(d.suggestion.level)} · ${esc(pct(d.suggestion))}</span>
    ${d.suggestion.summary ? `<div class="ab-sug-sum no-i18n">${esc(d.suggestion.summary)}</div>` : ''}<div class="no-i18n">${esc(d.suggestion.answer)}</div>${d.suggestion.rationale ? `<div class="muted small no-i18n">${esc(d.suggestion.rationale)}</div>` : ''}
    ${d.suggestion.why ? `<div class="muted small">${esc(t('Not sent by itself:'))} <span class="no-i18n">${esc(d.suggestion.why)}</span></div>` : ''}
    ${trial ? `<div class="small ab-sug-rule">${esc(t('Sending it as it is confirms this rule:'))} <b class="no-i18n">${esc(trial.text)}</b></div>` : ''}
    <span><button type="button" class="btn small" data-abact="sendsug" data-text="${esc(d.suggestion.answer)}"${trial ? ` data-rule="${trial.id}" data-seq="${+d.session.seq}"` : ''}>${esc(t('Send this answer'))}</button> <button type="button" class="btn btn-quiet small" data-abact="usesug" data-text="${esc(d.suggestion.answer)}">${esc(t('Edit it first'))}</button></span>${abSources(d.suggestion.sources)}</div>` : '';
  const plain = s.plain ? abPlainAsk(s) : null, opts = s.state === 'waiting' && !plain ? abOptions(s.last_message) : [];
  // under choices to touch, the assistant's own answer would be one more: it is folded, its first words in sight
  const sug = sug0 && plain && (plain.form || plain.opts.length) ? `<details class="ab-more-sug"${box.querySelector('.ab-more-sug')?.open ? ' open' : ''}><summary>${esc(t('What the assistant would answer'))}${document.documentElement.lang === 'fr' ? '\u00a0:' : ':'} <span class="no-i18n">${esc(d.suggestion.answer.length > 90 ? d.suggestion.answer.slice(0, 89) + '…' : d.suggestion.answer)}</span></summary>${sug0}</details>` : sug0;
  // what waits for you is said as such, at the end, apart from what is only to be read
  const waits = !perm && s.asks ? `<p class="ab-waits">${icon('circle-question-mark')}<span>${esc(t('Waits for your answer'))}</span><button type="button" class="btn btn-quiet small" data-abact="seen" title="${esc(t('It leaves what waits for you. Nothing is sent to the session.'))}">${esc(t('Nothing to answer'))}</button></p>` : '';
  const plainBox = plain ? `<div class="ab-plain">${askContext(plain.context)}<b class="no-i18n">${esc(plain.ask)}</b>${askPoints(plain.points)}${plain.opts.length ? `<div class="ix-opts" role="group" aria-label="${esc(t('Answer with one of its options:'))}">${plain.opts.map(([k, v]) =>
    `<button type="button" class="btn${k === plain.best ? ' best' : ''}" data-abact="plain" data-text="${esc(k)}" data-seq="${+s.seq}"><b class="no-i18n">${esc(k.slice(-1))}</b><span class="no-i18n">${esc(v)}</span>${k === plain.best ? `<em>${esc(t('recommended'))}</em>` : ''}</button>`).join('')}</div>` : ''}</div>` : '';
  const optBox = opts.length ? `<div class="ab-opts"><span class="muted small">${esc(t('Answer with one of its options:'))}</span> ${opts.map(([k, v]) =>
    `<button type="button" class="btn small ab-opt" data-abact="sendsug" data-text="${esc(k + ') ' + v)}" title="${esc(v)}"><b class="no-i18n">${esc(k)}</b> <span class="no-i18n">${esc(v.length > 48 ? v.slice(0, 47) + '…' : v)}</span></button>`).join(' ')}</div>` : '';
  const judge = (d.judge || []).map(j => `<div class="ab-judge"><span class="small">${esc(t('The assistant answered by itself:'))}</span> <span class="no-i18n">${esc(j.answer)}</span> <span class="muted small no-i18n">${esc(j.level)} · ${esc(pct(j))}</span>
    <span><span class="muted small">${esc(t('Was this the right call?'))}</span> <button type="button" class="btn small" data-abact="judge" data-ok="1" data-did="${esc(j.id)}">${esc(t('Yes'))}</button> <button type="button" class="btn small danger" data-abact="judge" data-ok="0" data-did="${esc(j.id)}">${esc(t('No, that was wrong'))}</button></span></div>`).join('');
  const more = box.querySelector('.ab-more')?.open; // a refresh keeps the ⋯ menu as it was
  box.querySelector('.ab-d-top').innerHTML = head;
  if (more) box.querySelector('.ab-more').open = true;
  const own = waits && !plain ? `<b class="ab-own no-i18n">${esc(s.question || abAsk(s.last_message).ask)}</b>` : '';
  box.classList.toggle('formed', !!plain?.form);
  box.querySelector('.ab-dock-top').innerHTML = perm + (waits ? `<div class="ab-ask">${waits}${own}${plainBox}${optBox}</div>` : plainBox + optBox) + sug + judge; // the reply box is kept: a refresh never drops what is being typed
  if (waits && s.see) box.querySelector('.ab-ask').append(askSee(s.id));
  if (plain?.form) box.querySelector('.ab-plain').append(askForm(s.id, s.seq, plain.form, r => { toast(abHeard(r)); AB.follow = true; abOpen(s.id, true); }));
  if (s.agent === 'fleet' && !over) box.querySelector('.ab-relay-note').textContent = s.state === 'working' ? t('It reads your reply at the end of its turn.')
    : t('It reads your reply within seconds. Without an answer it ends after a while (30 minutes, unless the project says otherwise); its branch stays.');
  { const ta = box.querySelector('#ab-reply'); if (ta) ta.placeholder = s.agent === 'fleet' && s.state === 'working' ? t('It reads your reply at the end of its turn.') : t('Reply to this session…'); }
  abPane('ab-detail'); // on screen before the thread is drawn: a hidden one has no height to scroll
  abBusy(box.querySelector('.ab-busy'), s);
  abDrawThread(box, abRows(d.events, s, AB.last), fresh || !quiet);
  abVisit(id, d.events.at(-1)?.id);
  abRender();
  // opening it is reading it; what it asks waits until it is answered, or said to need no answer
  if (!quiet && s.column === 'need' && s.state === 'waiting' && !s.asks) post(`api/agents/s/${encodeURIComponent(id)}/seen`, {}).catch(() => {});
}
/** Whether the listener of its machine can go on with it (AgentHub::reopen): never one typed in a terminal and stopped from here. */
const abCanReopen = s => s.agent === 'claude-code' && (s.state === 'ended' || !!s.job);
/** The last line of a session one has seen, in this browser; `at`: seen up to there now. */
function abVisit(id, at) {
  let all = {}; try { all = JSON.parse(localStorage.getItem(LSK + 'talixio.visits')) || {}; } catch {}
  const was = +all[id] || 0; if (!at || at === was) return was;
  delete all[id]; all[id] = at; // the last one visited is the last of the list
  try { localStorage.setItem(LSK + 'talixio.visits', JSON.stringify(Object.fromEntries(Object.entries(all).slice(-AB_VISITS)))); } catch {}
  return was;
}
/** 1.304.0: the words that let a session go far, put in the reply box with where it stops selected: you change that, then send. */
function abAlone(ta) {
  const stop = t('the end of your plan'), text = t('Go on alone until {stop}. Keep your questions for the end, unless one stops all the work. For the rest, do what you recommend and write it down. What cannot be undone stays mine. This answers no question about deleting, sending, paying, merging or going live: ask me those again.', { stop });
  const kept = ta.value.trim(), at = (kept ? kept.length + 1 : 0) + text.indexOf(stop);
  ta.value = kept ? `${kept}\n${text}` : text; ta.dispatchEvent(new Event('input', { bubbles: true }));
  ta.focus(); ta.setSelectionRange(at, at + stop.length);
}
/** 1.160.0: a Fleet session's project (its folder /fleet/<project>) and the branch it pushed, read from its last message. */
function abFleetBranch(s) {
  if (!s || s.agent !== 'fleet') return null;
  const b = /pushed to (fleet\/[A-Za-z0-9][A-Za-z0-9._-]{0,79})/.exec(s.last_message || ''), p = /^\/fleet\/([A-Za-z0-9][A-Za-z0-9._-]{0,59})$/.exec(s.cwd || '');
  return p ? { branch: b ? b[1] : '', project: p[1] } : null;
}
function abFleetGo(s) {
  const g = abFleetBranch(s); if (!g) return '';
  return `<div class="ab-reopen ab-fleet-go"><label class="small" for="ab-fleet-brief">${esc(g.branch ? t('Go on with the branch {branch}', { branch: g.branch }) : t('Go on in a new session'))}</label>
    <textarea id="ab-fleet-brief" rows="2" maxlength="8000" placeholder="${esc(t('What the next session should do (remarks after your review, a next step)…'))}"></textarea>
    <span><button type="button" class="btn small btn-primary" data-abact="fleetgo">${esc(t(g.branch ? 'Start a session on this branch' : 'Start a new session'))}</button> <span class="muted small">${esc(t(g.branch ? 'A new session of your agent team reads the branch\'s last commits and this brief, then pushes the branch again.' : 'It does not remember this one: say what matters.'))}</span></span></div>`;
}
// while the Agents tab is on screen, the 4-second poll keeps the board live
function abVisible() { return !!PJ.agent && pjShown() && !document.hidden || !$('#view-agents').hidden && !$('#ppanel-agents').hidden && !document.hidden; }

async function pilotAgents() {
  abTeam(true); pilotDevelopments();
  abWire(); if (!AB.pane) abPane('ab-empty'); requestAnimationFrame(abFit); abRefresh().catch(e => toast(e.message)); // the relay's cockpit under the board went in 1.45.0
}
// the Agents menu badge + the one of its first tab, on each page of Agents: sessions in « Needs you » (1.43.0)
function setFleetBadge() {
  const n = state.agentsNeed || 0, txt = n > 99 ? '99+' : String(n);
  for (const el of document.querySelectorAll('.ag-need')) {
    el.hidden = !n; el.textContent = n ? txt : '';
  }
}
