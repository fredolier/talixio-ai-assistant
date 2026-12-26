// The library: folders, tree, pins, preview pane, trash, recent changes.

// ---- library ----
const KIND_LABEL = { pdf: 'PDF', office: 'DOC', text: 'TXT', audio: 'AUD', image: 'IMG', other: 'FILE' };
const FOLDER_SVG = icon('folder');
const fmtSize = b => { const nf1 = new Intl.NumberFormat(LOCALE.length ? LOCALE : 'en-US', { maximumFractionDigits: 1, minimumFractionDigits: 1 }), fr = LANG === 'fr'; // "60 o", "1,2 Mo" in French (audit U18)
  return b < 1024 ? b + (fr ? ' o' : ' B') : b < 1048576 ? Math.round(b / 1024) + (fr ? ' ko' : ' KB') : nf1.format(b / 1048576) + (fr ? ' Mo' : ' MB'); };
const fmtDate = ts => new Date(ts * 1000).toLocaleDateString(LOCALE, { day: 'numeric', month: 'short', year: 'numeric' });
const joinPath = (folder, name) => (folder === '/' ? '' : folder) + '/' + name;
const lib = { folder: '/', tree: [], timer: null, file: null, inline: null, picked: new Set(), pickedF: new Set(), flat: false, last: null, rows: [] };
/** Column sort of the folder view (this browser). k: name | kind | size | changed | by; d: 1 up, -1 down. */
lib.sort = (() => { try { const v = JSON.parse(localStorage.getItem(LSK + 'talixio.lib.sort') || ''); if (['name', 'kind', 'size', 'changed', 'by'].includes(v.k)) return { k: v.k, d: v.d === -1 ? -1 : 1 }; } catch {} return { k: 'name', d: 1 }; })();
/** Filters on the folder's files (this visit only) and the grouping (kept on this device). */
lib.filter = { kind: '', when: '', state: '' };
lib.group = (() => { try { const g = localStorage.getItem(LSK + 'talixio.lib.group'); return ['kind', 'date'].includes(g) ? g : ''; } catch { return ''; } })();
lib.view = (() => { try { const v = localStorage.getItem(LSK + 'talixio.lib.view'); return ['list', 'tiles'].includes(v) ? v : 'details'; } catch { return 'details'; } })();
const isPhone = () => matchMedia('(max-width:760px)').matches;
const libSearch = { ctl: null, q: '', folder: '/', results: null, phase: '' };

