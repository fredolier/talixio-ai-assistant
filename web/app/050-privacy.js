// What leaves the server, masked personal data, the folder picker.

// ---- confidentiality: what leaves the server ----
// the sprite's icons (icons.js); a privacy badge takes the chat bar's shield-check, the level cards and notes the plain shield
const SHIELD_SVG = icon('shield'), BADGE_SVG = icon('shield-check'), CLOUD_SVG = icon('cloud'), SERVER_SVG = icon('server'), LOCK_SVG = icon('lock');
const LEVELS = {
  internal: { label: 'Internal', text: 'As configured: the services in your settings are used normally.' },
  confidential: { label: 'Confidential', text: 'Only a model under business terms reads the content. Transcription and search by meaning stay on the server, the web needs your approval each time, notifications say nothing, shared links need a password and end within 30 days.' },
  secret: { label: 'Secret', text: 'Nothing leaves the server: no model outside, no web, no shared links. The library and tasks still work.' },
};
const levelOf = sp => (sp && LEVELS[sp.privacy]) ? sp.privacy : 'internal';
const PURPOSE = { model: 'answer', vision: 'reading images', transcription: 'transcription', embeddings: 'search by meaning', search: 'web search', web: 'web page',
  notify: 'notification', connector: 'connector', calendar: 'calendar', chat: 'chat app', music: 'music', other: 'other',
  email: 'e-mail', code: 'code session', shell: 'commands', browser: 'browser', // 1.68.3: the ways out that are not Http
  forecast: 'forecast', decision: 'decision', transfer: 'transfer', // S2: the download of a copy from the old server
  dictionary: 'dictionary download', office: 'document editor' }; // 1.96.0: Collabora reads the document opened
const shortService = n => n.replace(/\s*\(.*\)$/, '');
const kchars = n => n >= 1000 ? (n / 1000).toLocaleString(LOCALE, { maximumFractionDigits: 1 }) + 'k' : String(n);
$('#privacy-badge').onclick = () => { if (state.space) openSpaceEditor(spaceOf(state.space), { privacy: true }); else location.hash = '#privacy'; };

/** Under an answer: where it went (pills), and on tap what exactly left the server. */
function traceLine(tr) {
  const names = [...new Set((tr.out || []).map(o => shortService(o.service)))];
  const docs = (tr.docs || []).length, local = (tr.local || []).length, blocked = (tr.blocked || []).length;
  const n = (k1, kn, v) => esc(t(v === 1 ? k1 : kn, { n: v }));
  let pills = names.length ? `<span class="tp out">${CLOUD_SVG}<span class="no-i18n">${esc(names[0])}${names.length > 1 ? ' +' + (names.length - 1) : ''}${docs ? ' · ' + n('1 document', '{n} documents', docs) : ''}</span></span>`
    : '<span class="tp local">' + SERVER_SVG + '<span>Stayed on the server</span></span>';
  if (local) pills += `<span class="tp local">${SERVER_SVG}<span class="no-i18n">${n('1 local', '{n} local', local)}</span></span>`;
  if (blocked) pills += `<span class="tp blocked">${LOCK_SVG}<span class="no-i18n">${n('1 blocked', '{n} blocked', blocked)}</span></span>`;
  return pills;
}
function traceDetail(tr) {
  const sec = (title, cls, rows) => rows.length ? `<div class="td-sec ${cls}"><b>${title}</b><ul>${rows.join('')}</ul></div>` : '';
  return sec('Sent out', 'out', (tr.out || []).map(o => `<li class="no-i18n">${esc(o.service)} <span class="muted">· ${esc(t(PURPOSE[o.purpose] || o.purpose))} · ${esc(t(o.calls === 1 ? '1 request' : '{n} requests', { n: o.calls }))} · ${kchars(o.bytes)} ${esc(t('bytes'))}</span></li>`))
    + sec('Documents given to the model', 'docs', (tr.docs || []).map(d => `<li class="no-i18n">${esc(d.name)} <span class="muted">· ${kchars(d.chars)} ${esc(t('characters'))}</span></li>`))
    + sec('Stayed on the server', 'local', [...new Set(tr.local || [])].map(l => `<li>${esc(l)}</li>`))
    + sec('Blocked', 'blocked', (tr.blocked || []).map(l => `<li>${esc(l)}</li>`));
}

