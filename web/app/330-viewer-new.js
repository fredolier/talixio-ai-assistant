// Ctrl+P, the New dialog.

// ---- 1.93.0, the explorer (docs/design/explorateur.md, step 1, second delivery): Ctrl+P, the New dialog, the assistant ----
/** Ctrl+P (Cmd+P): open a file by its name, the recent ones first; what the server finds by name and in the content comes
 *  as one types, and the last line creates a file with the name typed. */
let quickUi = null;
const quickFileIcon = f => icon({ xls: 'file-spreadsheet', img: 'image', pdf: 'file' }[fileFt(f)] || 'file-text');
const quickOpen = () => quickUi || (quickUi = window.TalixioUI?.command({
  id: 'quick-open', label: t('Open a file'), placeholder: t('File name or words inside…'), empty: t('No file found'), close: t('Close'),
  groups: () => [{ label: t('Recent files'), limit: 8, items: lib.recents.map(f => ({ id: 'file:' + f.id, label: f.name, hint: f.folder, raw: true, icon: quickFileIcon(f), keywords: f.folder, run: () => quickGo(f.id) })) }],
  dynamic: async (q, signal) => {
    const create = { label: t('Create'), items: [{ id: 'create', label: t('New file “{name}”…', { name: q }), raw: true, icon: icon('plus'), run: () => newFileDialog(undefined, q) }] };
    let r;
    try { r = await api(`api/library/search?q=${encodeURIComponent(q)}&folder=%2F&mode=quick`, { signal }); } catch (e) { if (e.name === 'AbortError') throw e; return [create]; }
    const terms = fold(q).split(/\s+/).filter(Boolean);
    const shown = new Set(lib.recents.filter(f => terms.every(w => fold(f.name + ' ' + f.folder).includes(w))).map(f => f.id)); // already in Recent files
    const names = (r.names?.files || []).filter(f => !shown.has(f.id));
    names.forEach(f => shown.add(f.id));
    const inside = []; for (const h of r.results || []) if (!shown.has(h.id)) { shown.add(h.id); inside.push(h); }
    return [
      { label: t('Files'), items: names.slice(0, 10).map(f => ({ id: 'file:' + f.id, label: f.name, hint: f.folder, raw: true, icon: quickFileIcon(f), run: () => quickGo(f.id) })) },
      { label: t('In the content'), items: inside.slice(0, 8).map(h => ({ id: 'text:' + h.id, label: h.name, hint: (h.snippet || '').slice(0, 80), raw: true, icon: icon('search'), run: () => quickGo(h.id, h.page) })) },
      create,
    ];
  },
}));
/** A file chosen in Ctrl+P: opened over the library, in a tab. */
async function quickGo(id, page) {
  if ((location.hash.slice(1).split('/')[0] || 'chat') !== 'library') await paletteGo('library');
  openFile(id, page ? { page } : {});
}
document.addEventListener('keydown', e => {
  if (!(e.metaKey || e.ctrlKey) || e.altKey || e.shiftKey || (e.key || '').toLowerCase() !== 'p' || e.isComposing) return;
  if ($('#shell').hidden || document.querySelector('dialog[open]:not(#quick-open)')) return;
  const q = quickOpen(); if (!q) return;
  e.preventDefault(); libFavsLoad().then(() => q.toggle(document.activeElement));
});

/** « New file »: a name, a kind (note, table, text, or a note the assistant drafts from a request), a folder; the file
 *  opens in full screen. The assistant's draft is asked in the conversation of the space you are in, like any message. */
