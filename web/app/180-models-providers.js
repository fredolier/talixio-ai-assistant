// Model & budget: the tabs, the accounts of the providers, the budget.

// ---- Model & budget cockpit: the Models/Providers/Budget tabs, the catalogue table and per-usage routing ----
/** A model tier as the person reads it ("deep" → "Approfondi"): audit U15 */
const tierLabel = x => t({ fast: 'Fast', standard: 'Standard', deep: 'Deep' }[x] || x || '');
const MB_USAGES = [
  { id: 'fast', label: 'Fast', hint: 'short replies, sorting, routine' },
  { id: 'standard', label: 'Standard', hint: 'conversation, everyday tasks' },
  { id: 'deep', label: 'Deep', hint: 'analysis, long writing' },
  { id: 'voice', label: 'Voice', hint: 'transcription of recordings and dictation' },
  { id: 'vision', label: 'Images', hint: 'reading photos and scanned PDFs' },
  { id: 'embedding', label: 'Embeddings', hint: 'search by meaning' },
  { id: 'forecast', label: 'Forecast', hint: 'next values of a series of figures' },
  { id: 'decision', label: 'Decisions', hint: 'choices and scores with probabilities' },
];
/** Forecast and Decisions are not routed through accounts: an address (and key) in the settings, set from the strip of their card. */
const MB_SET_USAGES = { forecast: 'TALIXIO_FORECAST_URL', decision: 'TALIXIO_DECISION_URL' };
const MB_TIMESFM_URL = 'http://talixio-caddy:8765';
/** The decision model a row stands for (sent as `model`; empty = the server's own default). */
const mbDecisionModel = m => m.id === 'kev-latest' || m.id === 'jev-latest' ? m.id : '';
const mbSetOn = u => !!mbSetVal(MB_SET_USAGES[u]);
/** Which usages a model type can serve (image generation is in the catalogue to compare, not routed to a usage). */
const MB_TYPE_USAGE = { LLM: ['fast', 'standard', 'deep'], Vision: ['fast', 'standard', 'deep', 'vision'], Voice: ['voice'], Image: [], Embedding: ['embedding'], Forecast: ['forecast'], Decision: ['decision'] };
/** The providers whose chat models also read images, so they can serve the « Images » usage. */
const MB_SEES = ['anthropic', 'openai', 'google'];
/** The usages a catalogue row can be assigned to. A Voice or Embedding row the server marks unreachable (no `via`) cannot. */
function mbUsable(m) {
  if (['Voice', 'Embedding', 'Forecast', 'Decision'].includes(m.type) && !m.via) return [];
  const u = [...(MB_TYPE_USAGE[m.type] || [])];
  if (m.type === 'LLM' && MB_SEES.includes(m.prov)) u.push('vision');
  return u;
}
/** The letter on a row's assign button: F/S/A/V in English, R/S/A/V in French; Images and Embeddings are I and E. */
const mbLetter = u => u.id === 'vision' ? 'I' : u.id === 'embedding' ? 'E' : u.id === 'forecast' ? 'T' : u.id === 'decision' ? 'Δ' : t(u.label)[0];
/** Whether a row is the model a usage currently runs on (same model id on the same credentials), or — for search by
 *  meaning not yet routed — the model set in Settings. */
