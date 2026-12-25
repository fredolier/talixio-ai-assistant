// The firm's common library: its folders, their documents, search, what is done to them.

// ---- the documents a firm shares between its people (1.259.0, docs/design/common-library.md) ----
// They are kept in a library of their own on the server, which decides at each request who may do what: nothing here is a right, only
// what is worth showing. Addresses: #commons, #commons/in/<folder>, #commons/doc/<id> (274-commons-doc.js).
const COMM = { home: null, folder: '', list: null, q: '' };
const COMM_LEVELS = { internal: 'Normal', confidential: 'Confidential' };
const commOn = () => !!state.status?.commons;
const commName = () => t('Library of {name}', { name: orgName() });
const commGo = (folder = '') => { location.hash = '#commons' + (folder ? '/in/' + encodeURIComponent(folder) : ''); };
const commGet = (what, query) => api('api/commons/' + what + (query ? '?' + new URLSearchParams(query) : ''));
const commDo = (what, body) => post('api/commons/' + what, body);

/** « My documents | Library of … », above both. */
function commSwitch(here) {
  for (const nav of document.querySelectorAll('.comm-where')) {
    nav.hidden = !commOn();
    if (commOn()) nav.innerHTML = [['library', t('My documents')], ['commons', commName()]].map(([v, label]) => `<button type="button" data-go="${v}" aria-pressed="${v === here}" class="${v === 'commons' ? 'no-i18n' : ''}">${esc(label)}</button>`).join('');
  }
}
document.addEventListener('click', e => { const b = e.target.closest('.comm-where [data-go]'); if (b) location.hash = '#' + b.dataset.go; });

async function loadCommons() {
  if (!commOn()) { location.hash = '#library'; return; }
  commSwitch('commons');
  const [, kind, what = ''] = location.hash.slice(1).split('/');
  if (kind === 'doc') { await commOpen(+what); return; }
  commLeave();
  COMM.folder = kind === 'in' ? decodeURIComponent(what) : ''; COMM.q = ''; $('#comm-q').value = '';
  await commRefresh();
}
/** The page as it is now: the folder open, or the results of a search. */
async function commRefresh() {
  try {
    COMM.home = await commGet('home');
    COMM.list = COMM.folder ? await commGet('list', { folder: COMM.folder }) : null;
  } catch (e) {
    COMM.list = null; $('#comm-tools').hidden = true; $('#comm-doc').hidden = true; $('#comm-list').hidden = false;
    $('#comm-list').innerHTML = `<div class="placeholder"><p>${esc(e.message)}</p>${COMM.folder ? `<a class="btn small" href="#commons">${esc(t('All the folders'))}</a>` : ''}</div>`;
    return;
  }
  commDraw(COMM.q ? (await commGet('search', { q: COMM.q })).results : null);
}

/** What waits on the page, in words, when there is nothing to list. */
function commEmpty(found) {
  if (found) return t('Nothing speaks of this in the folders open to you.');
  if (COMM.folder) return COMM.list.edit ? t('This folder is empty: drop documents here, or use Add.') : t('This folder is empty.');
  return COMM.home.manager ? t('Here is what your colleagues will share. Start with a folder, and choose who may open it: templates, procedures, shared cases…')
    : t('No folder is open to you yet: ask the person who manages your firm\'s access.');
}
const commRow = (cls, attrs, ico, name, sub, menu) => `<div class="lib-row comm-row ${cls}" role="button" tabindex="0"${attrs}>${ico}<span class="name"><b class="no-i18n">${esc(name)}</b><span>${sub}</span></span>
  <span class="row-end">${menu ? `<button type="button" class="btn btn-quiet icon kebab" aria-label="${esc(t('Actions'))}" aria-haspopup="menu" title="${esc(t('Actions'))}">${icon('ellipsis')}</button>` : ''}</span></div>`;
