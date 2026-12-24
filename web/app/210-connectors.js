// Connectors (MCP), their store, the sandbox and its scripts.

// ---- connectors (MCP) and the sandbox ----
function showConnectors(d) {
  if (document.activeElement !== $('#mcp-raw')) $('#mcp-raw').value = d.raw;
  const ok = d.servers.filter(x => !x.error).length;
  state.setAcc = { ...state.setAcc, mcp: ok }; setAccounts();
  $('#mcp-badge').textContent = d.servers.length ? `· ${ok}/${d.servers.length} connected` : '· none';
  state.mcpData = d;
  storeConnectors();
  $('#mcp-servers').innerHTML = d.servers.map(mcpCard).join('');
  $('#mcp-servers').querySelectorAll('details.mcp-server').forEach(el => {
    el.ontoggle = () => { const n = el.dataset.srv; el.open ? state.mcpOpen.add(n) : state.mcpOpen.delete(n); if (el.open && !el.querySelector('.mcp-body')) { el.insertAdjacentHTML('beforeend', mcpBody(d.servers.find(x => x.name === n))); mcpWire(el); } };
    if (el.open) mcpWire(el);
  });
  $('#mcp-servers').querySelectorAll('[data-signin]').forEach(b => b.onclick = async ev => {
    ev.preventDefault(); b.disabled = true; $('#mcp-state').textContent = 'Opening the sign-in page…';
    try { location.href = (await post('api/mcp/oauth/start', { server: b.dataset.signin })).url; } catch (e) { $('#mcp-state').textContent = e.message; b.disabled = false; }
  });
  $('#mcp-servers').querySelectorAll('[data-signout]').forEach(b => b.onclick = ev => { ev.preventDefault(); mcpAction('api/mcp/oauth/forget', { server: b.dataset.signout }); });
  $('#shell-state').textContent = d.shell.blocked ? t(d.shell.blocked) : !d.shell.installed ? 'not installed (install.sh --with-shell).' : d.shell.mode === 'off' ? 'installed, off (Settings → Security → Sandboxed shell).' : d.shell.mode === 'ask' ? 'on, asks before each command.' : 'on, runs without asking.';
}
// A connector: folded to one line (what it is, how many tools, how many run without asking); open, its tools in a table by what they seem to do.
state.mcpOpen = new Set(); state.mcpQ = {};
const MCP_KINDS = [['reads', 'Seem to only read'], ['unknown', 'Not sure what they do'], ['changes', 'Can change or send things']];
function mcpStat(x) {
  const free = x.trust === 'all' ? x.tools.length : x.tools.filter(tl => tl.read_only).length;
  return `<span class="muted small" data-stat>${x.error ? '' : esc(t('{n} tool(s)', { n: x.tools.length })) + (x.tools.length ? ' · ' + esc(t('{n} run without asking', { n: free })) : '')}${x.at ? ' · ' + esc(t('checked')) + ' ' + fmtTime(x.at) : ''}</span>`;
}
function mcpCard(x) {
  const head = `<div class="row"><b>${esc(x.name)}</b><span class="chip">${esc(t(x.kind))}</span>${x.sandbox ? `<span class="chip">${esc(t('sandboxed'))}</span>` : ''}${x.trust === 'all' ? `<span class="chip">${esc(t('trusted: no approval'))}</span>` : ''}
      ${mcpStat(x)}
      ${x.auth === 'signed_in' ? `<span class="spacer"></span><span class="muted small">${esc(t('signed in'))} ${esc(x.signed_in_at || '')}</span><button type="button" class="btn small btn-quiet" data-signout="${esc(x.name)}">${esc(t('Sign out'))}</button>`
        : x.auth === 'needed' ? `<span class="spacer"></span><button type="button" class="btn small btn-primary" data-signin="${esc(x.name)}">${esc(t('Sign in'))}</button>` : ''}</div>
    ${x.about ? `<p class="small mcp-about">${esc(x.about)}</p>` : ''}`;
  const foot = x.sandbox === false && x.kind === 'local' ? `<p class="muted small">${esc(t('Runs without the sandbox: it can read everything this server can.'))}</p>` : '';
  if (!x.tools.length) return `<div class="mcp-server ${x.error && x.auth !== 'needed' ? 'bad' : ''}">${head}
    ${x.auth === 'needed' ? `<p class="small">${t('This service asks you to sign in with your account: press <b>Sign in</b>, accept, and you come back here.')}</p>` : x.error ? `<p class="error small">${esc(x.error)}</p>` : ''}${foot}</div>`;
  const open = state.mcpOpen.has(x.name);
  return `<details class="mcp-server" data-srv="${esc(x.name)}" ${open ? 'open' : ''}><summary>${head}</summary>${foot}${open ? mcpBody(x) : ''}</details>`;
}
function mcpBody(x) {
  const all = x.trust === 'all', q = state.mcpQ[x.name] || '';
  const groups = MCP_KINDS.map(([k, label]) => {
    const tl = x.tools.filter(tl => tl.kind === k);
    if (!tl.length) return '';
    return `<tbody data-kind="${k}"><tr class="mcp-group"><th colspan="3"><label><input type="checkbox" data-group="${k}" ${all ? 'checked disabled' : ''}> ${esc(t(label))} <span class="muted" data-count></span></label></th></tr>
      ${tl.map(tl => `<tr data-q="${esc((tl.tool + ' ' + tl.title + ' ' + tl.description).toLowerCase())}">
        <td><input type="checkbox" data-tool="${esc(tl.tool)}" ${all || tl.read_only ? 'checked' : ''} ${all ? 'disabled' : ''} aria-label="${esc(t('Runs without asking'))}"></td>
        <td><b>${esc(tl.title)}</b>${tl.title !== tl.tool ? `<div class="muted small mono">${esc(tl.tool)}</div>` : ''}${tl.says_read_only ? `<div class="muted small">${esc(t('the connector says it only reads'))}</div>` : ''}</td>
        <td class="small">${tl.description ? esc(tl.description) : `<span class="muted">${esc(t('No description from the connector.'))}</span>`}</td></tr>`).join('')}</tbody>`;
  }).join('');
  return `<div class="mcp-body">
    <p class="muted small">${esc(all ? t('This connector is trusted: all its tools run without asking. Remove "trust": "all" in the configuration below to choose tool by tool.')
      : t('Ticked: runs without asking you, also in background tasks. Unticked: asks for your approval each time. Tick only tools that read; the groups are a guess from the connector, check the description.'))}</p>
    ${x.tools.length > 8 ? `<input type="search" class="mcp-q" placeholder="${esc(t('Filter the tools'))}" value="${esc(q)}">` : ''}
    <div class="mcp-table"><table><colgroup><col class="c1"><col class="c2"><col></colgroup><thead><tr><th>${esc(t('No approval'))}</th><th>${esc(t('Tool'))}</th><th>${esc(t('What it does'))}</th></tr></thead>${groups}</table></div></div>`;
}
function mcpWire(el) {
  const name = el.dataset.srv, x = state.mcpData.servers.find(s => s.name === name);
  const shown = tr => !tr.hidden;
  const counts = () => el.querySelectorAll('tbody[data-kind]').forEach(tb => {
    const boxes = [...tb.querySelectorAll('[data-tool]')].filter(b => shown(b.closest('tr'))), on = boxes.filter(b => b.checked).length, g = tb.querySelector('[data-group]');
    tb.querySelector('[data-count]').textContent = `(${t('{n} of {m} without asking', { n: on, m: boxes.length })})`;
    tb.querySelector('.mcp-group').hidden = !boxes.length;
    if (!g.disabled) { g.checked = boxes.length > 0 && on === boxes.length; g.indeterminate = on > 0 && on < boxes.length; }
  });
  const filter = () => { const q = (state.mcpQ[name] || '').toLowerCase().trim(); el.querySelectorAll('tr[data-q]').forEach(tr => tr.hidden = !!q && !tr.dataset.q.includes(q)); counts(); };
  const save = async (tools, on) => {
    try { const d = await post('api/mcp/read-only', { server: name, tools, on }); state.mcpData = d; Object.assign(x, d.servers.find(s => s.name === name) || {}); el.querySelector('[data-stat]').outerHTML = mcpStat(x); }
    catch (e) { toast(e.message); loadConnectors(); }
  };
  el.oninput = el.onchange = e => e.stopPropagation(); // these switches save at once: not part of the Settings form
  const q = el.querySelector('.mcp-q');
  if (q) q.oninput = () => { state.mcpQ[name] = q.value; filter(); };
  el.querySelectorAll('[data-tool]').forEach(b => b.onchange = () => { counts(); save([b.dataset.tool], b.checked); });
  el.querySelectorAll('[data-group]').forEach(g => g.onchange = () => {
    const boxes = [...g.closest('tbody').querySelectorAll('[data-tool]')].filter(b => shown(b.closest('tr')));
    boxes.forEach(b => b.checked = g.checked); counts(); save(boxes.map(b => b.dataset.tool), g.checked);
  });
  filter();
}
async function loadConnectors() { try { showConnectors(await api('api/mcp')); } catch {} loadSiteApis(); }
// Connectors learned from a site's API (1.37.0): what each calls, how it signs in, its key, Remove.
async function loadSiteApis(d) {
  try { d = d || await api('api/site-apis'); } catch { return; }
  $('#sapi').hidden = !d.apis.length;
  const auth = x => x.auth === 'cookies' ? t('Your login in the assistant\'s browser') : x.auth === 'none' ? t('No sign-in') : x.has_key ? t('Key saved') : t('Needs its key');
  $('#sapi-list').innerHTML = d.apis.map(x => `<details class="mcp-server sapi-item ${['header', 'query'].includes(x.auth) && !x.has_key ? 'bad' : ''}" data-sapi="${esc(x.name)}"><summary><div class="row">
      <b class="no-i18n">${esc(x.title)}</b><span class="chip no-i18n">${esc(x.host)}</span><span class="chip">${esc(auth(x))}</span>
      <span class="muted small">${esc(t('{n} tool(s)', { n: x.endpoints.length }))} · ${esc(t('{n} run without asking', { n: x.endpoints.filter(e => e.reads).length }))}</span></div></summary>
    <div class="mcp-body"><ul class="sapi-eps">${x.endpoints.map(e => `<li><code class="no-i18n">${esc(e.method)} ${esc(e.path)}</code> <span class="small no-i18n">${esc(e.description)}</span>${e.reads ? '' : ` <span class="chip">${esc(t('asks first'))}</span>`}</li>`).join('')}</ul>
    ${['header', 'query'].includes(x.auth) ? `<div class="row wrap"><label for="sapi-key-${esc(x.name)}">${esc(t('API key'))}</label><input id="sapi-key-${esc(x.name)}" type="password" autocomplete="new-password" data-sapikey placeholder="${esc(x.has_key ? t('unchanged') : '')}">
      <button type="button" class="btn small btn-primary" data-sapisave>${esc(t('Save the key'))}</button></div>${x.help ? `<p class="muted small no-i18n">${esc(x.help)}</p>` : ''}` : ''}
    ${x.auth === 'cookies' ? `<p class="muted small">${esc(t('It uses your login to this site in the assistant\'s browser. When it expires, the assistant tells you and asks you to log in again.'))}</p>` : ''}
    <div class="row"><span class="spacer"></span><button type="button" class="btn small danger" data-sapidel>${esc(t('Remove'))}</button></div></div></details>`).join('');
  $('#sapi-list').querySelectorAll('[data-sapi]').forEach(el => {
    const name = el.dataset.sapi;
    el.oninput = el.onchange = e => e.stopPropagation(); // saved by its own button: not part of the Settings form
    const save = el.querySelector('[data-sapisave]');
    if (save) save.onclick = async () => { try { await loadSiteApis(await post('api/site-apis/key', { name, key: el.querySelector('[data-sapikey]').value })); toast(t('Key saved.')); } catch (e) { toast(e.message); } };
    el.querySelector('[data-sapidel]').onclick = async () => {
      if (!confirm(t('Remove this connector? Its tools go with it.'))) return;
      try { await loadSiteApis(await post('api/site-apis/remove', { name })); } catch (e) { toast(e.message); }
    };
  });
}
const mcpAction = async (path, body) => {
  $('#mcp-state').textContent = 'Connecting… (local servers can take a minute the first time)';
  try { showConnectors(await post(path, body)); $('#mcp-state').textContent = 'Done. New tools are available from the next message.'; }
  catch (e) { $('#mcp-state').textContent = e.message; }
};
$('#mcp-save').onclick = () => mcpAction('api/mcp', { raw: $('#mcp-raw').value });

