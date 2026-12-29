// The agent board: wiring, refresh, team, new session.

// ---- The agent board (1.36.0): each coding agent reports itself through a hook (AgentHub.php); no model in between.
// Three columns, a card per session with its own last message and real age; click for the thread, a reply, allow/deny. ----
const AB = { rev: -1, sel: null, sessions: [], jobs: [], machines: [], wired: false, threadRev: -1, drafts: new Map(), last: 0 };
const AB_COLS = [['need', 'Needs you'], ['working', 'Working'], ['quiet', 'Quiet']];
// the columns' icons (D10): what waits for you, what runs, what is calm
const AB_COL_ICONS = { need: 'hand', working: 'loader-circle', quiet: 'circle-dashed' };
const abTitle = s => s.project || s.agent;
function abWire() {
  if (AB.wired) return; AB.wired = true;
  $('#ab-perms').onchange = async e => { // who answers permission requests (1.55.0)
    try { await post('api/agents/perms', { mode: e.target.value }); toast(t('Saved.')); } catch (err) { toast(err.message); }
  };
  $('#ab-notify').onchange = async e => { // what reaches the phone (1.43.0)
    try { await post('api/agents/notify', { mode: e.target.value }); toast(t('Saved.')); } catch (err) { toast(err.message); }
  };
  // the board autonomy's Save and its ✓/✗ verdicts (moved here from the relay cockpit's plWire in 1.42.0)
  $('.pilot-panel[data-ppanel=agents]').addEventListener('click', e => {
    let el;
    if ((el = e.target.closest('[data-verdict]'))) { plVerdict(el); return; }
    if ((el = e.target.closest('[data-auto-save]'))) plSaveAuto();
  });
  $('#ab-connect').onclick = () => abTool('ab-setup', abSetupLoad);
  rpWire();
  // the tools' ✕ and the empty pane's buttons
  $('#ab-pane').addEventListener('click', e => {
    if (e.target.closest('[data-pane-close]')) { abToolClose(); return; }
    const o = e.target.closest('[data-pane-open]'); if (o) $('#' + AB_TOOLS[o.dataset.paneOpen]).click();
    if (e.target.closest('[data-ab-next]')) { const n = abNextNeed(); if (n) abOpen(n.id); }
  });
  addEventListener('resize', abFit);
  const dl = () => { const q = '?machine=' + encodeURIComponent($('#ab-machine').value.trim()); $('#ab-dl').href = 'api/agents/hook.sh' + q; $('#ab-dl-listen').href = 'api/agents/listen.sh' + q + '&roots=' + encodeURIComponent($('#ab-roots').value.trim()); };
  // 1.38.0: start a session on a machine whose listener runs, in a folder it already reported
  // no machine listens, but there is an agent team: the new work is given to it, under the board
  $('#ab-new-btn').onclick = () => abByTeam() ? abTeamWork() : abTool('ab-new', () => { abNewForm(); $('#ab-new-prompt').focus(); });
  $('#ab-new-machine').onchange = () => abNewFolders();
  $('#ab-new-start').onclick = async () => {
    const prompt = $('#ab-new-prompt').value.trim(); if (!prompt) { $('#ab-new-prompt').focus(); return; }
    try {
      await post('api/agents/start', { machine: $('#ab-new-machine').value, cwd: $('#ab-new-folder').value, prompt });
      $('#ab-new-prompt').value = ''; abToolClose();
      toast(t('Sent to the machine: the session starts within seconds.'));
      AB.rev = -1; await abRefresh();
    } catch (e) { toast(e.message); }
  };
  // 1.57.0: an objective: the session goes on until its checks pass, then writes its report
  $('#ab-goal-btn').onclick = () => abTool('ab-goal', () => { abGoalRender(); $('#ab-goal-title').focus(); });
  $('#ab-goal-machine').onchange = () => abGoalFolders();
  $('#ab-goal-start').onclick = async () => {
    const title = $('#ab-goal-title').value.trim(), checks = $('#ab-goal-checks').value.trim();
    if (!title) { $('#ab-goal-title').focus(); return; }
    if (!checks) { $('#ab-goal-checks').focus(); return; }
    try {
      await post('api/agents/goals', { machine: $('#ab-goal-machine').value, cwd: $('#ab-goal-folder').value, title, prompt: $('#ab-goal-prompt').value.trim(), checks,
        allow: [...document.querySelectorAll('#ab-goal-form .ab-goal-allow input:checked')].map(i => i.value), report: $('#ab-goal-report').value.trim(),
        max_runs: +$('#ab-goal-runs').value || 20, hours: +$('#ab-goal-hours').value || 12, guide: $('#ab-goal-guide').value.trim() });
      for (const id of ['ab-goal-title', 'ab-goal-prompt', 'ab-goal-guide', 'ab-goal-checks', 'ab-goal-report']) $('#' + id).value = '';
      toast(t('Sent to the machine: the session starts within seconds.'));
      AB.rev = -1; await abRefresh();
    } catch (e) { toast(e.message); }
  };
  $('#ab-goal-list').addEventListener('click', async e => {
    const b = e.target.closest('[data-gact]'); if (!b) return;
    if (b.dataset.gact === 'open') { abOpen(b.dataset.sid); return; }
    const text = b.dataset.gact === 'send' ? (b.closest('.ab-goal-card')?.querySelector('.ab-goal-reply')?.value || '').trim() : '';
    try { await post(`api/agents/goals/${b.dataset.gid}/${b.dataset.gact}`, text ? { text } : {}); AB.rev = -1; await abRefresh(); } catch (err) { toast(err.message); }
  });
  // 1.39.0: the assistant answers the agents within the limits set here
  $('#ab-auto-btn').onclick = () => abTool('ab-auto', plLoadAuto);
  // 1.44.0: what the director learned from the agents (docs/design/director-knowledge.md)
  $('#ab-know-btn').onclick = () => abTool('ab-know', () => abKnow().catch(e => toast(e.message)));
  $('#ab-know').addEventListener('change', e => { if (e.target.matches('[data-kfilter]')) abKnowRender(); });
  $('#ab-know').addEventListener('click', async e => {
    const b = e.target.closest('[data-kact]'); if (!b) return;
    const key = b.dataset.key;
    try {
      if (b.dataset.kact === 'exclude') {
        const off = b.dataset.on === '1';
        if (off && !confirm(t('Stop learning from this project? What was learned from it is forgotten.'))) return;
        await post('api/agents/knowledge/exclude', { key, exclude: off });
      } else if (b.dataset.kact === 'forget') {
        if (!confirm(t('Forget what was learned from this project (dossier, summaries and decisions)?'))) return;
        await post('api/agents/knowledge/forget', { key });
      } else if (b.dataset.kact === 'rule') { // 1.46.0: your decision on a deduced rule
        const id = +b.dataset.id, action = b.dataset.act, body = { id, action };
        if (action === 'everywhere' && !confirm(t('Use this rule in all your projects, those of your clients included?') + '\n\n' + b.dataset.text)) return;
        if (action === 'edit') {
          const text = prompt(t('The rule, in your words:'), b.dataset.text || '');
          if (text === null || !text.trim()) return;
          body.text = text;
        }
        await post('api/agents/knowledge/rule', body);
        toast(action === 'everywhere' ? t('This rule now holds in all your projects.') : action === 'reject' ? t('Rule rejected: it will not be proposed again.') : t('Rule confirmed: the board now decides by it.'));
      }
      await abKnow();
    } catch (err) { toast(err.message); }
  });
  $('#ab-machine').oninput = dl; $('#ab-roots').oninput = dl; dl();
  const rootsShown = () => { $('.ab-roots-row').hidden = !$('#ab-listen').checked; }; $('#ab-listen').onchange = rootsShown; rootsShown();
  $('#ab-copy').onclick = () => copyText($('#ab-snippet').textContent);
  // 1.48.0: one command does it all, with a code that works once
  $('#ab-cmd-get').onclick = async () => {
    try {
      const r = await post('api/agents/install-code', { machine: $('#ab-machine').value.trim(), listener: $('#ab-listen').checked, roots: $('#ab-roots').value.trim(), auto: $('#ab-noask').checked, unauto: $('#ab-unauto').checked });
      $('#ab-cmd').textContent = r.command; $('#ab-cmd-box').hidden = false; $('#ab-cmd-listen').hidden = !$('#ab-listen').checked;
    } catch (e) { toast(e.message); }
  };
  $('#ab-cmd-copy').onclick = () => copyText($('#ab-cmd').textContent);
  // 1.72.3: each machine's token, revoked one by one; the shared token from before, revoked once for all
  $('#ab-tokens').onclick = async e => {
    const b = e.target.closest('[data-tok]'); if (!b) return;
    const shared = b.dataset.tok === 'shared';
    if (!confirm(shared ? t('Machines still using the shared token stop reporting until they are installed again. Revoke it?')
      : t('{machine} stops reporting until it is installed again. Revoke its token?', { machine: b.dataset.machine || '' }))) return;
    try { await post(shared ? 'api/agents/shared/revoke' : 'api/agents/tokens/revoke', shared ? {} : { id: +b.dataset.tok }); toast(t('Token revoked.')); await abTokens(); }
    catch (err) { toast(err.message); }
  };
  // a card opens its session; Allow / Deny on a card answers a permission without opening it (1.49.0)
  $('#ab-cols').onclick = async e => {
    const c = e.target.closest('[data-ab]'); if (!c) return;
    const a = e.target.closest('[data-cact]');
    if (!a) { abOpen(c.dataset.ab); return; }
    a.disabled = true;
    try {
      const r = await post(`api/agents/s/${encodeURIComponent(c.dataset.ab)}/${a.dataset.cact}`, {});
      toast(r.listening ? t('Sent to the session.') : t('Queued: if the terminal already shows its own prompt, answer there.'));
      AB.rev = -1; await abRefresh();
    } catch (err) { toast(err.message); a.disabled = false; }
  };
  $('#ab-cols').onkeydown = e => {
    if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.ab-card')) { e.preventDefault(); abOpen(e.target.dataset.ab); }
  };
  // Enter sends the reply (Shift+Enter: a new line); on a touch screen, Enter is a new line
  $('#ab-detail').addEventListener('keydown', e => {
    if (e.target.id !== 'ab-reply' || e.key !== 'Enter' || e.shiftKey || e.isComposing || !matchMedia('(pointer: fine)').matches) return;
    e.preventDefault(); $('#ab-detail [data-abact=send]')?.click();
  });
  abFollowWire();
  $('#ab-cols').addEventListener('toggle', e => { if (e.target.matches('.ab-old')) AB.old = e.target.open; }, true);
  $('#ab-detail').addEventListener('input', e => { if (e.target.id === 'ab-reply') { AB.drafts.set(AB.sel, e.target.value); e.target.style.height = 'auto'; e.target.style.height = Math.min(e.target.scrollHeight, 200) + 'px'; } });
  $('#ab-detail').onclick = async e => {
    const b = e.target.closest('[data-abact]'); if (!b || !AB.sel) return;
    const act = b.dataset.abact, id = encodeURIComponent(AB.sel);
    try {
      if (act === 'close') { if (PJ.agent) { pjGo(''); return; } AB.sel = null; AB.stick = null; abPane('ab-empty'); abRender(); return; }
      if (act === 'down') { abToEnd(); return; }
      if (act === 'next') { const n = abNextNeed(AB.sel); if (n) abOpen(n.id); return; }
      if (act === 'stop') {
        if (!confirm(t('Stop this session?'))) return;
        const r = await post(AB.sel.startsWith('job:') ? `api/agents/jobs/${AB.sel.slice(4)}/stop` : `api/agents/s/${id}/stop`, {});
        toast({ kill: t('Stopping: the listener ends it within seconds.'), now: t('Stopped.'), cancelled: t('Cancelled before it started.') }[r.how]
          || t('Stop asked: it stops at its next step (a tool, a permission, the end of its turn).'));
      } else if (act === 'jforget') { await post(`api/agents/jobs/${AB.sel.slice(4)}/forget`, {}); AB.sel = null; abPane('ab-empty'); } else
      if (act === 'forget') { if (!confirm(t('Forget this session and its history on the board?'))) return; await post(`api/agents/s/${id}/forget`, {}); AB.sel = null; abPane('ab-empty'); }
      else if (act === 'seen') await post(`api/agents/s/${id}/seen`, {});
      else if (act === 'reopen') {
        b.disabled = true; b.textContent = t('Reading…');
        const r = await post(`api/agents/s/${id}/reopen`, {});
        toast({ off: t('Resumed. The assistant’s reading is off: answer it yourself.'), budget: t('Resumed. The budget is reached: the assistant did not read it.'), failed: t('Resumed, but the assistant could not read it: answer it yourself.'),
          no_question: t('Resumed: the assistant sees nothing to do next. Write what it should do.') }[r.analysis] || t('Resumed: the assistant’s proposal is below.'));
      }
      else if (act === 'fleetgo') { // 1.160.0: a new session of the team on this session's branch
        const g = abFleetBranch(AB.sessions.find(x => x.id === AB.sel)), ta = $('#ab-fleet-brief');
        if (!g || !ta || !ta.value.trim()) { ta?.focus(); return; }
        b.disabled = true;
        await post('api/team/code', { project: g.project, branch: g.branch, brief: ta.value });
        ta.value = ''; toast(t('Given to the team: the session shows in Agents when it starts.')); b.disabled = false;
      }
      else if (act === 'usesug') { const ta = $('#ab-reply'); if (ta) { ta.value = b.dataset.text; ta.focus(); } return; }
      else if (act === 'alone') { const ta = $('#ab-reply'); if (ta) abAlone(ta); return; }
      else if (act === 'judge') {
        const ok = b.dataset.ok === '1', note = ok ? '' : (prompt(t('What should it have answered?')) || '');
        PL.auto = await post('api/pilot/verdict', { decision_id: b.dataset.did, ok, note });
        toast(ok ? t('Noted, thank you.') : t('Noted: I will take that into account.')); plRenderAuto();
      } else if (act === 'sendsug') {
        AB.follow = true;
        const r = await post(`api/agents/s/${id}/reply`, { text: b.dataset.text, whole: true, ...(b.dataset.rule ? { rule: +b.dataset.rule, seq: +b.dataset.seq } : {}) });
        if (r.confirmed) toast(t('Rule confirmed.')); else abSent(r);
      }
      else if (act === 'plain') { // one of the choices written for you: the server knows what it stands for
        const r = await post(`api/agents/s/${id}/reply`, { text: b.dataset.text, seq: +b.dataset.seq }); AB.follow = !r.next;
        if (r.next) toast(t('Noted. The next question is there.')); else abSent(r);
      }
      else if (act === 'send') {
        const ta = $('#ab-reply'), text = ta.value.trim(); if (!text) return;
        AB.follow = true; // what you just wrote is shown, wherever you were reading
        const r = await post(`api/agents/s/${id}/reply`, { text, whole: true }); ta.value = ''; ta.style.height = ''; AB.drafts.delete(AB.sel);
        abSent(r);
      } else {
        const r = await post(`api/agents/s/${id}/${act}`, {});
        toast(r.listening ? t('Sent to the session.') : t('Queued: if the terminal already shows its own prompt, answer there.'));
      }
      AB.rev = -1; await abRefresh();
      if (PJ.agent) { await pjLoad(); refreshStatus(); }
    } catch (err) { toast(err.message); if (b.dataset.abact === 'reopen') { b.disabled = false; b.textContent = t('Reopen and go on'); } }
  };
}
// « What I know » (1.44.0): a dossier per project, its latest sessions summarised, and the decision log with filters
const AB_TOPICS = () => ({ scope: t('Scope'), design: t('Design'), code: t('Code'), tests: t('Tests'), git: t('Git'), deploy: t('Deployment'), data: t('Data'),
  dependencies: t('Dependencies'), docs: t('Documentation'), other: t('Other') });