function mbRowOn(u, m) {
  if (u === 'forecast') return m.type === 'Forecast' && mbSetOn(u) && mbSetVal('TALIXIO_FORECAST_MODEL') === mbId(m);
  if (u === 'decision') {
    if (m.type !== 'Decision' || !mbSetOn(u)) return false;
    return mbSetVal('TALIXIO_DECISION_MODEL') === mbDecisionModel(m);
  }
  const e = mbEff(u);
  if (e.routed) {
    if (e.model !== mbId(m)) return false;
    const srcs = m.src ? [m.src] : (mbProvMap()[m.prov]?.sources || []);
    return srcs.some(x => x.account === e.account);
  }
  const em = state.mb.emb;
  if (u === 'embedding' && em && em.backend !== 'off' && (em.model || '').toLowerCase() === mbId(m).toLowerCase()) {
    const via = em.backend === 'ollama' ? 'local' : em.backend;
    return m.via === via && (via !== 'sovereign' || m.prov === em.service);
  }
  return false;
}
const mbConnected = (m, p) => !!(p.connected || m.src);
/** A row's credential source: the built-in one for whisper.cpp / Ollama on this server, else the provider's first. */
const mbSource = (m, p) => m.src || p?.sources?.[0];
state.mb = { tab: 'models', scope: 'global', cat: null, routing: null, emb: null, setv: {}, lock: false, avail: true, sort: { key: 'rank', dir: -1 }, q: '', ftype: '', fprov: '', ftl: 0, sel: '' };
const mbTlRank = tl => tl === 'L' ? 6 : +tl;                       // local counts as top trust for the Europe floor
const mbTlClass = tl => tl === 'L' ? 'tlL' : 'tl' + tl;
const mbTlText = tl => tl === 'L' ? t('loc') : String(tl);
const mbCompliant = p => mbTlRank(p.tl) >= 5;                      // sovereign (GDPR) or local
const mbMoney = v => v == null ? '—' : v === 0 ? t('free') : usdf(v);
const mbId = m => m.id || m.name;
function mbUnit(m) {
  if (m.unit == null) return null;
  if (m.unit === 0) return t('free');
  return (m.cur || '$') + (+m.unit).toFixed(m.unit < 0.1 ? 3 : 2) + '/' + (m.unitKind === 'img' ? t('img') : m.unitKind === 'Mtok' ? 'Mtok' : t('min'));
}
/** A rough "per message" cost (≈20k tokens in + 1k out), the same yardstick the budget uses. */
function mbMsg(m) {
  const u = mbUnit(m); if (u !== null) return u;
  if (m.pin == null) return '—';
  if (m.pin === 0) return t('free');
  return '$' + (m.pin * 0.020 + m.pout * 0.001).toFixed(4);
}

async function loadModelCockpit() {
  const [cat, routing, emb, sets] = await Promise.all([api('api/catalogue'), mbFetchRouting(), api('api/meaning').catch(() => null), api('api/settings').catch(() => null)]);
  state.mb.cat = cat; state.mb.routing = routing; state.mb.emb = emb;
  state.mb.setv = {}; for (const g of (sets?.groups || [])) for (const f of g.fields) state.mb.setv[f.key] = f;
  $('#mb-prov-c').textContent = cat.providers.length;
  wireMbTabs();
  mbApplyTab();
  mbRender();
}
function mbFetchRouting() {
  const s = state.mb.scope;
  return api('api/routing' + (s !== 'global' ? '?space=' + encodeURIComponent(s) : ''));
}
function wireMbTabs() {
  if (wireMbTabs.done) return; wireMbTabs.done = true;
  $('#mb-tabs').querySelectorAll('.mb-tab').forEach(b => b.onclick = () => { state.mb.tab = b.dataset.mtab; mbApplyTab(); });
}
/** The tabs show one face of the page: the catalogue, the provider cards, or the budget settings. */
function mbApplyTab() {
  const house = houseRules().includes('ai'); // chosen by the organisation: only what one may spend stays, if that is theirs
  if (simpleOn() || house) { // one card: which AI, hosted in Europe, and its key
    for (const s of ['#mb-tabs', '#mb-models', '#mb-phelp', '#mb-pgrid', '#acc-card']) $(s).hidden = true;
    document.querySelectorAll('#view-settings .set-groups[data-groups="model"] .group-card').forEach(c => { c.hidden = simpleOn() || c.dataset.id !== 'budget' || !c.querySelector('.field:not([hidden])'); });
    $('#eu-card').hidden = house; return;
  }
  const tab = state.mb.tab;
  $('#mb-tabs')?.querySelectorAll('.mb-tab').forEach(b => { b.classList.toggle('on', b.dataset.mtab === tab); b.setAttribute('aria-selected', String(b.dataset.mtab === tab)); });
  const show = (sel, on) => document.querySelectorAll(sel).forEach(e => { e.hidden = !on; });
  show('#mb-models', tab === 'models');
  show('#mb-phelp', tab === 'providers');
  show('#mb-pgrid', tab === 'providers');
  // The Europe form, the AI-accounts list and the brain card no longer live on this tab: each provider connects
  // on its own card now. The account form stays, revealed only as the advanced editor for a custom provider.
  show('#eu-card', false);
  show('#acc-manage', false);
  if (tab !== 'providers') accClose();
  show('#acc-card', tab === 'providers' && !$('#acc-form').hidden);
  document.querySelectorAll('#view-settings .set-groups[data-groups="model"] .group-card').forEach(c => {
    c.hidden = !(tab === 'budget' && c.dataset.id === 'budget' || tab === 'models' && c.dataset.id === 'inventory');
  });
  if (tab === 'providers') mbRenderProviders();
  if (tab === 'budget') mbBudgetSnapshot();
}
/** A short budget glance above the budget fields, from the live status. */
function mbBudgetSnapshot() {
  const card = document.querySelector('#view-settings .set-groups[data-groups="model"] .group-card[data-id="budget"]');
  if (!card) return;
  const b = state.status?.budget;
  let snap = card.querySelector('.mb-bsnap');
  if (!b) { snap?.remove(); return; }
  if (!snap) { snap = document.createElement('div'); snap.className = 'mb-bsnap'; card.querySelector('h4')?.after(snap); }
  const pct = b.monthly ? Math.min(100, Math.round(100 * (b.month || 0) / b.monthly)) : 0;
  snap.innerHTML = `<div class="bbar"><i style="width:${pct}%"></i></div>
    <div class="krow">
      <span class="k">${esc(t('Spent this month'))}<b class="no-i18n">${esc(usdf(b.month || 0))}</b></span>
      ${b.monthly ? `<span class="k">${esc(t('Cap'))}<b class="no-i18n">${esc(usdf(b.monthly))}</b></span>` : ''}
      ${b.day != null ? `<span class="k">${esc(t('Today'))}<b class="no-i18n">${esc(usdf(b.day))}</b></span>` : ''}
    </div>`;
}
// How a catalogue provider maps to an AI-account: the account kind that reaches it, and where to get a key.
// Sovereign providers (kind `sovereign`, their own service id) get their key page from the Europe catalogue.
const MB_KEYS = { anthropic: 'https://console.anthropic.com/settings/keys', openai: 'https://platform.openai.com/api-keys', google: 'https://aistudio.google.com/apikey' };
const MB_KIND = { anthropic: 'anthropic', openai: 'openai', google: 'gemini' };
/** The connect recipe for a provider card, or null when it has no one-key path (local, or an exotic provider
 *  that routes through the generic « custom provider » form). */
