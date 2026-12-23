// The network drive, Europe only, AI accounts.

// ---- network drive (WebDAV) ----
async function loadDav() {
  try { showDav(await api('api/dav')); } catch { /* shown elsewhere */ }
}
function showDav(d) {
  $('#dav-url').textContent = location.origin + location.pathname.replace(/\/[^/]*$/, '') + '/dav/'; // the address this page is open on always works
  $('#dav-user').textContent = d.user;
  $('#dav-mode').value = d.mode;
  $('#dav-mode').disabled = !d.password;
  $('#dav-blocked').hidden = !d.blocked;
  $('#dav-badge').textContent = '· ' + window.t(d.mode === 'off' ? 'off' : d.mode === 'read' ? 'read only' : 'read and write');
}
$('#dav-unblock').onclick = async () => {
  try { showDav(await post('api/dav/unblock', {})); toast('Devices can sign in to the drive again.'); } catch (e) { toast(e.message); }
};
$('#dav-copy').onclick = () => copyText($('#dav-url').textContent);
$('#dav-secret-copy').onclick = () => copyText($('#dav-secret').textContent);
$('#dav-mode').onchange = async () => {
  try { showDav(await post('api/dav', { mode: $('#dav-mode').value })); } catch (e) { toast(e.message); loadDav(); }
};
$('#dav-pw').onsubmit = async e => {
  e.preventDefault();
  try {
    $('#dav-new').hidden = true; $('#dav-state').textContent = '';
    const d = await post('api/dav/password', { current: $('#dav-current').value });
    $('#dav-current').value = ''; $('#dav-state').textContent = '';
    $('#dav-secret').textContent = d.password; $('#dav-new').hidden = false;
    showDav(d);
  } catch (err) { $('#dav-state').textContent = err.message; }
};