function commFolderRow(f) {
  const bits = [t(f.total === 1 ? '1 document' : '{n} documents', { n: f.total })];
  if (f.level) bits.push(...[f.level === 'confidential' && t('Confidential'), !f.shared && t('for some only'), !f.edit && t('read only')].filter(Boolean));
  return commRow('lib-folder', ` data-path="${esc(f.path)}"`, `<span class="ico folder">${icon(f.level === 'confidential' ? 'lock' : 'folder')}</span>`, f.name, esc(bits.join(' · ')), f.level ? COMM.home.manager : COMM.list?.edit);
}
function commFileRow(f, found) {
  const label = fileLabel(f), sub = found ? esc([f.folder, f.snippet].filter(Boolean).join(' · ')) : esc([fmtSize(f.size), fmtDate(f.changed), f.by && byWho(f.by)].filter(Boolean).join(' · '));
  return commRow('', ` data-doc="${f.id}"`, `<span class="ico ft ${fileFt(f)}">${esc(FT_SHORT[label] || label.slice(0, 4))}</span>`, f.name, sub, !found);
}
function commDraw(found) {
  const l = COMM.list, home = COMM.home, parts = COMM.folder.split('/').filter(Boolean);
  $('#comm-doc').hidden = true; $('#comm-tools').hidden = $('#comm-list').hidden = false;
  $('#comm-crumbs').innerHTML = [['', t('All the folders')], ...parts.map((n, i) => ['/' + parts.slice(0, i + 1).join('/'), n])].map(([p, n], i) => `<li><a href="#commons${p ? '/in/' + encodeURIComponent(p) : ''}"${i ? ' class="no-i18n"' : ''}>${esc(n)}</a></li>`).join('')
    + (l?.level === 'confidential' ? `<li class="lvl-crumb"><span class="privacy-badge confidential">${BADGE_SVG}<span>${esc(t('Confidential'))}</span></span></li>` : '');
  $('#comm-add').hidden = !(l ? l.edit : home.manager);
  $('#comm-add span').textContent = l ? t('Add') : t('New folder');
  $('#comm-more').hidden = !home.manager;
  const folders = found ? [] : l ? l.folders : home.folders, files = found || l?.files || [], box = $('#comm-list');
  box.innerHTML = folders.map(commFolderRow).join('') + files.map(f => commFileRow(f, !!found)).join('') || `<div class="placeholder"><p>${esc(commEmpty(found))}</p></div>`;
}
const commFileOf = id => COMM.list?.files.find(f => f.id === id);
const commAct = async (work, said) => { try { const r = await work(); if (said) toast(t(said)); await commRefresh(); return r; } catch (e) { toast(e.message); } };

