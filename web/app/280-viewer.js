// A file open in the reader (openFile), a citation opened.

const fileUrl = f => `api/files/${f.id}/file/${encodeURIComponent(f.name)}`;
const previewUrl = f => `preview/${f.id}/${encodeURIComponent(f.name)}`;
/** Rendered documents are fetched as data and shown in a sandboxed srcdoc frame (no scripts, own origin). */
async function fillPreview(frame, id) {
  frameSelection = ''; // a new page: nothing selected in it yet
  const cs = getComputedStyle(frame.parentElement || document.body); // 1.99.1: the theme's colours, not a white page in dark mode
  const bg = cs.backgroundColor === 'rgba(0, 0, 0, 0)' ? 'transparent' : cs.backgroundColor;
  // 1.151.0: the frame could stay on « Loading… » with the preview answered in 40 ms (the browser suite's « pii » check, red
  // on main in CI): two srcdoc navigations a few milliseconds apart, the second one lost. Now « Loading… » is shown only
  // when the preview is slow, a newer call wins over an older one, and a document that has not loaded within 3 s is set again
  const seq = frame.dataset.seq = String(Number(frame.dataset.seq || 0) + 1);
  const mine = () => frame.dataset.seq === seq;
  let loading = null;
  const slow = setTimeout(() => {
    if (!mine()) return;
    loading = new Promise(r => { frame.addEventListener('load', r, { once: true }); setTimeout(r, 1000); });
    frame.srcdoc = `<body style="margin:0;background:${esc(bg)}"><p style="font:14px sans-serif;color:${esc(cs.color)};opacity:.7;padding:16px">${esc(t('Loading…'))}</p></body>`;
  }, 250);
  let html;
  try {
    const d = await api(`api/files/${id}/preview`);
    // 1.115.1: an agent's HTML page runs its own scripts (its charts). 1.124.1: in this srcdoc frame, which keeps this page's
    // policy, through this page's nonce on its inline scripts (framing the server's /view can be refused by a proxy in front);
    // its own policy, first in its head, still lets nothing load and nothing connect
    html = d.scripted && PAGE_NONCE ? d.html.replace(/<script\b(?![^>]*\bsrc\s*=)/gi, `<script nonce="${PAGE_NONCE}"`) : d.html;
  }
  catch (e) { html = `<p style="font:14px sans-serif;color:#b42318;padding:16px">${esc(e.message)}</p>`; }
  clearTimeout(slow);
  if (loading) await loading; // the « Loading… » page has committed: this navigation cannot be lost behind it
  if (!mine()) return;
  const loaded = new Promise(r => { frame.addEventListener('load', () => r(true), { once: true }); setTimeout(() => r(false), 3000); });
  frame.srcdoc = html;
  if (!(await loaded) && mine() && frame.isConnected) frame.srcdoc = html; // setting the same value navigates again
}
const FRAME_SANDBOX = 'allow-popups allow-popups-to-escape-sandbox';
const PAGE_NONCE = document.currentScript?.nonce || ''; // 1.124.1: the nonce this page's policy allows (read while app.js starts)
// 1.66.0: the viewer's frame may run scripts (never allow-same-origin: its own opaque origin) for the one script its page
// allows by hash, which says what is selected in it ("Mask the selection")
let frameSelection = '';
addEventListener('message', e => {
  const fr = document.getElementById('viewer-frame');
  if (!fr || e.source !== fr.contentWindow || e.data?.talixio !== 'selection') return;
  frameSelection = String(e.data.text || '').slice(0, 300);
});
const RENDERED = ['text', 'office'];
/** A citation in an answer: open the document in the library, at its page. */
document.addEventListener('click', async e => {
  const a = e.target.closest('a.cite');
  if (!a || a.closest('[contenteditable=true]') || !a.dataset.file) return; // a folder link is a plain #library link
  e.preventDefault();
  a.closest('dialog[open]')?.close();
  openCited(+a.dataset.file, +a.dataset.page || 0);
});
/** Open a document of the library, at a page (a citation, or #file/12/p3 from a mail). */
async function openCited(id, page) {
  try {
    const { file } = await api(`api/files/${id}/text`);
    lib.folder = file.folder; location.hash = '#library' + (file.folder === '/' ? '' : file.folder);
    setTimeout(() => openFile(id, { page }), 150);
  } catch (err) { toast(err.message.includes('not found') ? t('That document is no longer in the library.') : err.message); }
}

