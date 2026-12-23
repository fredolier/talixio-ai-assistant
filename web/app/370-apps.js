// The small apps: list, store, sharing, the frame they run in.

// ---- the small apps ----
// Apps: small apps the assistant builds from the kit (appkit.js). Each runs in a sandboxed frame with an opaque origin and
// no network; it asks this page for data through postMessage, and this page answers only the frame it opened.
let appFrame = null;
/** D13 (docs/design/redesign/maquettes/pages/fichiers/apps.html): an app's emoji becomes a Lucide tile
 * (README: « Les icônes d'app sont des tuiles Lucide »), and what it reads gets its icon in the approval card. */
const APP_ICONS = [[/📈|📉|📊|💹/u, 'chart-column'], [/✅|☑|✔|📋/u, 'list-checks'], [/📅|🗓|📆/u, 'calendar-days'], [/⏱|⏰|🕐|⌛|⏳/u, 'clock'],
  [/🧾|💶|💰|💵|📑/u, 'file-spreadsheet'], [/📄|📝|📃/u, 'file-text'], [/🌐|🌍/u, 'globe'], [/👥|👤/u, 'users'], [/✉|📧/u, 'mail']];
const SRC_ICONS = { web: 'globe', file: 'file-text', script: 'file-text', folder: 'folder', search: 'search', mcp: 'plug', calendar: 'calendar-days', contacts: 'users', tasks: 'list-checks', figures: 'chart-column', other: 'database' };
const appIconName = e => (APP_ICONS.find(([re]) => re.test(e || '')) || [0, 'layout-grid'])[1];

const appTile = (a, dim = false) => `<span class="app-tile${dim ? ' dim' : ''}">${icon(appIconName(a.icon))}</span>`;
const appSpace = id => { const sp = spaceOf(id); return `<i class="space-dot" style="background:${esc(id ? sp.color || 'var(--muted-foreground)' : 'var(--brand)')}"></i>${esc(id ? sp.name : t('General'))}`; };
/** What a card says an app reads (README: « Une app dit ce qu'elle lit »): a host, a folder or a connector, never a full address. */
function appReads(a) {
  const what = r => ({ file: t('a file'), script: t('a script'), calendar: t('your calendar'), contacts: t('your contacts'), tasks: t('tasks'), figures: t('ready figures'),
    folder: t('folder {a}', { a: r.what }), search: t('folder {a}', { a: r.what }), mcp: t('connector {a}', { a: r.what }) }[r.type] || r.what || r.type);
  const list = [...new Set((a.reads || []).map(what).filter(Boolean))];
  return list.length ? `<span class="app-reads">${icon('eye')}<span class="txt no-i18n">${esc(t(a.status === 'pending' ? 'Will read: {list}' : 'Reads: {list}', { list: list.join(', ') }))}</span></span>` : '';
}
function appsNextList(apps, ex) {
  const card = a => { const pending = a.status === 'pending';
    return `<a class="app-card card interactive" href="#apps/${a.id}"><div class="card-head">${appTile(a, pending)}<h3 class="card-title">${esc(a.name)}</h3></div>
      <div class="card-body"><p class="card-desc">${esc(a.description || '')}</p>${appReads(a)}</div>
      <div class="card-foot"><span class="app-space no-i18n">${appSpace(a.space)}</span>${pending ? `<span class="status status-waiting">${icon('hand')}${esc(t('Waiting for approval'))}</span>`
        : `<span class="app-when no-i18n">${esc(t('changed {a}', { a: fmtDate(a.updated) }))}</span>`}</div></a>`; };
  return (apps.length ? `<div class="apps-grid">${apps.map(card).join('')}</div>`
    : `<div class="empty"><span class="tile">${icon('layout-grid')}</span><p>No apps yet. Ask the assistant: “With what you know about me, could you suggest several apps you could build and add to the Apps menu?”</p></div>`)
    + (ex.length ? `<h3 class="apps-ex-title">Examples</h3><div class="apps-examples">${ex.map(e => `<div class="app-card card example"><div class="card-head">${appTile(e, true)}<h3 class="card-title">${esc(e.name)}</h3></div>
      <div class="card-body"><p class="card-desc">${esc(e.description || '')}</p></div>
      <div class="card-foot"><span class="grow">${esc(t('Example'))}</span><button type="button" class="btn small" data-ex="${esc(e.key)}">${esc(t('Try'))}</button></div></div>`).join('')}</div>` : '');
}
/** The Apps head becomes the top bar (title, « Made from the chat », Add from a file and Ask); its sentence goes under it. */
function appsNext() {
  const head = $('#view-apps .page-head'), intro = head.querySelector('p');
  intro.classList.add('apps-intro'); head.after(intro);
  head.insertAdjacentHTML('beforeend', `<span class="apps-sub">${esc(t('Made from the chat'))}</span><span class="grow"></span><span class="apps-acts">
    <button type="button" class="btn btn-quiet" id="apps-file" aria-label="${esc(t('Add an app from a file'))}">${icon('upload')}<span>${esc(t('Add an app from a file'))}</span></button>
    <button type="button" class="btn" id="apps-dash" aria-label="${esc(t('New dashboard'))}">${icon('chart-column')}<span>${esc(t('New dashboard'))}</span></button>
    <button type="button" class="btn btn-primary" id="apps-ask" aria-label="${esc(t('Ask the assistant for app ideas'))}">${icon('message-square-plus')}<span>${esc(t('Ask the assistant for app ideas'))}</span></button>
    <input type="file" id="apps-import" accept=".json,application/json" hidden></span>`);
  $('#apps-file').onclick = () => $('#apps-import').click();
  $('#apps-dash').onclick = () => dashPick().catch(e => toast(e.message));
}
/**
 * 1.238.0: a dashboard without the chat: a title, the blocks to show, in the order they are ticked. The same thing as asking
 * for it (app_dashboard); with `app`, the one to change. A block whose service is not connected cannot be ticked.
 */