$('#comm-list').onclick = e => {
  const row = e.target.closest('.comm-row'); if (!row) return;
  const menu = e.target.closest('.kebab');
  if (menu) { e.stopPropagation(); row.dataset.doc ? commFileMenu(menu, commFileOf(+row.dataset.doc)) : commFolderMenu(menu, row.dataset.path); return; }
  if (row.dataset.doc) location.hash = '#commons/doc/' + row.dataset.doc; else commGo(row.dataset.path);
};
$('#comm-list').onkeydown = e => { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.comm-row')) { e.preventDefault(); e.target.click(); } };
$('#comm-search').onsubmit = e => { e.preventDefault(); COMM.q = $('#comm-q').value.trim(); commRefresh(); };
$('#comm-q').addEventListener('search', () => { if (!$('#comm-q').value && COMM.q) { COMM.q = ''; commRefresh(); } });

// ---- a question in one dialog ----
/** Asks: fields is their HTML; gives their values by name, or null when it is closed. other: a second answer, given as { other: true }. */
function commAsk(title, fields, ok, { text = '', other = '', cancel = true } = {}) {
  const d = $('#comm-dialog'), f = $('#comm-form');
  f.innerHTML = `<h3>${esc(title)}</h3>${text ? `<p class="muted">${esc(text)}</p>` : ''}${fields}
    <div class="row wrap"><span class="spacer"></span>${cancel ? `<button class="btn" type="button" data-a="no">${esc(t('Cancel'))}</button>` : ''}${other ? `<button class="btn" type="button" data-a="other">${esc(other)}</button>` : ''}<button class="btn btn-primary" type="submit">${esc(ok)}</button></div>`;
  return new Promise(done => {
    let said = null;
    f.onsubmit = e => { e.preventDefault(); said = Object.fromEntries(new FormData(f)); d.close(); };
    if (cancel) f.querySelector('[data-a=no]').onclick = () => d.close();
    if (other) f.querySelector('[data-a=other]').onclick = () => { said = { other: true }; d.close(); };
    d.onclose = () => done(said);
    d.showModal(); f.querySelector('input[type=text]')?.select();
  });
}
const commField = (label, name, value = '') => `<label>${esc(label)} <input type="text" name="${name}" class="no-i18n" maxlength="200" required value="${esc(value)}"></label>`;
/** A folder of the common library where one may write; '' when the dialog is closed. */
async function commPick(title, ok, from = '') {
  const home = await commGet('home');
  let at = from, l = null;
  const d = $('#comm-dialog'), f = $('#comm-form');
  return new Promise((done, fail) => {
    let said = '';
    const draw = async () => {
      l = at ? await commGet('list', { folder: at }) : null;
      const rows = (l ? l.folders : home.folders.filter(x => x.edit)).map(x => `<li><button type="button" class="btn btn-quiet no-i18n" data-path="${esc(x.path)}">${icon('folder')} ${esc(x.name)}</button></li>`).join('');
      f.innerHTML = `<h3>${esc(title)}</h3><p class="row"><button type="button" class="btn btn-quiet icon" data-a="up" aria-label="${esc(t('Up one folder'))}"${at ? '' : ' disabled'}>${icon('chevron-left')}</button><b class="no-i18n">${esc(at || commName())}</b></p>
        <ul class="comm-pick">${rows || `<li class="muted small">${esc(t(at ? 'No folder inside.' : 'No folder where you may write.'))}</li>`}</ul>
        <div class="row"><span class="spacer"></span><button class="btn" type="button" data-a="no">${esc(t('Cancel'))}</button><button class="btn btn-primary" type="submit"${at ? '' : ' disabled'}>${esc(ok)}</button></div>`;
      const go = p => { at = p; draw().catch(e => { toast(e.message); d.close(); }); };
      f.querySelectorAll('[data-path]').forEach(b => b.onclick = () => go(b.dataset.path));
      f.querySelector('[data-a=up]').onclick = () => go(at.slice(0, at.lastIndexOf('/')));
      f.querySelector('[data-a=no]').onclick = () => d.close();
    };
    f.onsubmit = e => { e.preventDefault(); said = at; d.close(); };
    d.onclose = () => done(said);
    draw().then(() => d.showModal(), fail);
  });
}

// ---- documents ----
/** Sends documents one after the other; those that did not pass are said. */
async function commUpload(files, folder = COMM.folder) {
  let n = 0;
  for (const file of files) try { await commSend('add', file, { folder }); n++; } catch (e) { toast(`${file.name}: ${e.message}`); }
  if (n) toast(t(n === 1 ? '1 document added.' : '{n} documents added.', { n }));
  await commRefresh();
}
async function commSend(what, file, fields) {
  const fd = new FormData(); fd.append('file', file, file.name);
  for (const [k, v] of Object.entries(fields)) fd.append(k, v);
  const res = await fetch('api/commons/' + what, { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd, credentials: 'same-origin' });
  const d = await res.json().catch(() => ({}));
  if (!res.ok) throw Object.assign(new Error(d.error || t('Upload failed')), { data: d, status: res.status });
  return d.file;
}
$('#comm-upload').onchange = e => { const files = [...e.target.files]; e.target.value = ''; commUpload(files); };
const commDrops = () => COMM.list?.edit && !$('#comm-list').hidden;
$('#view-commons').addEventListener('dragover', e => { if (commDrops() && e.dataTransfer.types.includes('Files')) { e.preventDefault(); $('#comm-list').classList.add('drop'); } });
for (const ev of ['dragleave', 'drop']) $('#view-commons').addEventListener(ev, () => $('#comm-list').classList.remove('drop'));
$('#view-commons').addEventListener('drop', e => { if (commDrops() && e.dataTransfer.files.length) { e.preventDefault(); commUpload([...e.dataTransfer.files]); } });

$('#comm-add').onclick = e => {
  if (!COMM.list) { commShare(null); return; }
  e.stopPropagation();
  openRowMenu(e.currentTarget, [
    { label: t('Documents from this device'), run: () => $('#comm-upload').click() },
    { label: t('New note'), run: async () => {
      const v = await commAsk(t('New note'), commField(t('Name'), 'name'), t('Create'));
      if (v) try { const { file } = await commDo('note', { folder: COMM.folder, name: v.name, text: '' }); COMM.edit = file.id; location.hash = '#commons/doc/' + file.id; } catch (err) { toast(err.message); }
    } },
    { label: t('New folder'), run: async () => { const v = await commAsk(t('New folder'), commField(t('Name'), 'name'), t('Create')); if (v) commAct(() => commDo('folder', { in: COMM.folder, name: v.name }), 'Folder created'); } },
  ]);
};
/** What can be done to a document; opened: it is on the screen. */
function commFileMenu(btn, f, edit = COMM.list?.edit, opened = false) {
  const after = run => async () => { const ok = await run(); if (opened && ok !== undefined) commOpen(f.id); };
  openRowMenu(btn, [
    ...(opened ? [] : [{ label: t('Open'), run: () => { location.hash = '#commons/doc/' + f.id; } }]),
    { label: t('Download'), href: `api/commons/download/${f.id}`, download: f.name },
    { label: t('Copy to my documents'), run: () => commTake(f) },
    ...(edit ? [{ sep: true },
      { label: t('Rename'), run: after(async () => { const v = await commAsk(t('Rename'), commField(t('Name'), 'name', f.name), t('Rename')); if (v) return commAct(() => commDo('rename', { id: f.id, name: v.name }), 'Renamed'); }) },
      { label: t('Move to…'), run: after(async () => { const to = await commPick(t('Move “{name}”', { name: f.name }), t('Move here'), f.folder).catch(e => toast(e.message)); if (to) return commAct(() => commDo('move', { id: f.id, folder: to }), 'Moved.'); }) },
      { sep: true },
      { label: t('Delete'), danger: true, run: async () => {
        if (!confirm(t('Delete “{name}” for everyone? It stays in the trash for 30 days.', { name: f.name }))) return;
        if (await commAct(() => commDo('delete', { id: f.id }), 'Moved to the trash') && opened) commGo(f.folder);
      } }] : []),
  ]);
}
async function commTake(f) {
  const v = await commAsk(t('Copy to my documents'), commField(t('Folder'), 'folder', '/Inbox'), t('Copy'), { text: t('The copy is yours: what your colleagues change afterwards is not in it.') });
  if (v) try { const r = await commDo('take', { id: f.id, folder: v.folder }); toast(t('Copied to {folder}', { folder: r.folder })); } catch (e) { toast(e.message); }
}
/** One of my documents, put in the common library. */
async function commPut(f) {
  try {
    const to = await commPick(t('Put “{name}” in the common library', { name: f.name }), t('Put here'));
    if (!to) return;
    await commDo('put', { file: f.id, folder: to }); toast(t('A copy is now in {folder}: your colleagues who may open this folder see it.', { folder: to }));
  } catch (e) { toast(e.message); }
}

// ---- folders ----
function commFolderMenu(btn, path) {
  const top = COMM.home.folders.find(f => f.path === path), name = path.split('/').pop();
  openRowMenu(btn, [
    { label: t('Open'), run: () => commGo(path) },
    ...(top ? [{ label: t('Who may open it…'), run: () => commShare(top) }] : []),
    { label: t('Rename'), run: async () => { const v = await commAsk(t('Rename'), commField(t('Name'), 'name', name), t('Rename')); if (v) commAct(() => commDo('folder-rename', { folder: path, name: v.name }), 'Renamed'); } },
    { sep: true },
    { label: t('Delete'), danger: true, run: () => { if (confirm(t('Delete the folder “{name}” and all its documents, for everyone? They stay in the trash for 30 days.', { name }))) commAct(() => commDo('folder-delete', { folder: path }), 'Moved to the trash'); } },
  ]);
}
