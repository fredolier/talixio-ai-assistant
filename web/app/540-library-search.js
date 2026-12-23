// The library's buttons and its search, regular expressions included.

// tapping the Library tab while already in the library goes back to the top
document.querySelectorAll('.rail a[data-view=library]').forEach(a => a.addEventListener('click', e => {
  if (!$('#view-library').hidden) { e.preventDefault(); libGo('/'); }
}));
$('#lib-upload-input').onchange = e => { libUpload([...e.target.files]); e.target.value = ''; };
// one "＋ New" menu: everything that adds something to the folder
const libNewFolder = () => libInline(lib.folder === '/' ? '/' : lib.folder + '/', 'New folder path, e.g. /Clients/Alice', async v => {
  const { folder } = await post('api/library/folder', { path: v }); toast('Folder created'); libGo(folder);
});
$('#lib-add').onclick = e => {
  e.stopPropagation();
  if (lib.readonly) return;
  openRowMenu(e.currentTarget, [
    { label: t('Upload'), run: () => $('#lib-upload-input').click() },
    { label: t('New file…'), run: () => newFileDialog() },
    { label: t('New note'), run: () => newNote() },
    { label: t('New folder'), run: libNewFolder },
  ]);
};
$('#lib-folder-menu').onclick = e => { e.stopPropagation(); libFolderToolsMenu(e.currentTarget); };
// the search field: a magnifier on a phone that opens over the toolbar; on a computer always there, its options shown while it is used
$('#lib-search-toggle').onclick = () => { $('#lib-search').classList.add('open'); $('#lib-q').focus(); };
$('#lib-q').addEventListener('blur', () => setTimeout(() => { const f = $('#lib-search'); if (!f.contains(document.activeElement) && !$('#lib-q').value) f.classList.remove('open'); }, 150));
$('#lib-inline-cancel').onclick = () => { $('#lib-inline').hidden = true; };
['dragover', 'dragenter'].forEach(t => $('#lib-main').addEventListener(t, e => { if (e.dataTransfer?.types.includes('Files')) { e.preventDefault(); $('#lib-main').classList.add('drag'); } }));
$('#lib-main').addEventListener('dragleave', e => { if (!$('#lib-main').contains(e.relatedTarget)) $('#lib-main').classList.remove('drag'); });
$('#lib-main').addEventListener('drop', e => { e.preventDefault(); $('#lib-main').classList.remove('drag'); libUpload([...(e.dataTransfer?.files || [])]); });
/**
 * Library search: keywords first (instant), then by meaning (slower: the local model), which completes the list.
 * One search at a time: a new one, another folder or Cancel stops it, and an answer that comes late is dropped.
 * While results are shown, the folder's list is hidden: never both.
 */
const SPIN_SVG = icon('loader-circle', 'spin');
function libSearchRender() {
  const box = $('#lib-results'), { q, folder, phase } = libSearch;
  box.hidden = false; $('#lib-list').hidden = true; box.innerHTML = '';
  const where = folder !== '/' ? ' ' + t('in {folder}', { folder }) : '';
  const head = document.createElement('div'); head.className = 'search-head';
  const names = libSearch.names || { files: [], folders: [] };
  const byName = new Set(names.files.map(f => f.id));
  const results = libSearch.results?.filter(r => !byName.has(r.id)); // a file found by its name is listed once
  const n = (results?.length || 0) + names.files.length + names.folders.length;
  const found = () => n === 1 ? t('1 result for “{q}”', { q }) : t('{n} results for “{q}”', { n, q });
  const status = phase === 'quick' ? t('Searching for “{q}”…', { q }) + where
    : phase === 'meaning' ? (n ? found() : t('No word match for “{q}”', { q })) + where + ' · ' + t('looking by meaning…')
    : (n ? found() : t('Nothing found for “{q}”', { q })) + where + (phase === 'stopped' ? ' · ' + t('word matches only (stopped)') : '');
  head.innerHTML = `${phase === 'quick' || phase === 'meaning' ? SPIN_SVG : ''}<span class="small">${esc(status)}</span><span class="spacer"></span>`
    + (phase === 'quick' || phase === 'meaning' ? `<button class="btn small" type="button" data-a="stop">${esc(t('Cancel'))}</button>` : '')
    + `<button class="btn small btn-quiet" type="button" data-a="close">${esc(t('Close the search'))}</button>`;
  head.querySelector('[data-a=stop]')?.addEventListener('click', () => libSearchStop());
  head.querySelector('[data-a=close]').onclick = () => libSearchClose();
  box.append(head);
  if (names.files.length || names.folders.length) { // "where is…": matching names first
    const sub = document.createElement('div'); sub.className = 'search-sub muted small'; sub.textContent = t('By name'); box.append(sub);
    const list = document.createElement('div'); list.className = 'lib-list';
    for (const d of names.folders) {
      const el = document.createElement('a'); el.href = '#'; el.className = 'lib-row';
      el.innerHTML = `<span class="ico folder">${icon('folder')}</span><span class="name"><b>${esc(d.path.split('/').pop())}</b><span class="snippet">${esc(d.path)} · ${esc(d.total === 1 ? t('1 file') : t('{n} files', { n: d.total }))}</span></span>`;
      el.onclick = e => { e.preventDefault(); libSearchClose(); libGo(d.path); };
      list.append(el);
    }
    for (const f of names.files) list.append(fileRow({ ...f, size: 0, created: 0, status: 'ready' }, f.folder));
    box.append(list);
    if (results?.length) { const s2 = document.createElement('div'); s2.className = 'search-sub muted small'; s2.textContent = t('In the content'); box.append(s2); }
  }
  if (results?.length) {
    const list = document.createElement('div'); list.className = 'lib-list';
    for (const r of results) list.append(fileRow({ ...r, size: 0, created: 0, status: 'ready' }, `${joinPath(r.folder, r.name)} · ${r.snippet}`));
    box.append(list);
  }
}
/** Stop the running search; what was found so far stays (nothing yet: back to the folder). */
function libSearchStop() {
  if (!libSearch.ctl) return;
  libSearch.ctl.abort(); libSearch.ctl = null;
  if (libSearch.phase === 'quick') return libSearchClose();
  libSearch.phase = 'stopped'; libSearchRender();
}
/** Back to the folder's list. */
function libSearchClose() {
  libSearch.ctl?.abort(); libSearch.ctl = null; libSearch.phase = ''; libSearch.results = null; libSearch.names = null;
  libRegex.on = false; libRegex.picked = new Set();
  $('#lib-results').hidden = true; $('#lib-results').innerHTML = ''; $('#lib-list').hidden = false;
}