async function dashPick(app = null) {
  const sp = state.space ?? '', { blocks } = await api('api/apps/blocks');
  let picked = app ? app.sources.map(s => s.what) : [];
  const d = document.createElement('dialog'); d.className = 'dialog dash-dialog'; d.setAttribute('aria-labelledby', 'dash-h');
  d.innerHTML = `<form method="dialog"><h3 id="dash-h">${esc(t(app ? 'Choose the blocks' : 'New dashboard'))}</h3>
    <label class="field"><span>${esc(t('Title'))}</span><input id="dash-title" maxlength="60" required value="${esc(app ? app.name : t('My dashboard'))}"></label>
    <fieldset class="dash-blocks"><legend>${esc(t('Blocks, in the order you tick them (10 at most)'))}</legend>${blocks.map(b => `<label${b.on ? '' : ' class="muted"'}><input type="checkbox" value="${esc(b.key)}"${picked.includes(b.key) ? ' checked' : ''}${b.on || picked.includes(b.key) ? '' : ' disabled'}>
      <span>${esc(b.title)}${b.on ? '' : ` · ${esc(t('not connected'))}`}</span><b class="count no-i18n"></b></label>`).join('')}</fieldset>
    <div class="row dash-acts"><button type="button" class="btn" data-no>${esc(t('Cancel'))}</button><button type="submit" class="btn btn-primary">${esc(t(app ? 'Save' : 'Create'))}</button></div></form>`;
  document.body.append(d);
  const boxes = [...d.querySelectorAll('[type=checkbox]')], go = d.querySelector('[type=submit]');
  const paint = () => { go.disabled = !picked.length; for (const b of boxes) b.closest('label').querySelector('.count').textContent = picked.includes(b.value) ? picked.indexOf(b.value) + 1 : ''; };
  boxes.forEach(b => b.onchange = () => {
    if (b.checked && picked.length >= 10) { b.checked = false; toast(t('10 blocks at most.')); return; }
    picked = b.checked ? [...picked, b.value] : picked.filter(k => k !== b.value); paint();
  });
  d.querySelector('[data-no]').onclick = () => d.close();
  d.onclose = () => d.remove();
  d.querySelector('form').onsubmit = async e => {
    e.preventDefault(); go.disabled = true;
    try {
      const r = await post('api/apps/dashboard?space=' + sp, { title: d.querySelector('#dash-title').value, blocks: picked, ...(app ? { id: app.id } : {}) });
      d.close(); if (app) await openApp(app.id); else location.hash = '#apps/' + r.app.id;
    } catch (err) { toast(err.message); go.disabled = false; }
  };
  paint(); d.showModal();
}
async function loadApps() {
  const id = +(location.hash.split('/')[1] || 0);
  const sp = state.space ?? '';
  if (id) return openApp(id);
  appFrame = null;
  $('#app-open').hidden = true; $('#view-apps').classList.remove('app-wide'); $('#app-open').innerHTML = '';
  const { apps, examples } = await api('api/apps?space=' + sp);
  const box = $('#apps-list'); box.hidden = false;
  const have = new Set(apps.map(a => a.name));
  const ex = examples.filter(e => !have.has(e.name));
  box.innerHTML = appsNextList(apps, ex); // D13: the socle's cards; the head carries Ask and Add from a file
  storeApps(box, sp);
  $('#apps-import').onchange = async e => {
    const f = e.target.files[0]; if (!f) return;
    try { const { app } = await post('api/apps/import?space=' + sp, JSON.parse(await f.text())); location.hash = '#apps/' + app.id; }
    catch (err) { toast(err instanceof SyntaxError ? t('This is not a Talixio app (.talixio-app.json).') : err.message); }
  };
  box.querySelectorAll('[data-ex]').forEach(b => b.onclick = async () => {
    const { app } = await post('api/apps/example?space=' + sp, { key: b.dataset.ex }).catch(e => (toast(e.message), {}));
    if (app) location.hash = '#apps/' + app.id;
  });
  $('#apps-ask').onclick = () => { location.hash = '#chat'; $('#input').value = t('With what you know about me, could you suggest several apps you could build and add to the Apps menu?'); $('#input').focus(); };
}

