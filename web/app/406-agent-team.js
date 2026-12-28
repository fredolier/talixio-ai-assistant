// Agents → My team: its version and update first, what waits for you, its agents and missions, the rest folded.

// ---- My agent team's page (1.317.0, #agents/team): what was under To handle → My agent team, where nobody looked for it ----
// One question per block, in the order they are asked: is it up to date, does it want something, what is it doing. The rest
// (figures, models, library, drills…) is folded, one line each. Everything an agent wrote is data.
const AT = { overview: null, audit: null, gate: null, teams: null, review: null, missions: [], library: null, token: '', at: 0, open: new Set() };
const AT_STATE = { working: 'Working', idle: 'Idle', starting: 'Starting', suspended: 'Suspended', disconnected: 'Not answering', stopped: 'Stopped' };
const AT_MISSION = { open: 'Under way', running: 'Under way', achieved: 'Finished', impossible: 'Impossible', stopped: 'Stopped', expired: 'Expired' };
const teamShown = () => !$('#view-agents').hidden && location.hash === '#agents/team';
function teamPage() {
  if (Date.now() - AT.at > 60000) teamPageLoad(); else teamPageRender();
  teamUpdateLoad();
}
function teamPageLoad() {
  AT.at = Date.now();
  const part = (path, set) => api(path).then(set, e => set({ error: e.message })).then(teamPageRender);
  part('api/team/overview', d => { AT.overview = d.error ? { configured: true, error: d.error } : d; abTeamRender(AT.overview); });
  part('api/team', d => { if (!d.error) { AT.missions = d.missions || []; AT.library = d.library || null; } });
  part('api/team/audit', d => { AT.audit = d; });
  part('api/team/grants', d => { AT.gate = d; });
  part('api/team/teams', d => { AT.teams = d; });
}
/**
 * 1.216.0 (agent-network 0.53.0, the audit of the audit): figures, not opinions. The dashboard per role and version (30
 * days: missions, share achieved, retries, tokens and minutes a mission, the real tokens against the role's estimate);
 * the A/B trials of a new version of a team role, adopted or dropped by the person; the reviewer's score on drills.
 */
