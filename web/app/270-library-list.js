// The library's rows: menus, sort, filters, selection, upload.

// A small action menu anchored under a row's "⋯" button (desktop). items: {label, run?, href?, download?, danger?, sep?}.
let rowMenuEl = null;
function closeRowMenu() { rowMenuEl?.remove(); rowMenuEl = null; }
function openRowMenu(btn, items) {
  const open = rowMenuEl && rowMenuEl._btn === btn; closeRowMenu();
  if (open) return; // a second click on the same button closes it
  const m = document.createElement('div'); m.className = 'row-menu'; m.setAttribute('role', 'menu'); m._btn = btn;
  for (const it of items) {
    if (it.sep) { const s = document.createElement('div'); s.className = 'row-menu-sep'; m.append(s); continue; }
    if (it.head) { const h = document.createElement('div'); h.className = 'row-menu-head'; h.textContent = it.label; m.append(h); continue; }
    const a = document.createElement(it.href ? 'a' : 'button');
    if (it.href) { a.href = it.href; if (it.download) a.setAttribute('download', it.download); if (it.target) { a.target = it.target; a.rel = 'noopener'; } } else a.type = 'button';
    a.className = 'row-menu-item' + (it.danger ? ' danger' : ''); a.setAttribute('role', it.on == null ? 'menuitem' : 'menuitemradio'); a.textContent = it.label;
    if (it.on != null) { a.setAttribute('aria-checked', String(it.on)); if (it.on) a.insertAdjacentHTML('beforeend', icon('check')); }
    a.addEventListener('click', e => { e.stopPropagation(); if (!it.href) e.preventDefault(); closeRowMenu(); it.run?.(); });
    m.append(a);
  }
  (btn.closest?.('dialog[open]') || document.body).append(m); // over a dialog, the page itself is behind
  const r = btn.getBoundingClientRect();
  m.style.top = Math.max(8, Math.min(r.bottom + 4, innerHeight - m.offsetHeight - 8)) + 'px';
  m.style.left = Math.max(8, Math.min(r.right - m.offsetWidth, innerWidth - m.offsetWidth - 8)) + 'px';
  rowMenuEl = m;
}
document.addEventListener('click', e => { if (!e.target.closest('.row-menu')) closeRowMenu(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && rowMenuEl) { e.stopPropagation(); e.preventDefault(); closeRowMenu(); } }, true);
window.addEventListener('resize', closeRowMenu);
window.addEventListener('scroll', closeRowMenu, true);

// Redraw whatever the library is showing: the regex results when a name search is open, else the folder.
function libRefresh() { if (libRegex.on) { libRegexSearch(libRegex.q, libRegex.folder); loadLibrary().catch(() => {}); } else loadLibrary(); }
const libRename = f => libInline(f.name, t('New name'), async v => { if (await withReplace(r => post(`api/files/${f.id}/rename`, { name: v, ...r }))) { toast(t('Renamed')); libRefresh(); } }, false);
/** A file's ⋮ and right-click menu. 1.93.0: open it (to edit, full screen, in a new browser tab), its versions, favourite,
 *  duplicate, then the actions it had. */
function libFileMenu(btn, f) {
  const ro = lib.readonly || isReadonly(f.folder);
  const editable = !ro && (f.note || (f.kind === 'text' && !/\.(html?|eml)$/i.test(f.name)));
  openRowMenu(btn, [
    { label: t('Open'), run: () => openFile(f.id) },
    ...(editable ? [{ label: t('Edit'), run: () => libOpenToEdit(f.id) }] : []),
    { label: t('Full screen'), run: () => openFile(f.id, { full: true }) },
    { label: t('Open in a new tab'), href: previewUrl(f), target: '_blank' },
    { label: t('Versions'), run: () => libOpenVersions(f) },
    { label: libFaved(f.id) ? t('Remove from the favourites') : t('Add to the favourites'), run: () => libToggleFav(f) },
    { sep: true },
    ...(ro ? [] : [
      { label: t('Rename'), run: () => libRename(f) },
      { label: t('Move to…'), run: () => libInline(f.folder, t('Folder'), async v => { if (await withReplace(r => post(`api/files/${f.id}/move`, { folder: v, ...r }))) { toast(t('Moved to {folder}', { folder: v })); libRefresh(); } }, true) },
      { label: t('Duplicate'), run: () => libDuplicate(f) },
    ]),
    { label: t('Download'), href: `api/files/${f.id}/file/${encodeURIComponent(f.name)}?download=1`, download: f.name },
    ...(commOn() ? [{ label: t('Put in the common library…'), run: () => commPut(f) }] : []),
    ...(houseRules().includes('sharing') ? [] : [{ label: t('Share…'), run: () => openShare({ file: f.id }, f.name) }]),
    ...(ro ? [] : [{ sep: true },
      { label: t('Delete'), danger: true, run: async () => { try { await post(`api/files/${f.id}/delete`); toast(t('Moved to the trash')); ftabRemove(f.id); libRefresh(); } catch (e) { toast(e.message); } } }]),
  ]);
}
async function libOpenToEdit(id) { await openFile(id); if (lib.file?.id === id) viewerEdit(); }
async function libDuplicate(f) {
  try { const { file } = await post(`api/files/${f.id}/copy`); toast(t('Duplicated as {name}', { name: file.name })); libRefresh(); } catch (e) { toast(e.message); }
}
/** The file opened on its versions, or a word when it has none. */
async function libOpenVersions(f) {
  let list = [];
  try { ({ versions: list } = await api(`api/files/${f.id}/versions`)); } catch (e) { toast(e.message); return; }
  if (!list.length) { toast(t('No earlier version of this file.')); return; }
  await openFile(f.id);
  for (let i = 0; i < 40 && lib.file?.id === f.id; i++) { // showVersions fills the box once its list is in
    const box = $('#viewer-versions');
    if (box && !box.hidden) { box.open = true; box.scrollIntoView({ block: 'nearest' }); return; }
    await new Promise(r => setTimeout(r, 50));
  }
}
function libFolderMenu(btn, folder, total) {
  const name = folder.split('/').pop();
  openRowMenu(btn, [
    { label: t('Open'), run: () => libGo(folder) },
    libPinItem(folder),
    { label: t('New file here'), run: () => newFileDialog(folder) },
    { label: t('New folder here'), run: () => libInline(folder + '/', t('New folder path'), async v => { const { folder: nf } = await post('api/library/folder', { path: v }); toast(t('Folder created')); libGo(nf); }, true) },
    { label: t('Rename or move'), run: () => libInline(folder, t('Folder path'), async v => { const { folder: nf } = await post('api/library/folder/move', { from: folder, to: v }); toast(t('Folder renamed')); libGo(nf); }, true) },
    { label: t('Download zip'), href: `api/library/zip?folder=${encodeURIComponent(folder)}`, download: name + '.zip' },
    { sep: true },
    { label: t('Delete'), danger: true, run: async () => { if (!confirm(t('Delete the folder “{name}”{n}?', { name, n: total ? t(' and its {n} files', { n: total }) : '' }))) return; try { const r = await post('api/library/folder/delete', { path: folder, recursive: true }); toast(r.deleted_files ? t('Folder moved to the trash') : t('Folder deleted')); libRefresh(); } catch (e) { toast(e.message); } } },
  ]);
}