/** The server's store (several people on one server): what the admin approved, to install here, update or remove. */
async function storeApps(box, sp) {
  const st = await api('api/store?space=' + sp).catch(() => null);
  const el = document.createElement('div'); el.className = 'store-box';
  box.querySelector('.store-box')?.remove(); // two loads at once (a space switch while the list loads) would list it twice
  if (!st?.available) { el.innerHTML = `<h3>${esc(t('From the store'))}</h3>${storeOff(st)}`; box.append(el); return; }
  state.store = st;
  el.innerHTML = `<h3>${esc(t('From the store'))}</h3><p class="muted small">${esc(t('Apps the server’s admin approved. An app you install still waits for your approval before it gets any data.'))}</p>`
    + (st.apps.length ? `<div class="store-items">${st.apps.map(a => `<div class="card store-item" data-id="${esc(a.id)}">
        <div class="row">${appTile(a)}<b class="no-i18n">${esc(a.name)}</b><span class="spacer"></span>
          ${a.installed ? `<a class="btn small" href="#apps/${a.installed}">${esc(t('Open'))}</a>${a.update ? `<button type="button" class="btn small btn-primary" data-store-install>${esc(t('Update'))}</button>` : ''}<button type="button" class="btn small btn-quiet" data-store-remove="${a.installed}">${esc(t('Uninstall'))}</button>`
            : `<button type="button" class="btn small btn-primary" data-store-install>${esc(t('Install'))}</button>`}</div>
        <span class="muted small no-i18n">${esc(a.description || '')}</span>
        ${a.connectors?.length ? `<span class="small muted">${esc(t('Uses: {list}', { list: a.connectors.join(', ') }))}</span>` : ''}</div>`).join('')}</div>`
      : `<p class="muted">${esc(t('The store has no app yet.'))}</p>`);
  box.append(el);
  el.querySelectorAll('[data-store-install]').forEach(b => b.onclick = async () => {
    b.disabled = true;
    try { const { app } = await post('api/store/install?space=' + sp, { id: b.closest('[data-id]').dataset.id }); location.hash = '#apps/' + app.id; }
    catch (err) { toast(err.message); b.disabled = false; }
  });
  el.querySelectorAll('[data-store-remove]').forEach(b => b.onclick = async () => {
    if (!confirm(t('Uninstall this app? Its saved state goes with it.'))) return;
    try { await post(`api/apps/${b.dataset.storeRemove}/delete?space=${sp}`, {}); loadApps(); } catch (err) { toast(err.message); }
  });
}