async function loadPrivacy() {
  loadPii(); // pseudonymisation: its own request, so a slow table never holds the page
  const d = await api('api/privacy');
  const L = { local: ['Local', 'Nothing leaves your server.'], business: ['Business', 'Only services under business terms, which do not train on your data, receive anything.'],
    personal: ['Personal', 'Some services may use your data or read it: fine for personal use, not for clients\' data.'] };
  const idx = ['local', 'business', 'personal'].indexOf(d.level);
  $('#pv-level').innerHTML = `<div class="pv-gauge">${['local', 'business', 'personal'].map((k, i) => `<div class="g ${k}${i === idx ? ' on' : ''}"><i></i><span>${esc(t(L[k][0]))}</span></div>`).join('')}</div>
    <h3 class="pv-title">${d.level === 'local' ? 'Level: Local' : d.level === 'business' ? 'Level: Business' : 'Level: Personal'}</h3><p>${L[d.level][1]}</p>
    ${d.issues ? `<p class="muted small">${esc(t(d.issues === 1 ? '1 point to look at below.' : '{n} points to look at below.', { n: d.issues }))}</p>` : ''}`;
  $('#pv-spaces').innerHTML = d.spaces.map(s => `<div class="pv-space"><i class="space-dot" style="background:${esc(s.color || 'var(--muted-foreground)')}"></i><span class="no-i18n">${esc(s.id ? s.name : t('General'))}</span>
      <span class="privacy-badge ${s.level}">${BADGE_SVG}<span>${LEVELS[s.level].label}</span></span>${s.id ? `<button class="btn small btn-quiet" type="button" data-sp="${s.id}">Change</button>` : ''}</div>`).join('');
  $('#pv-spaces').querySelectorAll('[data-sp]').forEach(b => b.onclick = async () => { await loadSpaces(); openSpaceEditor(spaceOf(+b.dataset.sp), { privacy: true }); });
  const locals = d.flows.filter(f => f.status === 'local').map(f => f.name);
  $('#pv-local').innerHTML = ['Library', 'Memory', 'Tasks', ...locals].map(n => `<span>${esc(n)}</span>`).join('');
  const fixBtn = f => f.fix.map((x, i) => `<button class="btn small ${f.status === 'bad' ? 'btn-primary' : ''}" type="button" data-fix="${i}">${esc(x.label)}</button>`).join('');
  $('#pv-flows').innerHTML = d.flows.filter(f => f.status !== 'local').map((f, n) => `<div class="pv-flow ${f.status}" data-n="${n}"><i class="dot"></i><div>
      <b>${esc(f.name)}</b><p>${esc(f.what)}</p><p class="why">${esc(f.why)}</p>
      <div class="row wrap">${fixBtn(f)}${f.terms ? `<a class="small" href="${esc(f.terms)}" target="_blank" rel="noopener">Terms</a>` : ''}</div></div></div>`).join('')
    || '<p class="muted">Nothing leaves your server.</p>';
  const outside = d.flows.filter(f => f.status !== 'local');
  $('#pv-flows').querySelectorAll('[data-fix]').forEach(b => b.onclick = async () => {
    const f = outside[+b.closest('[data-n]').dataset.n], x = f.fix[+b.dataset.fix];
    if (x.href === '#library/recent') { location.hash = '#library'; setTimeout(() => showLibRecent(), 300); return; }
    if (x.href === '#library/guests') { location.hash = '#library'; setTimeout(() => openGuests(), 300); return; }
    if (x.href === '#library/shares') { location.hash = '#library'; setTimeout(() => openSharesManager(), 300); return; }
    if (x.href) { location.hash = x.href.split('/')[0]; return; }
    try { await post('api/settings', { changes: x.set }); toast('Saved.'); loadPrivacy(); } catch (e) { toast(e.message); }
  });
  // the backup says its real state: failed (with why), late, not run yet (audit Q15)
  const secState = s => s.state === 'failed' ? t('Last backup failed: {e}', { e: s.error || '' }) : s.state === 'late' ? t('No backup for more than two days')
    : s.state === 'never' ? t('Not run yet') : s.ok ? t('Active') : t('Not set up');
  $('#pv-security').innerHTML = d.security.map(s => `<div class="pv-sec ${s.ok ? 'ok' : 'warn'}"><i class="dot"></i><span>${esc(s.label)}</span><span class="muted small${s.state === 'failed' ? ' no-i18n' : ''}">${esc(secState(s))}</span></div>`).join('');
  const j = d.journal, max = Math.max(1, ...j.today.map(r => +r.calls));
  const names = Object.fromEntries(d.spaces.map(s => [s.id, s.id ? s.name : t('General')]));
  const req = v => esc(t(+v === 1 ? '1 request' : '{n} requests', { n: v })), blk = v => esc(t(+v === 1 ? '1 blocked' : '{n} blocked', { n: v }));
  $('#pv-journal').innerHTML = `<h4>Today</h4>` + (j.today.length ? `<div class="pv-bars">${j.today.map(r => `<span class="no-i18n">${esc(shortService(r.name))} <span class="muted small">· ${esc(t(PURPOSE[r.purpose] || r.purpose))}</span></span>
      <i style="--w:${Math.max(4, Math.round(100 * r.calls / max))}%" class="${+r.blocked ? 'blocked' : ''}"></i><span class="no-i18n">${r.calls}${+r.blocked ? ` <span class="muted small">(${blk(r.blocked)})</span>` : ''}</span>`).join('')}</div>` : '<p class="muted small">Nothing went out today.</p>')
    + (j.spaces.length ? `<h4>Last 7 days, per space</h4><ul class="pv-perspace no-i18n">${j.spaces.map(s => `<li>${esc(names[s.space] || '#' + s.space)} <span class="muted small">· ${req(s.calls)}${+s.blocked ? ' · ' + blk(s.blocked) : ''}</span></li>`).join('')}</ul>` : '')
    // 1.71.0: the addresses the Europe lock would refuse in enforce mode (observe notes them), each with a way to allow it
    + ((d.eu_would || []).length ? `<h4>${esc(t('Would be refused by the Europe lock'))}</h4><p class="muted small">${esc(t(d.eu_lock?.mode === 'enforce'
        ? 'Not known to be in Europe: the lock refuses them. Allow an address you know is in Europe.' : 'Not known to be in Europe: they went out (observe mode), refusing them is one setting away. Allow an address you know is in Europe.'))}</p>
      <ul class="pv-eu">${d.eu_would.map(h => `<li><span class="no-i18n">${esc(h.host)}</span> <span class="muted small no-i18n">· ${esc(h.purposes.map(p => t(PURPOSE[p] || p)).join(', '))} · ${req(h.calls)}</span>
        ${d.eu_lock?.locked ? `<span class="muted small">${esc(t('Ask your administrator to allow this address'))}</span>` // the admin set the lock (1.72.0)
          : `<button class="btn small btn-quiet" type="button" data-eu-allow="${esc(h.host)}">${esc(t('Allow this host'))}</button>`}</li>`).join('')}</ul>` : '');
  $('#pv-journal').querySelectorAll('[data-eu-allow]').forEach(b => b.onclick = async () => {
    try { await post('api/privacy/eu-allow', { host: b.dataset.euAllow }); toast(t('Allowed: {host}', { host: b.dataset.euAllow })); loadPrivacy(); } catch (e) { toast(e.message); }
  });
  if (location.hash === '#privacy/masked') $('#pv-pii')?.scrollIntoView({ block: 'start' }); // the masked values, from Settings or the account menu (1.67.2)
  asstLoaded('privacy', { level: L[d.level][0], spaces: d.spaces.length, issues: d.issues || 0, security: d.security.filter(s => !s.ok).length,
    today: j.today.reduce((a, r) => a + +r.calls, 0) });
}