function fileLabel(f) {
  const ext = (f.name.match(/\.([a-z0-9]{1,4})$/i) || [])[1];
  return f.note ? 'NOTE' : isVideo(f) ? 'VID' : ['text', 'office'].includes(f.kind) && ext ? ext.toUpperCase() : KIND_LABEL[f.kind] || 'FILE';
}
/** The badge's text: three letters, as the socle's (DOC, XLS…). */
const FT_SHORT = { DOCX: 'DOC', XLSX: 'XLS', PPTX: 'PPT', JPEG: 'JPG', HTML: 'HTM', NOTE: 'MD', MARK: 'MD', JSON: 'JS', YAML: 'YML' };
/** The socle's file-type badge class (.ft.pdf/.doc/.xls/.md/.img) for a file. */
function fileFt(f) {
  const ext = ((f.name.match(/\.([a-z0-9]{1,5})$/i) || [])[1] || '').toLowerCase();
  if (f.kind === 'pdf' || ext === 'pdf') return 'pdf';
  if (f.kind === 'image') return 'img';
  if (['xlsx', 'xls', 'ods', 'csv', 'tsv'].includes(ext)) return 'xls';
  if (['docx', 'doc', 'odt', 'rtf', 'pptx', 'ppt', 'odp'].includes(ext)) return 'doc';
  return 'md';
}
const fmtDayTime = ts => new Date(ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

function fileRow(f, sub, keepCols = false) {
  const el = document.createElement('div'); el.className = 'lib-row'; el.draggable = true; el.tabIndex = 0; el.setAttribute('role', 'button');
  const label = fileLabel(f), cols = !sub || keepCols; // search results keep their own layout; the flat listing keeps the table, with the folder as a subtitle
  if (cols) el.dataset.id = f.id;
  const ft = fileFt(f); // a coloured type badge in the lists, the thumbnail on tiles
  const ico = (f.kind === 'image' || f.kind === 'pdf') && lib.view === 'tiles' ? `<img src="api/files/${f.id}/thumb" alt="" loading="lazy">` : FT_SHORT[label] || label.slice(0, 4);
  const status = f.status === 'pending' || f.status === 'processing' ? '<span class="pill pending">reading…</span>' : f.status === 'failed' ? '<span class="pill failed">unreadable</span>' : '';
  const who = f.changed_by ? byWho(f.changed_by) : '';
  el.innerHTML = (cols ? `<span class="c-pick"><input type="checkbox" class="pick" aria-label="${esc(t('Select {name}', { name: f.name }))}"></span>` : '')
    + `<span class="ico${ft ? ' ft ' + ft : ''}">${ico}</span><span class="name"><b>${esc(f.name)}</b><span class="${sub ? 'snippet' : ''}">${sub ? esc(sub) : `${fmtSize(f.size)} · ${fmtDate(f.changed || f.created)}${f.duration ? ' · ' + Math.round(f.duration / 60) + ' min' : ''}`}</span></span>`
    + (cols ? `<span class="c-type">${esc(label)}</span><span class="c-size">${esc(fmtSize(f.size))}</span><span class="c-mod" title="${esc(fmtDayTime(f.changed || f.created))}">${esc(fmtDate(f.changed || f.created))}</span><span class="c-by no-i18n">${esc(who)}</span>` : '')
    + `<span class="row-end">${status}${lib.shared?.files?.includes(f.id) ? `<span class="shared-mark" title="${esc(t('Shared by link'))}">${icon('link')}</span>` : ''}<a class="btn btn-quiet icon dl" href="api/files/${f.id}/file/${encodeURIComponent(f.name)}?download=1" download="${esc(f.name)}" aria-label="Download ${esc(f.name)}" title="Download">${icon('download')}</a>`
    + (lib.readonly ? '' : `<button type="button" class="btn btn-quiet icon kebab" aria-label="${esc(t('Actions'))}" aria-haspopup="menu" title="${esc(t('Actions'))}">${icon('ellipsis')}</button>`) + `</span>`;
  el.querySelector('.dl').onclick = e => e.stopPropagation();
  el.querySelector('.kebab')?.addEventListener('click', e => { e.stopPropagation(); libFileMenu(e.currentTarget, f); });
  const sg = f.suggestion;
  if (sg) { // where it would go: one click to file it, or edit, or dismiss
    const target = (sg.folder !== f.folder ? sg.folder + '/' : '') + (sg.name !== f.name ? sg.name : (sg.folder !== f.folder ? '' : sg.name));
    const box = document.createElement('div'); box.className = 'suggest-file';
    box.innerHTML = `<span class="muted small" title="${esc(sg.why || '')}">${sg.by === 'similar' ? 'Like your other documents' : 'Suggested'}${sg.confidence === 'high' ? '' : ' (not sure)'}: </span>`
      + `<b class="small">→ ${esc(target.replace(/\/$/, ''))}</b>`
      + `<span class="acts"><button class="btn small btn-primary" data-s="ok" type="button">File it</button><button class="btn small" data-s="edit" type="button">Change…</button><button class="btn small btn-quiet" data-s="no" type="button" aria-label="Dismiss" title="Leave it here">✕</button></span>`;
    box.onclick = e => e.stopPropagation();
    box.querySelector('[data-s=ok]').onclick = async () => { try { await post(`api/files/${f.id}/file-it`); toast(`Filed in ${sg.folder}`); loadLibrary(); } catch (e) { toast(e.message); } };
    box.querySelector('[data-s=no]').onclick = async () => { try { await post(`api/files/${f.id}/dismiss`); loadLibrary(); } catch (e) { toast(e.message); } };
    box.querySelector('[data-s=edit]').onclick = () => libInline(Library_join(sg.folder, sg.name), 'Folder and name', async v => {
      const i = v.lastIndexOf('/'); await post(`api/files/${f.id}/file-it`, { folder: v.slice(0, i) || '/', name: v.slice(i + 1) }); toast('Filed'); loadLibrary();
    }, false);
    el.classList.add('has-suggestion'); el.append(box);
  }
  const th = el.querySelector('.ico img'); if (th) th.onerror = () => th.replaceWith(label);
  if (cols) {
    const cb = el.querySelector('.pick'); cb.checked = lib.picked.has(f.id);
    cb.onclick = e => { e.stopPropagation(); libPick(f.id, cb.checked, e.shiftKey); };
  }
  el.onclick = e => {
    if (cols && (e.ctrlKey || e.metaKey)) return libPick(f.id, !lib.picked.has(f.id), false); // explorer: Ctrl/Cmd-click selects
    if (cols && e.shiftKey && lib.last != null) return libPick(f.id, true, true);
    if (cols && lib.picked.size && isPhone()) return libPick(f.id, !lib.picked.has(f.id), false); // phone: once selecting, a tap selects
    if (cols && isPhone() && lib.view !== 'tiles' && e.target.closest('.ico')) return libPick(f.id, !lib.picked.has(f.id), false); // phone: the icon selects
    if (cols && libPrevOn() && !e.target.closest('.kebab,.pick')) { libCur(f.id); return; } // preview pane: a click shows it, a double click opens
    openFile(f.id);
  };
  if (cols) el.ondblclick = () => { if (libPrevOn()) openFile(f.id); };
  el.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); if (e.key === ' ' && cols) libPick(f.id, !lib.picked.has(f.id), false); else openFile(f.id); } };
  el.addEventListener('dragstart', e => {
    const ids = cols && lib.picked.has(f.id) && lib.picked.size > 1 ? [...lib.picked] : [f.id]; // drag the whole selection
    e.dataTransfer.setData('text/x-talixio-file', String(f.id)); e.dataTransfer.setData('text/x-talixio-files', ids.join(',')); e.dataTransfer.effectAllowed = 'move';
  });
  return el;
}