function mbConnectSpec(p) {
  const euIds = new Set((state.eu?.services || []).map(s => s.id));
  if (euIds.has(p.id)) { const s = (state.eu?.services || []).find(x => x.id === p.id); return { kind: 'sovereign', service: p.id, keys: s?.keys || '' }; }
  if (MB_KIND[p.id]) return { kind: MB_KIND[p.id], service: '', keys: MB_KEYS[p.id] || '' };
  return null; // local / deepseek / huggingface / elevenlabs → the advanced custom form
}
/** The existing AI account that already reaches this provider, if any (so Connect becomes Manage). */
function mbAccountFor(id) {
  return (state.aiAccounts || []).find(a => mbAccProv(a) === id) || null;
}
/** The catalogue provider an AI account reaches. */
function mbAccProv(a) {
  if (a.kind === 'sovereign') return a.service;
  if (a.kind === 'anthropic' || a.kind === 'claude-code') return 'anthropic';
  if (a.kind === 'openai') return 'openai';
  if (a.kind === 'gemini') return 'google';
  return '';
}
/** The Fournisseurs tab's provider-card grid (the mockup's centrepiece): one card per catalogue provider —
 *  flag, status light, trust/kind/model-count chips — and connect right here with just the key. */
function mbRenderProviders() {
  const grid = $('#mb-pgrid'); if (!grid || !state.mb?.cat) return;
  const models = state.mb.cat.models;
  const cards = state.mb.cat.providers.map(p => {
    const n = models.filter(m => m.prov === p.id).length;
    const spec = mbConnectSpec(p);
    let foot;
    if (p.connected) {
      const acc = mbAccountFor(p.id);
      foot = `<span class="pok">✓ ${esc(t('Connected'))}</span>` + (acc ? `<button type="button" class="btn sm btn-quiet" data-pmanage="${esc(p.id)}">${esc(t('Manage'))}</button>` : '');
    } else if (p.id === 'typesafe') { // reached by an address, not an account: the Decisions card holds it
      foot = `<button type="button" class="btn sm btn-primary" data-pdecision="1">${esc(t('Set the address'))}</button>`;
    } else if (p.id === 'nixtla') {
      foot = `<span class="muted small">${esc(t('Not available yet'))}</span>`;
    } else if (spec) {
      const label = p.auth === 'oauth' ? t('Sign in') : t('Connect');
      foot = `<button type="button" class="btn sm btn-primary" data-popen="${esc(p.id)}">${esc(label)}</button>`;
    } else {
      foot = `<button type="button" class="btn sm" data-pcustom="${esc(p.id)}">${esc(t('Connect'))}</button>`;
    }
    const form = spec ? `<form class="pconnect" data-pform="${esc(p.id)}" hidden>
        <input type="password" class="pkey" autocomplete="off" spellcheck="false" placeholder="${esc(t('API key'))}">
        <div class="row wrap"><button type="submit" class="btn sm btn-primary">${esc(t('Connect'))}</button>${spec.keys ? `<a class="btn sm btn-quiet" target="_blank" rel="noopener" href="${esc(spec.keys)}">${esc(t('Sign up'))}</a>` : ''}<span class="spacer"></span><button type="button" class="btn sm btn-quiet pcancel">${esc(t('Cancel'))}</button></div>
        <p class="pcstate muted small"></p>
      </form>` : '';
    return `<div class="mb-pcard${p.connected ? ' on' : ''}" data-pid="${esc(p.id)}">
      <div class="ptop"><span class="flag no-i18n">${esc(p.flag || '')}</span><span class="pn no-i18n">${esc(p.name)}</span><span class="led${p.connected ? '' : ' off'}" title="${esc(p.connected ? t('connected') : t('not connected'))}"></span></div>
      <div class="pc"><span class="no-i18n">${esc(t(p.country))}</span> · ${esc(t(p.bill === 'usage' ? 'pay as you go' : p.bill))}</div>
      <div class="pmeta"><span class="tl ${mbTlClass(p.tl)}">${esc(mbTlText(p.tl))}</span><span class="pchip">${esc(t(p.kind))}</span><span class="pchip no-i18n">${n} ${esc(n > 1 ? t('models') : t('model'))}</span></div>
      <div class="pfoot">${foot}</div>
      ${form}
    </div>`;
  }).join('');
  grid.innerHTML = cards + `<div class="mb-pcard add" id="mb-pcard-add" role="button" tabindex="0"><div><div class="plus" aria-hidden="true">+</div>${esc(t('Add a custom provider'))}</div></div>`;
  grid.querySelectorAll('[data-popen]').forEach(b => b.onclick = () => mbToggleConnect(b.dataset.popen, true));
  grid.querySelectorAll('[data-pdecision]').forEach(x => x.onclick = () => { state.mb.tab = 'models'; state.mb.sel = 'decision'; state.mb.ftype = 'Decision'; mbApplyTab(); mbRender(); });
  grid.querySelectorAll('[data-pcustom]').forEach(b => b.onclick = () => mbOpenAccountForm(b.dataset.pcustom));
  grid.querySelectorAll('[data-pmanage]').forEach(b => b.onclick = () => { const a = mbAccountFor(b.dataset.pmanage); if (a) mbOpenAccountForm(null, a); });
  grid.querySelectorAll('.pconnect').forEach(f => {
    f.querySelector('.pcancel').onclick = () => mbToggleConnect(f.dataset.pform, false);
    f.onsubmit = e => { e.preventDefault(); mbProviderConnect(f.dataset.pform, f); };
  });
  const add = $('#mb-pcard-add');
  add.onclick = () => mbOpenAccountForm();
  add.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); mbOpenAccountForm(); } };
}
/** Re-read the catalogue after a connection changed, and repaint the grid + table (no-op before the cockpit loads). */
async function mbRefreshProviders() {
  if (!state.mb?.cat) return;
  try { state.mb.cat = await api('api/catalogue'); $('#mb-prov-c').textContent = state.mb.cat.providers.length; mbRenderProviders(); mbRenderRows(); } catch { /* stale view is fine */ }
}
/** Reveal (or hide) a card's inline key field. */
function mbToggleConnect(id, open) {
  const f = $(`.pconnect[data-pform="${CSS.escape(id)}"]`); if (!f) return;
  f.hidden = !open;
  if (open) f.querySelector('.pkey')?.focus();
}
/** Connect a provider straight from its card: save an AI account of the mapped kind with just this key. */
async function mbProviderConnect(id, form) {
  const p = state.mb.cat.providers.find(x => x.id === id), spec = mbConnectSpec(p); if (!spec) return;
  const key = form.querySelector('.pkey').value.trim();
  const st = form.querySelector('.pcstate');
  if (!key) { st.className = 'pcstate bad small'; st.textContent = t('Enter the key first.'); return; }
  st.className = 'pcstate muted small'; st.textContent = t('Connecting…');
  const existing = mbAccountFor(id);
  const body = { name: existing?.name || p.name, kind: spec.kind, service: spec.service, url: existing?.url || '', key,
    token: '', paid: !!existing?.paid, admin_key: '', admin_clear: false, billing_scope: existing?.billing_scope || '', models: { fast: '', standard: '', deep: '' } };
  try {
    await post(existing ? `api/accounts/${encodeURIComponent(existing.id)}` : 'api/accounts', body);
    toast(t('{p} connected.', { p: p.name }));
    await Promise.all([loadAccCard(), loadSpaces()]);
    await mbRefreshProviders();
  } catch (e) { st.className = 'pcstate bad small'; st.textContent = e.message; }
}
/** Open the AI-account form as the advanced editor: a brand-new custom provider, or an existing account to manage. */
function mbOpenAccountForm(providerId, account) {
  const kindFor = { anthropic: 'anthropic', claude: 'anthropic', openai: 'openai', google: 'gemini', gemini: 'gemini', deepseek: 'openai', huggingface: 'openai' };
  $('#acc-card').hidden = false;
  accEdit(account || null);
  if (!account) {
    const kind = kindFor[providerId], ksel = $('#acc-kind');
    if (kind && ksel && [...ksel.options].some(o => o.value === kind)) { ksel.value = kind; ksel.dispatchEvent(new Event('change')); }
  }
  $('#acc-form-h').hidden = false;
  $('#acc-card')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  $('#acc-name')?.focus();
}