// ---- pseudonymisation (1.65.0): masked personal data, docs/design/pseudonymisation.md ----
const PII_TYPES = { PERSON: 'Person', ORG: 'Company', EMAIL: 'Email', PHONE: 'Phone', IBAN: 'IBAN', CARD: 'Card number', NIR: 'Social security number', SIRET: 'SIREN / SIRET', ADDRESS: 'Address', PROJECT: 'Project', OTHER: 'Other value' };
const PII_POLICIES = [['default', 'Default'], ['send', 'Always send'], ['mask', 'Always mask'], ['ignore', 'Not personal data']];
const piiTypeSelect = (sel = 'PERSON', id = '') => `<select${id ? ` id="${id}"` : ''} class="pii-type" aria-label="Type">${Object.entries(PII_TYPES).map(([k, l]) => `<option value="${k}"${k === sel ? ' selected' : ''}>${esc(t(l))}</option>`).join('')}</select>`;
const piiPolicySelect = (id, p) => `<select class="pii-policy small ${p === 'send' || p === 'ignore' ? 's' : 'm'}" data-entity="${id}" aria-label="For the models">${PII_POLICIES.map(([k, l]) => `<option value="${k}"${k === p ? ' selected' : ''}>${esc(t(l))}</option>`).join('')}</select>`;
const piiProgress = p => !p ? '' : p.doing && !p.left && p.rows_left ? (p.doing === 'masking' ? t('Masking the conversation and the activity log: {n} left', { n: p.rows_left })
    : t('Restoring the conversation and the activity log: {n} left', { n: p.rows_left }))
  : p.doing === 'masking' ? t('Masking: {done} / {total} documents', { done: p.total - p.left, total: p.total })
  : p.doing === 'restoring' ? t('Restoring the real values: {done} / {total} documents', { done: p.total - p.left, total: p.total })
  : p.on ? t('Every document is masked ({total}).', { total: p.total }) : t('Off: documents hold their real values.');