const SORT_COLS = [['name', 'Name'], ['kind', 'Type'], ['size', 'Size'], ['changed', 'Modified'], ['by', 'By']];
const kindOf = f => isVideo(f) ? 'video' : f.kind || 'other';
const LIB_KINDS = [['', 'All types'], ['pdf', 'PDF'], ['office', 'Office'], ['text', 'Text and notes'], ['image', 'Images'], ['audio', 'Audio'], ['video', 'Video'], ['other', 'Other']];
const LIB_WHEN = [['', 'Any date'], ['1', 'Today'], ['7', 'Last 7 days'], ['30', 'Last 30 days'], ['365', 'Last year']];
const LIB_STATE = [['', 'Any state'], ['shared', 'Shared by link'], ['problem', 'Unreadable or being read'], ['suggested', 'With a suggested place']];
const LIB_VIEWS = [['details', 'Details'], ['list', 'Compact list'], ['tiles', 'Tiles']];
const LIB_GROUP = [['', 'No grouping'], ['kind', 'By type'], ['date', 'By date']];
const LIB_SORTS = [['name', 'Name'], ['kind', 'Type'], ['size', 'Size'], ['changed', 'Modified'], ['by', 'By']];
function libKeep(f) {
  const { kind, when, state } = lib.filter;
  if (kind && kindOf(f) !== kind) return false;
  if (when && (f.changed || f.created) < Date.now() / 1000 - (+when === 1 ? 86400 : +when * 86400)) return false;
  if (state === 'shared' && !lib.shared?.files?.includes(f.id)) return false;
  if (state === 'problem' && !['pending', 'processing', 'failed'].includes(f.status)) return false;
  if (state === 'suggested' && !f.suggestion) return false;
  return true;
}
/** Files cut into the groups the list shows: [[label|null, files]]. */
function libGroups(files) {
  if (!lib.group) return [[null, files]];
  const now = Date.now() / 1000, buckets = new Map();
  const labelOf = lib.group === 'kind' ? f => t(KIND_LABELS_LONG[kindOf(f)] || 'Other') : f => { const age = now - (f.changed || f.created); return age < 86400 ? t('Today') : age < 7 * 86400 ? t('This week') : age < 30 * 86400 ? t('This month') : t('Earlier'); };
  for (const f of files) { const l = labelOf(f); if (!buckets.has(l)) buckets.set(l, []); buckets.get(l).push(f); }
  const out = [...buckets.entries()];
  if (lib.group === 'kind') out.sort((a, b) => a[0].localeCompare(b[0]));
  else { const order = [t('Today'), t('This week'), t('This month'), t('Earlier')]; out.sort((a, b) => order.indexOf(a[0]) - order.indexOf(b[0])); }
  return out;
}
const KIND_LABELS_LONG = { pdf: 'PDF', office: 'Office', text: 'Text and notes', image: 'Images', audio: 'Audio', video: 'Video', other: 'Other' };
function libOrdered(list) {
  const { k, d } = lib.sort, cmp = (x, y) => (typeof x === 'string' ? x.localeCompare(y, undefined, { numeric: true, sensitivity: 'base' }) : x - y);
  const key = { name: f => f.name, kind: f => fileLabel(f), size: f => f.size, changed: f => f.changed || f.created, by: f => f.changed_by || '' }[k];
  const files = list.files.filter(libKeep).sort((a, b) => (cmp(key(a), key(b)) || cmp(a.name, b.name)) * d);
  const folders = [...list.folders].sort((a, b) => k === 'size' ? (a.total - b.total || cmp(a.name, b.name)) * d : k === 'changed' ? ((a.changed || 0) - (b.changed || 0) || cmp(a.name, b.name)) * d : cmp(a.name, b.name) * (k === 'name' ? d : 1)); // folders stay on top
  return { folders, files };
}

