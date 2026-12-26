// The menus' keys, jobs, the teams' directives, the page of background work.

// menus (assistant, spaces, More, account): the keyboard goes in when one opens, the arrows move, items say they are (audit U25)
const menuItems = m => [...m.querySelectorAll('button, a[href], input')].filter(e => !e.disabled && e.offsetParent !== null);
new MutationObserver(recs => {
  for (const r of recs) {
    const m = r.target;
    if (!(m instanceof HTMLElement) || !m.classList.contains('space-menu') || m.hidden) continue;
    menuItems(m).forEach(i => { if (i.tagName !== 'INPUT' && !i.getAttribute('role')) i.setAttribute('role', 'menuitem'); });
    if (!m.contains(document.activeElement)) requestAnimationFrame(() => menuItems(m)[0]?.focus({ preventScroll: true }));
  }
}).observe(document.body, { subtree: true, attributes: true, attributeFilter: ['hidden'] });
document.addEventListener('keydown', e => {
  const m = document.activeElement?.closest?.('.space-menu');
  if (!m || m.hidden || !['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(e.key) || document.activeElement.tagName === 'INPUT' && (e.key === 'Home' || e.key === 'End')) return;
  const items = menuItems(m); if (!items.length) return;
  e.preventDefault();
  const i = items.indexOf(document.activeElement);
  items[e.key === 'Home' ? 0 : e.key === 'End' ? items.length - 1 : (i + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length].focus();
});
// on a phone the board's filters are folded behind a button (audit U9); one that is in use keeps them open
$('#board-filter-btn').onclick = () => { const f = $('#board-filters'), open = !f.classList.contains('open'); f.classList.toggle('open', open); $('#board-filter-btn').setAttribute('aria-expanded', String(open)); };

/** What a routine may do without asking after reading the web ("Always allow" on one of its requests). */
function grantLabel(g) {
  const name = g.name || (g.id ? '#' + g.id : '');
  return g.tool === 'board_add' ? t('Add tasks to the board')
    : g.tool === 'board_update' ? (g.id ? t('Update the task #{id}', { id: g.id }) : t('Update tasks'))
    : g.tool === 'board_log_time' ? (g.id ? t('Log time on the task #{id}', { id: g.id }) : t('Log time on tasks'))
    : g.tool === 'kb_save_note' ? (g.id ? t('Update the note {name}', { name }) : t('Save new notes'))
    : g.tool === 'kb_make_document' ? t('Make documents') : g.key;
}

// ---- jobs ----
/** fast / standard / deep, with the model behind each. */
function tierSelect(current, label) {
  const tiers = state.status?.tiers || {};
  return `<select class="tier-select small" aria-label="${esc(label)}" title="${esc(label)}">${['fast', 'standard', 'deep'].map(n =>
    `<option value="${n}"${n === current ? ' selected' : ''}>${n}${tiers[n] ? ' · ' + esc(shortModel(tiers[n])) : ''}</option>`).join('')}</select>`;
}

const EFFORTS = { low: 'low', medium: 'medium', high: 'high', xhigh: 'very high', max: 'max' };
function effortSelect(current) {
  return `<select class="effort-select small" aria-label="Effort" title="Effort: deeper thinking and more steps, longer and more expensive">${Object.entries(EFFORTS).map(([v, l]) =>
    `<option value="${v}"${v === current ? ' selected' : ''}>effort ${l}</option>`).join('')}</select>`;
}

const jobsFilter = (() => { try { return JSON.parse(localStorage.getItem(LSK + 'talixio.jobs') || '{}'); } catch { return {}; } })();
function saveJobsFilter() { try { localStorage.setItem(LSK + 'talixio.jobs', JSON.stringify(jobsFilter)); } catch {} }
const spaceChip = id => { const sp = spaceOf(+id); return `<span class="chip space-chip" data-space="${sp.id}" title="Show only the jobs of this space"><i class="space-dot" style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i>${esc(sp.name)}</span>`; };
const tagsOf = j => (j.tags || '').split(',').filter(Boolean);

// ---- directives (the director's teams): shown as rows on the Jobs/Activity page, workers nested ----
const dirOpen = new Set(); // directive ids the user expanded (or '-id' = collapsed on purpose)
function renderDirectives(list, box = $('#directives'), refresh = loadJobs) {
  if (!box) return;
  if (box.id === 'directives' && jobsFilter.archived) { box.hidden = true; box.innerHTML = ''; return; }
  box.hidden = false; box.innerHTML = '';
  if (!list.length) { // no directive yet: a one-line hint so the director is discoverable instead of invisible until first use
    box.innerHTML = `<div class="placeholder dir-hint">🎬 ${esc(t('No directives yet.'))} ${esc(t('Ask in the chat to run a team, e.g.'))} <q>${esc(t('research our top 3 competitors and draft a one-pager on each'))}</q>. <span class="muted">${esc(t('The director runs a worker role for each part, in parallel — the roles must already exist.'))}</span></div>`;
    return;
  }
  const b = state.status?.budget;
  if (b && b.daily_limit > 0) { // the board's budget burn-down: how much of today's budget the running work is eating
    const pct = Math.min(100, Math.round(b.today / b.daily_limit * 100));
    const lvl = b.state === 'blocked' || pct >= 100 ? 'bad' : b.state === 'low' || pct >= 70 ? 'warn' : 'ok';
    const m = document.createElement('div'); m.className = 'dir-budget ' + lvl;
    m.innerHTML = `<div class="dir-budget-row"><b>${esc(t('Today’s budget'))}</b><span class="spacer"></span><span>${esc(usdf(b.today))} ${esc(t('of'))} ${esc(usdf(b.daily_limit))}${lvl !== 'ok' ? ' · ' + esc(t(lvl === 'bad' ? 'budget reached' : 'budget low')) : ''}</span></div><div class="dir-budget-bar"><i style="width:${pct}%"></i></div>`;
    box.appendChild(m);
  }
  for (const d of list) box.appendChild(dirRow(d, refresh));
}
function dirRow(d, refresh = loadJobs) {
  const el = document.createElement('div');
  el.className = 'task dir';
  const total = d.workers.length;
  const done = d.workers.filter(w => ['done', 'failed', 'cancelled'].includes(w.status)).length;
  const running = d.workers.filter(w => ['queued', 'running'].includes(w.status)).length;
  const active = ['running', 'finalizing'].includes(d.status);
  const open = dirOpen.has(d.id) || (active && running > 0 && !dirOpen.has('-' + d.id));
  const pct = total ? Math.round(done / total * 100) : (d.status === 'done' ? 100 : 0);
  el.innerHTML = `<div class="dir-head">
      <button class="dir-exp" aria-label="${esc(t('Show the workers'))}">${open ? '▾' : '▸'}</button>
      <span class="pill p${d.priority}">P${d.priority}</span><span class="chip dir-chip">${esc(t('directive'))}</span>
      <h3>${esc(d.title)}</h3>
      <span class="muted small dir-meta">${total} ${esc(t('workers'))}${running ? ` · ${running} ${esc(t('running'))}` : ''}${done ? ` · ${done} ${esc(t('done'))}` : ''}</span>
      <span class="dir-prog" title="${done}/${total}"><i style="width:${pct}%"></i></span>
      <span class="muted small dir-cost">${money(+d.cost) || '$0'}</span>
      <span class="dir-actions"></span></div>
    <div class="dir-workers"${open ? '' : ' hidden'}>${d.workers.map(w => `<div class="dir-w"><b>${esc(w.role)}</b><span class="chip no-i18n">${esc(tierLabel(w.tier))}</span><span class="pill ${w.status}">${w.status === 'running' ? '<span class="dot"></span>' : ''}${esc(w.status)}</span><span class="muted small">${money(+w.cost) || '$0'}</span>${w.note ? `<span class="muted small dir-w-note">${esc(w.note)}</span>` : ''}</div>`).join('') || `<div class="muted small">${esc(t('no workers yet'))}</div>`}</div>`;
  const wb = el.querySelector('.dir-workers'), exp = el.querySelector('.dir-exp');
  exp.onclick = () => { const o = wb.hidden; wb.hidden = !o; exp.textContent = o ? '▾' : '▸'; if (o) { dirOpen.add(d.id); dirOpen.delete('-' + d.id); } else { dirOpen.delete(d.id); dirOpen.add('-' + d.id); } };
  const act = el.querySelector('.dir-actions');
  const btn = (cls, label, title, fn) => { const b = document.createElement('button'); b.className = 'btn small ' + cls; b.textContent = label; if (title) b.title = title; b.onclick = fn; return b; };
  if (active) {
    if (d.priority > 1) act.appendChild(btn('btn-quiet', '↑ P' + (d.priority - 1), t('Raise priority'), async () => { try { await post(`api/directives/${d.id}/steer`, { action: 'prioritize', priority: d.priority - 1 }); refresh(); } catch (e) { toast(e.message); } }));
    act.appendChild(btn('btn-quiet', t('Cancel'), '', async () => { if (!confirm(t('Cancel this directive and stop its unfinished workers?'))) return; try { await post(`api/directives/${d.id}/steer`, { action: 'cancel' }); refresh(); } catch (e) { toast(e.message); } }));
  } else if (d.status === 'done') {
    act.appendChild(btn('', '👍 ' + t('Accept'), t('The roles learn from what you accept'), async () => { try { await post(`api/directives/${d.id}/rate`, { accepted: true }); toast(t('Recorded — the roles learn from it')); } catch (e) { toast(e.message); } }));
    act.appendChild(btn('btn-quiet', t('Not useful'), '', async () => { try { await post(`api/directives/${d.id}/rate`, { accepted: false }); toast(t('Recorded')); } catch (e) { toast(e.message); } }));
  }
  if (d.result) { const det = document.createElement('details'); det.className = 'dir-result'; det.innerHTML = `<summary>${esc(t('Combined result'))}</summary><div class="doc">${md(d.result)}</div>`; el.appendChild(det); }
  return el;
}
function updateDirBar(list) {
  const bar = $('#dir-bar'); if (!bar) return;
  const acts = (list || []).filter(d => d.status ? ['running', 'finalizing'].includes(d.status) : true);
  if (!acts.length) { bar.hidden = true; return; }
  const workers = acts.reduce((n, d) => n + (d.running != null ? d.running : (d.workers || []).filter(w => ['queued', 'running'].includes(w.status)).length), 0);
  const b = state.status?.budget;
  const left = b && b.daily_limit > 0 ? ` · $${Math.max(0, b.daily_limit - b.today).toFixed(2)} ${t('left today')}` : '';
  bar.hidden = false;
  bar.innerHTML = `<span class="dir-bar-ic">🎬</span><span class="dir-bar-txt">${acts.length} ${esc(t(acts.length === 1 ? 'directive' : 'directives'))} · ${workers} ${esc(t('worker(s) running'))}${esc(left)}</span><span class="dir-bar-go">${esc(t('Open'))} ▸</span>`;
  bar.onclick = () => { location.hash = '#projects'; };
}

async function loadJobs() {
  const q = new URLSearchParams();
  if (jobsFilter.space != null && jobsFilter.space !== '') q.set('space', jobsFilter.space);
  if (jobsFilter.tag) q.set('tag', jobsFilter.tag);
  if (jobsFilter.archived) q.set('archived', '1');
  if (jobsFilter.q) q.set('q', jobsFilter.q);
  const { jobs, directives, tags, archived_count, archive_days } = await api('api/jobs?' + q);
  renderDirectives(directives || []);
  updateDirBar(directives || []);
  const s = state.status;
  if (s && simpleOn()) $('#jobs-help').textContent = t('Longer work the assistant does in the background. The report comes back in the chat.');
  else if (s) $('#jobs-help').textContent = t('Research and multi-step work the assistant runs in the background: up to {n} at once, each capped at {cap}. The report comes back in the chat.', { n: s.max_parallel_jobs, cap: '$' + s.job_max_usd.toFixed(2) });
  else if (s) $('#jobs-help').textContent = `Sub-agents the assistant starts for research and multi-step work: up to ${s.max_parallel_jobs} at once, each capped at $${s.job_max_usd.toFixed(2)} unless you give a budget (up to $${(+s.job_max_usd_limit).toFixed(2)}, Settings → Budget). Results come back in the chat of the space that started them; a job stopped by its cap can Continue from where it stopped.`;
  // filters: space, tags
  const sel = $('#jobs-space');
  sel.innerHTML = `<option value="">All spaces</option>` + state.spaces.filter(x => !x.archived || x.id === +jobsFilter.space).map(x => `<option value="${x.id}">${esc(x.name)}</option>`).join('');
  sel.value = jobsFilter.space ?? '';
  sel.onchange = () => { jobsFilter.space = sel.value; saveJobsFilter(); loadJobs(); };
  const arch = $('#jobs-archived');
  arch.options[1].textContent = (archived_count ? t('Archived ({n})', { n: archived_count }) : t('Archived'));
  arch.title = t('Finished jobs go to the archive on their own after {n} days.', { n: archive_days });
  arch.value = jobsFilter.archived ? '1' : '';
  arch.onchange = () => { jobsFilter.archived = !!arch.value; saveJobsFilter(); loadJobs(); };
  const search = $('#jobs-search');
  if (document.activeElement !== search) search.value = jobsFilter.q || '';
  search.oninput = () => { clearTimeout(search.t); search.t = setTimeout(() => { jobsFilter.q = search.value.trim(); saveJobsFilter(); loadJobs(); }, 300); };
  const all = $('#jobs-archive-all');
  all.hidden = !!jobsFilter.archived || !jobs.some(j => !['queued', 'running'].includes(j.status));
  all.onclick = async () => {
    if (!confirm(t('Archive every finished job of this view? Their reports stay in the library, and you find them again under Archived.'))) return;
    try { const r = await post('api/jobs/archive-finished', { space: jobsFilter.space ?? '', tag: jobsFilter.tag || '' }); toast(t('{n} job(s) archived', { n: r.count })); loadJobs(); } catch (e) { toast(e.message); }
  };
  const names = Object.keys(tags || {});
  if (jobsFilter.tag && !names.includes(jobsFilter.tag)) names.unshift(jobsFilter.tag);
  $('#jobs-tags').innerHTML = names.length ? names.map(t => `<button type="button" class="tag${t === jobsFilter.tag ? ' on' : ''}" data-tag="${esc(t)}">#${esc(t)}${tags?.[t] ? ` <small>${tags[t]}</small>` : ''}</button>`).join('') : '<span class="muted small">No tags yet: the assistant tags the jobs it starts, and you can add yours.</span>';
  $('#jobs-tags').querySelectorAll('.tag').forEach(b => b.onclick = () => { jobsFilter.tag = jobsFilter.tag === b.dataset.tag ? '' : b.dataset.tag; saveJobsFilter(); loadJobs(); });
  const box = $('#jobs'); box.innerHTML = '';
  const filtered = (jobsFilter.space ?? '') !== '' || jobsFilter.tag || jobsFilter.q || jobsFilter.archived;
  auJobsHint(!jobs.length && !filtered && !(directives || []).length);
  if (!jobs.length && !filtered && !(directives || []).length) return; // one empty state: auJobsHint's
  if (!jobs.length) {
    if (!filtered && (directives || []).length) return; // a directive is running: its card is the content, not "no jobs yet" (audit U11)
    box.innerHTML = filtered ? '<div class="placeholder">No job matches these filters. <a href="#jobs" data-a="clear">Show them all</a></div>'
      : '<div class="placeholder">No jobs yet. Ask for research, e.g. <q>compare the three best e-bikes under €2000</q>.</div>';
    box.querySelector('[data-a=clear]')?.addEventListener('click', e => { e.preventDefault(); jobsFilter.space = ''; jobsFilter.tag = ''; jobsFilter.q = ''; jobsFilter.archived = false; saveJobsFilter(); loadJobs(); });
    return;
  }
  for (const j of jobs) {
    const el = document.createElement('div');
    el.className = 'task job' + (+j.archived ? ' archived' : '');
    const busy = ['queued', 'running'].includes(j.status);
    const reportHtml = j.report ? (j.report.deleted ? `<span class="muted">${esc(t('Report note deleted from the library'))}</span>`
      : `${md(`[${j.report.name.replace(/[[\]]/g, '')}](/files/${j.report.id})`)}<span class="muted">${esc(j.report.folder)}</span>`) : '';
    const routineHtml = (j.routines || []).map(r => `<a class="chip" href="#tasks" title="${esc(t('A routine runs this job again'))}">⏰ ${r.cron ? esc(t('scheduled')) : esc(t('once'))}${+r.enabled ? '' : ' · ' + esc(t('paused'))}</a>`).join('');
    const moreHtml = busy ? '' : `<div class="more">${j.kind === 'agent' ? `<button class="btn small btn-quiet" data-a="schedule" title="${esc(t('Run it again on a schedule, as a routine'))}">${esc(t('Schedule…'))}</button>` : ''}`
      + `<button class="btn small btn-quiet" data-a="archive">${esc(t(+j.archived ? 'Unarchive' : 'Archive'))}</button><button class="btn small btn-quiet" data-a="delete">${esc(t('Delete'))}</button></div>`;
    const dur = j.started ? Math.max(1, Math.round(((j.finished || Date.now() / 1000) - j.started))) : null;
    const durText = dur == null ? 'waiting' : dur < 90 ? dur + ' s' : Math.round(dur / 60) + ' min';
    const tagHtml = () => tagsOf(j).map(t => `<span class="tag small" data-tag="${esc(t)}">#${esc(t)}</span>`).join('') + '<button type="button" class="tag small add" data-a="tags" title="Edit the tags">＋ tag</button>';
    el.innerHTML = `<div><h3>${esc(j.title)}</h3><div class="when"><span class="pill ${j.status}">${j.status === 'running' ? '<span class="dot"></span>' : ''}${j.status}</span>
        ${spaceChip(j.space)}<span class="chip no-i18n">${esc(tierLabel(j.tier))}</span>${j.kind === 'agent' ? `<span class="chip" title="Effort">${esc(EFFORTS[j.effort || state.status?.job_effort] || j.effort || '')}</span>` : ''}<span>${money(+j.cost_usd) || '$0'} of ${+j.max_cost_usd > 0 ? '$' + (+j.max_cost_usd).toFixed(2) : 'no cap'}</span><span>${durText}</span><span>${fmtTime(j.created)}</span>${j.parent ? `<span class="chip" title="Carries on from job #${j.parent}">continues #${j.parent}</span>` : ''}</div>
        <div class="jtags">${tagHtml()}</div>${reportHtml || routineHtml ? `<div class="jreport">${reportHtml ? '📄 ' + reportHtml : ''}${routineHtml}</div>` : ''}</div>
      <div class="actions">${['queued', 'running'].includes(j.status) ? '<button class="btn small" data-a="cancel">Cancel</button>'
        : j.kind !== 'reflect' ? `${tierSelect(j.tier, 'Model for running it again')}${j.kind === 'agent' ? effortSelect(j.effort || state.status?.job_effort || 'medium') : ''}<label class="cap" title="Cost cap for running it again (up to $${(+(state.status?.job_max_usd_limit ?? 10)).toFixed(2)})">$<input class="small" type="number" min="0.05" step="0.5" value="${(+j.max_cost_usd > 0 ? (j.status === 'failed' && /cost cap/.test(j.result || '') ? Math.min(+j.max_cost_usd * 2, +(state.status?.job_max_usd_limit ?? 10) || +j.max_cost_usd * 2) : +j.max_cost_usd) : (+(state.status?.job_max_usd) || 2)).toFixed(2)}" aria-label="Cost cap ($)"></label>${j.kind === 'agent' ? `<button class="btn small${j.status === 'failed' && /cost cap/.test(j.result || '') ? ' btn-primary' : ''}" data-a="continue" title="Carry on from where it stopped, with the cap and effort chosen here">Continue</button>` : ''}<button class="btn small" data-a="rerun" title="Start over with the same instructions">Run again</button>` : ''}${moreHtml}</div>
      <details><summary>${j.result ? 'Report and instructions' : 'Instructions'}</summary>
        ${j.result ? `<div class="doc-label">Report</div><div class="doc">${md(j.result)}</div>` : ''}
        <details class="instr"${j.result ? '' : ' open'}><summary class="doc-label">Instructions</summary><div class="doc">${md(j.instructions)}</div></details></details>`;
    el.querySelector('.space-chip').addEventListener('click', () => { jobsFilter.space = String(j.space); saveJobsFilter(); loadJobs(); });
    const wireTags = () => {
      el.querySelectorAll('.jtags .tag[data-tag]').forEach(t => t.onclick = () => { jobsFilter.tag = t.dataset.tag; saveJobsFilter(); loadJobs(); });
      el.querySelector('[data-a=tags]').onclick = () => {
        const box = el.querySelector('.jtags');
        box.innerHTML = `<input class="tag-input small" type="text" value="${esc(tagsOf(j).join(', '))}" placeholder="tags, separated by commas" aria-label="Tags">`;
        const inp = box.querySelector('input'); inp.focus(); inp.select();
        let done = false;
        const save = async keep => {
          if (done) return; done = true;
          if (keep) { try { const r = await post(`api/jobs/${j.id}/tags`, { tags: inp.value }); j.tags = r.job.tags; } catch (e) { toast(e.message); } }
          box.innerHTML = tagHtml(); wireTags();
          if (keep) loadJobs();
        };
        inp.onkeydown = e => { if (e.key === 'Enter') save(true); if (e.key === 'Escape') save(false); };
        inp.onblur = () => save(true);
      };
    };
    wireTags();
    el.querySelector('[data-a=cancel]')?.addEventListener('click', async () => {
      try { await post(`api/jobs/${j.id}/cancel`); toast('Job cancelled'); loadJobs(); } catch (e) { toast(e.message); }
    });
    el.querySelector('[data-a=archive]')?.addEventListener('click', async () => {
      try { await post(`api/jobs/${j.id}/archive`, { archived: !+j.archived }); toast(t(+j.archived ? 'Back in the list' : 'Archived: find it again under Archived')); loadJobs(); } catch (e) { toast(e.message); }
    });
    el.querySelector('[data-a=delete]')?.addEventListener('click', async () => {
      if (!confirm(t('Delete job "{title}" for good? Its report note stays in the library.', { title: j.title }))) return;
      try { await post(`api/jobs/${j.id}/delete`); toast(t('Job deleted')); loadJobs(); } catch (e) { toast(e.message); }
    });
    el.querySelector('[data-a=schedule]')?.addEventListener('click', () => {
      if (el.querySelector('.jsched')) return el.querySelector('.jsched').remove();
      const p = document.createElement('div'); p.className = 'jsched';
      const days = [1, 2, 3, 4, 5, 6, 0].map(d => `<option value="${d}">${esc(new Date(2024, 0, 7 + d).toLocaleDateString(undefined, { weekday: 'long' }))}</option>`).join('');
      p.innerHTML = `<select class="small" data-f="rep" aria-label="${esc(t('Repeat'))}"><option value="week">${esc(t('Every week'))}</option><option value="day">${esc(t('Every day'))}</option><option value="weekdays">${esc(t('Every weekday'))}</option><option value="month">${esc(t('Every month, on the 1st'))}</option><option value="once">${esc(t('Once'))}</option></select>`
        + `<select class="small" data-f="dow" aria-label="${esc(t('Day'))}">${days}</select><input class="small" data-f="date" type="date" aria-label="${esc(t('Date'))}" hidden><input class="small" data-f="time" type="time" aria-label="${esc(t('Time'))}" value="08:00">`
        + `<button class="btn small btn-primary" data-f="ok">${esc(t('Schedule'))}</button><span class="muted">${esc(t('Same instructions, model, effort and cap; the report comes in the chat and in the library.'))}</span>`;
      const f = n => p.querySelector(`[data-f=${n}]`);
      const sync = () => { f('dow').hidden = f('rep').value !== 'week'; f('date').hidden = f('rep').value !== 'once'; };
      f('rep').onchange = sync; sync();
      f('date').value = new Date(Date.now() + 864e5).toISOString().slice(0, 10);
      f('ok').onclick = async () => {
        const [hh, mm] = (f('time').value || '08:00').split(':').map(Number), rep = f('rep').value;
        const body = rep === 'once' ? { at: `${f('date').value} ${f('time').value || '08:00'}` }
          : { cron: `${mm} ${hh} ${rep === 'month' ? 1 : '*'} * ${rep === 'week' ? f('dow').value : rep === 'weekdays' ? '1-5' : '*'}` };
        try { const r = await post(`api/jobs/${j.id}/schedule`, body); toast(t('Routine made: next run {when}. Pause or delete it in Routines.', { when: new Date(r.task.next_run * 1000).toLocaleString(LOCALE, { dateStyle: 'medium', timeStyle: 'short' }) })); loadJobs(); } catch (e) { toast(e.message); }
      };
      el.append(p);
    });
    el.querySelector('[data-a=continue]')?.addEventListener('click', async () => {
      const effort = el.querySelector('.effort-select')?.value || '', max_usd = parseFloat(el.querySelector('.cap input').value);
      try {
        const r = await post(`api/jobs/${j.id}/continue`, { effort, max_usd: isNaN(max_usd) ? null : max_usd });
        toast(`Job #${r.id} carries on from where #${j.id} stopped: the report will come in the chat.`); loadJobs();
      } catch (e) { toast(e.message); }
    });
    el.querySelector('[data-a=rerun]')?.addEventListener('click', async () => {
      const tier = el.querySelector('.tier-select').value, effort = el.querySelector('.effort-select')?.value || '', max_usd = parseFloat(el.querySelector('.cap input').value);
      try {
        const r = await post(`api/jobs/${j.id}/rerun`, { tier, effort, max_usd: isNaN(max_usd) ? null : max_usd });
        toast(`Running again (job #${r.id}, ${tier} tier${effort ? ', effort ' + (EFFORTS[effort] || effort) : ''}): the report will come in the chat.`); loadJobs();
      } catch (e) { toast(e.message); }
    });
    auJobRow(el, j);
    box.append(el);
  }
  clearTimeout(loadJobs.t);
  if (jobs.some(j => ['queued', 'running'].includes(j.status)) && location.hash === '#jobs') loadJobs.t = setTimeout(() => { if (!document.querySelector('.tag-input')) loadJobs().catch(() => {}); }, 4000);
}

