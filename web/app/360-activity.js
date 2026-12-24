// The heartbeat, the watchers, the charts of the Activity page.

// ---- activity ----
async function loadHeartbeats(data) {
  const d = data || await api('api/heartbeats');
  const name = state.status?.name || 'the assistant';
  $('#hb-info').textContent = !d.minutes ? `Off. Set "Periodic check (minutes)" in Settings → Notifications, and write what to check in Memory → HEARTBEAT.md.`
    : !d.checklist ? `Every ${d.minutes} min, but the checklist (Memory → HEARTBEAT.md) is empty, so nothing is checked.`
    : `Every ${d.minutes} min, ${name} reads its checklist (Memory → HEARTBEAT.md) and only messages you when something needs attention. Next check ${d.next ? fmtTime(d.next) : 'soon'}.`;
  const label = { quiet: 'nothing to report', sent: 'messaged you', skipped: 'skipped', error: 'failed' };
  $('#heartbeats').innerHTML = d.checks.length ? d.checks.map(c => `<div class="hb ${c.outcome}">
      <span class="pill ${c.outcome === 'sent' ? 'done' : c.outcome === 'error' ? 'failed' : 'queued'}">${label[c.outcome] || c.outcome}</span>
      <span class="muted small">${fmtTime(c.ts)}${c.cost != null ? ' · ' + (money(+c.cost) || '$0') : ''}</span>
      <p>${esc(c.note)}</p>${c.tools.length ? `<span class="muted small">Looked at: ${esc([...new Set(c.tools)].map(t => TOOL_LABEL(t).toLowerCase()).join(', '))}</span>` : ''}</div>`).join('')
    : '<p class="muted small">No checks yet.</p>';
}
$('#hb-run').onclick = async () => {
  const b = $('#hb-run'); b.disabled = true; b.textContent = 'Checking…';
  try { const d = await post('api/heartbeat/run'); loadHeartbeats(d); toast(d.message ? 'Something needs your attention: see the chat.' : 'Nothing needs your attention.'); if (d.message) poll(); }
  catch (e) { toast(e.message); }
  b.disabled = false; b.textContent = 'Check now';
};

/* 1.135.0 (J3-8): the watchers, agents without a model: a webhook, a page, a certificate, a date. You make them here;
   what they receive is shown as it came, and wakes the routine you chose. */