function renderList(list) {
  lib.data = list;
  const box = $('#lib-list'); box.innerHTML = '';
  box.classList.remove('v-details', 'v-list', 'v-tiles'); box.classList.add('v-' + lib.view);
  document.querySelectorAll('.lib-views [data-view]').forEach(b => { b.classList.toggle('on', b.dataset.view === lib.view); b.setAttribute('aria-pressed', b.dataset.view === lib.view); });
  const { folders, files } = libOrdered(list);
  const groups = libGroups(files);
  lib.rows = groups.flatMap(([, g]) => g.map(f => f.id));
  for (const id of [...lib.picked]) if (!lib.rows.includes(id)) lib.picked.delete(id); // gone, moved or deleted
  for (const pth of [...lib.pickedF]) if (!folders.some(x => x.path === pth)) lib.pickedF.delete(pth);
  if ((folders.length || files.length) && lib.view === 'details') {
    const head = document.createElement('div'); head.className = 'lib-cols'; head.setAttribute('role', 'row');
    head.innerHTML = `<span class="c-pick"><input type="checkbox" id="lib-pick-all" aria-label="${esc(t('Select all'))}"></span><span></span>`
      + SORT_COLS.map(([k, label]) => `<button type="button" class="col-${k}${lib.sort.k === k ? ' on' : ''}" data-sort="${k}" aria-sort="${lib.sort.k === k ? (lib.sort.d === 1 ? 'ascending' : 'descending') : 'none'}">${esc(t(label))}<i aria-hidden="true">${lib.sort.k === k ? (lib.sort.d === 1 ? '▲' : '▼') : ''}</i></button>`).join('') + '<span></span>';
    head.querySelectorAll('[data-sort]').forEach(b => b.onclick = () => libSortBy(b.dataset.sort, lib.sort.k === b.dataset.sort ? -lib.sort.d : 1));
    head.querySelector('#lib-pick-all').onclick = e => { lib.picked = new Set(e.target.checked ? lib.rows : []); lib.pickedF = new Set(e.target.checked ? folders.map(x => x.path) : []); lib.last = null; libSelUpdate(); };
    box.append(head);
  }
  for (const t of folders) {
    const el = document.createElement('a'); el.href = '#'; el.className = 'lib-row lib-folder';
    el.innerHTML = `<span class="c-pick"><input type="checkbox" class="pick" aria-label="${esc(window.t('Select'))}"></span><span class="ico folder">${icon('folder')}</span><span class="name"><b>${esc(t.name)}</b><span>${t.total} file${t.total === 1 ? '' : 's'}</span></span>`
      + `<span class="c-type">${esc(window.t('Folder'))}</span><span class="c-size">${esc(t.total === 1 ? window.t('1 file') : window.t('{n} files', { n: t.total }))}</span><span class="c-mod">${t.changed ? esc(fmtDate(t.changed)) : ''}</span><span class="c-by"></span>`
      + `<span class="row-end">${lib.shared?.folders?.includes(t.path) ? `<span class="shared-mark" title="${esc(window.t('Shared by link'))}">${icon('link')}</span>` : ''}${lib.guests?.includes(t.path) ? `<span class="shared-mark" title="${esc(window.t('Open to people invited'))}">${icon('users')}</span>` : ''}`
      + (lib.readonly ? '' : `<button type="button" class="btn btn-quiet icon kebab" aria-label="${esc(window.t('Actions'))}" aria-haspopup="menu" title="${esc(window.t('Actions'))}">${icon('ellipsis')}</button>`) + `</span>`;
    el.dataset.path = t.path; el.dataset.total = t.total;
    const fcb = el.querySelector('.pick'); fcb.checked = lib.pickedF.has(t.path);
    fcb.onclick = e => { e.stopPropagation(); fcb.checked ? lib.pickedF.add(t.path) : lib.pickedF.delete(t.path); libSelUpdate(); };
    el.onclick = e => {
      e.preventDefault();
      if (e.ctrlKey || e.metaKey || ((lib.picked.size || lib.pickedF.size) && isPhone())) { lib.pickedF.has(t.path) ? lib.pickedF.delete(t.path) : lib.pickedF.add(t.path); libSelUpdate(); return; }
      libGo(t.path);
    };
    el.querySelector('.kebab')?.addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); libFolderMenu(e.currentTarget, t.path, t.total); });
    dropTarget(el, t.path);
    box.append(el);
  }
  const ready = files.filter(f => f.suggestion);
  if (lib.folder === '/Inbox' && ready.length > 1) {
    const bar = document.createElement('div'); bar.className = 'suggest-bar';
    bar.innerHTML = `<span>${ready.length} documents have a suggested place.</span><button class="btn small btn-primary" type="button">File them all</button>`;
    bar.querySelector('button').onclick = async () => { try { const r = await post('api/library/file-all'); toast(`${r.filed} documents filed`); loadLibrary(); } catch (e) { toast(e.message); } };
    box.append(bar);
  }
  for (const [label, group] of groups) {
    if (label) { const h = document.createElement('div'); h.className = 'lib-group'; h.innerHTML = `<b>${esc(label)}</b><span>${group.length}</span>`; box.append(h); }
    for (const f of group) box.append(fileRow(f, lib.flat ? f.folder : undefined, true));
  }
  if (!folders.length && !files.length) box.innerHTML = list.files.length ? `<div class="placeholder">${esc(t('No file matches these filters.'))} <button class="btn small" type="button" data-clear>${esc(t('Clear the filters'))}</button></div>`
    : `<div class="placeholder">${lib.folder === '/' ? 'Your library is empty. Upload documents, or attach them in the chat: they land in Inbox.' : 'This folder is empty. Drop files here or use Upload.'}</div>`;
  box.querySelector('[data-clear]')?.addEventListener('click', libClearFilters);
  libChips();
  const bytes = files.reduce((a, f) => a + f.size, 0), parts = [];
  if (folders.length) parts.push(folders.length === 1 ? t('1 folder') : t('{n} folders', { n: folders.length }));
  if (files.length) parts.push((files.length === 1 ? t('1 file') : t('{n} files', { n: files.length })) + ' · ' + fmtSize(bytes));
  $('#lib-count').textContent = parts.join(' · ');
  libPrevApply();
  if (lib.flat) $('#lib-count').textContent += ' · ' + t('with all subfolders');
  libSelUpdate();
}