/** Why there is no store here: on one's own server there is none; on a shared one, this assistant was made before it. */
const storeOff = st => `<p class="muted small">${esc(st?.shared
  ? t('The store is not set up on this assistant yet: it was made by an older version. Ask the admin to update the server again, or to choose “Rebuild the container” for this assistant on the admin page.')
  : t('The store is shared by the people of a server run from the admin page (install-stack.sh). This assistant runs on its own, so it has none: share apps as files instead.'))}</p>`;

/** Where something sent to the store stands. */
const storeStatus = it => it.status === 'approved' ? t('In the store') + (it.reason ? ' · ' + it.reason : '')
  : it.status === 'rejected' ? t('Not accepted') + (it.reason ? ': ' + it.reason : '') : t('Waiting for the admin’s review');

async function openApp(id) {
  const sp = state.space ?? '';
  const { app, needs = [], dashboard = false } = await api(`api/apps/${id}?space=${sp}`);
  $('#apps-list').hidden = true; $('#view-apps').classList.add('app-wide'); // an open app takes the whole page
  const box = $('#app-open'); box.hidden = false;
  const pending = app.status === 'pending';
  const src = s => ({ web: () => s.url, file: () => t('library file #{a}', { a: s.file }), script: () => t('script {a}', { a: s.script }),
    folder: () => t('the files of the folder {a}', { a: s.folder }), search: () => t('a search in the folder {a}', { a: s.folder }),
    mcp: () => t('the tool {a} of the connector {b}', { a: s.tool, b: s.server }), calendar: () => t('your calendar, {a} days ahead', { a: s.days }),
    contacts: () => t('your contacts'), figures: () => t('ready figures: {a}', { a: s.what }), tasks: () => t('the tasks of this space') }[s.type] || (() => s.type))();
  // D13: the top bar (back, the app's tile, name and space, its actions with icons), then the app fills the rest
  const bar = `<div class="app-bar"><a class="btn btn-quiet btn-icon app-back" href="#apps" aria-label="${esc(t('Back to the apps'))}" title="${esc(t('Back to the apps'))}">${icon('arrow-left')}</a>
      ${appTile(app, pending)}<div class="app-title"><h3 class="app-name">${esc(app.name)}</h3><span class="app-sub no-i18n">${appSpace(app.space)}</span></div><span class="grow"></span>
      ${dashboard ? `<button type="button" class="btn btn-quiet" id="app-blocks" aria-label="${esc(t('Choose the blocks'))}">${icon('sliders-horizontal')}<span>${esc(t('Choose the blocks'))}</span></button>` : ''}
      <button type="button" class="btn btn-quiet" id="app-edit" aria-label="${esc(t('Change in the chat'))}">${icon('message-square')}<span>${esc(t('Change in the chat'))}</span></button>
      <button type="button" class="btn btn-quiet" id="app-share" aria-label="${esc(t('Share'))}">${icon('link')}<span>${esc(t('Share'))}</span></button>
      <button type="button" class="btn btn-quiet" id="app-to-store" aria-label="${esc(t('Submit to the store'))}">${icon('upload')}<span>${esc(t('Submit to the store'))}</span></button>
      <button type="button" class="btn btn-quiet danger" id="app-del" aria-label="${esc(t('Delete'))}">${icon('trash')}<span>${esc(t('Delete'))}</span></button></div>`;
  // and an app waiting for approval is the socle's approval card: its status, what it will read (with icons), the code, Approve
  const approval = pending ? `<section class="card app-review app-approval"><div class="approval-head"><span class="status status-waiting">${icon('hand')}${esc(t('Waiting for approval'))}</span></div>
      <h3 class="approval-title">${esc(t('This app waits for your approval.'))}</h3><p class="approval-text">${esc(t('It gets no data until you approve it. It reads:'))}</p>
      <ul class="approval-doc">${(app.sources || []).map(s => `<li class="no-i18n">${icon(SRC_ICONS[s.type] || SRC_ICONS.other)}<span><code>${esc(s.name)}</code> — ${esc(src(s))}</span></li>`).join('')
        || `<li>${icon(SRC_ICONS.other)}<span>${esc(t('no data source'))}</span></li>`}</ul>
      <details><summary>${esc(t('Show the code'))}</summary><pre class="no-i18n">${esc(app.html)}</pre><pre class="no-i18n">${esc(app.script)}</pre></details>
      <div class="approval-foot"><button type="button" class="btn btn-primary" id="app-approve">${icon('check')}<span>${esc(t('Approve'))}</span></button></div></section>` : '';
  box.innerHTML = `${bar}<div class="card app-review" id="app-share-box" hidden></div>${appNeeds(app, needs)}${approval}`
    + (pending ? '' : `<iframe class="app-frame" sandbox="allow-scripts allow-forms" referrerpolicy="no-referrer" title="${esc(app.name)}" src="api/apps/${id}/frame?space=${sp}"></iframe>`);
  // an app waiting for approval does not run at all: its code is shown above, not executed (audit S17)
  appFrame = pending ? null : { id, el: box.querySelector('iframe') };
  // D13: an app waiting for approval has no frame; without this test the handlers below were never set, and Approve did nothing
  if (appFrame) appFrame.el.onload = () => appFrame?.el.contentWindow?.postMessage({ talixio: 1, theme: document.documentElement.dataset.theme === 'dark' || (!document.documentElement.dataset.theme && matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light' }, '*');
  $('#app-edit').onclick = () => { location.hash = '#chat'; $('#input').value = t('Change the app “{a}” (#{b}): ', { a: app.name, b: id }); $('#input').focus(); };
  if (dashboard) $('#app-blocks').onclick = () => dashPick(app).catch(e => toast(e.message));
  $('#app-del').onclick = async () => {
    if (!confirm(t('Delete the app “{a}”?', { a: app.name }))) return;
    await post(`api/apps/${id}/delete?space=${sp}`).catch(e => toast(e.message));
    location.hash = '#apps';
  };
  box.querySelectorAll('[data-install]').forEach(b => b.onclick = () => {
    const n = needs.find(x => x.server === b.dataset.install), r = n.recipe || {};
    if (r.github) window.connName = n.server;
    installFromLink(r.github || r.url, n.server, r.headers).catch(e => toast(e.message));
  });
  box.querySelectorAll('[data-allow]').forEach(b => b.onclick = async () => {
    const n = needs.find(x => x.server === b.dataset.allow);
    try { await post('api/mcp/read-only', { server: n.server, tools: n.tools.map(x => x.tool), on: true }); openApp(id); } catch (e) { toast(e.message); }
  });
  $('#app-share').onclick = () => appShare(app, $('#app-share-box'));
  $('#app-to-store').onclick = () => appShare(app, $('#app-share-box'), true);
  if (pending) $('#app-approve').onclick = async () => { await post(`api/apps/${id}/approve?space=${sp}`).catch(e => toast(e.message)); openApp(id); };
}

/** What an app reads through connectors and is missing here: the connector (installed from what the package says) or the tick on its tools. */
function appNeeds(app, needs) {
  const o = app.origin || {}, dropped = o.dropped || [];
  const rows = needs.filter(n => !n.installed || n.tools.some(x => !x.allowed)).map(n => {
    const r = n.recipe || {}, tools = n.tools.map(x => x.tool).join(', ');
    if (n.installed) return `<li><span class="no-i18n"><b>${esc(n.server)}</b>: <code>${esc(tools)}</code></span> — ${esc(t('it reads with these tools; they must run without asking.'))}
      <button type="button" class="btn small" data-allow="${esc(n.server)}">Let them run without asking</button></li>`;
    return `<li><span class="no-i18n"><b>${esc(n.server)}</b>${r.description ? ' — ' + esc(r.description) : ''}</span> — ${esc(t('this connector is not installed here.'))}
      ${r.github || r.url ? `<button type="button" class="btn small" data-install="${esc(n.server)}">Install it</button>
        <span class="muted small">${esc(r.github ? t('from {a}', { a: r.github }) : t('at {a}; then sign in or fill its settings there', { a: r.url }))}${r.headers?.length ? ' (' + esc(r.headers.join(', ')) + ')' : ''}</span>`
        : `<span class="muted small">${esc(t('Install it by hand in Settings → Connectors, under this name.'))}</span>`}</li>`;
  });
  if (!rows.length && !dropped.length && !o.from) return '';
  return `<div class="card app-review">${o.from ? `<p class="muted small">${esc(t('Installed from {a}.', { a: o.from }))}</p>` : ''}
    ${rows.length ? `<p><b>Before it works here</b></p><ul>${rows.join('')}</ul>` : ''}
    ${dropped.length ? `<p class="small">${esc(t('Left out, not found in this library: {a}. Ask the assistant to point the app to another file.', { a: dropped.map(x => x.path || x.name).join(', ') }))}</p>` : ''}</div>`;
}

/** Share an app: to another of the person's assistants (sent from this page, like a space), or as a file for anyone. Never its data or keys. */
function appShare(app, el, storeOnly = false) {
  if (!el.hidden && el.dataset.storeOnly === String(storeOnly)) { el.hidden = true; return; }
  el.dataset.storeOnly = String(storeOnly);
  const list = state.assistants || [], sp = state.space ?? '';
  const file = pkg => ({ blob: new Blob([JSON.stringify(pkg, null, 2)], { type: 'application/json' }), name: (app.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'app') + '.talixio-app.json' });
  el.innerHTML = storeOnly ? `<div id="app-store-send"></div><p class="small" id="app-share-say" role="status"></p>` : `<p class="small">${esc(t('Shares the app’s code and what it reads, never its data, its saved state or a key. The other side approves it before it gets any data, and installs the connectors it uses with its own account.'))}</p>
    ${list.length ? `<form class="row wrap" id="app-send"><select id="app-send-to" aria-label="${esc(t('Send to'))}">${list.map(a => `<option value="${esc(a.id)}" class="no-i18n">${esc(a.name)}</option>`).join('')}</select>
      <button class="btn small">Copy to this assistant</button></form>` : ''}
    <p class="row wrap"><button type="button" class="btn small btn-quiet" id="app-dl">Download it as a file</button>
      <span class="muted small">${esc(t('To give it to anyone: they add it with “Add an app from a file” in their Apps.'))}</span></p>
    <div id="app-store-send"></div>
    <p class="small" id="app-share-say" role="status"></p>`;
  el.hidden = false;
  api('api/store?space=' + sp).then(st => {
    const box = $('#app-store-send'); if (!box) return;
    if (!st.available) { box.innerHTML = `<p class="small"><b>${esc(t('Submit to the store'))}</b></p>${storeOff(st)}`; return; }
    const it = st.outbox.find(x => x.key === 'app-' + app.id);
    box.innerHTML = `<form class="row wrap" id="app-store-form"><input id="app-store-note" placeholder="${esc(t('A word for the admin (optional)'))}" maxlength="500">
      <button class="btn small">${esc(t(it ? 'Send this version to the store' : 'Submit to the store'))}</button></form>
      ${it ? `<p class="small muted">${esc(storeStatus(it))}</p>` : `<p class="small muted">${esc(t('Everyone on this server can install it once the admin approves it.'))}</p>`}`;
    $('#app-store-form').onsubmit = async e => {
      e.preventDefault();
      try { await post('api/store/submit?space=' + sp, { app: app.id, note: $('#app-store-note').value }); say(t('Sent: the admin reviews it, then it shows in everyone’s store.')); el.hidden = true; appShare(app, el, storeOnly); }
      catch (err) { say(err.message, true); }
    };
  }).catch(() => {});
  const say = (m, bad) => { const s = $('#app-share-say'); s.textContent = m; s.classList.toggle('bad', !!bad); };
  if (storeOnly) return;
  $('#app-dl').onclick = async () => { try { saveBlob(file((await api(`api/apps/${app.id}/package?space=${sp}`)).package)); } catch (e) { say(e.message, true); } };
  if (list.length) $('#app-send').onsubmit = async e => {
    e.preventDefault();
    const to = $('#app-send-to').value, name = list.find(a => a.id === to)?.name || to;
    try {
      say(t('Sending it to {name}…', { name }));
      const tk = await post(`api/apps/${app.id}/send-ticket?space=${sp}`, { to });
      let res;
      try { res = await fetch(tk.url + '?t=' + encodeURIComponent(tk.t), { method: 'POST', headers: { 'X-Talixio': '1', 'Content-Type': 'application/json' }, body: JSON.stringify(tk.package) }); }
      catch { throw new Error(t('{name} could not be reached from this page. Download the file and add it there instead.', { name })); }
      const data = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(t(data.error || `Request failed (${res.status})`));
      el.querySelector('#app-share-say').innerHTML = esc(t('Copied to {name}. Open it there to approve it and install what it needs.', { name })) + ` <button type="button" class="btn small" id="app-sent-open">${esc(t('Open {name}', { name }))}</button>`;
      $('#app-sent-open').onclick = () => openAssistant(to);
    } catch (err) { say(err.message, true); }
  };
}

window.addEventListener('message', async e => {
  const f = appFrame, m = e.data;
  if (!f || e.source !== f.el.contentWindow || !m || m.talixio !== 1 || !m.op) return;
  const reply = r => e.source.postMessage({ talixio: 1, id: m.id, ...r }, '*');
  const sp = state.space ?? '';
  if (m.op === 'open') { // a link in an app: a page of Talixio, or a web address the person agrees to open
    const h = String(m.href || '');
    if (/^#[a-z]+(\/[\w%.\-\/]*)?$/.test(h)) { location.hash = h; return reply({ result: true }); }
    let u = null; try { u = new URL(h); } catch {}
    if (!u || !/^https?:$/.test(u.protocol)) return reply({ error: 'only Talixio pages and web addresses can be opened' });
    if (!confirm(t('This app wants to open {host}. Open it?', { host: u.host }))) return reply({ result: false });
    window.open(u.href, '_blank', 'noopener,noreferrer'); return reply({ result: true });
  }
  if (m.op === 'download') { // a file the app made: offered here, as the sealed frame cannot download
    const name = String(m.name || 'download').replace(/[^\w. -]+/g, '_').slice(0, 80) || 'download', c = String(m.content || '');
    if (c.length > 20e6) return reply({ error: 'file too large' });
    const a = document.createElement('a');
    a.href = /^data:image\/png;base64,/.test(c) ? c : URL.createObjectURL(new Blob([c], { type: /^[\w.+-]+\/[\w.+-]+$/.test(m.mime || '') && !/html|xml|javascript/i.test(m.mime) ? m.mime : 'text/plain' }));
    a.download = name; document.body.append(a); a.click(); a.remove();
    return reply({ result: true });
  }
  try {
    const body = m.op === 'data' ? { name: String(m.name || ''), params: m.params || {} }
      : { key: String(m.key || ''), value: m.value ?? null, write: m.op === 'save' };
    const { result } = await post(`api/apps/${f.id}/${m.op === 'data' ? 'data' : 'state'}?space=${sp}`, body);
    reply({ result });
  } catch (err) { reply({ error: err.message }); }
});