/** A connector from a .zip in the library: pick it, fill in what it reads (address, account…), install. */
async function connectorDialog(fileId) {
  const preset = window.connName || ''; window.connName = '';
  const d = $('#conn-dialog'), state = $('#conn-state');
  state.textContent = ''; $('#conn-go').disabled = false;
  const fill = async () => {
    const { packages } = await api('api/connectors/packages');
    $('#conn-file').innerHTML = packages.length ? packages.map(p => `<option value="${p.id}">${esc(joinPath(p.folder, p.name))}</option>`).join('')
      : `<option value="">${esc(t('None yet: give a GitHub address above, or put a .zip in /Connecteurs.'))}</option>`;
    return packages.length;
  };
  const any = await fill();
  if (fileId) $('#conn-file').value = String(fileId);
  let info = null;
  const inspect = async () => {
    if (!$('#conn-file').value) { $('#conn-info').textContent = ''; $('#conn-env').innerHTML = ''; $('#conn-go').disabled = true; return; }
    $('#conn-info').textContent = t('Reading the package…'); $('#conn-env').innerHTML = '';
    try {
      info = await api('api/connectors/inspect?file=' + $('#conn-file').value);
      $('#conn-name').value = preset || info.name;
      $('#conn-info').textContent = info.entry
        ? t('Starts with {cmd} {entry}', { cmd: info.runtime === 'python' ? 'python3' : 'node', entry: info.entry }) + (info.deps ? ' · ' + t('its dependencies will be installed') : '') + (info.installed ? ' · ' + t('already installed: this replaces it') : '')
        : info.build ? t('Will be built (npm run build) before it starts.') : t('No server file found in this package.');
      const secret = k => /PASS|SECRET|TOKEN|KEY/.test(k);
      $('#conn-env').innerHTML = info.env.length ? `<p class="muted small">${esc(t('Settings it reads (leave empty what you do not need):'))}</p>` + info.env.map(k => `<label for="conn-env-${k}">${esc(k)}</label>
        <input id="conn-env-${k}" data-k="${esc(k)}" ${secret(k) ? `type="password" autocomplete="new-password" placeholder="${esc(info.installed && info.values[k] === '' ? t('unchanged') : '')}"` : 'type="text"'} value="${esc(info.values[k] || '')}">`).join('') : '';
      $('#conn-go').disabled = !info.entry && !info.build;
    } catch (e) { $('#conn-info').textContent = e.message; $('#conn-go').disabled = true; }
  };
  $('#conn-file').onchange = inspect;
  $('#conn-gh').value = '';
  $('#conn-gh').onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); $('#conn-gh-go').click(); } }; // not the Install button
  $('#conn-gh-go').onclick = async () => {
    const url = $('#conn-gh').value.trim();
    if (!url) { $('#conn-gh').focus(); return; }
    $('#conn-gh-go').disabled = true; state.textContent = t('Fetching it from GitHub…');
    try {
      const r = await post('api/connectors/github', { url });
      await fill(); $('#conn-file').value = String(r.file);
      state.textContent = t('Saved in the library as {path}.', { path: joinPath('/Connecteurs', r.file_name) });
      await inspect();
    } catch (e) { state.textContent = e.message; }
    $('#conn-gh-go').disabled = false;
  };
  $('#conn-close').onclick = () => d.close();
  $('#conn-form').onsubmit = async e => {
    e.preventDefault();
    const env = {}; $('#conn-env').querySelectorAll('[data-k]').forEach(i => { env[i.dataset.k] = i.value; });
    $('#conn-go').disabled = true; state.textContent = t('Unpacking…');
    try {
      const r = await post('api/connectors/install', { file: +$('#conn-file').value, name: $('#conn-name').value.trim(), env });
      const poll = async () => {
        const s = await api('api/connectors/install');
        if (s.state === 'running') { state.textContent = t({ unpacked: 'Unpacked…', 'installing dependencies': 'Installing its dependencies (npm)…', 'installing the browser': 'Downloading the web browser it drives (about 100 MB, once)…', building: 'Building…', connecting: 'Starting it and listing its tools…' }[s.step] || 'Installing…'); setTimeout(poll, 2000); return; }
        if (s.state === 'done') { state.textContent = t('Ready: {n} tool(s) from “{name}”. The assistant can use them from the next message.', { n: s.tools, name: r.name }); loadConnectors(); }
        else { state.textContent = s.error || t('It did not work.'); $('#conn-go').disabled = false; loadConnectors(); }
      };
      setTimeout(poll, 1500);
    } catch (err) { state.textContent = err.message; $('#conn-go').disabled = false; }
  };
  d.showModal();
  if (any) await inspect(); else { $('#conn-info').textContent = ''; $('#conn-env').innerHTML = ''; $('#conn-go').disabled = true; $('#conn-gh').focus(); }
}
$('#conn-install').onclick = () => connectorDialog().catch(e => toast(e.message));
/**
 * "▶ Install" in the connector list (FAQ, or an answer): ?connector=<address>&name=<name>. A GitHub address
 * opens the install dialog and fetches it (the user then clicks Install); an online server is added after a confirmation.
 */