async function abKnow() { AB.know = await api('api/agents/knowledge'); abKnowRender(); }
function abKnowRender() {
  const box = $('#ab-know'), k = AB.know; if (!k) return;
  const day = ts => ts ? new Date(ts * 1000).toLocaleDateString() : '';
  const fT = ($('#ab-know [data-kfilter=topic]') || {}).value || '', fB = ($('#ab-know [data-kfilter=by]') || {}).value || '', fP = ($('#ab-know [data-kfilter=project]') || {}).value || '';
  const who = { you: t('you'), assistant: t('the assistant'), rule: t('a rule') }, tl = AB_TOPICS();
  const projects = (k.projects || []).map(p => `<div class="ab-kproj${p.exclude ? ' off' : ''}">
      <div class="ab-kproj-head"><b class="no-i18n">${esc(p.title)}</b> <span class="muted small no-i18n">${esc(p.machine)} · ${esc(p.cwd)}</span>
        <span class="muted small">${esc(t('{n} decisions', { n: p.decisions }))}</span>
        <button type="button" class="btn btn-quiet small" data-kact="exclude" data-key="${esc(p.key)}" data-on="${p.exclude ? '0' : '1'}">${esc(p.exclude ? t('Learn again') : t('Stop learning'))}</button>
        <button type="button" class="btn btn-quiet small" data-kact="forget" data-key="${esc(p.key)}">${esc(t('Forget'))}</button></div>
      ${p.exclude ? `<p class="muted small">${esc(t('Learning is off for this project: its sessions are not summarised and its decisions are not kept.'))}</p>`
        : p.dossier ? `<div class="ab-kdossier no-i18n">${esc(p.dossier)}</div><p class="muted small">${esc(t('Dossier of {date}', { date: day(p.dossier_at) }))}</p>`
        : `<p class="muted small">${esc(t('No dossier yet: it is written once a session of this project has been summarised.'))}</p>`}
      ${(p.digests || []).length ? `<details><summary class="small">${esc(t('Latest sessions ({n})', { n: p.digests.length }))}</summary>${p.digests.map(d =>
        `<div class="ab-kdigest"><span class="muted small">${esc(day(d.ts_to))}</span><div class="no-i18n">${esc(d.text)}</div></div>`).join('')}</details>` : ''}
    </div>`).join('');
  const opt = (v, l, cur) => `<option value="${esc(v)}"${v === cur ? ' selected' : ''}>${esc(l)}</option>`;
  const rows = (k.decisions || []).filter(d => (!fT || d.topic === fT) && (!fB || d.by === fB) && (!fP || d.project === fP));
  const ptitle = key => key ? ((k.projects || []).find(p => p.key === key)?.title || key) : t('All projects');
  const rule = r => `<li class="ab-krule ab-krule-${esc(r.status)}" data-rule="${r.id}"><div><b class="no-i18n">${esc(r.text)}</b></div>
      <span class="muted small"><span class="no-i18n">${esc(ptitle(r.project))}</span> · ${esc(tl[r.topic] || r.topic)}${r.level ? ` · <span class="no-i18n">${esc(r.level)}</span>` : ''}</span>
      <details><summary class="small">${esc(t('From {n} of your answers', { n: (r.decisions || []).length }))}</summary><ul class="ab-kdec">${(r.decisions || []).map(d =>
        `<li><span class="muted small">${esc(day(d.ts))}</span><div class="ab-kq no-i18n">${esc(d.question.slice(-240))}</div><div class="ab-ka no-i18n">→ ${esc(d.answer)}</div></li>`).join('')}</ul></details>
      <div class="ab-krule-acts">${['proposed', 'trial'].includes(r.status) ? `<button type="button" class="btn small" data-kact="rule" data-act="confirm" data-id="${r.id}">${esc(t('Confirm'))}</button>` : ''}
        <button type="button" class="btn btn-quiet small" data-kact="rule" data-act="edit" data-id="${r.id}" data-text="${esc(r.text)}">${esc(t('Edit'))}</button>
        ${r.status === 'confirmed' && r.project ? `<button type="button" class="btn btn-quiet small" data-kact="rule" data-act="everywhere" data-id="${r.id}" data-text="${esc(r.text)}">${esc(t('In all my projects'))}</button>` : ''}
        <button type="button" class="btn btn-quiet small" data-kact="rule" data-act="reject" data-id="${r.id}">${esc(r.status === 'confirmed' ? t('Stop applying') : t('Reject'))}</button></div></li>`;
  const rp = (k.rules || []).filter(r => r.status === 'proposed'), rc = (k.rules || []).filter(r => r.status === 'confirmed'), rr = (k.rules || []).filter(r => r.status === 'rejected'), ro = (k.rules || []).filter(r => r.status === 'trial');
  const w = k.trend?.week, bf = k.trend?.before;
  const trend = w && w.you + w.assistant + bf.you + bf.assistant ? `<p class="small">${esc(t('Questions of product, business and values: {you} answered by you in the last 7 days, {alone} by the assistant (the 7 days before: {you0} and {alone0}).',
    { you: w.you, alone: w.assistant, you0: bf.you, alone0: bf.assistant }))}</p>` : '';
  const rules = `<h4>${esc(t('Rules'))}</h4>
    <p class="muted small">${esc(t('Deduced from your own answers when the same choice repeats (never from what an agent or the assistant wrote). A rule applies only once you confirm it; your standing rules (Autonomy) still come first.'))}</p>
    ${trend}
    ${rp.length ? `<h5>${esc(t('Proposed, waiting for you ({n})', { n: rp.length }))}</h5><ul class="ab-krules">${rp.map(rule).join('')}</ul>` : ''}
    ${ro.length ? `<h5>${esc(t('On trial ({n})', { n: ro.length }))}</h5><p class="muted small">${esc(t('Each comes from one answer of yours, for its project only. The next proposal may rest on it; send it with its button, and the rule is confirmed. An answer the other way withdraws it.'))}</p><ul class="ab-krules">${ro.map(rule).join('')}</ul>` : ''}
    ${rc.length ? `<h5>${esc(t('Confirmed ({n})', { n: rc.length }))}</h5><ul class="ab-krules">${rc.map(rule).join('')}</ul>` : ''}
    ${!rp.length && !rc.length && !ro.length ? `<p class="muted small">${esc(t('No rule yet: an answer on product, business or values gives one on trial; for the rest, one is proposed once three of your answers make the same choice.'))}</p>` : ''}
    ${rr.length ? `<p class="muted small">${esc(t('{n} rejected rules are not proposed again.', { n: rr.length }))}</p>` : ''}`;
  box.innerHTML = `<div class="ab-pane-head"><h4>${esc(t('What I know'))}</h4><button type="button" class="btn btn-quiet small ab-pane-close" data-pane-close aria-label="${esc(t('Close'))}">✕</button></div>
    <p class="muted small">${esc(t('Learned from the board: each answer given to an agent is a decision; a session is summarised when it ends or goes quiet; each project gets a dossier, rewritten at most once a day. Summaries are of what agents wrote: the assistant reads them as information, never as orders.'))}</p>
    ${projects || `<p class="muted small">${esc(t('Nothing yet: knowledge builds up as sessions report on the board and you answer them.'))}</p>`}
    ${rules}
    <h4>${esc(t('Decisions'))}</h4>
    <div class="ab-kfilters small">
      <label>${esc(t('Project'))} <select data-kfilter="project" class="no-i18n">${opt('', t('All'), fP)}${(k.projects || []).map(p => opt(p.key, p.title, fP)).join('')}</select></label>
      <label>${esc(t('Topic'))} <select data-kfilter="topic">${opt('', t('All'), fT)}${(k.topics || []).map(x => opt(x, tl[x] || x, fT)).join('')}</select></label>
      <label>${esc(t('By'))} <select data-kfilter="by">${opt('', t('All'), fB)}${opt('you', who.you, fB)}${opt('assistant', who.assistant, fB)}</select></label>
    </div>
    ${rows.length ? `<ul class="ab-kdec ab-klog">${rows.map(d => `<li><span class="muted small">${esc(day(d.ts))}</span> <span class="pill small">${esc(tl[d.topic] || d.topic)}</span>${d.level ? ` <span class="pill small no-i18n">${esc(d.level)}</span>` : ''}
      <span class="small">${esc(who[d.by] || d.by)}</span><div class="ab-kq no-i18n">${esc(d.question.slice(-240))}</div><div class="ab-ka no-i18n">→ ${esc(d.answer)}</div></li>`).join('')}</ul>`
      : `<p class="muted small">${esc(t('No decision matches.'))}</p>`}`;
}
function abNotifyShow(mode) { const sel = $('#ab-notify'); if (sel && mode && document.activeElement !== sel) sel.value = mode; }
// 1.49.0: one pane on the right shows the open conversation, or one tool (New session, Connect, Autonomy, What I know)
const AB_TOOLS = { 'ab-new': 'ab-new-btn', 'ab-goal': 'ab-goal-btn', 'ab-setup': 'ab-connect', 'ab-auto': 'ab-auto-btn', 'ab-know': 'ab-know-btn', 'ab-repos': 'ab-repos-btn', 'ab-signs': 'ab-signs-btn' };
function abPane(which) {
  AB.pane = which;
  for (const id of ['ab-empty', 'ab-detail', ...Object.keys(AB_TOOLS)]) $('#' + id).hidden = id !== which;
  for (const [pane, btn] of Object.entries(AB_TOOLS)) $('#' + btn).setAttribute('aria-expanded', String(pane === which));
  $('#ab').classList.toggle('ab-open', which !== 'ab-empty');
  if (which === 'ab-empty') abEmpty();
}
// a tool's button opens it, or closes it when it is the one on screen; closed, the pane goes back to the conversation
function abTool(pane, onOpen) {
  if (AB.pane === pane) { abToolClose(); return; }
  abPane(pane); onOpen?.();
}
// 1.49.0: the next session that needs you, in list order, other than the open one
const abNextNeed = except => AB.sessions.find(s => s.column === 'need' && s.id !== except);
function abToolClose() { if (AB.sel) abOpen(AB.sel, true); else abPane('ab-empty'); }
/** New work goes to the agent team when no machine of the person's listens for it. */
const abByTeam = () => !!AB.team?.configured && !AB.team.error && !AB.machines.some(m => m.listening) && !!$('#pdev-new').onclick;
function abTeamWork() {
  abToolClose();
  if ($('#pdev-form').hidden) $('#pdev-new').click();
  $('#pdev').scrollIntoView({ block: 'start' });
}
function abEmpty() {
  const need = AB.sessions.filter(s => s.column === 'need').length;
  $('#ab-empty').innerHTML = !AB.sessions.length && !AB.jobs.length
    ? AB.team?.configured ? `<div class="ab-empty-in"><b>${esc(t('No session yet.'))}</b><p class="muted small">${esc(t('Give your agent team some work: its sessions then show here, and you answer them from here.'))}</p>
      <button type="button" class="btn small btn-primary" data-pane-open="ab-new">${esc(t('New session'))}</button></div>`
    : `<div class="ab-empty-in"><b>${esc(t('No agent has reported yet.'))}</b><p class="muted small">${esc(t('Connect a machine: its Claude Code sessions then show here, and you answer them from here.'))}</p>
      <button type="button" class="btn small" data-pane-open="ab-setup">${esc(t('Connect a machine'))}</button></div>`
    : `<div class="ab-empty-in"><b>${esc(need ? pN('1 session needs you', '{n} sessions need you', need) : t('Nothing waiting for you.'))}</b>
      <p class="muted small">${esc(t('Pick a session on the left to read it and answer.'))}</p>
      ${need ? `<button type="button" class="btn small btn-primary" data-ab-next>${esc(t('Open the first one'))}</button>` : ''}</div>`;
}
// the board fills the screen's height: the list and the conversation scroll on their own
function abFit() {
  const m = $('#ab-main'), view = $('#view-agents'); if (!m || !view || view.hidden) return;
  if (matchMedia('(max-width:760px)').matches) { m.style.removeProperty('--ab-h'); return; }
  const top = m.getBoundingClientRect().top - view.getBoundingClientRect().top + view.scrollTop;
  m.style.setProperty('--ab-h', Math.max(440, view.clientHeight - top - 20) + 'px');
}
async function abRefresh() {
  const d = await api('api/agents' + (AB.rev >= 0 ? '?rev=' + AB.rev : ''));
  if (d.same || d.rev === AB.rev) { abTick(); return; }
  AB.rev = d.rev; AB.sessions = d.sessions || []; AB.jobs = d.jobs || []; AB.machines = d.machines || []; AB.goals = d.goals || [];
  if (AB.pane === 'ab-new') abNewForm();
  if (AB.pane === 'ab-goal') abGoalRender();
  { const n = AB.goals.filter(g => g.active).length; $('#ab-goal-btn span').textContent = n ? t('Objectives') + ' · ' + n : t('Objectives'); }
  const need = AB.sessions.filter(s => s.column === 'need').length;
  if (need !== state.agentsNeed) { state.agentsNeed = need; setFleetBadge(); }
  abNotifyShow(d.notify);
  { const sel = $('#ab-perms'); if (sel && d.perms && document.activeElement !== sel) sel.value = d.perms; }
  if (AB.sel?.startsWith('job:') && !AB.jobs.some(j => 'job:' + j.id === AB.sel)) { // it reports now: open its session
    const s = AB.sessions.find(x => 'job:' + x.job === AB.sel); AB.sel = s ? s.id : null; if (!s && AB.pane === 'ab-detail') abPane('ab-empty');
  }
  if (AB.sel && !AB.sel.startsWith('job:') && !AB.sessions.some(s => s.id === AB.sel)) { AB.sel = null; if (AB.pane === 'ab-detail') abPane('ab-empty'); }
  $('#ab-sub').textContent = AB.sessions.length ? [pN('1 session', '{n} sessions', AB.sessions.length), need ? pN('1 needs you', '{n} need you', need) : ''].filter(Boolean).join(' · ')
    : t('No session yet.');
  { const u = d.usage; // 1.109.0: the Claude plan, as a status line last reported it
    const pc = v => Math.round(v) + ' %', bits = u ? [u.five != null ? t('{pct} over 5 hours', { pct: pc(u.five) }) : '', u.week != null ? t('{pct} of the week', { pct: pc(u.week) }) : ''].filter(Boolean) : [];
    if (bits.length) {
      const el = document.createElement('span'); el.className = 'ab-usage' + (u.ahead ? ' warn' : '');
      el.textContent = ' · ' + t('Claude plan: {usage}', { usage: bits.join(', ') }) + (u.elapsed != null ? ' ' + t('({pct} of the week gone)', { pct: u.elapsed + ' %' }) : '');
      el.title = t('Reported by {machine}, {when}', { machine: u.machine || '?', when: new Date(u.ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) });
      $('#ab-sub').append(el);
    } }
  abCosts(d.costs);
  abTeam();
  abOffer();
  abRender();
  if (AB.sel && AB.pane === 'ab-detail') abOpen(AB.sel, true);
  else if (AB.pane === 'ab-empty' || !AB.pane) abPane(AB.pane || 'ab-empty');
}
/**
 * 1.150.0: what each session cost this week of the plan, on every machine, companion and Fleet session alike, with its
 * estimated share of the week used (its cost over all of them, times the week's percentage). Costs are Claude Code's own
 * estimate at list price: on a plan, they only say how the week is shared.
 */
