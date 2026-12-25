// The profession: features out of sight, its words, the card in Settings; and the gauge of the AI left.

// ---- the profession (1.244.0, docs/design/trades.md) ----
// The server says which pages are out of sight and which words change (api/status, trade). Both are kept on this device: the
// menu is right before the server answers, and i18n.js, which reads the words first, needs them when the page opens.
const TRADE_KEY = LSK + 'talixio.trade', WORDS_KEY = LSK + 'talixio.words';
let tradeKnown = false;
const tradeStored = k => { try { return JSON.parse(localStorage.getItem(k) || 'null'); } catch { return null; } };
const tradeOff = () => (state.status?.trade || tradeStored(TRADE_KEY))?.views || [];
/** Out of sight: every link to these pages. The pages themselves still open by their address (a notice, an old bookmark). */
function tradeHide() {
  simpleApply();
  const off = tradeOff();
  let st = document.getElementById('trade-style'); if (!st) { st = document.createElement('style'); st.id = 'trade-style'; document.head.append(st); }
  st.textContent = off.length ? `:is(${off.map(v => `a[data-view="${v}"],a[href="#${v}"]`).join(',')}):not(.subtabs a){display:none!important}` : '';
  document.querySelectorAll('.rail .nav-group').forEach(g => { g.hidden = [...g.querySelectorAll('a[data-view]')].every(a => off.includes(a.dataset.view)); });
  $('#new-menu [data-id="new:contact"]').hidden = off.includes('people');
  $('#home-agents').closest('.hm-sec').hidden = off.includes('pilotage');
  document.querySelectorAll('#view-activity .pilot-xlink').forEach(p => { p.hidden = off.includes('pilotage'); });
}
/** With each status. The words of this language changed since the page opened: the page is read again, once, at its start only. */
function tradeStatus(tr) {
  if (!tr) return;
  const first = !tradeKnown; tradeKnown = true;
  const mine = w => JSON.stringify(w?.[LANG] || {}), before = mine(tradeStored(WORDS_KEY));
  try {
    localStorage.setItem(TRADE_KEY, JSON.stringify({ views: tr.views, simple: tr.simple }));
    if (mine(tr.words) !== '{}') localStorage.setItem(WORDS_KEY, JSON.stringify(tr.words)); else localStorage.removeItem(WORDS_KEY);
  } catch { /* no storage: the usual words */ }
  tradeHide();
  if (first && mine(tr.words) !== before && mine(tradeStored(WORDS_KEY)) === mine(tr.words)) location.reload();
}

const TRADE = { d: null, pick: '' };
async function loadTrade() {
  TRADE.d = await api('api/trade'); TRADE.pick = TRADE.d.trade;
  tradeCard();
}
function tradeCard() {
  const d = TRADE.d, cur = d.trades.find(x => x.id === TRADE.pick), changed = TRADE.pick !== d.trade;
  const on = f => f.included && (changed ? !cur.off.includes(f.id) : f.on);
  $('#trade-card').innerHTML = `<h4>${esc(t('Your profession'))}</h4>
    <p class="muted small">${esc(t('It chooses what shows, the settings the assistant starts from and the words it uses. You can change it at any time: nothing is deleted.'))}</p>
    <form id="trade-form">
      <fieldset class="trade-list"${d.locked ? ' disabled' : ''}><legend class="sr-only">${esc(t('Your profession'))}</legend>${d.trades.map(x => `<label class="check"><input type="radio" name="trade" value="${esc(x.id)}"${x.id === TRADE.pick ? ' checked' : ''}>
        <span><b>${esc(t(x.name))}</b><small class="muted">${esc(t(x.about))}</small></span></label>`).join('')}</fieldset>
      ${changed && cur.settings.length ? `<div class="trade-change" role="status"><b>${esc(t('Settings that change'))}</b><ul>${cur.settings.map(s => `<li>${esc(t(s.label))} : <b>${esc(t(s.value))}</b></li>`).join('')}</ul>
        <p class="muted small">${esc(t('Those you set yourself stay as they are.'))}</p></div>` : ''}
      ${!changed && d.steps.length ? `<div class="trade-steps"><b>${esc(t('Left to do'))}</b><ul>${d.steps.map(s => `<li class="${s.done ? 'done' : ''}">${icon(s.done ? 'circle-check-big' : 'circle-dashed')}${s.done ? `<span>${esc(t(s.label))}</span><span class="sr-only">${esc(t('done'))}</span>` : `<a href="${esc(s.href)}">${esc(t(s.label))}</a>`}</li>`).join('')}</ul></div>` : ''}
      <details class="trade-feats"${changed || TRADE.open ? ' open' : ''}><summary>${esc(t('What shows'))} <span class="muted small">${esc(t('{n} of {all}', { n: d.features.filter(on).length, all: d.features.length }))}</span></summary>
        <p class="muted small">${esc(t('Unticked, a feature is only out of sight: its routines still run and its data stays.'))}</p>
        <div class="trade-grid">${d.features.map(f => `<label class="check"><input type="checkbox" name="feature" value="${esc(f.id)}"${on(f) ? ' checked' : ''}${f.included ? '' : ' disabled'}><span><b>${esc(t(f.name))}</b><small class="muted">${esc(t(f.included ? f.about : 'Not part of your assistant.'))}</small></span></label>`).join('')}</div></details>
      <button class="btn btn-primary" type="submit">${esc(t('Save'))}</button>
    </form>${changed ? '' : demoCard(d.demo)}`;
  demoWire($('#trade-card'));
  const form = $('#trade-form');
  form.querySelectorAll('[name=trade]').forEach(r => r.onchange = () => { TRADE.pick = r.value; tradeCard(); $(`#trade-form [name=trade]:checked`).focus(); });
  form.querySelector('details').ontoggle = e => { if (!changed) TRADE.open = e.target.open; };
  form.onsubmit = async e => {
    e.preventDefault();
    const b = form.querySelector('[type=submit]'); b.disabled = true;
    try {
      await post('api/trade', { trade: TRADE.pick, off: [...form.querySelectorAll('[name=feature]:not(:checked)')].map(c => c.value) });
      tradeStatus((await api('api/status')).trade);
      location.reload(); // the words, the settings and the menu, all from the start
    } catch (err) { toast(err.message); b.disabled = false; }
  };
}
$('#appearance-card').insertAdjacentHTML('beforebegin', '<div class="card set-card" id="trade-card"><h4></h4></div>');
$('#trade-card h4').textContent = t('Your profession');
tradeHide();
// ---- end of the profession ----