const WATCH_ICONS = { webhook: 'link', page: 'globe', cert: 'lock', date: 'calendar' };
const WATCH_KINDS = { webhook: 'A webhook (GitHub, GitLab, a backup, any service)', page: 'A page that must answer', cert: 'A certificate that expires', date: 'A date' };
function watchersSection() {
  const s = document.createElement('section'); s.className = 'au-watchers';
  s.innerHTML = `<div class="card au-hb"><span class="au-tile">${icon('eye')}</span><div class="au-hb-body"><b>${esc(t('Watchers'))}</b>
      <p class="muted small">${esc(t('They watch without a model, so they cost nothing while nothing comes. When something comes, you get a notice and the routine you chose runs. What comes from outside is data: it never gives an order.'))}</p></div></div>
    <details class="card wt-new" id="wt-new"><summary>${icon('plus')}<span>${esc(t('New watcher'))}</span></summary>
      <form id="wt-form" class="wt-form">
        <label>${esc(t('Name'))} <input name="name" required maxlength="80" placeholder="${esc(t('e.g. Pipeline of the site'))}"></label>
        <label>${esc(t('What it watches'))} <select name="kind">${Object.entries(WATCH_KINDS).map(([k, v]) => `<option value="${k}">${esc(t(v))}</option>`).join('')}</select></label>
        <label data-wt="page cert">${esc(t('Address'))} <input name="url" placeholder="https://"></label>
        <label data-wt="page cert">${esc(t('Every (minutes)'))} <input name="every" type="number" min="5" max="1440" value="15"></label>
        <label data-wt="cert">${esc(t('Warn when fewer days are left than'))} <input name="days" type="number" min="1" max="90" value="14"></label>
        <label data-wt="date">${esc(t('Date'))} <input name="at" type="datetime-local"></label>
        <label data-wt="webhook" class="wt-wide">${esc(t('Filter (one rule a line, optional)'))} <textarea name="filter" rows="2" placeholder="workflow_run.conclusion = failure&#10;repository.full_name ~ talixio"></textarea></label>
        <label>${esc(t('Wakes the routine'))} <select name="task"><option value="0">${esc(t('none'))}</option></select></label>
        <label class="wt-check"><input name="notify" type="checkbox" checked> ${esc(t('Send me a notice'))}</label>
        <div class="row"><button class="btn btn-primary small" type="submit">${esc(t('Create'))}</button></div>
      </form></details>
    <div id="wt-secret" class="card wt-secret" hidden></div>
    <div id="watchers" class="wt-list"></div>
    <h3 class="au-h">${esc(t('Latest events'))}</h3><div id="wt-events" class="wt-events"></div>`;
  const f = s.querySelector('#wt-form');
  const kind = () => { const k = f.kind.value; f.querySelectorAll('[data-wt]').forEach(l => { l.hidden = !l.dataset.wt.split(' ').includes(k); }); };
  f.kind.onchange = kind; kind();
  f.onsubmit = async e => {
    e.preventDefault();
    const b = { name: f.name.value, kind: f.kind.value, url: f.url.value, every: +f.every.value, days: +f.days.value, filter: f.filter.value, task: +f.task.value, notify: f.notify.checked };
    if (b.kind === 'date') b.at = f.at.value ? Math.floor(new Date(f.at.value).getTime() / 1000) : 0;
    try { const w = await post('api/watchers', b); f.reset(); kind(); $('#wt-new').open = false; toast(t('Watcher created.')); await loadWatchers(); if (w.secret) showWatchSecret(w); }
    catch (err) { toast(err.message); }
  };
  return s;
}
let watchBase = '';
function showWatchSecret(w) {
  const box = $('#wt-secret'); box.hidden = false;
  const url = watchBase + w.path;
  box.innerHTML = `<b>${esc(t('Give this to the service that sends the webhook'))}</b>
    <p class="muted small">${esc(t('The secret is shown this once. GitHub: Payload URL and Secret (content type JSON). GitLab: URL and Secret token. Anything else: the header « Authorization: Bearer <secret> ».'))}</p>
    <div class="wt-kv"><span>${esc(t('Address'))}</span><code class="no-i18n">${esc(url)}</code><button class="btn small" type="button" data-copy="${esc(url)}">${icon('copy')}<span>${esc(t('Copy'))}</span></button></div>
    <div class="wt-kv"><span>${esc(t('Secret'))}</span><code class="no-i18n">${esc(w.secret)}</code><button class="btn small" type="button" data-copy="${esc(w.secret)}">${icon('copy')}<span>${esc(t('Copy'))}</span></button></div>
    <div class="row"><button class="btn small btn-quiet" type="button" data-a="hide">${esc(t('Done'))}</button></div>`;
  box.querySelectorAll('[data-copy]').forEach(b => b.onclick = () => copyText(b.dataset.copy));
  box.querySelector('[data-a=hide]').onclick = () => { box.hidden = true; box.innerHTML = ''; };
  box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
function watchState(w) {
  if (!w.enabled) return t('Paused');
  if (w.kind === 'page') return w.state === 'down' ? t('Does not answer') : w.state === 'up' ? t('Answers') : t('Not looked at yet');
  if (w.kind === 'cert') return w.state === '' ? t('Not looked at yet') : t('{n} day(s) left', { n: w.state });
  if (w.kind === 'date') return w.state === 'done' ? t('Passed') : fmtTime(w.at);
  return w.fired ? t('{n} event(s)', { n: w.fired }) : t('Waiting for its first event');
}
async function loadWatchers() {
  const [d, { tasks }] = await Promise.all([api('api/watchers'), api('api/tasks')]);
  watchBase = d.base || '';
  const sel = $('#wt-form').task, keep = sel.value;
  sel.innerHTML = `<option value="0">${esc(t('none'))}</option>` + tasks.map(x => `<option value="${x.id}" class="no-i18n">${esc(x.title)}</option>`).join('');
  sel.value = keep;
  const routine = id => tasks.find(x => +x.id === +id)?.title || '#' + id;
  const box = $('#watchers');
  box.innerHTML = d.watchers.length ? '' : auEmpty('eye', 'No watcher yet', 'Watch a pipeline, a backup, a page or a certificate without spending a token: create one above.');
  for (const w of d.watchers) {
    const el = document.createElement('div'); el.className = 'task wt-row' + (w.enabled ? '' : ' paused'); el.dataset.id = w.id;
    el.innerHTML = `<span class="au-ic">${icon(WATCH_ICONS[w.kind] || 'eye')}</span><div><h3 class="no-i18n">${esc(w.name)}</h3><div class="when">
        <span class="chip">${esc(t(WATCH_KINDS[w.kind] || w.kind))}</span>${w.url ? `<span class="no-i18n muted">${esc(w.url)}</span>` : ''}
        <span>${esc(watchState(w))}</span>${w.new ? `<span class="pill">${esc(t('{n} new', { n: w.new }))}</span>` : ''}
        ${w.task ? `<span class="chip">${icon('repeat')}<span class="no-i18n">${esc(routine(w.task))}</span></span>` : ''}${w.refused ? `<span class="muted small">${esc(t('{n} refused (bad signature)', { n: w.refused }))}</span>` : ''}</div>
        ${w.path ? `<code class="no-i18n small wt-url">${esc(watchBase + w.path)}</code>` : ''}</div>
      <div class="actions">${w.new ? `<button class="btn small" data-a="seen">${esc(t('Mark read'))}</button>` : ''}${w.kind === 'webhook' ? `<button class="btn small" data-a="secret">${esc(t('New secret'))}</button>` : ''}
        <button class="btn small" data-a="toggle">${esc(t(w.enabled ? 'Pause' : 'Resume'))}</button><button class="btn small btn-quiet" data-a="delete">${esc(t('Delete'))}</button></div>`;
    el.querySelectorAll('button[data-a]').forEach(b => b.onclick = async () => {
      const a = b.dataset.a;
      try {
        if (a === 'delete') { if (!confirm(t('Delete the watcher « {name} » and its events?', { name: w.name }))) return; await post(`api/watchers/${w.id}/delete`); }
        else if (a === 'secret') { if (!confirm(t('Make a new secret? The old one stops working at once.'))) return; showWatchSecret(await post(`api/watchers/${w.id}/secret`)); }
        else if (a === 'seen') await post(`api/watchers/${w.id}/seen`);
        else await post(`api/watchers/${w.id}`, { enabled: !w.enabled });
        loadWatchers();
      } catch (e) { toast(e.message); }
    });
    box.append(el);
  }
  $('#wt-events').innerHTML = d.events.length ? d.events.map(e => `<div class="wt-ev${e.seen ? '' : ' new'}"><span class="muted small">${fmtTime(e.at)}</span> <b class="no-i18n">${esc(e.name)}</b> <span class="no-i18n">${esc(e.summary)}</span></div>`).join('')
    : `<p class="muted small">${esc(t('No event yet.'))}</p>`;
}

/** Bars with a value axis (round steps), a few dates underneath and a tooltip per day. */
function tokenChart(days, byDay, costDay) {
  const max = Math.max(0, ...days.map(d => byDay[d] || 0));
  const step = niceStep(max / 4); const top = Math.max(step, Math.ceil(max / step) * step);
  const ticks = []; for (let v = 0; v <= top + 1e-9; v += step) ticks.push(v);
  const short = d => new Date(d + 'T12:00').toLocaleDateString(LOCALE, { day: 'numeric', month: 'short' });
  // the axis in millions from 1 M up: "10 M", not "10 000 k"
  const axis = v => top >= 1e6 && v > 0 ? new Intl.NumberFormat(LOCALE.length ? LOCALE : 'en-US', { maximumFractionDigits: 1 }).format(v / 1e6) + (LANG === 'en' ? 'M' : ' M') : ktok(v);
  return `<div class="chart" role="img" aria-label="Tokens per day over the last 30 days, up to ${nf.format(max)} a day">
    <div class="y-axis">${ticks.map(v => `<span style="bottom:${(v / top * 100).toFixed(2)}%">${axis(v)}</span>`).join('')}</div>
    <div class="plot">${ticks.map(v => `<i class="grid" style="bottom:${(v / top * 100).toFixed(2)}%"></i>`).join('')}
      <div class="cols">${days.map((d, i) => `<div class="col" data-tip="<b>${short(d)}</b><br>${nf.format(byDay[d] || 0)} tokens${costDay[d] != null ? '<br>' + (money(costDay[d]) || '$0') : ''}">
        <div class="bar${i === days.length - 1 ? ' now' : ''}${byDay[d] ? '' : ' zero'}" style="height:${((byDay[d] || 0) / top * 100).toFixed(2)}%"></div></div>`).join('')}</div>
      <div class="tip" hidden></div></div>
    <div class="x-axis">${xAxis(days, short)}</div>
  </div>`;
}
/** C2: the dates under the bars, one a week and Today last, each in its own run of days (up to halfway to the next date, Today
 *  five days at least) so that a long one is cut short with an ellipsis instead of running into its neighbour or out of the
 *  chart; the whole date is its tooltip. The first sits at the start of its run, Today at the end, the others in the middle. */
function xAxis(days, short) {
  const n = days.length, at = days.map((d, i) => i).filter(i => (n - 1 - i) % 7 === 0);
  const from = at.map((i, k) => k ? Math.floor((at[k - 1] + i) / 2) + 1 : 0);
  if (at.length > 1 && at[at.length - 1] === n - 1) from[at.length - 1] = Math.max(from[at.length - 2] + 1, Math.min(from[at.length - 1], n - 5));
  return at.map((i, k) => {
    const label = i === n - 1 ? 'Today' : short(days[i]), cls = i === n - 1 ? 'end' : k === 0 ? 'start' : '';
    return `<span${cls ? ` class="${cls}"` : ''} style="flex:${(k < at.length - 1 ? from[k + 1] : n) - from[k]}" title="${esc(label)}">${esc(label)}</span>`;
  }).join('');
}
function niceStep(raw) {
  if (raw <= 0) return 1000;
  const p = 10 ** Math.floor(Math.log10(raw)), f = raw / p;
  return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10) * p;
}
function chartHover(chart) {
  if (!chart) return;
  const tip = chart.querySelector('.tip'), plot = chart.querySelector('.plot');
  const show = col => {
    chart.querySelectorAll('.col.on').forEach(c => c.classList.remove('on'));
    if (!col) { tip.hidden = true; return; }
    col.classList.add('on'); tip.innerHTML = col.dataset.tip; tip.hidden = false;
    const pr = plot.getBoundingClientRect(), cr = col.getBoundingClientRect();
    // beside the hovered day, at the top of the plot, so it never hides the bar it describes
    const right = cr.right - pr.left + 6, left = cr.left - pr.left - 6 - tip.offsetWidth;
    tip.style.left = (right + tip.offsetWidth <= pr.width || left < 0 ? Math.min(right, pr.width - tip.offsetWidth) : left) + 'px';
  };
  plot.addEventListener('pointermove', e => show(e.target.closest('.col')));
  plot.addEventListener('pointerleave', () => show(null));
}