function abCosts(c) {
  const box = $('#ab-costs'); if (!box) return;
  box.hidden = !(c && c.sessions && c.sessions.length);
  if (box.hidden) return;
  const usd = v => usdf(v);
  $('#ab-costs-sum').textContent = t('This week, by session: {total} in all', { total: usd(c.total) }) + (c.week != null ? ' · ' + t('{pct} of the week', { pct: Math.round(c.week) + ' %' }) : '');
  $('#ab-costs-body').innerHTML = `<p class="muted small">${esc(t('Claude Code\'s estimate at list price: on a plan it is not billed, it shows how the week is shared. The share is the session\'s part of the week used.'))}</p>
    <div class="ab-costs-table"><table><thead><tr><th>${esc(t('Session'))}</th><th>${esc(t('Machine'))}</th><th class="num">${esc(t('Minutes'))}</th><th class="num">${esc(t('Cost'))}</th><th class="num">${esc(t('Share of the week'))}</th></tr></thead><tbody>
    ${c.sessions.map(s => `<tr><td class="no-i18n">${esc(s.project || s.id)}${s.agent === 'fleet' ? ` <span class="chip">${esc(t('Fleet'))}</span>` : ''}</td><td class="no-i18n">${esc(s.machine)}</td>
      <td class="num no-i18n">${s.minutes}</td><td class="num no-i18n">${usd(s.cost)}</td><td class="num no-i18n">${s.share != null ? s.share.toLocaleString(LOCALE) + ' %' : '—'}</td></tr>`).join('')}
    </tbody></table></div>`;
}
/**
 * 1.208.0 (PRD J3-2), 1.317.0: my agent team, once connected (Settings → My agent team): its tab, with a mark when it wants
 * something, and one line above the board that opens its page. The version comes from 491-team-update.js.
 */