const piiPolicies = root => root.querySelectorAll('.pii-policy').forEach(s => s.onchange = async () => {
  try { await post(`api/pii/${s.dataset.entity}/policy`, { policy: s.value }); s.className = `pii-policy ${s.value === 'send' || s.value === 'ignore' ? 's' : 'm'}`; toast('Saved.'); }
  catch (e) { toast(e.message); }
});
let piiTimer = null;
async function loadPii() {
  const box = $('#pv-pii'); if (!box) return;
  const q = $('#pii-q')?.value || '', type = $('#pii-filter')?.value || '';
  const st = loadPii.st ||= { letter: '', sort: 'recent', page: 0 }, per = 50; // 1.67.3: a page at a time, by letter
  let d;
  try { d = await api(`api/pii?q=${encodeURIComponent(q)}&type=${encodeURIComponent(type)}&letter=${encodeURIComponent(st.letter)}&sort=${st.sort}&limit=${per}&offset=${st.page * per}`); } catch (e) { box.innerHTML = `<p class="muted">${esc(e.message)}</p>`; return; }
  const p = d.progress, c = d.counts || {};
  const n = k => k.reduce((s, x) => s + (c[x] || 0), 0);
  if (!box.dataset.built) {
    box.dataset.built = '1';
    box.innerHTML = `<div class="row pii-switch"><div class="spacer"><b>Mask personal data</b>
        <p class="muted small">Names, e-mails, phones, IBANs, identification numbers… are replaced by markers (PERSON_12) in what Talixio stores and in everything sent to a model. You always see the real values; a model on this server reads them as they are. Turning it off puts the real values back everywhere.</p></div>
        <label class="pii-toggle"><input type="checkbox" id="pii-on"> <span>On</span></label></div>
      <div class="row pii-progress"><div class="pii-bar"><i id="pii-bar"></i></div><span id="pii-state" class="muted small"></span></div>
      <div id="pii-stats" class="pii-stats"></div>
      <div class="row wrap pii-tools"><input id="pii-q" type="search" placeholder="Search a value" aria-label="Search a value">
        <select id="pii-filter" aria-label="Type"><option value="">All types</option>${Object.entries(PII_TYPES).map(([k, l]) => `<option value="${k}">${esc(t(l))}</option>`).join('')}</select>
        <select id="pii-sort" aria-label="Order"><option value="recent">Most recent first</option><option value="alpha">A to Z</option></select>
        <button id="pii-add-open" class="btn small" type="button">+ Add</button></div>
      <div id="pii-letters" class="pii-letters" role="group" aria-label="First letter"></div>
      <form id="pii-add" class="row wrap pii-add" hidden><input id="pii-add-text" required placeholder="A name, a project, a word to mask everywhere" aria-label="Value to mask">${piiTypeSelect('PERSON', 'pii-add-type')}<button class="btn small btn-primary" type="submit">Mask</button></form>
      <p class="muted small">A value that is not personal (a common word, a product): choose “Not personal data” in the last column. It is put back everywhere and no longer masked.</p>
      <div id="pii-merge-bar" class="row wrap pii-merge-bar" hidden><span id="pii-merge-text" class="small"></span><button id="pii-merge-cancel" class="btn small btn-quiet" type="button">Cancel</button></div>
      <div class="table-wrap"><table id="pii-table" class="pii-table"><thead><tr><th>Real value</th><th>Type</th><th>Marker</th><th>Other forms</th><th>Docs</th><th>Source</th><th>For the models</th><th>Merge</th></tr></thead><tbody></tbody></table></div>
      <div id="pii-pager" class="row pii-pager" hidden><button id="pii-prev" class="btn small" type="button" aria-label="Previous page">‹</button>
        <span id="pii-page" class="muted small"></span><button id="pii-next" class="btn small" type="button" aria-label="Next page">›</button></div>
      <p id="pii-empty" class="muted small" hidden>No masked value yet: they appear as documents are read.</p>
      <details class="pii-never"><summary>Never mask</summary><p class="muted small">One per line: words that look like names but are not (products, places). Built-in: Claude Code, Talixio, Mistral…</p>
        <textarea id="pii-never" rows="4" class="no-i18n"></textarea><div class="row"><button id="pii-never-save" class="btn small" type="button">Save</button></div></details>
      <div class="row"><button id="pii-forget" class="btn small btn-quiet" type="button" hidden>Forget the masked values</button></div>`;
    $('#pii-on').onchange = async e => {
      try { await post('api/pii/switch', { on: e.target.checked }); toast(e.target.checked ? 'Masking personal data: documents are masked in the background.' : 'Masking off: the real values are put back in the background.'); loadPii(); }
      catch (err) { e.target.checked = !e.target.checked; toast(err.message); }
    };
    $('#pii-q').oninput = () => { clearTimeout(piiTimer); piiTimer = setTimeout(() => { st.page = 0; loadPii(); }, 250); };
    $('#pii-filter').onchange = () => { st.page = 0; loadPii(); };
    $('#pii-sort').onchange = e => { st.sort = e.target.value; st.page = 0; loadPii(); };
    $('#pii-letters').onclick = e => { const b = e.target.closest('[data-l]'); if (!b || b.disabled) return; st.letter = b.dataset.l; st.page = 0; loadPii(); };
    $('#pii-prev').onclick = () => { st.page = Math.max(0, st.page - 1); loadPii(); };
    $('#pii-next').onclick = () => { st.page++; loadPii(); };
    $('#pii-add-open').onclick = () => { $('#pii-add').hidden = !$('#pii-add').hidden; if (!$('#pii-add').hidden) $('#pii-add-text').focus(); };
    $('#pii-add').onsubmit = async e => {
      e.preventDefault();
      try { await post('api/pii/add', { text: $('#pii-add-text').value, type: $('#pii-add-type').value }); $('#pii-add-text').value = ''; toast('Masked everywhere: the documents that hold it are redone in the background.'); loadPii(); }
      catch (err) { toast(err.message); }
    };
    $('#pii-never-save').onclick = async () => {
      try { await post('api/pii/never', { words: $('#pii-never').value.split('\n') }); toast('Saved.'); loadPii(); } catch (e) { toast(e.message); }
    };
    $('#pii-merge-cancel').onclick = () => { st.merge = null; loadPii(); };
    // phase 2: two values that are one (two markers for the same person): the first one chosen is merged into the second
    $('#pii-table').addEventListener('click', async e => {
      const b = e.target.closest('[data-merge]'); if (!b) return;
      const r = { id: +b.dataset.merge, label: b.dataset.label };
      if (!st.merge) { st.merge = r; loadPii(); return; }
      if (st.merge.id === r.id) { st.merge = null; loadPii(); return; }
      if (!confirm(t('Merge “{a}” into “{b}”? They become one value with one marker; the texts that hold them are rewritten.', { a: st.merge.label, b: r.label }))) return;
      try { await post(`api/pii/${st.merge.id}/merge`, { into: r.id }); st.merge = null; toast('Merged.'); loadPii(); } catch (err) { toast(err.message); }
    });
    $('#pii-forget').onclick = async () => {
      if (!confirm(t('Forget every masked value and the choices made for them? Turning masking on again starts from nothing.'))) return;
      try { await post('api/pii/forget', {}); toast('Forgotten.'); loadPii(); } catch (e) { toast(e.message); }
    };
  }
  $('#pii-on').checked = p.on; $('#pii-on').disabled = p.forced;
  $('#pii-bar').style.width = (p.total ? Math.round(100 * (p.total - p.left) / p.total) : 100) + '%';
  $('#pii-state').textContent = piiProgress(p) + (p.forced ? ' ' + t('(set in the server configuration)') : '');
  $('#pii-stats').innerHTML = [[d.total, 'values'], [n(['PERSON']), 'persons'], [n(['ORG']), 'companies'], [n(['EMAIL', 'PHONE']), 'e-mails, phones'],
    [n(['IBAN', 'CARD', 'NIR', 'SIRET', 'ADDRESS', 'PROJECT', 'OTHER']), 'IBAN, SIRET, addresses…'], [d.sent, 'always sent']].map(([v, l]) => `<div><b class="no-i18n">${v}</b><span class="muted small">${esc(t(l))}</span></div>`).join('');
  const src = { rule: 'rule', manual: 'by hand', document: 'this document only', contacts: 'contacts', dictionary: 'first-name list', model: 'local model' };
  const mg = st.merge;
  $('#pii-merge-bar').hidden = !mg;
  if (mg) $('#pii-merge-text').textContent = t('Merging “{a}”: choose the value it is the same as.', { a: mg.label });
  const mergeBtn = r => `<button class="btn small btn-quiet" type="button" data-merge="${r.id}" data-label="${esc(r.label)}">${esc(t(!mg ? 'Merge…' : mg.id === r.id ? 'Cancel' : 'Same as this one'))}</button>`;
  $('#pii-table tbody').innerHTML = d.items.map(r => `<tr><td><b class="no-i18n">${esc(r.label)}</b></td><td><span class="pill pii-t">${esc(t(PII_TYPES[r.type] || r.type))}</span></td>
      <td><code class="no-i18n">${esc(r.placeholder)}</code></td><td class="small no-i18n">${esc(r.forms.slice(0, 4).join(' · ')) || '—'}${r.forms.length > 4 ? ` <span class="muted">+${r.forms.length - 4}</span>` : ''}</td><td class="no-i18n">${r.docs}</td>
      <td class="small">${esc(t(src[r.source] || r.source))}</td><td>${piiPolicySelect(r.id, r.policy)}</td><td>${mergeBtn(r)}</td></tr>`).join('');
  $('#pii-empty').hidden = d.items.length > 0;
  const L = d.letters || {}, pages = Math.max(1, Math.ceil((d.matched || 0) / per));
  if (st.page >= pages && st.page > 0) { st.page = pages - 1; return loadPii(); } // a value unmasked on the last page
  $('#pii-letters').innerHTML = [['', t('All')], ...'ABCDEFGHIJKLMNOPQRSTUVWXYZ#'.split('').map(l => [l, l])]
    .map(([l, label]) => `<button type="button" data-l="${l}" class="${st.letter === l ? 'on' : ''}"${l && !L[l] ? ' disabled' : ''} title="${l ? esc(String(L[l] || 0)) : ''}">${esc(label)}</button>`).join('');
  $('#pii-letters').classList.add('no-i18n');
  $('#pii-pager').hidden = pages <= 1;
  $('#pii-page').textContent = t('Page {p} of {n} · {m} values', { p: st.page + 1, n: pages, m: d.matched });
  $('#pii-prev').disabled = st.page === 0; $('#pii-next').disabled = st.page >= pages - 1;
  piiPolicies($('#pii-table'));
  if (document.activeElement !== $('#pii-never')) $('#pii-never').value = (d.never || []).join('\n');
  $('#pii-forget').hidden = p.on || p.left + (p.rows_left || 0) > 0 || !d.total;
  if (p.left + (p.rows_left || 0) > 0 && !$('#view-privacy').hidden) { clearTimeout(loadPii.poll); loadPii.poll = setTimeout(loadPii, 15000); }
}