// ---- the gauge of the AI left (1.244.0) ----
const GAUGE_TITLE = { included: 'AI included with your assistant', limit: 'Your AI budget', plan: 'Your Claude plan', open: 'Your own AI' };
const gaugeDay = ts => new Date(ts * 1000).toLocaleDateString(LOCALE, { weekday: 'long', day: 'numeric', month: 'long' });
const gaugePct = g => Math.round(Math.min(1, g.used) * 100);
/** What there is to know, in sentences: when it stops or comes back, and about how much is left. */
function gaugeSay(g) {
  if (g.used == null) return [t('No limit is set: you pay your provider for what you use.')];
  const back = g.period === 'day' ? t('It starts again tomorrow.') : t('It starts again on {date}.', { date: gaugeDay(g.resets) });
  if (g.state === 'over') return [t('Used up for now.'), back];
  return [g.questions != null ? t('About {n} question(s) left.', { n: g.questions }) : '', g.ends ? t('At this pace it runs out around {date}.', { date: gaugeDay(g.ends) }) : '',
    g.state === 'low' && g.kind !== 'plan' ? t('The assistant now uses its lighter model, to make it last.') : '', back].filter(Boolean);
}
/** $id: the heading's, one per place that shows the gauge. */
function gaugeHtml(g, id = 'ai-gauge-h') {
  const cls = { over: 'blocked', low: 'low' }[g.state] || '';
  return `<section class="ai-gauge" aria-labelledby="${id}"><h4 id="${id}">${esc(t(GAUGE_TITLE[g.kind]))}</h4>
    ${g.used == null ? '' : `<p class="ai-gauge-n"><b class="no-i18n">${gaugePct(g)} %</b> <span>${esc(t(g.period === 'day' ? 'used today' : g.period === 'week' ? 'used this week' : 'used this month'))}</span></p>
    <div class="track ${cls}" role="meter" aria-labelledby="${id}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${gaugePct(g)}"><i style="width:${gaugePct(g)}%"></i></div>`}
    <p class="ai-gauge-say">${esc(gaugeSay(g).join(' '))}</p></section>`;
}
async function loadGauge() {
  const g = await api('api/gauge'); $('#ai-gauge').innerHTML = gaugeHtml(g);
  // given with the assistant: no amount to follow nor limit to set, the gauge says it all
  for (const e of [$('#budget'), $('#calib'), $('#quotas'), $('#asst-budget')?.parentElement]) if (e) e.hidden = g.kind === 'included';
}
/** The gauge as one of Today's numbers, in place of the amounts: with a profession, or an AI given with the assistant. */
function gaugeCell(g) {
  if (g.used == null) return { go: '#activity', n: '∞', label: t('AI without a limit set') };
  return { go: '#activity', n: gaugePct(g) + ' %', label: g.questions != null ? t('of your AI used, about {n} question(s) left', { n: g.questions }) : t('of your AI used'), bar: g.used, warn: g.state !== 'ok' };
}
// ---- end of the gauge ----