function mbProvMap() { const m = {}; for (const p of state.mb.cat.providers) m[p.id] = p; return m; }
/** The models that pass the current filters, sorted. */
function mbVisible() {
  const st = state.mb, P = mbProvMap();
  const q = st.q.trim().toLowerCase();
  let rows = st.cat.models.filter(m => {
    const p = P[m.prov]; if (!p) return false;
    if (st.avail && !m.available) return false;
    if (q && !(mbId(m).toLowerCase().includes(q) || m.name.toLowerCase().includes(q) || p.name.toLowerCase().includes(q))) return false;
    if (st.ftype && m.type !== st.ftype) return false;
    if (st.fprov && m.prov !== st.fprov) return false;
    if (st.ftl && mbTlRank(p.tl) < st.ftl) return false;
    if (st.sel === 'vision' && !mbUsable(m).includes('vision')) return false; // « Images » : only the models that can read an image
    return true;
  });
  const key = st.sort.key, dir = st.sort.dir;
  const val = m => key === 'name' ? (m.name.toLowerCase())
    : key === 'type' ? m.type : key === 'rank' ? m.rank
    : key === 'tl' ? mbTlRank(P[m.prov].tl)
    : key === 'pin' ? (m.pin ?? 1e9) : key === 'pout' ? (m.pout ?? 1e9)
    : key === 'pmsg' ? (m.pin != null ? m.pin * 0.02 + m.pout * 0.001 : 1e9) : m.name;
  rows.sort((a, b) => { const x = val(a), y = val(b); return (x < y ? -1 : x > y ? 1 : 0) * dir; });
  return rows;
}
/** What each usage resolves to in the current scope, from the server's routing view. */
function mbEff(u) { return state.mb.routing?.effective?.[u] || { routed: false }; }
/** The best (highest-rank) compliant + available model that can serve a usage — for the Europe lock's force-swap. */
function mbBestCompliant(usageId) {
  const P = mbProvMap();
  return state.mb.cat.models.filter(m => m.available && mbCompliant(P[m.prov]) && mbUsable(m).includes(usageId))
    .sort((a, b) => b.rank - a.rank)[0] || null;
}
