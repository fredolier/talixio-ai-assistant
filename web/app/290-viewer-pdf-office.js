// The PDF reader, Word, Excel and PowerPoint in Collabora, tables, comparisons.

// ---- 1.94.0, the PDF reader (docs/design/explorateur.md, tasks 2.1 to 2.3): web/public/pdfview.js and PDF.js (vendor/) ----
const PDFJS = 'vendor/pdfjs-6.5.438'; // web/vendor-src/pdfjs/build.sh
const PDFLIB = 'vendor/pdf-lib-1.17.1/pdf-lib.esm.min.js'; // web/vendor-src/pdf-lib/build.sh: loaded when a PDF's pages are saved
/** A form (a file in it) posted: the JSON answer, or an Error with the server's message, as api() does. */
async function postForm(path, fd) {
  const res = await fetch(path, { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd, credentials: 'same-origin' });
  let data; try { data = await res.json(); } catch { data = { error: `Server error (HTTP ${res.status})` }; }
  if (res.status === 401) { showLogin(); throw new Error(data.error || 'Please sign in.'); }
  if (!res.ok) throw new Error(data.error || `Request failed (${res.status})`);
  return data;
}
/** A file of the library chosen by its name: { id, name } or null. key: one kind of choice (its palette is kept); test: which files are offered. */
const pickers = {};
function pickFile(key, { label, placeholder, empty, test }) {
  if (!window.TalixioUI?.command) return Promise.resolve(null);
  const p = pickers[key] ||= {}; p.test = test;
  const item = f => ({ id: `${key}:${f.id}`, label: f.name, hint: f.folder, raw: true, icon: icon('file'), keywords: f.folder, run: () => { const d = p.done; p.done = null; d?.({ id: f.id, name: f.name }); } });
  p.ui ||= TalixioUI.command({
    id: 'pick-' + key, label, placeholder, empty, close: t('Close'),
    groups: () => [{ label: t('Recent files'), items: lib.recents.filter(f => p.test(f)).map(item) }],
    dynamic: async (q, signal) => {
      const r = await api(`api/library/search?q=${encodeURIComponent(q)}&folder=%2F&mode=quick`, { signal });
      return [{ label: t('Files'), items: (r.names?.files || []).filter(f => p.test(f)).slice(0, 12).map(item) }];
    },
  });
  return new Promise(res => {
    p.done?.(null); p.done = res;
    p.ui.open(document.activeElement);
    p.ui.el?.addEventListener('close', () => setTimeout(() => { if (p.done === res) { p.done = null; res(null); } }), { once: true });
  });
}
/** The PDF reader's « Add a PDF from the library ». */
const pickPdf = except => pickFile('pdf', { label: t('Add a PDF from the library'), placeholder: t('PDF name…'), empty: t('No PDF found'), test: f => fileFt(f) === 'pdf' && f.id !== except });
/** 1.230.0: a picture for a Markdown page: sent beside it, in « Images », or taken from the library. Named by its number: moved or renamed, it still shows. */
const mdPictures = folder => ({
  async add(file) {
    try {
      const d = new Date(), two = n => String(n).padStart(2, '0'), fd = new FormData(), ext = (file.type.split('/')[1] || 'png').replace('jpeg', 'jpg').replace(/\W.*/, '');
      const stamp = `${d.getFullYear()}-${two(d.getMonth() + 1)}-${two(d.getDate())} ${two(d.getHours())}.${two(d.getMinutes())}.${two(d.getSeconds())}`;
      fd.append('file', file, /^image\.\w+$/i.test(file.name) || !file.name ? `${t('Picture')} ${stamp}.${ext}` : file.name); // a pasted picture has no name of its own
      fd.append('folder', (folder === '/' ? '' : folder) + '/Images');
      const { file: f } = await postForm('api/files', fd);
      lib.wrote = true;
      return { src: `/files/${f.id}`, alt: f.name.replace(/\.\w+$/, '').replace(/[[\]]/g, '') };
    } catch (e) { toast(t('The picture was not added: {error}', { error: t(e.message) })); return null; }
  },
  async pick() {
    const f = await pickFile('picture', { label: t('Add a picture from the library'), placeholder: t('Picture name…'), empty: t('No picture found'), test: f => fileFt(f) === 'img' });
    return f && { src: `/files/${f.id}`, alt: f.name.replace(/\.\w+$/, '').replace(/[[\]]/g, '') };
  },
});
let pdfViewLib = null, viewerPdf = null;
function loadPdfView() {
  return pdfViewLib ||= new Promise((ok, fail) => document.head.appendChild(Object.assign(document.createElement('script'),
    { src: new URL('pdfview.js', APP_SRC).href, onload: ok, onerror: () => { pdfViewLib = null; fail(new Error('pdfview.js')); } })));
}
/** The Pages tab of a PDF: the server's page images until the reader is ready, and if it cannot start (they stay). */
async function mountPdf(f, page, ro) {
  const pane = $('#viewer-body [data-pane=pages]');
  if (!pane) return;
  const box = document.createElement('div');
  try {
    await loadPdfView();
    if (lib.file !== f) return;
    const v = await TalixioPdf.open(box, { base: PDFJS, url: new URL(`${fileUrl(f)}?v=${f.size}-${f.changed || f.created}`, document.baseURI).href, id: f.id, name: f.name, page, readonly: ro,
      api, post, toast, icon, pdflib: PDFLIB, upload: postForm, pickPdf,
      saved: () => { if (lib.file?.id === f.id) openFile(f.id); loadLibrary().catch(() => {}); } });
    if (lib.file !== f || !pane.isConnected) { v.destroy(); return; }
    viewerPdf?.destroy(); viewerPdf = v;
    pane.replaceChildren(box); pane.classList.add('pdfv-host'); $('#viewer-body').classList.add('pdfjs');
  } catch (e) { console.warn('PDF reader', e); }
}
// ---- 1.96.0, Word, Excel and PowerPoint in Collabora Online (docs/design/explorateur.md, tasks 3.1 to 3.4) ----
// The server gives the editor's address and a token for this file (POST api/files/{id}/office); the token is posted to
// it by a form whose target is the frame, as WOPI asks (never in an address the browser keeps). Collabora then reads and
// saves the file through /wopi/files/{id}: each save is a new version, read and indexed again.
let viewerOffice = null;
async function mountOffice(f) {
  const host = $('#viewer-body .office-host'), state = $('#office-state');
  if (!host) return;
  let o;
  try { o = await post(`api/files/${f.id}/office`, { device: device() }); } catch (e) {
    if (lib.file !== f || !host.isConnected) return;
    state.textContent = t('The document editor could not open this file: {error}', { error: e.message });
    const next = $('#viewer-body [data-tab]:not([data-tab=office])');
    if (next) { host.innerHTML = `<button type="button" class="btn small">${esc(t('Show the preview'))}</button>`; host.firstChild.onclick = () => next.click(); }
    return;
  }
  if (lib.file !== f || !host.isConnected) return;
  const name = 'office-' + f.id + '-' + Date.now().toString(36);
  const frame = Object.assign(document.createElement('iframe'), { name, className: 'office-frame', title: f.name });
  frame.allow = 'clipboard-read; clipboard-write; fullscreen'; frame.setAttribute('allowfullscreen', '');
  const form = Object.assign(document.createElement('form'), { method: 'post', action: o.url, target: name, hidden: true });
  for (const [k, v] of [['access_token', o.token], ['access_token_ttl', String(o.ttl)]]) form.append(Object.assign(document.createElement('input'), { type: 'hidden', name: k, value: v }));
  const origin = new URL(o.url).origin;
  const onMsg = e => { // Collabora says when the document is on screen
    if (e.origin !== origin || e.source !== frame.contentWindow) return;
    let m; try { m = typeof e.data === 'string' ? JSON.parse(e.data) : e.data; } catch { return; }
    if (m?.MessageId === 'App_LoadingStatus' && m.Values?.Status === 'Frame_Ready') // 1.107.0: to be told of unsaved changes
      frame.contentWindow?.postMessage(JSON.stringify({ MessageId: 'Host_PostmessageReady', SendTime: Date.now() }), origin);
    if (m?.MessageId === 'Doc_ModifiedStatus' && pres.id === f.id) pres.dirty = m.Values?.Modified === true || m.Values?.Modified === 'true';
    if (m?.MessageId === 'App_LoadingStatus' && m.Values?.Status === 'Document_Loaded') {
      state.textContent = o.mode === 'edit' ? t('Changes are saved as a new version of the file.') : t('Read only: this folder cannot be changed.');
      frame.classList.add('loaded');
    }
  };
  addEventListener('message', onMsg);
  viewerOffice = { f, destroy: () => { removeEventListener('message', onMsg); frame.remove(); form.remove(); loadLibrary().catch(() => {}); } }; // 1.99.1: the editor's session ends with it
  host.replaceChildren(frame, form);
  form.submit();
}
function unmountOffice() { viewerOffice?.destroy(); viewerOffice = null; }
function unmountPdf() { viewerPdf?.destroy(); viewerPdf = null; $('#viewer-body')?.classList.remove('pdfjs'); }
let viewerEd = null;
let viewerContent = null; // the open file's text as edited (null: not editable)
let csvLib = null, diffLib = null;
/** web/public/docdiff.js, the difference shown when the assistant proposes changes: loaded the first time. */
function loadDiff() {
  return diffLib ||= new Promise((ok, fail) => document.head.appendChild(Object.assign(document.createElement('script'),
    { src: new URL('docdiff.js', APP_SRC).href, onload: ok, onerror: () => { diffLib = null; fail(new Error('docdiff.js')); } })));
}
/** web/public/csv.js, the CSV table: loaded the first time a CSV file opens. */
function loadCsv() {
  return csvLib ||= new Promise((ok, fail) => document.head.appendChild(Object.assign(document.createElement('script'),
    { src: new URL('csv.js', APP_SRC).href, onload: ok, onerror: () => { csvLib = null; fail(new Error('csv.js')); } })));
}