async function loadActivity() {
  loadHeartbeats().catch(() => {}); loadGauge().catch(() => {});
  const { usage, tools, budget, by_tier, by_source, memory, backup, calibration, billing, quotas, indicators, incidents = [] } = await api('api/activity');
  const meter = (label, spent, limit) => {
    const pct = limit > 0 ? Math.min(100, spent / limit * 100) : 0;
    const cls = !limit ? '' : pct >= 100 ? 'blocked' : pct >= 80 ? 'low' : '';
    return `<div class="meter"><div class="row"><span class="muted small">${label}</span><span class="muted small">${limit > 0 ? esc(t('limit {a}', { a: usdf(limit) })) : 'no limit set'}</span></div>
      <b class="no-i18n">${esc(usdf(spent))}</b><div class="track ${cls}"><i style="width:${pct.toFixed(1)}%"></i></div></div>`;
  };
  $('#budget').innerHTML = meter('Spent today', budget.today, budget.daily_limit) + meter('Spent this month', budget.month, budget.monthly_limit);
  $('#calib-text').textContent = calibration.text;
  if (!$('#bill-month').value) $('#bill-month').value = calibration.last_month;
  renderBilling(billing);
  if (quotas) renderQuotas(quotas);
  if (indicators) renderIndicators(indicators);
  $('#bills tbody').innerHTML = calibration.reports.length ? calibration.reports.map(r => `<tr><td>${esc(r.from)} → ${esc(r.to)}</td><td>${r.amount.toFixed(2)} ${esc(r.currency)}</td><td>$${r.estimate.toFixed(2)}</td><td>${r.estimate >= 0.01 ? '×' + (r.usd / r.estimate).toFixed(2) : '–'}</td></tr>`).join('')
    : '<tr><td colspan="4" class="muted">No bill recorded yet.</td></tr>';
  const rows = list => list.length ? list.map(r => `<tr><td>${esc(r.name || '-')}</td><td>${nf.format(r.calls)}</td><td>${ktok(+r.input + +r.output)}</td><td>${r.cost == null ? '?' : money(+r.cost) || '$0'}</td></tr>`).join('')
    : '<tr><td colspan="4" class="muted">Nothing yet.</td></tr>';
  $('#by-tier tbody').innerHTML = rows(by_tier);
  $('#by-source tbody').innerHTML = rows(by_source);
  const bk = backup || {};
  $('#memstats').textContent = (bk.last ? `Last backup ${fmtTime(bk.last)} (${bk.file}, keeping ${bk.keep}). ` : 'No backup yet (the worker makes one every night). ') + `Skills: ${memory.skills}. Memory index: ${nf.format(memory.messages)} messages, ${nf.format(memory.summaries)} summaries, ${nf.format(memory.docs)} searchable items, ${memory.embeddings_model ? `${nf.format(memory.embedded)} indexed by meaning with ${memory.embeddings_model}${memory.embedded < memory.docs ? ' (indexing in progress)' : ''}` : 'search by meaning off (keyword search only)'}.`;
  const sum = k => usage.reduce((a, d) => a + (+d[k] || 0), 0);
  const cost = usage.reduce((a, d) => a + (d.cost == null ? 0 : +d.cost), 0);
  const days = [];
  for (let i = 29; i >= 0; i--) { const d = new Date(Date.now() - i * 864e5); days.push(d.toLocaleDateString('sv-SE')); }
  const byDay = Object.fromEntries(usage.map(d => [d.day, +d.input + +d.output]));
  const costDay = Object.fromEntries(usage.map(d => [d.day, d.cost == null ? null : +d.cost]));
  $('#usage').innerHTML = `
    <div class="stat"><b>${nf.format(sum('calls'))}</b><span>model calls</span></div>
    <div class="stat"><b>${nf.format(sum('input'))}</b><span>input tokens</span></div>
    <div class="stat"><b>${nf.format(sum('output'))}</b><span>output tokens</span></div>
    <div class="stat"><b class="no-i18n">${cost ? esc(usdf(cost)) : '–'}</b><span>${state.status?.provider === 'claude-code' ? 'API-equivalent cost (covered by your plan)' : 'reported cost'}</span></div>
    <div class="bars"><div class="bars-title">Tokens per day <span class="muted small">· last 30 days</span></div>${tokenChart(days, byDay, costDay)}</div>`;
  chartHover($('#usage .chart'));
  $('#incidents tbody').innerHTML = incidents.length ? incidents.map(i => `<tr><td>${fmtTime(i.ts)}</td><td class="no-i18n">${esc(i.model)} <span class="muted small">${esc(t(i.tier))}</span></td>
    <td>${esc(t(i.kind))}</td><td class="no-i18n"><code>${esc(i.detail.slice(0, 300))}</code></td><td class="no-i18n">${esc(t(i.outcome, { model: i.by_model }))}</td></tr>`).join('')
    : `<tr><td colspan="5" class="muted">${esc(t('No problem recorded.'))}</td></tr>`;
  $('#tools tbody').innerHTML = tools.length ? tools.map(t => `<tr><td>${fmtTime(t.ts)}</td><td>${esc(t.tool)}</td><td><code>${esc(t.args.slice(0, 200))}</code></td><td>${esc(t.result.slice(0, 220))}</td></tr>`).join('')
    : '<tr><td colspan="4" class="muted">No tool calls yet.</td></tr>';
  asstLoaded('activity', { month: usdf(budget.month), calls: sum('calls'), incidents: incidents.length, tools: tools.length });
}