function libSetView(v) { lib.view = v; try { localStorage.setItem(LSK + 'talixio.lib.view', v); } catch {} libViewRefresh(); }
document.querySelectorAll('.lib-views [data-view]').forEach(b => b.onclick = () => libSetView(b.dataset.view));
function libClearFilters() { lib.filter = { kind: '', when: '', state: '' }; libViewRefresh(); }
const libFilterCount = () => ['kind', 'when', 'state'].filter(k => lib.filter[k]).length;
function libChips() {
  const chips = [['kind', LIB_KINDS], ['when', LIB_WHEN], ['state', LIB_STATE]].filter(([k]) => lib.filter[k])
    .map(([k, opts]) => `<span class="lib-chip">${esc(t(opts.find(o => o[0] === lib.filter[k])[1]))}<button type="button" data-chip="${k}" aria-label="${esc(t('Remove this filter'))}">✕</button></span>`);
  $('#lib-chips').innerHTML = chips.join('');
  $('#lib-chips').querySelectorAll('[data-chip]').forEach(b => b.onclick = () => { lib.filter[b.dataset.chip] = ''; libViewRefresh(); });
  const n = libFilterCount(); $('#lib-view-n').hidden = !n; $('#lib-view-n').textContent = n;
}
/** Redraw the list and the open panel after a filter, grouping or sort change. */
function libViewRefresh() { if (lib.data) renderList(lib.data); libPanelFill(); }
let libPanel = null;
function libPanelFill() {
  if (!libPanel) return;
  const opt = (name, list, cur) => list.map(([v, l]) => `<button type="button" class="lib-opt${cur === v ? ' on' : ''}" data-${name}="${esc(v)}" aria-pressed="${cur === v}">${esc(t(l))}</button>`).join('');
  const shown = lib.data ? lib.data.files.filter(libKeep).length : 0;
  libPanel.innerHTML = `<div class="lib-pop-sec"><b>${esc(t('Layout'))}</b><div class="lib-opts">${opt('view', LIB_VIEWS, lib.view)}</div></div>`
    + `<div class="lib-pop-sec"><b>${esc(t('Show'))}</b><div class="lib-opts">${opt('flat', [['', 'This folder'], ['1', 'Everything below']], lib.flat ? '1' : '')}</div></div>`
    + `<div class="lib-pop-sec"><b>${esc(t('Sort by'))}</b><div class="lib-opts">${LIB_SORTS.map(([k, l]) => `<button type="button" class="lib-opt${lib.sort.k === k ? ' on' : ''}" data-sortk="${k}" aria-pressed="${lib.sort.k === k}">${esc(t(l))}${lib.sort.k === k ? (lib.sort.d === 1 ? ' ▲' : ' ▼') : ''}</button>`).join('')}</div></div>`
    + `<div class="lib-pop-sec"><b>${esc(t('Group'))}</b><div class="lib-opts">${opt('group', LIB_GROUP, lib.group)}</div></div>`
    + `<div class="lib-pop-sec"><b>${esc(t('Type'))}</b><div class="lib-opts">${opt('kind', LIB_KINDS, lib.filter.kind)}</div></div>`
    + `<div class="lib-pop-sec"><b>${esc(t('Modified'))}</b><div class="lib-opts">${opt('when', LIB_WHEN, lib.filter.when)}</div></div>`
    + `<div class="lib-pop-sec"><b>${esc(t('State'))}</b><div class="lib-opts">${opt('state', LIB_STATE, lib.filter.state)}</div></div>`
    + `<div class="lib-pop-foot"><button type="button" class="btn small btn-quiet" data-clear${libFilterCount() ? '' : ' disabled'}>${esc(t('Clear the filters'))}</button><span class="spacer"></span><button type="button" class="btn small btn-primary" data-close>${esc(shown === 1 ? t('Show 1 file') : t('Show {n} files', { n: shown }))}</button></div>`;
  libPanel.querySelectorAll('[data-view]').forEach(b => b.onclick = () => libSetView(b.dataset.view));
  libPanel.querySelectorAll('[data-flat]').forEach(b => b.onclick = () => { lib.flat = b.dataset.flat === '1'; loadLibrary().then(libPanelFill).catch(e => toast(e.message)); });
  libPanel.querySelectorAll('[data-sortk]').forEach(b => b.onclick = () => libSortBy(b.dataset.sortk, lib.sort.k === b.dataset.sortk ? -lib.sort.d : 1));
  libPanel.querySelectorAll('[data-group]').forEach(b => b.onclick = () => { lib.group = b.dataset.group; try { localStorage.setItem(LSK + 'talixio.lib.group', lib.group); } catch {} libViewRefresh(); });
  for (const k of ['kind', 'when', 'state']) libPanel.querySelectorAll(`[data-${k}]`).forEach(b => b.onclick = () => { lib.filter[k] = b.dataset[k]; libViewRefresh(); });
  libPanel.querySelector('[data-clear]').onclick = libClearFilters;
  libPanel.querySelector('[data-close]').onclick = libPanelClose;
}
function libPanelClose() { libPanel?.remove(); libPanel = null; $('#lib-view-btn').setAttribute('aria-expanded', 'false'); }
$('#lib-view-btn').onclick = e => {
  e.stopPropagation();
  if (libPanel) return libPanelClose();
  libPanel = document.createElement('div'); libPanel.className = 'lib-pop'; libPanel.setAttribute('role', 'dialog'); libPanel.setAttribute('aria-label', t('Sort, group and filter the list'));
  document.body.append(libPanel); libPanelFill();
  $('#lib-view-btn').setAttribute('aria-expanded', 'true');
  const r = e.currentTarget.getBoundingClientRect();
  libPanel.style.top = Math.min(r.bottom + 6, innerHeight - libPanel.offsetHeight - 8) + 'px';
  libPanel.style.left = Math.max(8, Math.min(r.right - libPanel.offsetWidth, innerWidth - libPanel.offsetWidth - 8)) + 'px';
};
document.addEventListener('click', e => { if (libPanel && !e.composedPath().some(x => x === libPanel || x.id === 'lib-view-btn')) libPanelClose(); }); // composedPath: the clicked button may already be redrawn
document.addEventListener('keydown', e => { if (e.key === 'Escape' && libPanel) { e.stopPropagation(); libPanelClose(); } }, true);