// Power search by name with a regular expression; results carry checkboxes and bulk actions (move, delete, zip).
const libRegex = { on: false, q: '', folder: '/', files: [], folders: [], picked: new Set() };
async function libRegexSearch(q, folder) {
  libSearch.phase = ''; // not the keyword/meaning flow
  Object.assign(libRegex, { on: true, q, folder, files: [], folders: [], picked: new Set() });
  const box = $('#lib-results'); box.hidden = false; $('#lib-list').hidden = true;
  box.innerHTML = `<div class="search-head"><span class="small">${esc(t('Searching names for /{q}/…', { q }))}</span></div>`;
  try {
    const r = await api(`api/library/find-regex?q=${encodeURIComponent(q)}&folder=${encodeURIComponent(folder)}`);
    libRegex.files = r.files; libRegex.folders = r.folders; libRegexRender();
  } catch (err) { box.innerHTML = `<div class="search-head"><span class="small error">${esc(err.message)}</span><span class="spacer"></span><button class="btn small btn-quiet" type="button" data-a="close">${esc(t('Close the search'))}</button></div>`; box.querySelector('[data-a=close]').onclick = libSearchClose; }
}
function libRegexRender() {
  const box = $('#lib-results'), { q, folder, files, folders, picked } = libRegex;
  box.hidden = false; $('#lib-list').hidden = true; box.innerHTML = '';
  const where = folder !== '/' ? ' ' + t('in {folder}', { folder }) : '';
  const n = files.length + folders.length;
  const head = document.createElement('div'); head.className = 'search-head';
  head.innerHTML = `<span class="small">${esc(n === 1 ? t('1 name matches /{q}/', { q }) : t('{n} names match /{q}/', { n, q }))}${esc(where)}</span><span class="spacer"></span>`
    + `<button class="btn small btn-quiet" type="button" data-a="close">${esc(t('Close the search'))}</button>`;
  head.querySelector('[data-a=close]').onclick = libSearchClose;
  box.append(head);
  if (!n) { const p = document.createElement('div'); p.className = 'placeholder'; p.textContent = t('No name matches /{q}/', { q }); box.append(p); return; }
  // bulk action bar (shown when at least one file is ticked)
  const bar = document.createElement('div'); bar.className = 'bulk-bar'; bar.hidden = !picked.size;
  bar.innerHTML = `<label class="small"><input type="checkbox" id="rx-all"> ${esc(t('All'))}</label><span class="small bulk-n"></span><span class="spacer"></span>`
    + `<button class="btn small" type="button" data-a="move">${esc(t('Move to…'))}</button>`
    + `<a class="btn small" data-a="zip">${esc(t('Download zip'))}</a>`
    + `<button class="btn small btn-quiet danger" type="button" data-a="del">${esc(t('Delete'))}</button>`;
  box.append(bar);
  const refreshBar = () => {
    bar.hidden = !picked.size; bar.querySelector('.bulk-n').textContent = picked.size ? t('{n} selected', { n: picked.size }) : '';
    const all = bar.querySelector('#rx-all'); all.checked = picked.size === files.length && files.length > 0; all.indeterminate = picked.size > 0 && picked.size < files.length;
    const zip = bar.querySelector('[data-a=zip]'); zip.href = `api/library/zip?folder=/&ids=${[...picked].join(',')}`; zip.setAttribute('download', 'library-selection.zip');
  };
  bar.querySelector('#rx-all').onchange = e => { picked.clear(); if (e.target.checked) for (const f of files) picked.add(f.id); box.querySelectorAll('.rx-pick').forEach(c => c.checked = e.target.checked); refreshBar(); };
  bar.querySelector('[data-a=move]').onclick = () => libInline('/', t('Move {n} files to which folder?', { n: picked.size }), async v => {
    const r = await post('api/files/bulk', { ids: [...picked], action: 'move', folder: v });
    toast(t('{n} moved', { n: r.done }) + (r.failed?.length ? ' · ' + r.failed.length + ' ' + t('failed') : '')); libRegexSearch(q, folder); loadLibrary();
  }, true);
  bar.querySelector('[data-a=del]').onclick = async ev => {
    const b = ev.currentTarget;
    if (b.dataset.c !== '1') { b.dataset.c = '1'; b.textContent = t('Delete {n}?', { n: picked.size }); return; }
    try { const r = await post('api/files/bulk', { ids: [...picked], action: 'delete' }); toast(t('{n} moved to the trash', { n: r.done })); libRegexSearch(q, folder); loadLibrary(); } catch (e) { toast(e.message); }
  };
  if (folders.length) {
    const sub = document.createElement('div'); sub.className = 'search-sub muted small'; sub.textContent = t('Folders'); box.append(sub);
    const list = document.createElement('div'); list.className = 'lib-list';
    for (const d of folders) {
      const el = document.createElement('a'); el.href = '#'; el.className = 'lib-row';
      el.innerHTML = `<span class="ico folder">${icon('folder')}</span><span class="name"><b>${esc(d.path.split('/').pop())}</b><span class="snippet">${esc(d.path)} · ${esc(d.total === 1 ? t('1 file') : t('{n} files', { n: d.total }))}</span></span>`;
      el.onclick = e => { e.preventDefault(); libSearchClose(); libGo(d.path); };
      list.append(el);
    }
    box.append(list);
  }
  if (files.length) {
    const sub = document.createElement('div'); sub.className = 'search-sub muted small'; sub.textContent = t('Files'); box.append(sub);
    const list = document.createElement('div'); list.className = 'lib-list';
    for (const f of files) {
      const wrap = document.createElement('div'); wrap.className = 'rx-item';
      const cb = document.createElement('input'); cb.type = 'checkbox'; cb.className = 'rx-pick'; cb.checked = picked.has(f.id);
      cb.onclick = e => { e.stopPropagation(); cb.checked ? picked.add(f.id) : picked.delete(f.id); refreshBar(); };
      const row = fileRow({ ...f, created: 0, status: 'ready' }, joinPath(f.folder, f.name));
      wrap.append(cb, row); list.append(wrap);
    }
    box.append(list);
  }
  refreshBar();
}
$('#lib-search').onsubmit = async e => {
  e.preventDefault();
  libSearch.ctl?.abort(); libSearch.ctl = null; // a new search replaces the running one
  const q = $('#lib-q').value.trim();
  if (!q) return libSearchClose();
  const folder = $('#lib-scope').checked ? lib.folder : '/';
  if ($('#lib-regex').checked) return libRegexSearch(q, folder);
  const ctl = new AbortController();
  Object.assign(libSearch, { ctl, q, folder, results: null, names: null, phase: 'quick' });
  libSearchRender();
  const url = `api/library/search?q=${encodeURIComponent(q)}&folder=${encodeURIComponent(folder)}`;
  try {
    const quick = await api(url + '&mode=quick', { signal: ctl.signal });
    if (libSearch.ctl !== ctl) return; // stopped, or another search started
    libSearch.results = quick.results; libSearch.names = quick.names;
    if (!quick.more) { libSearch.ctl = null; libSearch.phase = 'done'; return libSearchRender(); }
    libSearch.phase = 'meaning'; libSearchRender();
    const full = await api(url, { signal: ctl.signal });
    if (libSearch.ctl !== ctl) return;
    libSearch.ctl = null; libSearch.results = full.results; libSearch.phase = 'done'; libSearchRender();
  } catch (err) {
    if (err.name === 'AbortError' || libSearch.ctl !== ctl) return;
    libSearch.ctl = null;
    if (libSearch.phase === 'meaning') { libSearch.phase = 'stopped'; libSearchRender(); toast(err.message); }
    else { libSearchClose(); toast(err.message); }
  }
};
document.addEventListener('keydown', e => { // Esc: stops a running search (then closes it), unless a document or a dialog is open
  if (e.key !== 'Escape' || (!libSearch.phase && !libRegex.on) || $('#view-library').hidden || !$('#viewer').hidden || document.querySelector('dialog[open]')) return;
  e.preventDefault(); libSearch.ctl ? libSearchStop() : libSearchClose();
});