// ---- Background work (#jobs, redesign D11) ----
// docs/design/redesign/maquettes/pages/automatiser/travaux.html: a top bar (.au-bar) with the page's name, one sentence, one
// empty state, and rows with Lucide icons, a state with its icon and the cost against its cap. The Automations page is
// 487-automations.js.
const JOB_ICONS = { done: 'circle-check-big', running: 'loader-circle', failed: 'circle-alert', queued: 'hourglass', cancelled: 'circle-x' };
/** The one empty state of a page: an icon, a title, a sentence and Ask in the chat. */
function auEmpty(ic, title, text, extra = '') {
  return `<div class="placeholder au-empty"><span class="au-tile">${icon(ic)}</span><h3>${esc(t(title))}</h3><p>${esc(t(text))}</p>${extra}`
    + `<button type="button" class="btn btn-primary au-ask-chat">${icon('message-square-plus')}<span>${esc(t('Ask in the chat'))}</span></button></div>`;
}
const auAsk = () => paletteGo('chat').then(() => $('#input').focus());
/** Jobs: the row's icon, its state with an icon, its cost against the cap; what runs it again goes into its details. */
function auJobRow(el, j) {
  const main = el.firstElementChild, when = main.querySelector('.when'), pill = when.querySelector('.pill');
  el.insertAdjacentHTML('afterbegin', `<span class="au-ic">${icon(j.report && !j.report.deleted ? 'file-text' : 'search')}</span>`);
  const st = document.createElement('span'); st.className = 'au-jst';
  pill.querySelector('.dot')?.remove(); pill.insertAdjacentHTML('afterbegin', icon(JOB_ICONS[j.status] || 'circle-dashed')); st.append(pill);
  when.querySelector(':scope > span:not([class])')?.remove(); // the cost, shown against the cap below
  const cap = +j.max_cost_usd, pct = cap > 0 ? Math.min(100, +j.cost_usd / cap * 100) : 0;
  const cost = document.createElement('span'); cost.className = 'au-cost' + (pct >= 100 ? ' full' : '');
  cost.innerHTML = `<span><b class="no-i18n">${esc(money(+j.cost_usd) || '$0')}</b> <span class="au-of">${esc(t('of'))} ${cap > 0 ? `<span class="no-i18n">$${cap.toFixed(2)}</span>` : esc(t('no cap'))}</span></span>`
    + `<span class="progress"><span style="width:${pct.toFixed(1)}%"></span></span>`;
  main.after(st, cost);
  const acts = el.querySelector(':scope > .actions'), det = el.querySelector(':scope > details');
  const capped = j.status === 'failed' && /cost cap/.test(j.result || '');
  const again = document.createElement('div'); again.className = 'au-again';
  for (const x of [...acts.children]) if (!x.matches('[data-a=cancel]') && !(capped && x.matches('[data-a=continue]'))) again.append(x);
  const more = again.querySelector('.more');
  if (again.children.length > (more ? 1 : 0)) det.append(again);
  if (more) det.append(more);
  more?.querySelector('[data-a=delete]')?.classList.add('au-danger');
}
/** Jobs: the directives' hint is a quiet note; with no job and no directive at all, it is the page's one empty state. */
function auJobsHint(empty) {
  const box = $('#directives'), hint = box.querySelector('.dir-hint'); if (!hint) return;
  const teams = `${esc(t('No directives yet.'))} ${esc(t('Ask in the chat to run a team, e.g.'))} <q>${esc(t('research our top 3 competitors and draft a one-pager on each'))}</q>`;
  if (empty) {
    box.innerHTML = auEmpty('activity', 'No background jobs yet', 'When a request takes time (comparing offers, reading many documents, searching the web), the assistant hands it to a job and brings the report back to the chat. Try: « compare the five most used invoicing tools for small businesses ».', tradeOff().includes('pilotage') ? '' : `<p class="au-teams">${teams}</p>`);
    box.firstElementChild.classList.add('dir-hint'); return;
  }
  if (tradeOff().includes('pilotage')) { hint.remove(); return; }
  hint.outerHTML = `<div class="dir-hint au-note">${icon('users')}<span>${teams}</span></div>`;
}
function jobsNext() {
  const jv = $('#view-jobs'), bar = Object.assign(document.createElement('div'), { className: 'au-bar' }); jv.prepend(bar);
  // 1.279.0: background work is followed in Projects; its full history keeps its page, opened from there
  bar.innerHTML = `<a class="btn btn-quiet small au-back" href="#projects/table">${icon('chevron-left')}<span>${esc(t('Projects'))}</span></a><strong class="au-name">${esc(t('Background work'))}</strong>`;
  document.addEventListener('click', e => { if (e.target.closest?.('.au-ask-chat')) auAsk(); });
  // Jobs: Archive finished in the bar, the search with its icon, a short header
  const all = $('#jobs-archive-all'); all.innerHTML = `${icon('archive')}<span>${esc(t('Archive finished'))}</span>`; all.setAttribute('aria-label', t('Archive finished')); bar.append(all);
  const s = $('#jobs-search'), wrap = document.createElement('label'); wrap.className = 'au-search';
  s.before(wrap); wrap.append(s); wrap.insertAdjacentHTML('afterbegin', icon('search'));
  s.placeholder = t('Search a job');
  $('#jobs-help').textContent = t('Research and multi-step work the assistant runs in the background. The report comes back in the chat.');
}