// ---- Europe only (a European AI provider for everything) ----
async function loadEu() {
  try { showEu(await api('api/sovereign')); } catch { /* shown elsewhere */ }
}
function showEu(d) {
  state.eu = d;
  const sel = $('#eu-service');
  if (!sel.options.length) sel.innerHTML = d.services.map(s => `<option value="${esc(s.id)}">${esc(window.t(s.name))} (${esc(window.t(s.country))})</option>`).join('');
  sel.value = d.service; $('#eu-url').value = d.url || '';
  $('#eu-only').checked = d.active || d.locked ? d.only : true;
  $('#eu-only').disabled = !!d.locked; $('#eu-only').title = d.locked ? t('Set by your administrator') : ''; // 1.72.0
  $('#eu-badge').textContent = d.active ? '· ' + window.t(d.only ? 'on, locked' : 'on') : '';
  $('#eu-badge').className = d.active ? 'ok small' : 'muted small';
  const out = $('#eu-outside');
  out.innerHTML = d.outside.length
    ? `<p class="small"><b>${esc(window.t('Still outside Europe'))}</b></p><ul class="small">` + d.outside.map(o => `<li><a href="${esc(o.href)}">${esc(o.name.startsWith('Connector ') ? window.t('Connector') + ' ' + o.name.slice(10) : window.t(o.name))}</a> — <span class="muted">${esc(window.t(o.why))}</span></li>`).join('') + '</ul>'
    : (d.active ? `<p class="small ok">${esc(window.t('Nothing else leaves Europe.'))}</p>` : '');
  const on = d.on_server || [];
  $('#eu-light-row').hidden = !on.length;
  $('#eu-light-text').textContent = on.length === 2 ? t('Also move search by meaning and transcription from this server to the provider (a smaller server is enough)')
    : on[0] === 'embeddings' ? t('Also move search by meaning from this server (Ollama) to the provider (a smaller server is enough)')
    : t('Also move transcription from this server to the provider (a smaller server is enough)');
  const st = $('#eu-stamp'), svc = d.services.find(s => s.id === d.service);
  st.hidden = !d.active;
  st.classList.toggle('partial', d.outside.length > 0);
  st.textContent = d.outside.length ? t('Europe: {n} outside', { n: d.outside.length }) : '★ ' + t('100% Europe · GDPR');
  st.title = d.outside.length ? d.outside.map(o => o.name).join(', ')
    : t('Everything stays in Europe: {provider}, under the GDPR.', { provider: svc ? `${window.t(svc.name)} (${window.t(svc.country)})` : '' }) + (d.only ? ' ' + t('Locked: nothing can be sent outside Europe.') : '');
  euService(); euFields();
  mbSyncLock(); // the model table's Europe lock mirrors this real server lock
}
/** Reflect the server-side Europe lock (state.eu.only) in the Models tab's lock toggle. */
function mbSyncLock() {
  if (!state.mb) return;
  const only = !!state.eu?.only; state.mb.lock = only;
  const cb = $('#mb-lock-cb'); if (!cb) return;
  cb.checked = only; cb.disabled = !!state.eu?.locked; cb.title = state.eu?.locked ? t('Set by your administrator') : ''; // 1.72.0
  $('#mb-lock')?.classList.toggle('on', only); $('#mb-lock')?.classList.toggle('off', !only);
  if (only && state.mb.ftl < 5) { state.mb.ftl = 5; const f = $('#mb-ftl'); if (f) f.value = '5'; }
  if (state.mb.cat) mbRenderRows();
}
function euService() {
  const s = (state.eu?.services || []).find(x => x.id === $('#eu-service').value); if (!s) return;
  $('#eu-about').textContent = window.t(s.about) + (s.note ? ' ' + window.t(s.note) : '');
  $('#eu-keys').href = s.keys; $('#eu-terms').href = s.terms;
  $('#eu-url-row').hidden = s.id !== 'infomaniak' && !$('#eu-url').value;
  const saved = state.eu.has_key && s.id === state.eu.service;
  $('#eu-key').placeholder = window.t(saved ? 'saved (leave empty to keep it)' : s.key ? 'API key' : 'API key (optional to try it)');
  euTiers();
}
// the model behind each tier with its price, and what a message costs: from the last test, the live settings, or the usual picks
const EU_MSG = { in: 20000, out: 1000, perMonth: 900 }; // a message with its context and tools; 30 a day
function euTiers() {
  const d = state.eu, id = $('#eu-service').value, s = (d?.services || []).find(x => x.id === id); if (!s) return;
  const tested = state.euTest?.service === id ? state.euTest : null;
  const tiers = tested?.tiers || (d.active && id === d.service && Object.keys(d.tiers).length ? d.tiers : s.fallback || {});
  const prices = { ...(d.prices || {}), ...(tested?.prices || {}) };
  const usd = v => v == null ? '?' : usdf(v, v < 0.01 ? 4 : v < 1 ? 3 : 2);
  const rows = ['fast', 'standard', 'deep'].filter(k => tiers[k]).map(k => {
    const p = prices[tiers[k]], msg = p ? (EU_MSG.in * p[0] + EU_MSG.out * p[1]) / 1e6 : null;
    return `<tr><td>${esc(window.t(k))}</td><td><code>${esc(tiers[k])}</code></td><td>${p ? usd(p[0]) : '?'}</td><td>${p ? usd(p[1]) : '?'}</td><td>${usd(msg)}</td><td>${msg == null ? '?' : usd(msg * EU_MSG.perMonth)}</td></tr>`;
  });
  $('#eu-tiers').innerHTML = rows.length ? `<table class="eu-prices"><thead><tr><th>${esc(t('Level'))}</th><th>${esc(t('Model'))}</th><th>${esc(t('Input'))}</th><th>${esc(t('Output'))}</th><th>${esc(t('A message'))}</th><th>${esc(t('A month'))}</th></tr></thead><tbody>${rows.join('')}</tbody></table>`
    + `<span class="muted">${esc(t('Price per million tokens. A message here: about 20,000 tokens read (instructions, history, tools) and 1,000 written; a month: 30 messages a day. Approximate list prices: check the provider\'s page.'))}`
    + (tested || (d.active && id === d.service) ? '' : ' ' + esc(t('The usual models: "Test" shows the ones your key gets.'))) + '</span>' : '';
}
$('#eu-service').onchange = euService;
const euBody = () => ({ service: $('#eu-service').value, key: $('#eu-key').value.trim(), url: $('#eu-url').value.trim(), only: $('#eu-only').checked, light: !$('#eu-light-row').hidden && $('#eu-light').checked });
$('#eu-test').onclick = async () => {
  const st = $('#eu-state'); st.className = 'muted small'; st.textContent = window.t('Checking…');
  try {
    const r = await post('api/sovereign/test', euBody());
    state.euTest = { ...r, service: $('#eu-service').value }; euTiers();
    st.className = 'ok small';
    st.textContent = window.t('It works: {n} models.').replace('{n}', r.models);
  } catch (e) { st.className = 'bad small'; st.textContent = e.message; }
};
$('#eu-form').onsubmit = async e => {
  e.preventDefault();
  const st = $('#eu-state'), b = $('#eu-apply'); st.className = 'muted small'; st.textContent = window.t('Checking…'); b.disabled = true;
  try {
    const r = await post('api/sovereign/apply', euBody());
    $('#eu-key').value = ''; st.className = 'ok small'; st.textContent = window.t('Done: everything the assistant sends to an AI now stays in Europe.');
    showEu(r);
    renderGroups((await api('api/settings')).groups);
    refreshStatus().then(setHealth);
  } catch (err) { st.className = 'bad small'; st.textContent = err.message; }
  finally { b.disabled = false; }
};