/** 1.67.0: the masked values of a chat message marked in its rendered text (not in code, links' addresses stay as they are). */
function piiMarkNodes(root, marks) {
  if (!root || !marks?.length) return;
  const w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, { acceptNode: n => n.parentElement.closest('code, pre, mark, button, .rate') ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT });
  const nodes = []; for (let n; (n = w.nextNode());) nodes.push(n);
  for (const n of nodes) {
    const html = piiMarked(n.data, marks);
    if (!html.includes('<mark')) continue;
    const tpl = document.createElement('template'); tpl.innerHTML = html;
    tpl.content.querySelectorAll('mark').forEach(x => x.classList.add('no-i18n'));
    n.replaceWith(tpl.content);
  }
}

/** A text with its masked values marked (the viewer's "Text only", the model view). */
function piiMarked(text, marks) {
  if (!marks?.length) return esc(text);
  const by = new Map(marks.map(m => [m.form, m]));
  const forms = [...by.keys()].sort((a, b) => b.length - a.length).map(f => f.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
  const re = new RegExp(`(?<![\\p{L}\\d_-])(?:${forms.join('|')})(?![\\p{L}\\d_-])`, 'gu');
  let out = '', at = 0;
  for (const m of text.matchAll(re)) {
    const k = by.get(m[0]);
    out += esc(text.slice(at, m.index)) + `<mark class="pii${k.sent ? ' sent' : ''}" title="${esc(t(PII_TYPES[k.type] || 'Other value') + ' · ' + k.placeholder + ' · ' + t(k.sent ? 'sent to the model as is' : 'masked for the model'))}">${esc(m[0])}</mark>`;
    at = m.index + m[0].length;
  }
  return out + esc(text.slice(at));
}

/** The viewer's "Masked data" panel: the document's values, their choice, the model's view, and "Mask the selection". */
function piiPanel(f, d) {
  const old = $('#viewer-pii'); if (old) old.remove();
  const p = d.pii; if (!p || (!p.on && !p.marks.length)) return;
  const body = $('#viewer-body');
  body.querySelectorAll('pre.extracted').forEach(pre => { pre.innerHTML = piiMarked(pre.textContent.replace(/\n…$/, ''), p.marks) + (d.truncated ? '\n…' : ''); });
  const ro = isReadonly(f.folder);
  body.insertAdjacentHTML('beforeend', `<details id="viewer-pii" class="pii-panel"${p.marks.length ? '' : ''}><summary>${esc(t(p.marks.length === 1 ? 'Masked data (1)' : 'Masked data ({n})', { n: p.marks.length }))}</summary>
    <p class="muted small legend"><span><i class="sw"></i>masked for the model</span><span><i class="sw sent"></i>detected, sent as is</span></p>
    ${p.marks.length ? `<ul class="pii-list">${p.marks.map(m => `<li><mark class="pii${m.sent ? ' sent' : ''} no-i18n">${esc(m.form)}</mark> <span class="pill pii-t">${esc(t(PII_TYPES[m.type] || m.type))}</span> <code class="no-i18n">${esc(m.placeholder)}</code><span class="spacer"></span>${piiPolicySelect(m.entity, m.policy)}</li>`).join('')}</ul>` : '<p class="muted small">Nothing masked in this document.</p>'}
    <div class="row wrap">${p.on && !ro ? '<button id="pii-sel" class="btn small" type="button" title="Select a word in the document first">Mask the selection</button>' : ''}<button id="pii-model" class="btn small btn-quiet" type="button">As the model sees it</button></div>
    <form id="pii-sel-form" class="pii-sel-form" hidden><b id="pii-sel-text" class="no-i18n"></b>
      <div class="row wrap small">Type: ${piiTypeSelect('PERSON', 'pii-sel-type')}</div>
      <div class="small"><label><input type="radio" name="pii-scope" value="all" checked> Everywhere: every document that holds it</label><br><label><input type="radio" name="pii-scope" value="doc"> Only in this document</label></div>
      <div class="row"><button class="btn small btn-primary" type="submit">Mask</button><button id="pii-sel-cancel" class="btn small btn-quiet" type="button">Cancel</button></div></form>
    <pre id="pii-model-text" class="pii-model" hidden></pre></details>`);
  piiPolicies($('#viewer-pii'));
  let picked = '';
  const selection = () => {
    const ed = $('#viewer-editor');
    if (ed && document.activeElement === ed && ed.selectionEnd > ed.selectionStart) return ed.value.slice(ed.selectionStart, ed.selectionEnd);
    const fr = $('#viewer-frame');
    const own = String(window.getSelection() || '');
    if (own.trim()) return own;
    if (fr && !fr.hidden && frameSelection.trim()) return frameSelection; // selected in the rendered view (still shown selected there)
    return '';
  };
  document.onselectionchange = () => { const s = selection().trim(); if (s && $('#viewer-pii')) picked = s; };
  $('#pii-sel')?.addEventListener('mousedown', () => { const s = selection().trim(); if (s) picked = s; });
  $('#pii-sel')?.addEventListener('click', () => {
    const s = picked.trim();
    if (!s) { toast('Select a word in the document first.'); return; }
    if (s.length > 200 || /\n/.test(s)) { toast('Select text on one line.'); return; }
    $('#pii-sel-text').textContent = t('Mask “{s}”', { s }); $('#pii-sel-form').dataset.text = s; $('#pii-sel-form').hidden = false;
  });
  $('#pii-sel-cancel')?.addEventListener('click', () => { $('#pii-sel-form').hidden = true; });
  $('#pii-sel-form')?.addEventListener('submit', async e => {
    e.preventDefault();
    const scope = $('#pii-sel-form').querySelector('input[name="pii-scope"]:checked').value;
    try {
      const r = await post('api/pii/add', { text: $('#pii-sel-form').dataset.text, type: $('#pii-sel-type').value, file: scope === 'doc' ? f.id : 0 });
      toast(t('Masked: the model will see {p}.', { p: r.item.placeholder }));
      const nd = await api(`api/files/${f.id}/text`);
      if (lib.file?.id !== f.id) return;
      piiPanel(f, nd); $('#viewer-pii').open = true;
      const fr = $('#viewer-frame'); if (fr) fillPreview(fr, f.id);
    } catch (err) { toast(err.message); }
  });
  $('#pii-model').onclick = async () => {
    const pre = $('#pii-model-text');
    if (!pre.hidden) { pre.hidden = true; return; }
    try { const r = await api(`api/pii/model/${f.id}`); pre.innerHTML = esc(r.text).replace(/‹([A-Z]+_\d+[a-z]{0,3})›/g, '<b>&lt;$1&gt;</b>'); pre.hidden = false; }
    catch (e) { toast(e.message); }
  };
}

/**
 * A folder chooser under a text input: the whole library tree, indented, shown on focus and filtered as you
 * type (arrows + Enter, or click). Typing a path that does not exist yet still works: it is created on save.
 */
function folderPicker(input, on = true) {
  input.removeAttribute('list');
  if (!input._fp) {
    const wrap = document.createElement('span'); wrap.className = 'fp-wrap';
    input.replaceWith(wrap); wrap.append(input);
    const box = document.createElement('div'); box.className = 'folder-pick'; box.hidden = true; box.setAttribute('role', 'listbox'); wrap.append(box);
    const fp = input._fp = { on: true, tree: [], start: '', active: -1, box };
    const items = () => [...box.querySelectorAll('button')];
    const choose = path => { input.value = path; box.hidden = true; input.focus(); input.dispatchEvent(new Event('change')); };
    fp.render = () => {
      if (!fp.on) { box.hidden = true; return; }
      const tree = fp.tree || []; // not read yet: "Loading folders…"
      const v = input.value.trim(), lv = v.toLowerCase();
      const list = !v || v === fp.start ? tree : tree.filter(f => f.path.toLowerCase().includes(lv.replace(/\/+$/, '')));
      const fresh = v.startsWith('/') && v !== '/' && !tree.some(f => f.path.toLowerCase() === lv.replace(/\/+$/, ''));
      box.innerHTML = (tree.length ? '' : `<div class="muted small fp-note">${esc(t('Loading folders…'))}</div>`)
        + list.map(f => `<button type="button" role="option" data-p="${esc(f.path)}" class="${f.path === fp.start ? 'cur' : ''}" style="padding-left:${10 + 14 * (f.depth - 1)}px"${f.readonly ? ' disabled' : ''}>`
          + `<span class="no-i18n">📁 ${esc(f.name)}</span>${f.total ? `<span class="muted small">${f.total}</span>` : ''}</button>`).join('')
        + (fresh ? `<div class="muted small fp-note">${esc(t('New folder, created on save: {path}', { path: v }))}</div>` : '')
        + (tree.length && !list.length && !fresh ? `<div class="muted small fp-note">${esc(t('No folder matches'))}</div>` : '');
      fp.active = -1; box.hidden = false;
      box.querySelector('.cur')?.scrollIntoView({ block: 'nearest' });
    };
    box.addEventListener('mousedown', e => e.preventDefault()); // keep the focus in the input
    box.addEventListener('click', e => { const b = e.target.closest('button[data-p]'); if (b) choose(b.dataset.p); });
    input.addEventListener('focus', () => { // the folders are read when the field is used, not when the page loads (before sign-in: audit U14)
      if (!fp.tree) api('api/library/tree').then(({ tree }) => { fp.tree = tree; if (document.activeElement === input) fp.render(); }).catch(() => {});
      fp.render();
    });
    input.addEventListener('input', () => fp.render());
    input.addEventListener('blur', () => setTimeout(() => { box.hidden = true; }, 150));
    input.addEventListener('keydown', e => {
      if (box.hidden) return;
      const bs = items().filter(b => !b.disabled);
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault(); if (!bs.length) return;
        fp.active = (fp.active + (e.key === 'ArrowDown' ? 1 : bs.length - 1 + (fp.active < 0 ? 1 : 0))) % bs.length;
        bs.forEach((b, i) => b.classList.toggle('active', i === fp.active)); bs[fp.active].scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'Enter' && fp.active >= 0) { e.preventDefault(); choose(bs[fp.active].dataset.p); }
      else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); box.hidden = true; }
    });
  }
  const fp = input._fp;
  fp.on = on; fp.start = input.value.trim();
  if (!on) { fp.box.hidden = true; return; }
  fp.tree = null; // read again at the next focus
}

async function loadFolderList() {
  try { const { tree } = await api('api/library/tree'); $('#folder-list').innerHTML = tree.map(t => `<option value="${esc(t.path)}">`).join(''); } catch {}
}
