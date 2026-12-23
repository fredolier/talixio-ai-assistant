// Real costs, indicators, quotas.

/** Real costs read from the providers' billing APIs (Admin keys): one line per source. */
function renderBilling(b) {
  const list = b?.sources || [];
  $('#billing').hidden = !list.length;
  $('#billing-list').innerHTML = list.map(s => `<li><b class="no-i18n">${esc(s.name)}</b>${s.scope ? ` <span class="muted no-i18n">(${esc(s.scope)})</span>` : ''}: `
    + (s.synced ? `${esc(usdf(s.month))} ${esc(t('billed this month'))} · ${esc(t('read'))} ${fmtTime(s.synced)}` : esc(t('not read yet')))
    + (s.error ? ` · <span class="err">${esc(t('last try failed:'))} <span class="no-i18n">${esc(s.error)}</span></span>` : '') + '</li>').join('');
}
$('#billing-sync').onclick = async e => {
  e.target.disabled = true;
  try { renderBilling(await post('api/billing/sync', {})); loadActivity(); }
  catch (err) { toast(err.message); }
  finally { e.target.disabled = false; }
};
/**
 * The quota register (1.130.0, S-5): each provider this month by call type, its limit (editable), the background limit and
 * the objectives' share of the Claude plan's week.
 */
/* 1.139.0 (J3-10): the week's indicators, counted from truths outside the agents (your decisions, the checks, your votes). */
function renderIndicators(d) {
  const w = d.week, b = d.before;
  const pct = (x, y) => x == null ? `<span class="muted">${esc(t('nothing yet'))}</span>`
    : `<b class="no-i18n">${x} %</b>${y != null && y !== x ? ` <span class="muted small no-i18n">${x > y ? '▲' : '▼'} ${y} %</span>` : ''}`;
  const rows = [
    ['Requests you approved', pct(w.accepted, b.accepted), t('{a} approved, {r} refused, {v} « yes, but », {e} left to expire', { a: w.approved, r: w.refused, v: w.revised, e: w.expired })],
    ['Objectives met by their checks', pct(w.goals, b.goals), t('{m} met, {s} stopped, {f} failed', { m: w.goals_met, s: w.goals_stopped, f: w.goals_failed })],
    ['Your 👍 on the routines', pct(w.votes, b.votes), t('{u} 👍, {d} 👎', { u: w.votes_up, d: w.votes_down })],
    ['Gestures prepared for you, done', pct(w.gestures, b.gestures), t('{d} done, {x} not to do', { d: w.gestures_done, x: w.gestures_dropped })],
  ];
  $('#indicators').innerHTML = `<h3>${esc(t('Indicators'))}</h3><p class="muted small">${esc(t('The last 7 days, against the 7 before. Counted without a model, only from what the agents do not decide: your decisions, the checks, your votes.'))}</p>
    <div class="table-wrap"><table id="indicator-table"><tbody>${rows.map(([k, v, n]) => `<tr><th scope="row">${esc(t(k))}</th><td>${v}</td><td class="muted small">${esc(n)}</td></tr>`).join('')}</tbody></table></div>
    <p class="muted small">${esc(t('{n} watcher event(s) this week, {r} delivery(ies) refused for a bad signature in all; {l} loose end(s) now.', { n: w.watch_events, r: d.watch_refused, l: d.loose_ends }))}</p>`;
}
function renderQuotas(q) {
  state.quotaNames = q.names || {};
  const name = id => state.quotaNames[id] || id;
  const cell = v => v ? esc(usdf(v, v < 1 ? 3 : 2)) : '–';
  const rows = q.providers.map(p => `<tr data-p="${esc(p.id)}"><td class="no-i18n">${esc(name(p.id))}</td><td>${cell(p.types.conversation)}</td><td>${cell(p.types.voice)}</td><td>${cell(p.types.background)}</td>`
    + `<td class="${p.ratio >= 1 ? 'quota-over' : p.ratio >= 0.8 ? 'quota-low' : ''}"><b>${esc(usdf(p.spent))}</b>${p.limit ? ` <span class="muted small">${esc(Math.round(p.ratio * 100) + ' %')}</span>` : ''}</td>`
    + `<td><input type="number" min="0" step="0.5" value="${p.limit ?? ''}" aria-label="${esc(t('Limit for {name}', { name: name(p.id) }))}"></td></tr>`);
  $('#quota-table tbody').innerHTML = rows.join('') || `<tr><td colspan="6" class="muted">${esc(t('Nothing spent on models this month.'))}</td></tr>`;
  const shown = new Set(q.providers.map(p => p.id));
  $('#quota-add').innerHTML = `<option value="">–</option>` + Object.keys(state.quotaNames).filter(id => !shown.has(id) && id !== 'max').map(id => `<option value="${esc(id)}" class="no-i18n">${esc(name(id))}</option>`).join('');
  $('#quota-background').value = q.limits.type.background ?? '';
  $('#quota-objectives').value = q.limits.objectives_week || '';
  const m = q.max;
  $('#quota-max').textContent = m && m.week != null ? t('Claude plan: {used}% of the week used, {elapsed}% of the week gone.', { used: Math.round(m.week), elapsed: m.elapsed ?? '?' })
    + (q.limits.objectives_week ? ' ' + t('Objectives stop at {share}%.', { share: q.limits.objectives_week }) : '') : t('Claude plan: no reading yet (the status line of a Claude Code session sends it).');
}
$('#quota-add').onchange = e => {
  const id = e.target.value; if (!id) return;
  const tr = document.createElement('tr'); tr.dataset.p = id;
  tr.innerHTML = `<td class="no-i18n">${esc(state.quotaNames?.[id] || id)}</td><td>–</td><td>–</td><td>–</td><td>–</td><td><input type="number" min="0" step="0.5" aria-label="${esc(t('Limit for {name}', { name: state.quotaNames?.[id] || id }))}"></td>`;
  const body = $('#quota-table tbody'); if (!body.querySelector('tr[data-p]')) body.textContent = '';
  body.append(tr); e.target.querySelector(`option[value="${CSS.escape(id)}"]`)?.remove(); e.target.value = ''; tr.querySelector('input').focus();
};
$('#quota-form').onsubmit = async e => {
  e.preventDefault();
  const provider = {};
  $('#quota-table tbody').querySelectorAll('tr[data-p]').forEach(tr => { const v = +tr.querySelector('input').value; if (v > 0) provider[tr.dataset.p] = v; });
  const bg = +$('#quota-background').value;
  try {
    const r = await post('api/quotas', { provider, type: bg > 0 ? { background: bg } : {}, objectives_week: +$('#quota-objectives').value || 0 });
    renderQuotas({ ...r.quotas, names: state.quotaNames }); toast(t('Quotas saved.'));
  } catch (err) { toast(err.message); }
};
$('#bill-form').onsubmit = async e => {
  e.preventDefault();
  try { await post('api/bill', { month: $('#bill-month').value, amount: +$('#bill-amount').value, currency: $('#bill-currency').value }); $('#bill-amount').value = ''; loadActivity(); }
  catch (err) { toast(err.message); }
};