/** Select or deselect a file; with Shift, the whole range from the last one touched. */
function libPick(id, on, range) {
  if (range && lib.last != null && lib.rows.includes(lib.last)) {
    const a = lib.rows.indexOf(lib.last), b = lib.rows.indexOf(id);
    for (const x of lib.rows.slice(Math.min(a, b), Math.max(a, b) + 1)) on ? lib.picked.add(x) : lib.picked.delete(x);
  } else on ? lib.picked.add(id) : lib.picked.delete(id);
  lib.last = id; libSelUpdate();
}
/** The selection replaces the toolbar (same height) and ticks the rows. */
const libSelCount = () => lib.picked.size + lib.pickedF.size;
function libSelUpdate() {
  const n = libSelCount();
  $('#lib-toolbar').hidden = !!n; $('#lib-selbar').hidden = !n;
  document.querySelector('.lib-confirm')?.remove();
  $('#lib-view-wrap')?.classList.toggle('selecting', !!n);
  $('#lib-list').classList.toggle('selecting', !!n);
  $('#lib-list').querySelectorAll('.lib-row[data-id]').forEach(r => { const on = lib.picked.has(+r.dataset.id); r.classList.toggle('sel', on); r.querySelector('.pick').checked = on; });
  $('#lib-list').querySelectorAll('.lib-folder').forEach(r => { const on = lib.pickedF.has(r.dataset.path); r.classList.toggle('sel', on); const cb = r.querySelector('.pick'); if (cb) cb.checked = on; });
  if (n === 1 && lib.picked.size === 1 && libPrevOn()) { lib.cur = [...lib.picked][0]; libPrevApply(); }
  const all = $('#lib-pick-all');
  const total = lib.rows.length + (lib.data?.folders?.length || 0);
  if (all) { all.checked = n > 0 && n === total; all.indeterminate = n > 0 && n < total; }
  if (n) {
    $('#lib-sel-n').textContent = n === 1 ? t('1 selected') : t('{n} selected', { n });
    const zip = $('#lib-sel-zip'); zip.href = `api/library/zip?folder=/&ids=${[...lib.picked].join(',')}` + (lib.pickedF.size ? `&paths=${[...lib.pickedF].map(encodeURIComponent).join('|')}` : ''); zip.setAttribute('download', 'library-selection.zip');
    $('#lib-sel-move').hidden = !!lib.readonly; $('#lib-sel-del').hidden = !!lib.readonly || lib.pickedF.size > 0; // a folder is deleted on its own: it takes its files with it
  }
}
$('#lib-sel-clear').onclick = () => { lib.picked.clear(); lib.pickedF.clear(); lib.last = null; libSelUpdate(); };
$('#lib-sel-move').onclick = () => libInline(lib.folder, t('Move {n} items to which folder?', { n: libSelCount() }), async v => {
  let done = 0, failed = 0;
  if (lib.picked.size) { const r = await post('api/files/bulk', { ids: [...lib.picked], action: 'move', folder: v }); done += r.done; failed += r.failed?.length || 0; }
  for (const from of lib.pickedF) { // a folder moves with its content, under the same name
    try { await post('api/library/folder/move', { from, to: (v === '/' ? '' : v.replace(/\/+$/, '')) + '/' + from.split('/').pop() }); done++; } catch (err) { failed++; toast(err.message); }
  }
  toast(t('{n} moved', { n: done }) + (failed ? ' · ' + failed + ' ' + t('failed') : '')); lib.picked.clear(); lib.pickedF.clear(); loadLibrary();
}, true);
$('#lib-sel-del').onclick = e => libConfirm(e.currentTarget, t('Delete {n}?', { n: lib.picked.size }), async () => {
  try { const r = await post('api/files/bulk', { ids: [...lib.picked], action: 'delete' }); toast(t('{n} moved to the trash', { n: r.done })); lib.picked.clear(); loadLibrary(); } catch (err) { toast(err.message); }
});
document.addEventListener('keydown', e => {
  if (e.key !== 'Escape' || !libSelCount() || $('#view-library').hidden || document.querySelector('dialog[open]') || !$('#viewer').hidden || rowMenuEl) return;
  if (document.activeElement?.closest?.('input,textarea,select')) return;
  lib.picked.clear(); lib.pickedF.clear(); lib.last = null; libSelUpdate();
});