const NEW_KINDS = [
  ['md', 'Note', 'Markdown: headings, lists, tables', 'file-text'],
  ['csv', 'Table', 'CSV: rows and columns, opens as a table', 'file-spreadsheet'],
  ['txt', 'Text', 'Plain text', 'file'],
  ['ai', 'Drafted by the assistant', 'A note written from what you ask', 'sparkles'],
];
const NEW_OFFICE = [ // 1.97.0: when Collabora Online is set up, a blank file opened in it (Collabora::create)
  ['docx', 'Word document', 'Opens in the document editor', 'file-text'],
  ['xlsx', 'Excel spreadsheet', 'Opens in the document editor', 'file-spreadsheet'],
  ['pptx', 'PowerPoint presentation', 'Opens in the document editor', 'monitor'],
];
function newFileDialog(where, name = '') {
  const folder0 = typeof where === 'string' ? where : (lib.folder && lib.folder !== '/' && !lib.readonly ? lib.folder : '/Notes');
  const d = document.createElement('dialog'); d.className = 'dialog new-file'; d.id = 'new-file'; d.setAttribute('aria-labelledby', 'nf-title');
  d.innerHTML = `<form method="dialog" class="nf-form"><h3 id="nf-title">${esc(t('New file'))}</h3>
    <fieldset class="nf-kinds"><legend>${esc(t('Kind'))}</legend>${[...NEW_KINDS, ...(state.status?.office ? NEW_OFFICE : [])].map(([k, l, h, ic], i) => `<label class="nf-kind"><input type="radio" name="nf-kind" value="${k}"${i ? '' : ' checked'}>${icon(ic)}<span><b>${esc(t(l))}</b><small>${esc(t(h))}</small></span></label>`).join('')}</fieldset>
    <label class="nf-field">${esc(t('Name'))}<input id="nf-name" class="no-i18n" maxlength="120" autocomplete="off"></label>
    <label class="nf-field" id="nf-ask-box" hidden>${esc(t('What should it say?'))}<textarea id="nf-ask" rows="3" placeholder="${esc(t('For example: minutes of Monday\'s meeting, with the decisions and the next steps'))}"></textarea></label>
    <label class="nf-field">${esc(t('Folder'))}<input id="nf-folder" class="no-i18n" list="folder-list" autocomplete="off"></label>
    <p class="muted small" id="nf-note" hidden>${esc(t('The request goes to the assistant in the conversation of this space; the file is made from its answer.'))}</p>
    <div class="row"><button class="btn btn-primary" id="nf-create" type="submit" value="create">${esc(t('Create'))}</button><span id="nf-state" class="muted small" role="status"></span><span class="spacer"></span><button class="btn btn-quiet" type="button" value="" id="nf-cancel">${esc(t('Cancel'))}</button></div></form>`;
  document.body.append(d);
  const nameEl = d.querySelector('#nf-name'), folderEl = d.querySelector('#nf-folder'), ask = d.querySelector('#nf-ask');
  nameEl.value = name; folderEl.value = folder0;
  const kind = () => d.querySelector('[name=nf-kind]:checked').value;
  const sync = () => { const ai = kind() === 'ai'; d.querySelector('#nf-ask-box').hidden = !ai; d.querySelector('#nf-note').hidden = !ai; };
  d.querySelectorAll('[name=nf-kind]').forEach(r => r.onchange = sync);
  d.querySelector('#nf-cancel').onclick = () => d.close();
  d.addEventListener('close', () => d.remove());
  d.querySelector('form').onsubmit = async e => {
    e.preventDefault();
    const k = kind(), btn = d.querySelector('#nf-create'), st = d.querySelector('#nf-state');
    if (NEW_OFFICE.some(o => o[0] === k)) { // a blank Word, Excel or PowerPoint file, opened in Collabora
      btn.disabled = true;
      try {
        const { file } = await post('api/files/office-new', { folder: folderEl.value.trim() || '/Documents', name: nameEl.value.trim(), kind: k });
        d.close();
        await paletteGo('library');
        if (lib.folder !== file.folder) { location.hash = '#library' + (file.folder === '/' ? '' : file.folder); await new Promise(r => setTimeout(r, 150)); }
        await loadLibrary();
        await openFile(file.id, { full: true });
      } catch (err) { btn.disabled = false; toast(err.message); }
      return;
    }
    const ext = k === 'ai' ? 'md' : k;
    let base = nameEl.value.trim().replace(/\.(md|markdown|csv|txt)$/i, '') || (k === 'csv' ? t('Table') : k === 'txt' ? t('Text') : t('Note'));
    const folder = folderEl.value.trim() || '/Notes';
    let content = { md: `# ${base}\n\n`, csv: `${t('Column 1')},${t('Column 2')}\n,\n`, txt: '' }[ext === 'md' ? 'md' : ext];
    btn.disabled = true;
    try {
      if (k === 'ai') {
        const want = ask.value.trim();
        if (!want) { ask.focus(); btn.disabled = false; return; }
        st.textContent = t('The assistant is writing…');
        const r = await post('api/chat', { text: t('Write the content of a Markdown note titled “{name}”: {ask}. Answer with the note only, in Markdown, without any comment before or after.', { name: base, ask: want }), space: state.space });
        const a = [...(r.messages || [])].reverse().find(m => m.role === 'assistant');
        content = (typeof a?.content === 'string' ? a.content : '').trim();
        if (!content) throw new Error(t('The assistant gave no text.'));
        content += '\n';
      }
      const { file } = await post('api/library/note', { folder, name: `${base}.${ext}`, content });
      d.close();
      await paletteGo('library');
      if (lib.folder !== file.folder) { location.hash = '#library' + (file.folder === '/' ? '' : file.folder); await new Promise(r => setTimeout(r, 150)); }
      await loadLibrary();
      await openFile(file.id, { full: true });
      if (k !== 'ai') viewerEdit();
    } catch (err) { st.textContent = ''; btn.disabled = false; toast(err.message); }
  };
  d.showModal(); sync();
  (name ? nameEl : d.querySelector('[name=nf-kind]:checked')).focus();
  return d;
}