// ---- AI accounts: another provider or subscription for some spaces ----
async function loadAccCard() {
  let d; try { d = await api('api/accounts'); } catch { return; }
  if (!state.spaces.length) await loadSpaces();
  state.acc = d; state.aiAccounts = d.accounts;
  const sel = $('#acc-service');
  if (!sel.options.length) sel.innerHTML = d.services.map(s => `<option value="${esc(s.id)}">${esc(window.t(s.name))} (${esc(window.t(s.country))})</option>`).join('');
  $('#acc-badge').textContent = d.accounts.length ? '· ' + d.accounts.length : '';
  const spaceName = id => id === 0 ? t('General') : (state.spaces.find(x => x.id === id)?.name || '#' + id);
  $('#acc-list').innerHTML = d.accounts.map(a => `<div class="acc-row"><span class="acc-name no-i18n">${esc(a.name)}</span><span class="muted small">${esc(t(a.label))}</span>
    <span class="muted small no-i18n">${a.spaces.length ? esc(t('Used by: {spaces}', { spaces: a.spaces.map(spaceName).join(', ') })) : esc(t('No space uses it yet.'))}</span>
    <span class="spacer"></span><button class="btn btn-quiet" type="button" data-acc="${esc(a.id)}">${esc(t('Edit'))}</button></div>`).join('');
  $('#acc-list').querySelectorAll('[data-acc]').forEach(b => b.onclick = () => accEdit(d.accounts.find(a => a.id === b.dataset.acc)));
}
function accEdit(a) {
  state.accEditing = a || null;
  $('#acc-form').hidden = false; $('#acc-add').hidden = true;
  $('#acc-name').value = a?.name || '';
  $('#acc-kind').value = a?.kind || 'sovereign';
  $('#acc-service').value = a?.service || state.acc.services[0]?.id || '';
  $('#acc-url').value = a?.url || '';
  $('#acc-key').value = $('#acc-token').value = '';
  $('#acc-paid').checked = !!a?.paid;
  $('#acc-admin').value = ''; $('#acc-admin-clear').checked = false; $('#acc-scope').value = a?.billing_scope || '';
  $('#acc-billing').open = !!a?.has_admin_key;
  for (const k of ['fast', 'standard', 'deep']) $('#acc-m-' + k).value = a?.models?.[k] || '';
  $('#acc-delete').hidden = !a; $('#acc-delete').dataset.confirm = ''; $('#acc-delete').textContent = t('Delete');
  $('#acc-state').textContent = '';
  accKind(); $('#acc-name').focus();
}
function accKind() {
  const k = $('#acc-kind').value, a = state.accEditing, svc = (state.acc?.services || []).find(x => x.id === $('#acc-service').value);
  const same = a && a.kind === k && (k !== 'sovereign' || a.service === svc?.id);
  $('#acc-service-row').hidden = k !== 'sovereign';
  $('#acc-token-row').hidden = k !== 'claude-code';
  $('#acc-no-cc').hidden = k !== 'claude-code' || !!state.acc?.claude_code;
  $('#acc-key-row').hidden = k === 'claude-code';
  $('#acc-url-row').hidden = !(k === 'openai' || k === 'anthropic' || (k === 'sovereign' && (svc?.url === '' || $('#acc-url').value)));
  $('#acc-url').placeholder = k === 'anthropic' ? 'https://api.anthropic.com' : k === 'openai' ? 'https://api.openai.com/v1' : 'https://…/v1';
  $('#acc-paid-row').hidden = k !== 'gemini';
  $('#acc-billing').hidden = k !== 'anthropic' && k !== 'openai';
  $('#acc-admin-clear-row').hidden = !(same && a.has_admin_key);
  $('#acc-admin').placeholder = window.t(same && a.has_admin_key ? 'saved (leave empty to keep it)' : k === 'openai' ? 'sk-admin-…' : 'sk-ant-admin…');
  $('#acc-about').textContent = svc ? window.t(svc.about) + (svc.note ? ' ' + window.t(svc.note) : '') : '';
  $('#acc-key').placeholder = window.t(same && a.has_key ? 'saved (leave empty to keep it)' : k === 'openai' ? 'API key (none for a local server)' : 'API key');
  $('#acc-token').placeholder = window.t(same && a.has_token ? 'saved (leave empty to keep it)' : 'Token from claude setup-token');
}
const accBody = () => ({ name: $('#acc-name').value.trim(), kind: $('#acc-kind').value, service: $('#acc-service').value, url: $('#acc-url').value.trim(),
  key: $('#acc-key').value.trim(), token: $('#acc-token').value.trim(), paid: $('#acc-paid').checked,
  admin_key: $('#acc-admin').value.trim(), admin_clear: $('#acc-admin-clear').checked, billing_scope: $('#acc-scope').value.trim(),
  models: { fast: $('#acc-m-fast').value.trim(), standard: $('#acc-m-standard').value.trim(), deep: $('#acc-m-deep').value.trim() } });