let openSeq = 0;
async function openFile(id, opts = {}) {
  const v = $('#viewer'), body = $('#viewer-body');
  const wasFull = !v.hidden && v.classList.contains('full'); // 1.92.0: a tab opened from full screen stays in full screen
  const seq = ++openSeq;
  let d;
  try { d = await api(`api/files/${id}/text`); } catch (e) { if (seq !== openSeq) return; toast(e.message); if (/not found|no longer/i.test(e.message)) { ftabRemove(id); renderFtabs(); } return; }
  if (seq !== openSeq) return; // 1.99.1: another file was asked for meanwhile: it is the one shown
  if (lib.file) ftabStash(); // the file shown keeps its unsaved changes in its tab (the same file opened again too), typed until now
  const f = lib.file = d.file;
  const tab = ftabAdd(f), draft = tab.draft; // 1.92.0: a tab left with unsaved changes gives them back
  libOpened(f); // 1.93.0: first of the recent files
  if (draft == null || tab.rev == null) { tab.base = d.text; tab.rev = d.rev || ''; } // 1.99.0: the text the edit started from, for a save to merge
  if (draft != null) { d.text = draft; d.truncated = false; }
  lib.viewText = d.text; viewerContent = null;
  v.hidden = false; fullViewer(opts.full ?? wasFull); document.body.classList.add('viewer-open'); $('#viewer-form').hidden = true;
  $('#viewer-name').textContent = f.name;
  moreActions(false);
  $('#viewer-path').textContent = `${f.folder} · ${fmtSize(f.size)} · ${fmtDate(f.created)} · #${f.id}`;
  const officePages = f.kind === 'office' && d.pages; // LibreOffice installed: the real pages
  const rendered = RENDERED.includes(f.kind) && !officePages;
  const csv = f.kind === 'text' && /\.(csv|tsv)$/i.test(f.name) && typeof d.text === 'string'; // 1.90.0: a table (csv.js) is its view and its editor
  const ro = isReadonly(f.folder);
  const editable = !ro && f.note || !ro && (f.kind === 'text' && f.size < 2_000_000 && !/\.(html?|eml)$/i.test(f.name));
  // 1.228.0: a Markdown file is one page, read and written at the same place (mdedit.js); locked in a read-only folder
  const wysiwyg = isMd(f.name) && !d.truncated && typeof d.text === 'string' && (f.note || (f.kind === 'text' && f.size < 2_000_000));
  const framed = rendered && !csv && !wysiwyg;
  const opens = rendered || officePages || ['image', 'pdf', 'audio'].includes(f.kind);
  $('#viewer-open').href = officePages ? `api/files/${f.id}/pdf/${encodeURIComponent(f.name.replace(/\.[^.]+$/, ''))}.pdf` : rendered ? previewUrl(f) : fileUrl(f);
  $('#viewer-open').hidden = !opens;
  $('#viewer-download').href = fileUrl(f) + '?download=1'; $('#viewer-download').setAttribute('download', f.name);
  const del = $('#viewer-delete'); del.dataset.confirm = ''; del.textContent = 'Delete';
  for (const b of ['#viewer-rename', '#viewer-move', '#viewer-reindex', '#viewer-delete']) $(b).hidden = ro;
  $('#viewer-connector').hidden = !/\.zip$/i.test(lib.file?.name || '');
  $('#viewer-script').hidden = !/\.py$/i.test(lib.file?.name || '');
  $('#viewer-contribute').textContent = t(commOn() ? 'Put in the common library…' : 'Share to the company knowledge base');
  $('#viewer-contribute').hidden = !commOn() && !(state.status?.fleet && spaceOf(state.space)?.hub_contribute && (f.kind === 'image' || f.note || f.kind === 'text'));
  const hasText = !editable && (f.kind === 'office' || f.kind === 'pdf' || /\.(html?|eml)$/i.test(f.name)) && d.text && !/^\(No text found/.test(d.text);
  const paged = officePages || (f.kind === 'pdf' && d.pages);
  const office = !!d.office; // 1.96.0: Collabora Online opens it (docs/design/explorateur.md, 3.4): its tab comes first
  const tabs = [office && ['office', ro ? 'Document' : 'Edit'], framed && ['view', 'View'], paged && ['pages', 'Pages'], editable && !csv && !wysiwyg && ['edit', 'Edit'], hasText && ['text', 'Text only']].filter(Boolean);
  let html = '';
  // 1.102.1: Collabora is set up but does not answer: said, rather than an Edit tab that is simply missing
  if (!office && d.office_problem) html += `<p class="office-down muted small" role="status">${icon('triangle-exclamation-point')}<span>${esc(t('The document editor (Collabora) does not answer, so this file opens read-only. Asked: {e}', { e: d.office_problem }))}</span></p>`;
  if (f.kind === 'image') html += `<a href="${fileUrl(f)}" target="_blank" rel="noopener" title="Open full size"><img src="${fileUrl(f)}?v=${f.size}-${f.changed || f.created}" alt="${esc(f.name)}"></a>`;
  if (f.kind === 'audio') html += isVideo(f) ? `<video controls playsinline preload="metadata" src="${fileUrl(f)}"></video>` : `<audio controls preload="metadata" src="${fileUrl(f)}"></audio>`;
  const pagesHtml = () => {
    const first = Math.min(d.pages, Math.max(5, opts.page || 0)); // a citation's page is loaded too
    return `<div class="pdf-pages" id="pdf-pages">${Array.from({ length: first }, (_, i) => pdfPageHtml(f.id, i + 1, d.pages)).join('')}</div>`
      + (d.pages > first ? `<button id="pdf-more" class="btn small" type="button" data-next="${first + 1}">Show more pages (${d.pages - first} left)</button>` : '');
  };
  if (tabs.length > 1) html += `<div class="tabs" role="tablist">${tabs.map(([k, l], i) => `<button class="tab" data-tab="${k}" type="button" role="tab" aria-selected="${i === 0}">${l}</button>`).join('')}</div>`;
  if (office) html += `<div class="office-pane" data-pane="office"><div class="row office-row"><span id="office-state" class="muted small">Opening the document editor…</span><span class="spacer"></span><button id="viewer-full" class="btn small btn-quiet" type="button" aria-pressed="false" title="Full screen (Esc to leave)">Full screen</button></div><div class="office-host"></div></div>`;
  if (paged) html += `<div data-pane="pages">${pagesHtml()}</div>`;
  if (framed) html += `<iframe id="viewer-frame" class="doc-frame" data-pane="view" title="${esc(f.name)}" sandbox="${FRAME_SANDBOX} allow-scripts" referrerpolicy="no-referrer"></iframe>`;
  if (csv) html += `<div id="viewer-edit-box" class="viewer-edit viewer-csv-box"><div id="viewer-csv"></div>${editable ? '' : `<div class="row">${d.truncated ? '<span class="muted small">Only the beginning of this file is shown. Download it to see everything.</span>' : ''}<span class="spacer"></span><button id="viewer-full" class="btn small btn-quiet" type="button" aria-pressed="false" title="Full screen (Esc to leave)">Full screen</button></div>`}`
    + (editable ? '<div class="row"><button id="viewer-save" class="btn btn-primary" type="button">Save</button><span id="viewer-state" class="muted small"></span><span class="spacer"></span><button id="viewer-csv-src" class="btn small btn-quiet" type="button" aria-pressed="false" title="Edit the file as text">Text</button><button id="viewer-full" class="btn small btn-quiet" type="button" aria-pressed="false" title="Full screen (Esc to leave)">Full screen</button></div>' : '') + '</div>';
  else if (wysiwyg) html += `<div id="viewer-edit-box" class="viewer-edit"><div id="viewer-rte"><p class="muted small">${esc(t('Loading…'))}</p></div></div>`;
  else if (editable) html += `<div id="viewer-edit-box" class="viewer-edit" data-pane="edit" ${framed ? 'hidden' : ''}><textarea id="viewer-editor" class="editor" spellcheck="true" aria-label="Content">${esc(d.text)}</textarea><div class="row"><button id="viewer-save" class="btn btn-primary" type="button">Save</button><span id="viewer-state" class="muted small"></span><span class="spacer"></span><button id="viewer-full" class="btn small btn-quiet" type="button" aria-pressed="false" title="Full screen (Esc to leave)">Full screen</button></div></div>`;
  html += '<details id="viewer-versions" class="versions" hidden></details>';
  if (hasText) html += `<pre class="extracted" data-pane="text" hidden>${esc(d.text)}${d.truncated ? '\n…' : ''}</pre>`;
  if (!rendered) {
    if (f.status === 'pending' || f.status === 'processing') html += '<p class="muted">Reading this file… it will be searchable in a moment.</p>';
    else if (d.text && !hasText) html += `<h4>${f.kind === 'audio' ? 'Transcript' : f.kind === 'image' ? 'What the assistant sees' : 'Text'}</h4><pre class="extracted">${esc(d.text)}${d.truncated ? '\n…' : ''}</pre>`;
    else if (f.kind === 'other') html += '<p class="muted">This kind of file cannot be shown here; download it to open it.</p>';
  }
  viewerEd?.destroy(); viewerEd = null; unmountPdf(); unmountOffice();
  body.innerHTML = html;
  tab.auto = false;
  const dirty = () => {
    if (!tab.auto) { const s = $('#viewer-state'); if (s) s.textContent = 'Unsaved changes'; }
    ftabDirty(f.id, true); viewerChromeSoon();
    if (tab.auto) viewerEd?.typed();
  };
  let rte = null;
  if (wysiwyg) {
    if (tab.reading == null) tab.reading = matchMedia('(max-width:767px)').matches; // a phone opens to read: a touch would bring its keyboard
    rte = await makeMdEditor($('#viewer-rte'), d.text, { locked: !editable, pictures: editable ? mdPictures(f.folder) : null, assistant: editable ? (q, passage) => mdAssist(f, q, passage) : null, onReview: r => assistReviewed(f, r), reading: tab.reading || !editable, onChange: dirty, onScroll: planSpy });
    if (lib.file !== f) { rte.destroy(); return; } // another file was opened meanwhile
    viewerEd = rte;
    mdActions(rte, tab, editable);
    if (editable && rte.acts) mdAutosave(rte, f, tab);
  }
  if (csv) {
    try { await loadCsv(); } catch { toast('The table could not be loaded.'); }
    if (lib.file !== f) return; // another file was opened meanwhile
    if (window.TalixioCsv) {
      const text = d.truncated ? d.text.replace(/[^\r\n]*$/, '') : d.text; // a cut file: its last, partial line left out
      rte = viewerEd = TalixioCsv.grid($('#viewer-csv'), text, { readonly: !editable, tsv: /\.tsv$/i.test(f.name), onChange: dirty });
      const sb = $('#viewer-csv-src');
      if (sb) sb.onclick = () => { sb.setAttribute('aria-pressed', String(rte.toggleSource())); };
    }
  }
  const content = () => rte ? rte.value : $('#viewer-editor').value;
  if (editable) viewerContent = content;
  if (editable && rte && draft == null) tab.base = rte.value; // the text as the editor writes it (Milkdown, the table may reformat): the merge starts from it
  if (opts.page && paged) { // open on the cited page
    const pg = body.querySelectorAll('.pdf-page')[opts.page - 1];
    if (pg) setTimeout(() => { pg.scrollIntoView({ block: 'start' }); pg.classList.add('flash'); }, 300);
  }
  body.classList.toggle('framed', framed || wysiwyg);
  if (framed) fillPreview($('#viewer-frame'), f.id);
  showVersions(f, ro);
  piiPanel(f, d); // pseudonymisation: the document's masked values
  const more = $('#pdf-more');
  if (more) more.onclick = () => {
    const from = +more.dataset.next, to = Math.min(d.pages, from + 9);
    for (let n = from; n <= to; n++) $('#pdf-pages').insertAdjacentHTML('beforeend', pdfPageHtml(f.id, n, d.pages));
    more.dataset.next = to + 1; more.textContent = `Show more pages (${d.pages - to} left)`; more.hidden = to >= d.pages;
  };
  body.querySelectorAll('[data-tab]').forEach(t => t.onclick = () => {
    body.querySelectorAll('[data-tab]').forEach(o => o.setAttribute('aria-selected', String(o === t)));
    body.querySelectorAll('[data-pane]').forEach(p => { p.hidden = p.dataset.pane !== t.dataset.tab; });
    if (t.dataset.tab === 'edit') rte ? rte.focus() : $('#viewer-editor').focus();
  });
  $('#viewer-full')?.addEventListener('click', () => fullViewer(!v.classList.contains('full')));
  if (v.classList.contains('full')) fullViewer(true); // opened while already in full screen: the editor's own button says the way out
  $('#viewer-save')?.addEventListener('click', async e => {
    const b = e.currentTarget, mine = content();
    b.disabled = true;
    try {
      const r = await post('api/library/note', { id: f.id, folder: f.folder, name: f.name, content: mine, rev: tab.rev || '' });
      tab.base = mine; tab.rev = r.rev || ''; // 1.99.0: the next save starts from this one
      if (lib.file !== f) return;
      if (content() === mine) { // 1.99.1: typed while it was saving: that stays unsaved
        $('#viewer-state').textContent = 'Saved';
        if (rte) rte.saved();
        ftabDirty(f.id, false);
      }
      const fr = $('#viewer-frame'); if (fr) fillPreview(fr, f.id);
      loadLibrary(); presenceBeat();
    } catch (err) {
      if (err.status === 409 && lib.file === f) await coeditMerge(f, tab, mine); // 1.99.0: changed elsewhere meanwhile: both versions merged
      else toast(err.message);
    } finally { b.disabled = false; }
  });
  if (!csv && !rte?.toggleSource) $('#viewer-edit-box')?.addEventListener('input', dirty); // the table and the Markdown page say themselves what changed (their search is no change)
  $('#viewer-rte .rte-bar')?.addEventListener('click', e => { if (e.target.closest('button:not(.src)')) dirty(); });
  if (draft != null && lib.file === f) { if (!tab.auto) viewerEdit(); dirty(); }
  if (office) { body.querySelector('[data-tab=office]')?.click(); mountOffice(f); }
  if (f.kind === 'pdf' && d.pages) mountPdf(f, opts.page, ro); // 1.94.0: the PDF drawn by PDF.js, with its annotations
  viewerChrome();
  assistRender(); // 1.93.0: the assistant beside the file follows it
  refsFollow(); // 1.260.0
  presenceStart(f, editable ? tab : null); // 1.99.0: who else has it open, and whether it changed elsewhere
}