/** Right click: the same menus as the ⋮ of a row, opened where the pointer is. */
const pointAnchor = e => ({ getBoundingClientRect: () => ({ top: e.clientY, bottom: e.clientY - 4, left: e.clientX, right: e.clientX, width: 0, height: 0 }) });
function openMenuAt(e, items) { closeRowMenu(); openRowMenu(pointAnchor(e), items); }
$('#lib-main').addEventListener('contextmenu', e => {
  if (e.target.closest('input,textarea,#lib-inline,#lib-results')) return;
  const row = e.target.closest('#lib-list .lib-row');
  e.preventDefault();
  if (row && row.dataset.id) {
    const id = +row.dataset.id, f = lib.data?.files?.find(x => x.id === id) || lib.files?.find(x => x.id === id);
    if (!f) return;
    if (!lib.picked.has(id)) { lib.picked.clear(); libPick(id, true, false); }
    const n = libSelCount();
    if (n > 1) return openMenuAt(e, [
      { label: t('{n} selected', { n }), head: true },
      { label: t('Download zip'), href: $('#lib-sel-zip').href, download: 'library-selection.zip' },
      ...(lib.readonly ? [] : [{ label: t('Move to…'), run: () => $('#lib-sel-move').click() }, ...(lib.pickedF.size ? [] : [{ sep: true }, { label: t('Delete'), danger: true, run: () => $('#lib-sel-del').click() }])]),
    ]);
    closeRowMenu(); return libFileMenu(pointAnchor(e), f);
  }
  if (row && row.classList.contains('lib-folder') && lib.pickedF.has(row.dataset.path) && libSelCount() > 1) return openMenuAt(e, [{ label: t('{n} selected', { n: libSelCount() }), head: true }, { label: t('Download zip'), href: $('#lib-sel-zip').href, download: 'library-selection.zip' }, ...(lib.readonly ? [] : [{ label: t('Move to…'), run: () => $('#lib-sel-move').click() }])]);
  if (row && row.classList.contains('lib-folder')) { if (lib.readonly) return; closeRowMenu(); return libFolderMenu(pointAnchor(e), row.dataset.path, +row.dataset.total || 0); }
  openMenuAt(e, [
    ...(lib.readonly ? [] : [{ label: t('New file here'), run: () => newFileDialog(lib.folder) }, { label: t('New folder'), run: () => libNewFolder() }, { label: t('Upload files'), run: () => $('#lib-upload-input').click() }]),
    ...(lib.folder !== '/' ? [{ label: t('Up one folder'), run: libUp }] : []),
    { label: t('Select all'), run: () => libSelectAll() },
  ]);
});
/** Keyboard in the explorer: Ctrl/Cmd+A, Delete, F2, arrows, Enter, Alt+←/↑, Backspace. */
document.addEventListener('keydown', e => {
  if ($('#view-library').hidden || document.querySelector('dialog[open]') || !$('#viewer').hidden || rowMenuEl || libPanel || libRegex.on) return;
  if (e.target.closest?.('input,textarea,select,[contenteditable]')) return;
  const mod = e.ctrlKey || e.metaKey;
  if (mod && e.key.toLowerCase() === 'a') { e.preventDefault(); libSelectAll(); return; }
  if (e.altKey && e.key === 'ArrowLeft') { e.preventDefault(); $('#lib-back').click(); return; }
  if ((e.altKey && e.key === 'ArrowUp') || e.key === 'Backspace') { e.preventDefault(); libUp(); return; }
  if (e.key === 'Delete' && lib.picked.size && !lib.pickedF.size && !lib.readonly) { e.preventDefault(); $('#lib-sel-del').click(); return; }
  const rows = [...$('#lib-list').querySelectorAll('.lib-row')];
  const cur = rows.indexOf(document.activeElement);
  if (e.key === 'F2' && lib.picked.size === 1 && !lib.readonly) { e.preventDefault(); const f = lib.data.files.find(x => x.id === [...lib.picked][0]); if (f) libRename(f); return; }
  if (['ArrowDown', 'ArrowUp', 'ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(e.key) && rows.length) {
    const tiles = lib.view === 'tiles', cols = tiles ? Math.max(1, Math.round($('#lib-list').clientWidth / (rows[0].offsetWidth + 10))) : 1;
    let n = cur < 0 ? 0 : cur;
    if (cur >= 0) n += { ArrowDown: cols, ArrowUp: -cols, ArrowRight: tiles ? 1 : 0, ArrowLeft: tiles ? -1 : 0, Home: -n, End: rows.length }[e.key];
    n = Math.max(0, Math.min(rows.length - 1, n));
    e.preventDefault(); rows[n].focus();
    if (e.shiftKey && rows[n].dataset.id) libPick(+rows[n].dataset.id, true, false);
  }
});
function libSelectAll() { lib.rows.forEach(id => lib.picked.add(id)); (lib.data?.folders || []).forEach(x => lib.pickedF.add(x.path)); libSelUpdate(); }

/** Folders accept files dragged from the list (move) or from the computer (upload). */
function dropTarget(el, path) {
  el.addEventListener('dragover', e => { e.preventDefault(); e.stopPropagation(); el.classList.add('drop'); });
  el.addEventListener('dragleave', () => el.classList.remove('drop'));
  el.addEventListener('drop', async e => {
    e.preventDefault(); e.stopPropagation(); el.classList.remove('drop'); $('#lib-main').classList.remove('drag');
    const ids = (e.dataTransfer.getData('text/x-talixio-files') || '').split(',').filter(Boolean);
    if (ids.length > 1) { try { const r = await post('api/files/bulk', { ids: ids.map(Number), action: 'move', folder: path }); toast(t('{n} moved', { n: r.done }) + (r.failed?.length ? ' · ' + r.failed.length + ' ' + t('failed') : '')); lib.picked.clear(); loadLibrary(); } catch (err) { toast(err.message); } return; }
    const id = e.dataTransfer.getData('text/x-talixio-file');
    if (id) { try { if (await withReplace(r => post(`api/files/${id}/move`, { folder: path, ...r }))) { toast('Moved to ' + path); loadLibrary(); } } catch (err) { toast(err.message); } return; }
    libUpload([...(e.dataTransfer.files || [])], path);
  });
}

async function libUpload(files, folder = lib.folder) {
  if (!files.length) return;
  const target = folder === '/' ? '/Inbox' : folder;
  let ok = 0, replaced = 0, lastReplaced = '';
  for (const [i, f] of files.entries()) {
    $('#lib-stats').textContent = `Uploading ${i + 1} of ${files.length}: ${f.name}…`;
    const r = {};
    try { await uploadFile(f, f.name, target, true, r); ok++; if (r.replaced) { replaced++; lastReplaced = f.name; } } catch (e) { toast(`${f.name}: ${e.message}`); }
  }
  if (ok === 1 && replaced) toast(t('{name} was replaced; the earlier version is kept in Versions', { name: lastReplaced }));
  else if (ok) toast(`${ok} file${ok > 1 ? 's' : ''} added to ${target}` + (replaced ? ' · ' + t('{n} replaced (earlier versions kept)', { n: replaced }) : ''));
  loadLibrary().catch(e => toast(e.message));
}

function libInline(value, placeholder, onOk, folders = true) {
  const form = $('#lib-inline'), input = $('#lib-inline-input');
  form.hidden = false; input.value = value; input.placeholder = placeholder; folderPicker(input, folders); input.focus(); input.select();
  form.onsubmit = async e => { e.preventDefault(); try { await onOk(input.value.trim()); form.hidden = true; } catch (err) { toast(err.message); } };
}