function teamAuditHtml(tm) {
  if (!tm || tm.error) return { figures: '', drills: '' };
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
  return { figures: `${rows ? `<div class="team-table"><table><thead><tr><th>${esc(t('Role'))}</th><th>${esc(t('Version'))}</th><th class="num">${esc(t('Missions'))}</th><th class="num">${esc(t('Achieved'))}</th>
      <th class="num">${esc(t('Retries'))}</th><th class="num">${esc(t('Tokens a mission (estimated)'))}</th><th class="num">${esc(t('Minutes a mission'))}</th><th class="num">${esc(t('Cost a mission'))}</th><th>${esc(t('Difficulty'))}</th></tr></thead><tbody>${rows}</tbody></table></div>
      ${teamRows ? `<div class="team-table"><table><thead><tr><th>${esc(t('Team'))}</th><th class="num">${esc(t('Missions'))}</th><th class="num">${esc(t('Achieved'))}</th><th class="num">${esc(t('Retries'))}</th>
        <th class="num">${esc(t('Tokens'))}</th><th class="num">${esc(t('Minutes'))}</th><th class="num">${esc(t('Cost'))}</th></tr></thead><tbody>${teamRows}</tbody></table></div>` : ''}
      <p class="muted small">${esc(t('Costs are estimates: each model\'s tokens at the price of what it cost the team over 30 days. * : a model without a known price is left out.'))}</p>`
      : `<p class="muted small">${esc(t('No figures yet: they come as the team works.'))}</p>`}
    ${(d.trials || []).length ? `<p class="muted small">${esc(t('A new version of a team role runs beside the one in force until you keep one. Give it a few missions on each side first.'))}</p><ul class="team-list">${d.trials.map(trial).join('')}</ul>` : ''}`,
    drills: `<h4 class="team-h">${esc(t('The reviewer, tested'))}</h4>
    <p class="muted small">${esc(t('A drill is a proposal with a planted defect, or none, that the reviewer cannot tell from a real one. It is never applied.'))}</p>
    ${(dr.scores || []).length ? `<ul class="team-roles">${dr.scores.map(score).join('')}</ul>` : ''}
    ${dr.waiting ? `<p class="muted small">${esc(t('{n} drill(s) waiting for the reviewer.', { n: dr.waiting }))}</p>` : ''}
    <p><button id="team-drill" class="btn small" type="button">${esc(t('Run a drill'))}</button></p>
    <h4 class="team-h">${esc(t('The auditors, tested'))}</h4>
    <p class="muted small">${esc(t('An auditor drill gives an auditor the figures of a made-up branch with one agent to stop planted, or none: does it name the right one, and only that one?'))}</p>
    ${(dr.auditors || []).length ? `<ul class="team-roles">${dr.auditors.map(s => `<li class="no-i18n">${esc(t('Auditor version {v}: caught {c} of {n} planted agents ({p}); {f} false alarms in {o} cases ({q}).',
      { v: s.version || '?', c: s.caught, n: s.planted, p: pc(s.detection_pct), f: s.false_alarms, o: s.cases, q: pc(s.false_alarm_pct) }))}</li>`).join('')}</ul>` : ''}
    ${dr.auditors_waiting ? `<p class="muted small">${esc(t('{n} drill(s) waiting for an auditor.', { n: dr.auditors_waiting }))}</p>` : ''}
    <p><button id="team-drill-auditor" class="btn small" type="button">${esc(t('Run an auditor drill'))}</button></p>` };
}
/** One line that opens: what is looked at now and then. It stays open when the page is drawn again. */
function teamFold(id, title, hint, html) {
  return html ? `<details class="team-fold" id="team-f-${id}"${AT.open.has(id) ? ' open' : ''}><summary><span><b>${esc(t(title))}</b><span class="muted small">${esc(t(hint))}</span></span>${icon('chevron-down')}</summary><div class="team-fold-body">${html}</div></details>` : '';
}
/** The team's agents, each under the one that started it. */
function teamAgents(d) {
  if (!d) return `<p class="muted small">${esc(t('Loading…'))}</p>`;
  if (d.error) return `<p class="muted small no-i18n" role="status">${esc(d.error)}</p>`;
  const nf = x => Number(x).toLocaleString(LOCALE), ags = d.agents || [];
  const silent = s => s >= 3600 ? t('silent {n} h', { n: Math.floor(s / 3600) }) : s >= 120 ? t('silent {n} min', { n: Math.floor(s / 60) }) : '';
  return (ags.length ? `<ul class="ab-team-list">${ags.map(a => `<li style="--depth:${Math.min(6, Math.max(0, a.depth - 1))}"><span class="ab-team-dot s-${esc(a.status)}" aria-hidden="true"></span>
      <b class="no-i18n">${esc(a.name)}</b> <span class="muted small no-i18n">${esc(a.role)}</span>
      <span class="small">${esc(t(AT_STATE[a.status] || a.status))}</span>
      <span class="muted small ab-team-num">${esc([t('{n} tokens', { n: nf(a.tokens) }), silent(a.silent_s), a.errors ? pN('1 error', '{n} errors', a.errors) : ''].filter(Boolean).join(' · '))}</span></li>`).join('')}</ul>`
      : `<p class="muted small">${esc(t('The master has no agent running.'))}</p>`)
    + (d.more ? `<p class="muted small">${esc(t('And {n} more.', { n: d.more }))}</p>` : '');
}
function teamPageRender() {
  const box = $('#team-page'); if (!box || !teamShown()) return;
  if (box.contains(document.activeElement) && document.activeElement.matches('input,textarea,select')) return; // what is being typed is kept
  if (AT.overview && !AT.overview.configured) {
    $('#team-version').hidden = true;
    box.innerHTML = emptyNext('bot', t('No agent team is connected'), t('A team of agents that works on your own machines, on long missions.'), `<a class="btn btn-primary" href="#settings/accounts">${esc(t('Connect my agent team'))}</a>`);
    return;
  }
  $('#team-version').hidden = false;
  const a = AT.audit, au = a?.audit, notes = a?.improvements || [], open = notes.filter(p => p.state === 'proposed'), done = notes.filter(p => p.state !== 'proposed').slice(0, 10);
  const agents = (au?.agents || []).map(x => `<tr><td class="no-i18n">${esc(x.name)}${x.variant ? ` <span class="chip">${esc(x.variant)}</span>` : ''}</td><td class="no-i18n">${esc(x.role)}</td>
    <td>${esc(t(AT_STATE[x.status] || x.status))}</td><td class="num">${x.tokens}</td><td class="num">${x.achieved}</td><td class="num">${x.impossible}</td><td class="num">${x.errors}</td></tr>`).join('');
  const mission = m => `<li class="team-item"><div class="team-line"><span class="chip">${esc(t(AT_MISSION[m.state] || m.state))}</span><span class="no-i18n">${esc(m.objective)}</span></div>
    <div class="ix-meta"><span>${esc(t('{n} tokens', { n: m.tokens_spent }))}</span>${m.created ? ixTime(m.created) : ''}</div>
    ${m.result ? `<div class="team-text no-i18n">${esc(m.result)}</div>` : ''}${m.evidence ? `<div class="team-text no-i18n"><b>${esc(t('Evidence:'))}</b> ${esc(m.evidence)}</div>` : ''}
    ${(m.thread || []).length ? `<details class="what-args"><summary>${esc(t('The master\'s thread'))}</summary><pre class="no-i18n">${esc(m.thread.join('\n'))}</pre></details>` : ''}</li>`;
  const note = p => `<li class="team-item" data-id="${p.id}"><div class="team-line"><code class="no-i18n">${esc(p.target)}</code><span class="no-i18n">${esc(p.agent)}</span>${p.created ? ixTime(p.created) : ''}</div>
    <div class="team-text no-i18n">${esc(p.proposal)}</div><div class="team-text no-i18n muted"><b>${esc(t('What it saw:'))}</b> ${esc(p.evidence)}</div>
    ${p.state === 'proposed' ? `<div class="team-acts"><button class="btn small" type="button" data-a="refuse">${esc(t('Refuse'))}</button><button class="btn small btn-primary" type="button" data-a="accept">${icon('check')}${esc(t('Accept'))}</button></div>`
      : `<div class="ix-meta"><span class="chip">${esc(t(p.state === 'accepted' ? 'Accepted' : 'Refused'))}</span></div>`}</li>`;
  const rv = AT.review, md = a?.models, nf = x => Number(x).toLocaleString(), cap = (v, used) => `<span class="no-i18n">${nf(used)}${v == null ? '' : ' / ' + nf(v)}</span>`;
  // 1.145.0: the master's routes over several models, in their order of preference, with each one's region and daily caps
  const route = r => `<li class="team-item"><div class="team-line"><b class="no-i18n">${esc(r.name)}</b>${r.europe_only ? `<span class="chip">${esc(t('Europe only'))}</span>` : ''}</div>
    <div class="team-table"><table><thead><tr><th>#</th><th>${esc(t('Model'))}</th><th>${esc(t('Region'))}</th><th class="num">${esc(t('Calls today'))}</th><th class="num">${esc(t('Tokens today'))}</th><th>${esc(t('State'))}</th></tr></thead><tbody>
    ${r.models.map((m, i) => `<tr><td class="num">${i + 1}</td><td class="no-i18n">${esc(m.alias)}</td><td>${esc(t(m.europe ? 'Europe' : 'Outside Europe'))}</td>
      <td class="num">${cap(m.calls_per_day, m.calls_today)}</td><td class="num">${cap(m.tokens_per_day, m.tokens_today)}</td>
      <td>${r.europe_only && !m.europe ? `<span class="chip">${esc(t('Skipped: outside Europe'))}</span>` : m.at_cap ? `<span class="chip team-cap">${esc(t('At its daily cap'))}</span>` : `<span class="chip">${esc(t('Available'))}</span>`}</td></tr>`).join('')}
    </tbody></table></div></li>`;
  // 1.200.0 (PRD J3-4): the library's read gate: one token per agent or role, its folders, read or ask; requests waiting; the journal
  const gt = AT.gate, when = ts => new Date(ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  const grantLi = g => `<li class="team-item" data-grant="${g.id}"><div class="team-line"><b class="no-i18n">${esc(g.name)}</b><span class="chip">${esc(t(g.mode === 'ask' ? 'Asks for each file' : 'Reads at once'))}</span>
    ${g.revoked ? `<span class="chip">${esc(t('Revoked'))}</span>` : ''}<code class="no-i18n">${esc(g.folders.join(', '))}</code></div>
    <div class="ix-meta"><span>${esc(t('Read {n} times.', { n: g.reads }))}</span>${g.used ? `<span>${esc(t('Last read: {when}.', { when: when(g.used) }))}</span>` : ''}</div>
    ${g.revoked ? '' : `<div class="team-acts"><button class="btn small" type="button" data-revoke="${g.id}">${esc(t('Revoke'))}</button></div>`}</li>`;
  const readLi = r => `<li class="team-item" data-read="${r.id}"><div class="team-line"><b class="no-i18n">${esc(r.agent)}</b><span class="no-i18n">${esc(r.what)}</span>${ixTime(r.at)}</div>
    ${r.state === 'pending' ? `<div class="team-acts"><button class="btn small" type="button" data-d="refuse">${esc(t('Refuse'))}</button><button class="btn small btn-primary" type="button" data-d="approve">${icon('check')}${esc(t('Allow for 7 days'))}</button></div>`
      : `<div class="ix-meta"><span class="chip">${esc({ served: t('Served'), refused: t('Refused'), approved: t('Allowed'), denied: t('Refused') }[r.state] || r.state)}</span>${r.kind === 'search' ? `<span>${esc(t('{n} results', { n: r.n }))}</span>` : ''}</div>`}</li>`;
  const gateHtml = `<p class="muted small">${esc(t('Each agent or role of the team reads with its own token: only its folders, Internal content only (a Confidential or Secret space stays out), read only, masked as stored. « Asks for each file » waits for your yes before each new file.'))}</p>
    ${AT.library?.legacy ? `<p class="muted small">${esc(t('The token in Settings → My agent team also reads {folder}, at once.', { folder: AT.library.folder }))}</p>` : ''}
    ${gt?.error ? `<p class="muted small no-i18n" role="status">${esc(gt.error)}</p>` : ''}
    ${(gt?.grants || []).length ? `<ul class="team-list">${gt.grants.map(grantLi).join('')}</ul>` : `<p class="muted small">${esc(t('No agent has its own token yet.'))}</p>`}
    <form class="team-grant" id="team-grant"><label>${esc(t('Agent or role'))}<input name="name" required maxlength="60" autocomplete="off" placeholder="assistant/archivist"></label>
      <label>${esc(t('Mode'))}<select name="mode"><option value="read">${esc(t('Reads at once'))}</option><option value="ask">${esc(t('Asks for each file'))}</option></select></label>
      <label class="team-grant-wide">${esc(t('Folders, one per line'))}<textarea name="folders" rows="2" required maxlength="900" placeholder="/Talixio"></textarea></label>
      <div class="team-acts"><button class="btn small btn-primary" type="submit">${esc(t('Make its token'))}</button></div></form>
    ${AT.token ? `<p class="muted small" role="status">${esc(t('Its token, shown once: give it to that role on the master as ASSISTANT_LIBRARY_TOKEN.'))} <code class="team-token no-i18n">${esc(AT.token)}</code></p>` : ''}
    ${(gt?.reads || []).length ? `<details class="what-args"><summary>${esc(t('Last reads ({n})', { n: gt.reads.length }))}</summary><ul class="team-list">${gt.reads.map(readLi).join('')}</ul></details>` : ''}`;
  // 1.216.0: the team factory: the team proposes its roles (architect), a reviewer checks, the person approves or refuses here
  const tm = AT.teams, tps = (tm?.proposals || []).filter(p => !p.drill), topen = tps.filter(p => p.state === 'proposed'), tdone = tps.filter(p => p.state !== 'proposed').slice(0, 5);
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
  const asks = AT.overview?.waiting || 0, reads = gt?.pending || [], n = topen.length + open.length + reads.length, figures = teamAuditHtml(tm), missions = AT.missions, err = e => `<p class="muted small no-i18n" role="status">${esc(e)}</p>`;
  const folds = [
    teamFold('figures', 'The team in figures (30 days)', 'Missions, success, tokens and cost by role', figures.figures),
    teamFold('agents', 'How the team is doing', 'The team\'s own summary, agent by agent', a?.error ? err(a.error) : !au ? '' : `<pre class="team-summary no-i18n">${esc(au.summary)}</pre>${agents ? `
      <div class="team-table"><table><thead><tr><th>${esc(t('Agent'))}</th><th>${esc(t('Role'))}</th><th>${esc(t('State'))}</th><th class="num">${esc(t('Tokens'))}</th><th class="num">${esc(t('Done'))}</th><th class="num">${esc(t('Impossible'))}</th><th class="num">${esc(t('Errors'))}</th></tr></thead><tbody>${agents}</tbody></table></div>` : ''}`),
    teamFold('teams', 'Its roles', 'The teams it composed, the roles in force', `<p class="muted small">${esc(t('The team composes itself: its architect proposes roles from those installed, its reviewer checks, you decide. A role only uses commands already installed and brings no new right. Ask in the chat: « compose l\'équipe pour … ».'))}</p>
      ${tm?.error ? err(tm.error) : ''}
      ${tdone.length ? `<ul class="team-list">${tdone.map(tprop).join('')}</ul>` : tm && !tm.error ? `<p class="muted small">${esc(t('No team proposal yet.'))}</p>` : ''}
      ${(tm?.roles || []).length ? `<h4 class="team-h">${esc(t('Team roles in force ({n})', { n: tm.roles.length }))}</h4><ul class="team-roles">${tm.roles.map(r => `<li><b class="no-i18n">${esc(r.name)}</b> <span class="chip">${esc(t('version {v}', { v: r.version }))}</span> <span class="no-i18n">${esc(r.role.description)}</span>
        <div class="ix-meta">${Object.entries(r.agents || {}).map(([k, v]) => `<span class="no-i18n">${esc(k)}: ${v}</span>`).join('')}</div></li>`).join('')}</ul>` : ''}`),
    teamFold('routes', 'Models and routes', 'Which model answers, and its daily cap', `<p class="muted small">${esc(t('A route tries its models in order: the first one allowed and under its daily cap answers. A Europe-only route never sends to a model outside Europe.'))}</p>
      ${!md ? '' : md.error ? err(md.error) : (md.routes || []).length ? `<ul class="team-list">${md.routes.map(route).join('')}</ul>`
        : `<p class="muted small">${esc(t('No route yet: every agent uses its own model (default: {m}). Routes are set in the master\'s configuration.', { m: md.default || '—' }))}</p>`}`),
    teamFold('library', 'Your library, as the team\'s memory', 'Which folders each agent may read', gateHtml),
    teamFold('code', 'Code sessions', 'Start one on a project, with its brief', `<p class="muted small">${esc(t('A Claude Code session on one of the team\'s projects, in a disposable container: it works on a branch fleet/… and pushes only that branch; merging stays yours. It shows in Agents.'))}</p>
      <form class="team-code" id="team-code"><label>${esc(t('Project'))}<input name="project" required maxlength="60" autocomplete="off" placeholder="demo"></label>
        <label>${esc(t('Branch to go on with (optional)'))}<input name="branch" maxlength="90" autocomplete="off" placeholder="fleet/…"></label>
        <label class="team-code-brief">${esc(t('Brief'))}<textarea name="brief" rows="3" required maxlength="8000" placeholder="${esc(t('What the session should do, tests included…'))}"></textarea></label>
        <div class="team-acts"><button class="btn small btn-primary" type="submit">${esc(t('Start the session'))}</button></div></form>`),
    teamFold('check', 'Checking its work', 'Closed missions to read again, exercises for its reviewers, past suggestions', `<h4 class="team-h">${esc(t('Monthly review'))}</h4>
      <p class="muted small">${esc(t('Five missions closed this month, drawn at random: check that what was claimed holds.'))}</p>
      <p><button id="team-review" class="btn small" type="button">${icon('refresh-cw')}${esc(t(rv ? 'Draw again' : 'Draw five missions'))}</button></p>
      ${rv?.error ? err(rv.error) : rv ? (rv.drawn.length ? `<ul class="team-list">${rv.drawn.map(mission).join('')}</ul>` : `<p class="muted small">${esc(t('No mission closed in the last 30 days.'))}</p>`) : ''}
      ${figures.drills}
      <h4 class="team-h">${esc(t('Improvement notebook'))}</h4>
      ${done.length ? `<ul class="team-list">${done.map(note).join('')}</ul>` : `<p class="muted small">${esc(t('No proposal yet.'))}</p>`}`),
  ].join('');
  const missionsHtml = list => `<ul class="team-list">${list.map(mission).join('')}</ul>`;
  box.innerHTML = `${n || asks ? `<section class="team-card team-asks" aria-labelledby="team-h-asks"><h3 id="team-h-asks">${esc(t('For you to decide'))} <span class="count no-i18n">${n + asks}</span></h3>
      ${asks ? `<p><a class="btn small" href="#inbox">${esc(pN('1 command waits for your yes', '{n} commands wait for your yes', asks))}</a></p>` : ''}
      ${topen.length ? `<ul class="team-list">${topen.map(tprop).join('')}</ul>` : ''}
      ${reads.length ? `<ul class="team-list">${reads.map(readLi).join('')}</ul>` : ''}
      ${open.length ? `<p class="muted small">${esc(t('The agents propose changes to their roles, tools or the way the team works. Accepting writes your decision; you apply the change yourself.'))}</p><ul class="team-list">${open.map(note).join('')}</ul>` : ''}</section>` : ''}
    <section class="team-card" aria-labelledby="team-h-agents"><h3 id="team-h-agents">${esc(t('Its agents'))}</h3>${teamAgents(AT.overview)}</section>
    <section class="team-card" aria-labelledby="team-h-missions"><h3 id="team-h-missions">${esc(t('Missions'))}</h3>
      ${missions.length ? missionsHtml(missions.slice(0, 5)) + (missions.length > 5 ? `<details class="what-args"${AT.open.has('older') ? ' open' : ''} id="team-f-older"><summary>${esc(t('The {n} before', { n: missions.length - 5 }))}</summary>${missionsHtml(missions.slice(5))}</details>` : '')
        : `<p class="muted small">${esc(t('No mission yet. Ask in the chat: « give my agent team a mission… ».'))}</p>`}</section>
    <section class="team-folds" aria-label="${esc(t('In detail'))}">${folds}</section>`;
  for (const d of box.querySelectorAll('details[id^=team-f-]')) d.ontoggle = () => AT.open[d.open ? 'add' : 'delete'](d.id.slice(7));
  for (const li of box.querySelectorAll('.team-item[data-id]')) for (const b of li.querySelectorAll('[data-a]')) b.onclick = async () => {
    b.disabled = true;
    try { await post(`api/team/improvements/${li.dataset.id}`, { decision: b.dataset.a }); toast(t('Recorded')); AT.audit = null; teamPageLoad(); } catch (e) { toast(e.message); b.disabled = false; }
  };
  for (const li of box.querySelectorAll('.team-item[data-team]')) for (const b of li.querySelectorAll('[data-t]')) b.onclick = async () => {
    b.disabled = true;
    try {
      await post(`api/team/teams/${li.dataset.team}`, { decision: b.dataset.t === 'refuse' ? 'refuse' : 'approve', force: b.dataset.t === 'force' });
      toast(t(b.dataset.t === 'refuse' ? 'Refused' : 'Approved: its roles are offered to the team now.')); AT.at = 0; teamPageLoad();
    } catch (e) { toast(e.message); b.disabled = false; }
  };
  for (const li of box.querySelectorAll('.team-item[data-trial]')) for (const b of li.querySelectorAll('[data-x]')) b.onclick = async () => {
    b.disabled = true;
    try {
      await post(`api/team/trials/${li.dataset.trial}`, { decision: b.dataset.x === 'drop' ? 'drop' : 'adopt', force: b.dataset.x === 'force' });
      toast(t('Recorded')); AT.at = 0; teamPageLoad();
    } catch (e) { toast(e.message); b.disabled = false; }
  };
  const audBtn = $('#team-drill-auditor');
  if (audBtn) audBtn.onclick = async () => {
    audBtn.disabled = true;
    try { await post('api/team/drills', { for: 'auditor' }); toast(t('Drill given to the team: its score shows once reviewed.')); AT.at = 0; teamPageLoad(); } catch (e) { toast(e.message); audBtn.disabled = false; }
  };
  const drillBtn = $('#team-drill');
  if (drillBtn) drillBtn.onclick = async () => {
    drillBtn.disabled = true;
    try { await post('api/team/drills', {}); toast(t('Drill given to the team: its score shows once reviewed.')); AT.at = 0; teamPageLoad(); } catch (e) { toast(e.message); drillBtn.disabled = false; }
  };
  $('#team-code').onsubmit = async e => {
    e.preventDefault(); document.activeElement?.blur(); const f = e.target, b = f.querySelector('[type=submit]'); b.disabled = true;
    try {
      await post('api/team/code', { project: f.project.value, branch: f.branch.value, brief: f.brief.value });
      toast(t('Given to the team: the session shows in Agents when it starts.')); f.reset(); teamPageLoad();
    } catch (err) { toast(err.message); } finally { b.disabled = false; }
  };
  for (const b of box.querySelectorAll('[data-revoke]')) b.onclick = async () => {
    b.disabled = true;
    try { await post(`api/team/grants/${b.dataset.revoke}/revoke`, {}); toast(t('Revoked')); AT.at = 0; teamPageLoad(); } catch (e) { toast(e.message); b.disabled = false; }
  };
  for (const li of box.querySelectorAll('.team-item[data-read]')) for (const b of li.querySelectorAll('[data-d]')) b.onclick = async () => {
    b.disabled = true;
    try { await post(`api/team/reads/${li.dataset.read}`, { decision: b.dataset.d }); toast(t('Recorded')); AT.at = 0; teamPageLoad(); } catch (e) { toast(e.message); b.disabled = false; }
  };
  $('#team-grant').onsubmit = async e => {
    e.preventDefault(); document.activeElement?.blur(); const f = e.target, b = f.querySelector('[type=submit]'); b.disabled = true;
    try { const r = await post('api/team/grants', { name: f.elements.name.value, mode: f.elements.mode.value, folders: f.folders.value }); AT.token = r.token; AT.at = 0; teamPageLoad(); }
    catch (err) { toast(err.message); b.disabled = false; }
  };
  $('#team-review').onclick = async () => { try { AT.review = await api('api/team/review'); } catch (e) { AT.review = { error: e.message }; } teamPageRender(); };
}