async function installFromLink(src, name, headers) {
  if (!/^https:\/\/[^\s/]+\.[^\s/]+/i.test(src || '')) { toast(t('Not a connector address: {src}', { src: src || '' })); return; }
  if (/^https:\/\/(www\.)?github\.com\//i.test(src)) {
    await connectorDialog();
    // filled in, not fetched: the person presses the button after reading the address (audit S14)
    $('#conn-gh').value = src; $('#conn-gh-go').focus();
    toast(t('Check the address, then press the button to download it.'));
    return;
  }
  name = (name || new URL(src).hostname.replace(/^(www|mcp|api)\./, '').split('.')[0]).toLowerCase().replace(/[^a-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '') || 'connector';
  const d = JSON.parse((await api('api/mcp')).raw); d.mcpServers ||= {};
  if (Object.values(d.mcpServers).some(x => x && x.url === src)) { toast(t('This connector is already there.')); showMcpCard(); return; }
  if (!confirm(t('Add the online connector “{name}” ({url})? Talixio will connect to it and list its tools.', { name, url: src }))) return;
  for (let i = 2, base = name; d.mcpServers[name]; i++) name = base + '-' + i;
  d.mcpServers[name] = { url: src, ...(headers?.length ? { headers: Object.fromEntries(headers.map(h => [h, ''])) } : {}) };
  toast(t('Connecting to {name}…', { name }));
  const r = await post('api/mcp', { raw: JSON.stringify(d, null, 2) });
  showConnectors(r);
  const srv = r.servers.find(x => x.name === name);
  toast(srv?.auth === 'needed' ? t('“{name}” is added: sign in to it in Settings → Connectors.', { name })
    : srv?.error ? srv.error : t('Ready: {n} tool(s) from “{name}”. The assistant can use them from the next message.', { n: srv?.tools.length || 0, name }));
  showMcpCard();
}
const STORE_RANGES = [['a', 'c'], ['d', 'f'], ['g', 'i'], ['j', 'l'], ['m', 'o'], ['p', 'r'], ['s', 'u'], ['v', 'z']];
const storeLetter = n => (fold(n).replace(/[^a-z0-9]/g, '')[0] || '#');
/** Settings → Connectors: the store catalog — connectors (MCP) and apps, with tabs, a category and an A–Z filter. */
async function storeConnectors() {
  const box = $('#store-conn');
  if (!box) return;
  const head = `<h4>${esc(t('From the store'))}</h4>`;
  let st;
  try { st = await api('api/store'); } catch (e) { box.innerHTML = head + `<p class="muted small error">${esc(t('The store could not be loaded: {err}', { err: e.message || 'error' }))}</p>`; box.hidden = false; return; }
  if (!st?.available) { box.innerHTML = head + storeOff(st); box.hidden = false; return; }
  try { renderStore(box, st); }
  catch (e) { box.innerHTML = head + `<p class="muted small error">${esc(t('The catalog could not be shown: {err}', { err: e.message || 'error' }))}</p>`; box.hidden = false; }
}
function renderStore(box, st) {
  const mine = (state.mcpData?.servers || []).map(x => x.name);
  const sent = (st.outbox || []).filter(x => x.kind === 'connector');
  st.connectors = Array.isArray(st.connectors) ? st.connectors : [];
  st.apps = Array.isArray(st.apps) ? st.apps : [];
  const cats = [...new Set(st.connectors.map(c => c.category || 'Other'))]; // themes, in the FAQ's order
  const hasApps = st.apps.length > 0;
  const long = st.connectors.length > 8 || hasApps;
  const connItem = c => `<div class="row wrap store-item" data-id="${esc(c.id)}" data-cat="${esc(c.category || 'Other')}" data-name="${esc(c.name)}"><b class="no-i18n">${esc(c.name)}</b>
      <span class="muted small no-i18n">${esc(c.description || c.github || c.url)}</span><span class="spacer"></span>
      ${c.installed ? `<span class="pill on">${esc(t('Installed'))}</span><button type="button" class="btn small btn-quiet" data-conn-remove="${esc(c.installed)}">${esc(t('Uninstall'))}</button>`
        : `<button type="button" class="btn small" data-conn-install>${esc(t('Install'))}</button>`}</div>`;
  const appItem = a => `<div class="row wrap store-item" data-aid="${esc(a.id)}" data-name="${esc(a.name)}"><b class="no-i18n">${esc(a.icon || '🧩')} ${esc(a.name)}</b>
      <span class="muted small no-i18n">${esc(a.description || '')}</span><span class="spacer"></span>
      ${a.installed ? `<a class="btn small btn-quiet" href="#apps/${esc(a.installed)}">${esc(t('Open'))}</a>${a.update ? `<button type="button" class="btn small" data-app-install>${esc(t('Update'))}</button>` : ''}`
        : `<button type="button" class="btn small" data-app-install>${esc(t('Install'))}</button>`}</div>`;
  const rangeRow = id => `<div class="tabs alpha" id="${id}"><button type="button" class="tab" data-range="all">${esc(t('All'))}</button>`
    + STORE_RANGES.map(r => `<button type="button" class="tab" data-range="${r[0]}${r[1]}">${r[0].toUpperCase()}–${r[1].toUpperCase()}</button>`).join('') + '</div>';
  box.innerHTML = `<h4>${esc(t('From the store'))}</h4>`
    + (hasApps ? `<div class="tabs" role="tablist" id="store-kind"><button type="button" class="tab" role="tab" data-kind="connectors">${esc(t('Connectors'))}</button><button type="button" class="tab" role="tab" data-kind="apps">${esc(t('Apps'))}</button></div>` : '')
    + (long ? `<input type="search" id="store-conn-filter" placeholder="${esc(t('Search the store'))}">` : '')
    + (cats.length > 1 ? `<div class="tabs" role="tablist" id="store-conn-tabs">${cats.map(k => `<button type="button" class="tab" role="tab" data-cat="${esc(k)}">${esc(t(k))}</button>`).join('')}</div>` : '')
    + (long ? rangeRow('store-alpha') : '')
    + `<div id="store-conn-list">` + (st.connectors.length ? st.connectors.map(connItem).join('')
      : `<p class="muted small">${esc(t('The store has no connector yet. The connectors listed in the FAQ arrive once the server is updated.'))}</p>`) + '</div>'
    + (hasApps ? `<div id="store-apps-list" hidden>${st.apps.map(appItem).join('')}</div>` : '')
    + (mine.length ? `<p class="muted small">${esc(t('Share one of your connectors with everyone on this server (the admin reviews it first):'))}</p><form class="row wrap" id="store-conn-send"><select id="store-conn-pick" aria-label="${esc(t('Connector'))}">${mine.map(n => `<option class="no-i18n">${esc(n)}</option>`).join('')}</select>
        <input id="store-conn-note" placeholder="${esc(t('A word for the admin (optional)'))}" maxlength="500"><button class="btn small">${esc(t('Send for review'))}</button></form>
        <p class="muted small">${esc(t('Shares how to install it (its GitHub repository or address), never your keys or header values.'))}</p>` : '')
    + sent.map(x => `<p class="small muted"><span class="no-i18n">${esc(x.name)}</span>: ${esc(storeStatus(x))}</p>`).join('');
  box.hidden = false;
  box.querySelectorAll('[data-conn-install]').forEach(b => b.onclick = () => {
    const c = st.connectors.find(x => x.id === b.closest('[data-id]').dataset.id);
    installFromLink(c.github || c.url, c.name, c.headers).catch(e => toast(e.message));
  });
  box.querySelectorAll('[data-conn-remove]').forEach(b => b.onclick = async () => {
    if (!confirm(t('Uninstall the connector “{name}”? Apps and the assistant lose its tools.', { name: b.dataset.connRemove }))) return;
    try { showConnectors(await post('api/mcp/remove', { server: b.dataset.connRemove })); } catch (e) { toast(e.message); }
  });
  box.querySelectorAll('[data-app-install]').forEach(b => b.onclick = async () => {
    try { const { app } = await post('api/store/install?space=' + (state.space || 0), { id: b.closest('[data-aid]').dataset.aid }); location.hash = '#apps/' + app.id; }
    catch (e) { toast(e.message); }
  });
  const q = $('#store-conn-filter'), kindTabs = $('#store-kind'), catTabs = $('#store-conn-tabs'), alpha = $('#store-alpha');
  let kind = 'connectors', cat, range = 'all';
  try { cat = localStorage.getItem('storeTab'); if (hasApps) kind = localStorage.getItem('storeKind') || 'connectors'; } catch {}
  if (!cats.includes(cat)) cat = cats[0];
  const show = () => {
    const v = q ? fold(q.value.trim()) : '';
    const apps = kind === 'apps';
    $('#store-conn-list').hidden = apps;
    const appsList = $('#store-apps-list'); if (appsList) appsList.hidden = !apps;
    if (catTabs) catTabs.hidden = apps || !!v; // categories only apply to connectors, and a search spans all
    kindTabs?.querySelectorAll('.tab').forEach(b => b.setAttribute('aria-selected', String(b.dataset.kind === kind)));
    catTabs?.querySelectorAll('.tab').forEach(b => b.setAttribute('aria-selected', String(b.dataset.cat === cat)));
    alpha?.querySelectorAll('.tab').forEach(b => b.setAttribute('aria-selected', String(b.dataset.range === range)));
    const [lo, hi] = range === 'all' ? ['', ''] : [range[0], range[1]];
    const rangeOk = n => range === 'all' || (storeLetter(n) >= lo && storeLetter(n) <= hi);
    (apps ? (appsList?.querySelectorAll('.store-item') || []) : $('#store-conn-list').querySelectorAll('.store-item')).forEach(r => {
      const name = r.dataset.name || '';
      r.hidden = v ? !fold(r.textContent).includes(v) : (!rangeOk(name) || (!apps && catTabs && r.dataset.cat !== cat));
    });
  };
  kindTabs?.querySelectorAll('.tab').forEach(b => b.onclick = () => { kind = b.dataset.kind; try { localStorage.setItem('storeKind', kind); } catch {} show(); });
  catTabs?.querySelectorAll('.tab').forEach(b => b.onclick = () => { cat = b.dataset.cat; try { localStorage.setItem('storeTab', cat); } catch {} show(); });
  alpha?.querySelectorAll('.tab').forEach(b => b.onclick = () => { range = b.dataset.range; show(); });
  if (q) q.oninput = show;
  show();
  const f = $('#store-conn-send');
  if (f) f.onsubmit = async e => {
    e.preventDefault();
    try { await post('api/store/submit', { connector: $('#store-conn-pick').value, note: $('#store-conn-note').value }); toast(t('Sent: the admin reviews it, then it shows in everyone’s store.')); storeConnectors(); }
    catch (err) { toast(err.message); }
  };
}
function showMcpCard() { location.hash = '#settings'; setTimeout(() => { showSection('accounts'); sectionTabs('accounts', 'mcp-card'); $('#mcp-card').scrollIntoView({ block: 'center' }); }, 600); }
document.addEventListener('click', e => {
  const a = e.target.closest('a.connector');
  if (!a || a.closest('[contenteditable=true]')) return;
  e.preventDefault();
  const q = new URL(a.getAttribute('href'), location.href).searchParams;
  installFromLink(q.get('connector'), q.get('name'), (q.get('headers') || '').split(',').filter(Boolean)).catch(err => toast(err.message));
});
$('#viewer-connector').onclick = () => connectorDialog(lib.file.id).catch(e => toast(e.message));
$('#viewer-contribute').onclick = async () => {
  if (commOn()) { moreActions(false); commPut(lib.file); return; }
  const b = $('#viewer-contribute'); b.disabled = true;
  try {
    const r = await post(`api/files/${lib.file.id}/contribute`, {});
    moreActions(false);
    toast(t('Sent “{name}” to the company knowledge base for review.', { name: r.name }));
  } catch (e) { toast(e.message); }
  b.disabled = false;
};
$('#viewer-script').onclick = async () => {
  const b = $('#viewer-script'); b.disabled = true;
  try {
    const r = await post(`api/files/${lib.file.id}/as-script`);
    moreActions(false);
    // stays in the viewer (a toast is easy to miss): what happened, where it is, a way there
    $('#viewer-notice')?.remove();
    $('#viewer-body').insertAdjacentHTML('afterbegin', `<div id="viewer-notice" class="viewer-notice" role="status">✓ ${esc(t(r.replaced ? 'Script {name} updated' : 'Script {name} added', { name: r.name }))}
      — ${esc(r.enabled ? t('in Memory › Scripts. The assistant can now run it.') : t('in Memory › Scripts.') + ' ' + t('(it runs once the sandbox is on: install.sh --with-shell)'))}
      <button class="btn small" type="button">${esc(t('Show the script'))}</button></div>`);
    $('#viewer-notice button').onclick = () => showScript(r.name);
  } catch (e) { toast(e.message); }
  b.disabled = false;
};
/** Memory › Scripts, with that script open. */
function showScript(name) {
  closeViewer(); state.memSection = 'scripts';
  if (location.hash.split('/')[0] === '#memory') showMemSection('scripts'); else location.hash = '#memory/scripts';
  let tries = 0;
  const open = () => {
    const h = [...document.querySelectorAll('#scripts .skill h4')].find(x => x.textContent === name);
    if (!h) { if (++tries < 20) setTimeout(open, 150); return; }
    h.closest('.skill').querySelector('[data-a=edit]').click();
    $('#script-edit').scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  };
  open();
}
$('#mcp-refresh').onclick = () => mcpAction('api/mcp/refresh');
$('#shell-test').onclick = async () => {
  const b = $('#shell-test'); b.disabled = true;
  try { const r = await post('api/shell/check'); toast(r.ok ? 'Sandbox works: ' + r.text.split('\n').pop() : r.text); } catch (e) { toast(e.message); }
  b.disabled = false;
};