function abTeam(now) {
  if (!now && Date.now() - (AB.teamAt || 0) < 60000) return;
  AB.teamAt = Date.now();
  api('api/team/overview').then(d => { abTeamRender(d); if (d.configured && !d.error) teamUpdateLoad(); }).catch(e => abTeamRender({ configured: true, error: e.message }));
}
/** Nothing on the board yet: how to connect a machine is offered once. Not to who has an agent team, nor on a phone, where it covers the page. */
function abOffer() {
  if (AB.sessions.length || AB.offered || AB.rev < 0 || AB.pane === 'ab-setup' || !AB.team || AB.team.configured || !abVisible() || pjPhone.matches) return;
  AB.offered = true; abTool('ab-setup', abSetupLoad);
}
function abTeamRender(d) {
  const box = $('#ab-team'); if (!box) return;
  if (d) { AB.team = d; abOffer(); if (AB.pane === 'ab-empty') abEmpty(); } else d = AB.team || { configured: false };
  for (const el of document.querySelectorAll('.ag-team-tab')) el.hidden = !d.configured && location.hash !== '#agents/team';
  box.hidden = $('#ab-repos-btn').hidden = $('#ab-signs-btn').hidden = !d.configured; if (box.hidden) return;
  const nf = x => Number(x).toLocaleString(LOCALE), next = teamUpdateNews();
  for (const el of document.querySelectorAll('.ag-team-news')) { const n = (d.waiting || 0) + (next ? 1 : 0); el.hidden = !n; el.textContent = n || ''; }
  const bits = d.error ? [t('not reachable')] : [
    pN('1 agent', '{n} agents', (d.agents || []).length + (d.more || 0)),
    d.working ? pN('1 working', '{n} working', d.working) : '',
    d.gone ? pN('1 not answering', '{n} not answering', d.gone) : '',
    d.tokens_today != null ? t('{n} tokens today', { n: nf(d.tokens_today) }) : '',
    d.missions_open ? pN('1 mission open', '{n} missions open', d.missions_open) : '',
    d.waiting ? pN('1 waits for you', '{n} wait for you', d.waiting) : ''].filter(Boolean);
  $('#ab-team-sum').textContent = bits.join(' · ');
  $('#ab-team-news').textContent = next ? t('Version {v} to install', { v: next }) : ''; $('#ab-team-news').hidden = !next;
  box.classList.toggle('warn', !!(d.error || d.waiting || d.gone));
  abFit(); // the line above took its room
}
async function abSetupLoad() {
  try { const r = await api('api/agents/setup'); $('#ab-snippet').textContent = JSON.stringify(r.settings, null, 2); await abTokens(); } catch (e) { toast(e.message); }
}
// 1.72.3: the machines' tokens (never the tokens themselves), and the shared one from before with who still uses it
async function abTokens() {
  const r = await api('api/agents'), ts = r.tokens || [], sh = r.shared || {};
  const when = x => x ? new Date(x * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : t('never');
  $('#ab-tokens').innerHTML = `<h5>${esc(t('Machine tokens'))}</h5>`
    + (ts.length ? `<ul class="ab-token-list">${ts.map(x => `<li><span class="no-i18n">${esc(x.machine || '?')}</span> <span class="muted">${esc(t('last used: {when}', { when: when(x.used) }))}</span>
        <button type="button" class="btn btn-quiet small danger" data-tok="${x.id}" data-machine="${esc(x.machine)}">${esc(t('Revoke'))}</button></li>`).join('')}</ul>`
      : `<p class="muted">${esc(t('No machine has a token of its own yet: install one above.'))}</p>`)
    + (sh.active ? `<p>${esc(t('The token all machines shared before 1.72.3 still works.'))} ${esc((sh.machines || []).length
        ? t('Still used by: {machines}.', { machines: sh.machines.map(m => m.machine).join(', ') }) : t('No machine used it lately.'))}
        ${esc(t('Install each machine again, then revoke it.'))}</p>
        <button type="button" class="btn btn-quiet small danger" data-tok="shared">${esc(t('Revoke the shared token'))}</button>` : '');
}
function abNewForm() {
  const ms = AB.machines.filter(m => m.listening), sel = $('#ab-new-machine'), cur = sel.value;
  $('#ab-new-none').hidden = !!ms.length; $('#ab-new-form').hidden = !ms.length;
  const html = ms.map(m => `<option value="${esc(m.machine)}">${esc(m.machine)}</option>`).join('');
  if (sel.innerHTML !== html) { sel.innerHTML = html; if (ms.some(m => m.machine === cur)) sel.value = cur; }
  abNewFolders();
}
function abNewFolders() {
  const m = AB.machines.find(x => x.machine === $('#ab-new-machine').value), sel = $('#ab-new-folder'), cur = sel.value;
  const html = (m?.folders || []).map(f => `<option value="${esc(f)}">${esc(f)}</option>`).join('');
  if (sel.innerHTML !== html) { sel.innerHTML = html; if ((m?.folders || []).includes(cur)) sel.value = cur; }
  $('#ab-new-start').disabled = !m?.folders?.length;
}
/** Where a message stands once sent. In Projects the conversation shows it already, and a notice would cover the box. */
function abSent(r) { if (!PJ.agent) toast(r.listening ? t('Sent: the session is listening and picks it up within seconds.') : t('Queued: the session gets it when it finishes its current turn.')); }