const accClose = () => {
  $('#acc-form').hidden = true; $('#acc-add').hidden = false; $('#acc-form-h').hidden = true; state.accEditing = null;
  $('#acc-key').value = $('#acc-token').value = $('#acc-admin').value = '';
  if (state.mb?.tab === 'providers') $('#acc-card').hidden = true; // on the Providers tab the form is the only part shown
};
$('#acc-add').onclick = () => accEdit(null);
$('#acc-cancel').onclick = accClose;
$('#acc-kind').onchange = $('#acc-service').onchange = accKind;
$('#acc-test').onclick = async () => {
  const st = $('#acc-state'); st.className = 'muted small'; st.textContent = window.t('Checking…');
  try {
    const r = await post('api/accounts/test', { ...accBody(), id: state.accEditing?.id || '' });
    st.className = 'ok small';
    st.textContent = r.test ? window.t('It works: {n} models.').replace('{n}', r.test.models) : t('It works. Fast model: {model}.', { model: r.tiers?.fast || '' });
  } catch (e) { st.className = 'bad small'; st.textContent = e.message; }
};
$('#acc-form').onsubmit = async e => {
  e.preventDefault();
  const st = $('#acc-state'), b = $('#acc-save'), id = state.accEditing?.id; b.disabled = true;
  try {
    await post(id ? `api/accounts/${encodeURIComponent(id)}` : 'api/accounts', accBody());
    accClose(); toast(t('Account saved. Choose it in a space\'s settings.')); await loadAccCard();
    await mbRefreshProviders();
  } catch (err) { st.className = 'bad small'; st.textContent = err.message; }
  finally { b.disabled = false; }
};
$('#acc-delete').onclick = async e => {
  const b = e.currentTarget, a = state.accEditing; if (!a) return;
  if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = t('Delete it? Its spaces go back to the main settings'); return; }
  try { await post(`api/accounts/${encodeURIComponent(a.id)}/delete`); accClose(); toast(t('Account deleted.')); await Promise.all([loadAccCard(), loadSpaces()]); await mbRefreshProviders(); }
  catch (err) { $('#acc-state').className = 'bad small'; $('#acc-state').textContent = err.message; }
};
