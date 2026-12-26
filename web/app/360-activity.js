// The charts of the Activity page.

// ---- activity ----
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
  loadGauge().catch(() => {});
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