function libFolderFromHash() {
  const m = location.hash.match(/^#library(\/.*)?$/);
  return m ? (m[1] ? decodeURIComponent(m[1]) : '/') : null; // '#library' alone is the top of the library
}
/** /FAQ and below: the notes about Talixio, kept up to date by each version. */
const isReadonly = p => p === '/FAQ' || (p || '').startsWith('/FAQ/');
lib.depth = 0; lib.goingBack = false;
const libTreeShown = () => { let v = null; try { v = localStorage.getItem(LSK + 'talixio.lib.tree'); } catch {} return v === null ? innerWidth >= (lib.preview && !isPhone() ? 1500 : 1100) : v === '1'; };
function libTreeApply() { const on = libTreeShown() && !isPhone(); document.querySelector('#view-library .lib')?.classList.toggle('no-tree', !on); const b = $('#lib-tree-btn'); b.setAttribute('aria-pressed', on); b.classList.toggle('on', on); }
$('#lib-tree-btn').onclick = () => { try { localStorage.setItem(LSK + 'talixio.lib.tree', libTreeShown() ? '0' : '1'); } catch {} libTreeApply(); };
window.addEventListener('resize', () => { if (!$('#view-library').hidden) libTreeApply(); });
lib.preview = (() => { try { return localStorage.getItem(LSK + 'talixio.lib.preview') === '1'; } catch { return false; } })();
lib.cur = null; // the file shown in the preview pane
const libPrevOn = () => lib.preview && !isPhone();
function libPrevApply() {
  const on = libPrevOn(), box = $('#view-library .lib');
  box.classList.toggle('has-prev', on); $('#lib-prev').hidden = !on;
  const b = $('#lib-prev-btn'); b.setAttribute('aria-pressed', on); b.classList.toggle('on', on);
  $('#lib-list').querySelectorAll('.lib-row[data-id]').forEach(r => r.classList.toggle('cur', on && +r.dataset.id === lib.cur));
  if (on) libPrevFill();
}
$('#lib-prev-btn').onclick = () => { lib.preview = !lib.preview; try { localStorage.setItem(LSK + 'talixio.lib.preview', lib.preview ? '1' : '0'); } catch {} libTreeApply(); libPrevApply(); };
let libPrevSeq = 0;
async function libPrevFill() {
  const box = $('#lib-prev'), seq = ++libPrevSeq;
  const f = lib.data?.files?.find(x => x.id === lib.cur);
  if (!f) { box.innerHTML = `<p class="lib-prev-empty">${esc(t('Select a file to see it here.'))}</p>`; return; }
  const shown = f.kind === 'image' || f.kind === 'pdf' || f.kind === 'office';
  box.innerHTML = `<div class="lib-prev-top">${shown ? `<img src="api/files/${f.id}/thumb" alt="">` : f.kind === 'audio' ? `<audio controls preload="none" src="${esc(fileUrl(f))}"></audio>` : `<span class="ico big">${esc(fileLabel(f))}</span>`}</div>`
    + `<h3 class="no-i18n">${esc(f.name)}</h3>`
    + `<dl><dt>${esc(t('Type'))}</dt><dd>${esc(fileLabel(f))}</dd><dt>${esc(t('Size'))}</dt><dd>${esc(fmtSize(f.size))}</dd><dt>${esc(t('Modified'))}</dt><dd>${esc(fmtDayTime(f.changed || f.created))}</dd>`
    + (f.changed_by ? `<dt>${esc(t('By'))}</dt><dd class="no-i18n">${esc(byWho(f.changed_by))}</dd>` : '') + `<dt>${esc(t('Folder'))}</dt><dd class="no-i18n">${esc(f.folder)}</dd></dl>`
    + `<div class="lib-prev-act"><button type="button" class="btn small btn-primary" data-open>${esc(t('Open'))}</button><button type="button" class="btn small" data-full>${icon('maximize')}${esc(t('Full screen'))}</button><a class="btn small" href="${esc(fileUrl(f))}?download=1" download="${esc(f.name)}">${esc(t('Download'))}</a></div>`
    + (['text', 'office', 'pdf'].includes(f.kind) || f.note ? '<pre class="lib-prev-text" hidden></pre>' : '');
  box.querySelector('[data-open]').onclick = () => openFile(f.id);
  box.querySelector('[data-full]').onclick = () => openFile(f.id, { full: true });
  box.querySelector('img')?.addEventListener('error', e => e.target.replaceWith(Object.assign(document.createElement('span'), { className: 'ico big', textContent: fileLabel(f) })));
  const pre = box.querySelector('.lib-prev-text');
  if (pre && f.status !== 'failed') {
    try { const d = await api(`api/files/${f.id}/text`); if (seq !== libPrevSeq || !d.text) return; pre.textContent = d.text.slice(0, 1500) + (d.text.length > 1500 ? '…' : ''); pre.hidden = false; } catch {}
  }
}
function libCur(id) { lib.cur = id; libPrevApply(); }
window.addEventListener('resize', () => { if (!$('#view-library').hidden) libPrevApply(); });
function libUp() { if (lib.folder !== '/') libGo(lib.folder.split('/').slice(0, -1).join('/') || '/'); }
$('#lib-up').onclick = libUp;
$('#lib-back').onclick = () => { if (lib.depth > 0) { lib.goingBack = true; history.back(); } };
function libNavUpdate() { $('#lib-up').disabled = lib.folder === '/'; $('#lib-back').disabled = lib.depth <= 0; libTreeApply(); }
function libGo(folder) { location.hash = '#library' + (folder === '/' ? '' : folder.split('/').map(encodeURIComponent).join('/')); }

async function loadLibrary() {
  const was = lib.folder;
  lib.folder = libFolderFromHash() || '/';
  if (was !== undefined && was !== lib.folder) { lib.depth = Math.max(0, lib.depth + (lib.goingBack ? -1 : 1)); } lib.goingBack = false;
  if (was !== undefined && was !== lib.folder && (libSearch.phase || libRegex.on)) libSearchClose(); // another folder: its content, not old results
  if (was !== undefined && was !== lib.folder) lib.flat = false; // 'everything below' belongs to the folder it was asked in
  const [tree, list] = await Promise.all([api('api/library/tree'), api('api/library?folder=' + encodeURIComponent(lib.folder) + (lib.flat ? '&flat=1' : ''))]);
  lib.tree = tree.tree; lib.trash = tree.stats.trash || 0; libChanges(tree.unseen || 0); lib.shared = list.shared; lib.guests = list.guests;
  lib.level = list.level || 'internal';
  if (was !== lib.folder) lib.filter = { kind: '', when: '', state: '' }; // a filter belongs to the folder it was set in
  lib.folder = list.folder; lib.readonly = !!list.readonly;
  libNavUpdate();
  if (lib.cur != null && !list.files.some(x => x.id === lib.cur)) lib.cur = null;
  $('#lib-add').hidden = lib.readonly;
  const st = list.stats;
  if (st.files) {
    const full = `${nf.format(st.files)} files · ${fmtSize(st.bytes)}${st.failed ? ' ' + t('· {a} unreadable', { a: st.failed }) : ''}. ${st.pending ? t('Reading {a} new file{b} to index…', { a: st.pending, b: st.pending > 1 ? 's' : '' }) : t('Everything is searchable, by you and by the assistant.')}`;
    const short = t('{a} files · {b}', { a: nf.format(st.files), b: fmtSize(st.bytes) }) + (st.failed ? ' ' + t('· {a} unreadable', { a: st.failed }) : '') + (st.pending ? ' · ' + t('{a} reading…', { a: st.pending }) : '');
    $('#lib-stats').innerHTML = `<span class="stats-full">${esc(full)}</span><span class="stats-short">${esc(short)}</span>`;
    $('#lib-stats').setAttribute('aria-label', full);
  } else { $('#lib-stats').textContent = t('Your documents, notes and recordings. Everything is searchable, by you and by the assistant.'); $('#lib-stats').removeAttribute('aria-label'); }
  $('#folder-list').innerHTML = lib.tree.map(t => `<option value="${esc(t.path)}">`).join('');
  await libFavsLoad(); // 1.93.0: once per page
  renderTree(); renderCrumbs(); renderList(list); libSelUpdate();
  if (!libSearch.phase && !libRegex.on) { $('#lib-results').hidden = true; $('#lib-list').hidden = false; } // no search: show the folder
  // the Library tab reopens the last folder; the breadcrumb's "Library" goes to the top
  document.querySelectorAll('a[data-view=library]').forEach(a => { a.href = '#library' + (lib.folder === '/' ? '' : lib.folder.split('/').map(encodeURIComponent).join('/')); });
  $('#lib-scope-label').textContent = lib.folder === '/' ? 'this folder only' : `only in ${lib.folder.split('/').pop()}`;
  $('#lib-scope').closest('label').hidden = lib.folder === '/';
  clearTimeout(lib.timer);
  if (list.files.some(f => f.status === 'pending' || f.status === 'processing')) lib.timer = setTimeout(() => { if (!$('#view-library').hidden) loadLibrary().catch(() => {}); }, 4000);
}

/** Folders opened in the tree (this browser); the current folder's parents are always open. */
const treeOpen = (() => { try { return new Set(JSON.parse(localStorage.getItem(LSK + 'talixio.tree.open') || '[]')); } catch { return new Set(); } })();
const saveTreeOpen = () => { try { localStorage.setItem(LSK + 'talixio.tree.open', JSON.stringify([...treeOpen])); } catch {} };
/** 1.93.0: favourites (folders and files) and the files opened lately, kept on the server (api/library/favs, recents), so
 *  they follow the person from one browser to another. Folders pinned on this device before 1.93.0 are sent there once. */
lib.favs = []; lib.recents = [];
let libFavsReady = null;
function libFavsLoad() {
  return libFavsReady ||= (async () => {
    try {
      const old = JSON.parse(localStorage.getItem(LSK + 'talixio.lib.pins') || '[]');
      if (Array.isArray(old) && old.length) {
        await post('api/library/favs', { add: old.filter(x => typeof x === 'string').map(folder => ({ folder })) });
        localStorage.removeItem(LSK + 'talixio.lib.pins');
      }
    } catch {}
    try {
      const [a, b] = await Promise.all([api('api/library/favs'), api('api/library/recents')]); lib.favs = a.items;
      // 1.163.0: a file opened while this list was on its way is newer than it (explorer 193's Ctrl+P check, flaky in CI):
      // the server's list goes under what was opened here, not over it
      const here = lib.recents; lib.recents = [...here, ...b.items.filter(x => !here.some(y => y.id === x.id))].slice(0, 20);
    }
    catch { libFavsReady = null; }
  })();
}
const libPinned = p => lib.favs.some(x => !x.id && x.folder === p);
const libFaved = id => lib.favs.some(x => x.id === id);
async function libFavSet(what, on) {
  try { lib.favs = (await post('api/library/favs', { [on ? 'add' : 'remove']: what })).items; } catch (e) { toast(e.message); return; }
  if (lib.tree) renderTree();
}
async function libTogglePin(p) { const on = !libPinned(p); await libFavSet({ folder: p }, on); toast(on ? t('Pinned to the tree') : t('Unpinned')); }
async function libToggleFav(f) { const on = !libFaved(f.id); await libFavSet({ file: f.id }, on); toast(on ? t('Added to the favourites') : t('Removed from the favourites')); }
/** The file was opened: first of the recent files, here and on the server. */
function libOpened(f) {
  lib.recents = [{ id: f.id, name: f.name, folder: f.folder, kind: f.kind }, ...lib.recents.filter(x => x.id !== f.id)].slice(0, 20);
  post('api/library/opened', { id: f.id }).catch(() => {});
  if (lib.tree && !$('#view-library').hidden) renderTree();
}
const libPinItem = p => ({ label: libPinned(p) ? t('Unpin from the tree') : t('Pin to the tree'), run: () => libTogglePin(p) });

function renderTree() {
  const nav = $('#lib-tree');
  const total = lib.tree.filter(t => t.depth === 1).reduce((a, t) => a + t.total, 0);
  const parentOf = p => p.slice(0, p.lastIndexOf('/')) || '/';
  const hasKids = new Set(lib.tree.map(t => parentOf(t.path)));
  for (let p = lib.folder; p !== '/'; p = parentOf(p)) if (p !== lib.folder) treeOpen.add(p); // the way to the current folder
  const shown = t => { for (let p = parentOf(t.path); p !== '/'; p = parentOf(p)) if (!treeOpen.has(p)) return false; return true; };
  const changes = `<a href="#" class="tree-changes" data-changes title="${esc(t('What was created or changed lately, and by whom'))}">${icon('history')}<span>${esc(t('Recent changes'))}</span>${lib.unseen ? `<b class="tree-new" aria-label="${esc(t('{n} not opened since', { n: lib.unseen }))}">${lib.unseen > 99 ? '99+' : lib.unseen}</b>` : ''}</a>`;
  const row = (path, name, depth, count, kids) => `<div class="tree-row${path === lib.folder ? ' active' : ''}" style="padding-left:${(depth - 1) * 14}px">`
    + (kids ? `<button class="tw${treeOpen.has(path) ? ' open' : ''}" type="button" data-toggle="${esc(path)}" aria-expanded="${treeOpen.has(path)}" aria-label="${esc(t(treeOpen.has(path) ? 'Fold {name}' : 'Unfold {name}', { name }))}">${icon('chevron-right')}</button>` : '<span class="tw"></span>')
    + `<a href="#" data-path="${esc(path)}" class="${path === lib.folder ? 'active' : ''}">${icon('folder')}<span>${esc(name)}</span>${count ? `<small>${count}</small>` : ''}</a></div>`;
  const pins = lib.favs.filter(x => x.id ? true : lib.tree.some(y => y.path === x.folder)); // a deleted folder just disappears from the list
  const recents = lib.recents.slice(0, 5);
  const anyOpen = lib.tree.some(t => treeOpen.has(t.path) && hasKids.has(t.path));
  const fileRow = (x, cls, extra = '') => `<div class="tree-row ${cls}"><span class="tw"></span><a href="#file/${x.id}" data-open-file="${x.id}" class="${lib.file?.id === x.id ? 'active' : ''}" title="${esc(x.folder + '/' + x.name)}">${icon({ xls: 'file-spreadsheet', img: 'image', pdf: 'file' }[fileFt(x)] || 'file-text')}<span class="no-i18n">${esc(x.name)}</span></a>${extra}</div>`;
  nav.innerHTML = `<div class="tree-head"><a href="#" data-path="/" class="${lib.folder === '/' ? 'active' : ''}">${icon('folder')}<span>${esc(t('All files'))}</span>${total ? `<small>${total}</small>` : ''}</a>`
    + (anyOpen ? `<button class="tw fold-all" type="button" data-fold-all title="${esc(t('Fold every folder'))}" aria-label="${esc(t('Fold every folder'))}">${icon('chevrons-up-down')}</button>` : '') + '</div>' + changes
    + (pins.length ? `<div class="tree-pins tree-favs" role="group" aria-label="${esc(t('Favourites'))}"><div class="tree-pins-head">${esc(t('Favourites'))}</div>${pins.map(x => !x.id
      ? `<div class="tree-row pin"><span class="tw"></span><a href="#" data-path="${esc(x.folder)}" class="${x.folder === lib.folder ? 'active' : ''}" title="${esc(x.folder)}">${icon('star')}<span class="no-i18n">${esc(x.name)}</span></a><button type="button" class="tw unpin" data-unpin="${esc(x.folder)}" aria-label="${esc(t('Unpin from the tree'))}" title="${esc(t('Unpin from the tree'))}">${icon('x')}</button></div>`
      : fileRow(x, 'pin', `<button type="button" class="tw unpin" data-unfav="${x.id}" aria-label="${esc(t('Remove from the favourites'))}" title="${esc(t('Remove from the favourites'))}">${icon('x')}</button>`)).join('')}</div>` : '')
    + (recents.length ? `<div class="tree-pins tree-recents" role="group" aria-label="${esc(t('Opened lately'))}"><div class="tree-pins-head">${esc(t('Opened lately'))}</div>${recents.map(x => fileRow(x, 'recent')).join('')}</div>` : '')
    + lib.tree.filter(shown).map(x => row(x.path, x.name, x.depth, x.total, hasKids.has(x.path))).join('')
    + `<a href="#" class="tree-trash" data-trash title="${esc(t('Deleted files, kept {n} days', { n: 30 }))}">${icon('trash-2')}<span>${esc(t('Trash'))}</span>${lib.trash ? `<small>${lib.trash}</small>` : ''}</a>`;
  nav.querySelectorAll('[data-unpin]').forEach(b => b.onclick = () => libTogglePin(b.dataset.unpin));
  nav.querySelectorAll('[data-unfav]').forEach(b => b.onclick = () => libFavSet({ file: +b.dataset.unfav }, false));
  nav.querySelectorAll('[data-open-file]').forEach(a => a.onclick = e => { e.preventDefault(); openFile(+a.dataset.openFile); });
  nav.querySelector('[data-changes]').onclick = e => { e.preventDefault(); showLibRecent(); };
  nav.querySelector('[data-trash]').onclick = e => { e.preventDefault(); showLibTrash(); };
  nav.querySelectorAll('a[data-path]').forEach(a => {
    a.onclick = e => { e.preventDefault(); libGo(a.dataset.path); };
    dropTarget(a, a.dataset.path);
  });
  nav.querySelectorAll('[data-toggle]').forEach(b => {
    b.onclick = () => { const p = b.dataset.toggle; if (treeOpen.has(p)) { for (const x of [...treeOpen]) if (x === p || x.startsWith(p + '/')) treeOpen.delete(x); } else treeOpen.add(p); saveTreeOpen(); renderTree(); };
    let timer; // dragging a file over a folded folder opens it
    b.parentElement.addEventListener('dragenter', () => { if (!treeOpen.has(b.dataset.toggle)) timer = setTimeout(() => { treeOpen.add(b.dataset.toggle); saveTreeOpen(); renderTree(); }, 700); });
    b.parentElement.addEventListener('dragleave', () => clearTimeout(timer));
  });
  nav.querySelector('[data-fold-all]')?.addEventListener('click', () => { treeOpen.clear(); saveTreeOpen(); renderTree(); });
}

function renderCrumbs() {
  const parts = lib.folder === '/' ? [] : lib.folder.slice(1).split('/');
  const items = [['/', 'Library'], ...parts.map((p, i) => ['/' + parts.slice(0, i + 1).join('/'), p])];
  $('#lib-crumbs').innerHTML = items.map(([path, name]) => `<li><a href="#" data-path="${esc(path)}">${esc(name)}</a></li>`).join('');
  $('#lib-crumbs').querySelectorAll('a').forEach(a => { a.onclick = e => { e.preventDefault(); libGo(a.dataset.path); }; dropTarget(a, a.dataset.path); });
  if (lib.level && lib.level !== 'internal') $('#lib-crumbs').insertAdjacentHTML('beforeend', `<li class="lvl-crumb"><span class="privacy-badge ${lib.level}">${BADGE_SVG}<span>${LEVELS[lib.level].label}</span></span></li>`);
}

/** The ⋮ of the toolbar: what you can do with the folder you are in, and how its list is ordered. */
function libFolderToolsMenu(btn) {
  const folder = lib.folder, name = folder === '/' ? 'Library' : folder.split('/').pop();
  const zipName = name + '-' + new Date().toLocaleDateString('sv-SE') + '.zip';
  const owner = folder !== '/' && state.spaces.find(x => x.id && x.folder === folder);
  const ask = () => { location.hash = '#chat'; const i = $('#input'); i.value = folder === '/' ? 'From my library: ' : `From my documents in ${folder}: `; autosize(); i.focus(); saveDraft(); };
  const sortItem = (k, label) => ({ label: (lib.sort.k === k ? '✓ ' : '') + t(label), run: () => libSortBy(k, lib.sort.k === k ? lib.sort.d : 1) });
  const items = [
    { label: folder === '/' ? t('Ask about my library') : t('Ask about this folder'), run: ask },
    ...(folder === '/' ? [] : [libPinItem(folder)]),
    ...(folder === '/' || lib.readonly ? [] : [owner ? { label: t('Open space'), run: () => { location.hash = '#chat/' + owner.slug; } } : { label: t('New space here'), run: () => openSpaceEditor(null, { folder, name }) }]),
    { label: t('Download zip'), href: `api/library/zip?folder=${encodeURIComponent(folder)}`, download: zipName },
    ...(folder === '/' || lib.readonly ? [] : [
      ...(houseRules().includes('sharing') ? [] : [{ label: t('Share…'), run: () => openShare({ folder }, name) }]),
      ...(lib.guests ? [{ label: t('Invite someone to this folder…'), run: () => openGuests(folder) }] : []),
      { label: t('Rename or move'), run: () => libInline(folder, t('Folder path'), async v => { const { folder: nf } = await post('api/library/folder/move', { from: folder, to: v }); toast(t('Folder renamed')); libGo(nf); }) },
    ]),
    { sep: true },
    { label: t('Sort by'), head: true },
    sortItem('name', 'Name'), sortItem('kind', 'Type'), sortItem('size', 'Size'), sortItem('changed', 'Modified'),
    { sep: true },
    ...(houseRules().includes('sharing') ? [] : [{ label: t('Shares'), run: () => openSharesManager() }]),
    ...(lib.guests ? [{ label: t('People invited'), run: () => openGuests() }] : []),
    { label: t('Recent changes'), run: () => showLibRecent() },
    { label: lib.trash ? t('Trash ({n})', { n: lib.trash }) : t('Trash'), run: () => showLibTrash() },
    ...(folder === '/' || lib.readonly ? [] : [{ sep: true }, { label: t('Delete this folder'), danger: true, run: () => {
      const node = lib.tree.find(x => x.path === folder), n = node ? node.total : 0;
      libConfirm(btn, n ? t('Delete {name} with its {n} files?', { name, n }) : t('Delete {name}?', { name }), async () => {
        try { const r = await post('api/library/folder/delete', { path: folder, recursive: true }); toast(r.deleted_files ? t('Folder moved to the trash: restorable for {n} days', { n: 30 }) : t('Folder deleted')); libGo(folder.split('/').slice(0, -1).join('/') || '/'); } catch (err) { toast(err.message); }
      });
    } }]),
  ];
  openRowMenu(btn, items);
}
/** A destructive action needs a second, explicit click: a small bar under the toolbar. */
function libConfirm(anchor, message, onYes) {
  document.querySelector('.lib-confirm')?.remove();
  const bar = document.createElement('div'); bar.className = 'lib-confirm'; bar.setAttribute('role', 'alertdialog');
  bar.innerHTML = `<span></span><span class="spacer"></span><button class="btn small danger" type="button" data-y>${esc(t('Delete'))}</button><button class="btn small" type="button" data-n>${esc(t('Cancel'))}</button>`;
  bar.firstElementChild.textContent = message;
  bar.querySelector('[data-n]').onclick = () => bar.remove();
  bar.querySelector('[data-y]').onclick = () => { bar.remove(); onYes(); };
  $('#lib-toolbar').after(bar); bar.querySelector('[data-n]').focus();
}
function libSortBy(k, d) {
  lib.sort = { k, d }; try { localStorage.setItem(LSK + 'talixio.lib.sort', JSON.stringify(lib.sort)); } catch {}
  libViewRefresh();
}


/** The library's trash: files and folders deleted in the last 30 days, restorable where they were. */
async function showLibTrash() {
  const d = $('#trash-dialog');
  const { items, days } = await api('api/library/trash');
  const left = until => Math.max(0, Math.ceil((until - Date.now() / 1000) / 86400));
  $('#trash-note').textContent = items.length ? t('Deleted files stay here {n} days, then are deleted for good. They are not searched meanwhile.', { n: days }) : '';
  $('#trash-list').innerHTML = items.length ? items.map((x, i) => {
    const when = t('deleted {date}, {n} days left', { date: fmtDate(x.deleted_at), n: left(x.until) });
    return x.type === 'file'
      ? `<div class="trash-item">${CITE_SVG}<b>${esc(x.name)}</b><button class="btn small" type="button" data-i="${i}">${esc(t('Restore'))}</button>
          <span class="muted small">${esc(t('from {folder}', { folder: x.folder }))} · ${esc(fmtSize(x.size))} · ${esc(when)}</span></div>`
      : `<div class="trash-item">${icon('folder')}<b>${esc(x.path)}</b><button class="btn small" type="button" data-i="${i}">${esc(t('Restore'))}</button>
          <span class="muted small">${esc(t(x.files === 1 ? 'folder with 1 file' : 'folder with {n} files', { n: x.files }))} (${esc(x.names.join(', '))}${x.files > x.names.length ? ', …' : ''}) · ${esc(fmtSize(x.size))} · ${esc(when)}</span></div>`;
  }).join('') : `<p class="muted">${esc(t('The trash is empty.'))}</p>`;
  $('#trash-list').querySelectorAll('[data-i]').forEach(b => b.onclick = async () => {
    const x = items[+b.dataset.i];
    try {
      const r = await post('api/library/trash/restore', x.type === 'file' ? { id: x.id } : { folder: x.path, at: x.deleted_at });
      toast(t('Restored to {folder}', { folder: r.folder })); showLibTrash(); loadLibrary();
    } catch (e) { toast(e.message); }
  });
  const empty = $('#trash-empty');
  empty.hidden = !items.length; empty.dataset.confirm = ''; empty.textContent = t('Empty the trash');
  empty.onclick = async () => {
    if (empty.dataset.confirm !== '1') { empty.dataset.confirm = '1'; empty.textContent = t('Delete them for good?'); return; }
    try { const r = await post('api/library/trash/empty'); toast(t('{n} files deleted for good', { n: r.deleted })); showLibTrash(); loadLibrary(); } catch (e) { toast(e.message); }
  };
  $('#trash-close').onclick = () => d.close();
  if (!d.open) d.showModal();
}

// ---- recent changes: what was created or changed lately, and by whom ----
const RECENT_RANGES = [[1, 'Last hour'], [24, 'Today'], [48, '2 days'], [168, '7 days']];
const RECENT_BY = { you: 'you', agent: 'an agent', assistant: 'the assistant', routine: 'a routine', webdav: 'the network drive', share: 'a share' };
let recentHours = (() => { let h = 0; try { h = +localStorage.getItem(LSK + 'talixio.lib.recent'); } catch {} return RECENT_RANGES.some(([x]) => x === h) ? h : 24; })(); // the period last chosen (this browser)
/** 1.235.0: the toolbar's « Recent changes » and the tree's first entry count what others changed in 7 days and you have not opened. */
function libChanges(n) {
  lib.unseen = n;
  const b = $('#lib-changes'), label = t('Recent changes') + (n ? ' · ' + t('{n} not opened since', { n }) : '');
  b.title = label; b.setAttribute('aria-label', label); b.querySelector('b').textContent = n > 99 ? '99+' : n || ''; b.querySelector('b').hidden = !n;
}
$('#lib-changes').onclick = () => showLibRecent();
/** The count again after something was marked as seen in the dialog. */
async function libChangesRefresh() {
  try { libChanges((await api('api/library/tree')).unseen || 0); if (lib.tree) renderTree(); } catch {}
}
async function showLibRecent(hours = recentHours) {
  const d = $('#recent-dialog');
  recentHours = hours; try { localStorage.setItem(LSK + 'talixio.lib.recent', String(hours)); } catch {}
  let r;
  try { r = await api('api/library/recent?hours=' + hours); } catch (e) { toast(e.message); return; }
  $('#recent-range').innerHTML = RECENT_RANGES.map(([h, l]) => `<button class="rchip${h === hours ? ' on' : ''}" type="button" data-h="${h}" aria-pressed="${h === hours}">${esc(t(l))}</button>`).join('');
  $('#recent-range').querySelectorAll('[data-h]').forEach(b => b.onclick = () => showLibRecent(+b.dataset.h));
  const muted = new Set(r.muted);
  $('#recent-list').innerHTML = r.items.length ? r.items.map((x, i) => {
    const what = t(x.change === 'created' ? 'created by {who}' : x.change === 'changed' ? 'changed by {who}' : x.change === 'moved' ? 'moved by {who}' : x.change === 'renamed' ? 'renamed by {who}' : 'restored by {who}', { who: byWho(x.changed_by) });
    return `<div class="trash-item recent-item${x.unseen ? ' unseen' : ''}">${CITE_SVG}<a href="#file/${x.id}" data-open="${i}"><b>${x.unseen ? '<span class="dot" title="' + esc(t('not opened since')) + '"></span>' : ''}${esc(x.name)}</b></a>
      <span class="row">${x.unseen ? `<button class="btn small" type="button" data-ack="${x.id}" title="${esc(t('Mark this change as seen'))}">${esc(t('Acknowledge'))}</button>` : ''}<button class="btn small btn-quiet" type="button" data-mute="${esc(x.folder)}" title="${esc(t('Notifications for this folder'))}">${esc(t(muted.has(x.folder) ? 'Notify again' : 'Stop notifying'))}</button></span>
      <span class="muted small">${esc(x.folder)} · ${esc(what)} · ${esc(fmtTime(x.changed))}</span></div>`;
  }).join('') : `<p class="muted">${esc(t('Nothing created or changed in that time.'))}</p>`;
  $('#recent-list').querySelectorAll('[data-open]').forEach(a => a.onclick = e => { e.preventDefault(); d.close(); openCited(r.items[+a.dataset.open].id); });
  $('#recent-list').querySelectorAll('[data-ack]').forEach(b => b.onclick = async () => {
    try { await post('api/library/recent/seen', { id: +b.dataset.ack }); showLibRecent(); libChangesRefresh(); } catch (e) { toast(e.message); }
  });
  $('#recent-list').querySelectorAll('[data-mute]').forEach(b => b.onclick = async () => {
    const f = b.dataset.mute;
    try { await post('api/library/recent/settings', muted.has(f) ? { unmute: f } : { mute: f }); showLibRecent(); } catch (e) { toast(e.message); }
  });
  $('#recent-muted').textContent = r.muted.length ? t('No notifications for: {list}', { list: r.muted.join(', ') }) : '';
  const sel = $('#recent-notify'); sel.value = r.notify;
  sel.onchange = async () => { try { await post('api/library/recent/settings', { notify: sel.value }); toast(t('Saved')); } catch (e) { toast(e.message); } };
  $('#recent-seen').onclick = async () => { try { await post('api/library/recent/seen'); showLibRecent(); libChangesRefresh(); } catch (e) { toast(e.message); } };
  $('#recent-close').onclick = () => d.close();
  if (!d.open) d.showModal();
}
