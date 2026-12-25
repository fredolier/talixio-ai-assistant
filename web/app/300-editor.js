// The Markdown editor: loading, saving by itself, closing.

// ---- the library's Markdown editor: Milkdown (vendor/, loaded the first time it is needed) ----
const MILKDOWN = 'vendor/milkdown-7.26.1.js';
let milkdownLib = null;
/** The engine (Milkdown, third party) and web/public/mdedit.js, which holds the rest of the editor. */
function loadMilkdown() {
  // from the page's address: app.js itself is served under v/<version>/
  return milkdownLib ||= Promise.all([import(new URL(MILKDOWN, document.baseURI).href), window.TalixioMd || new Promise((ok, fail) => document.head.appendChild(
    Object.assign(document.createElement('script'), { src: new URL('mdedit.js', APP_SRC).href, onload: ok, onerror: () => fail(new Error('mdedit.js')) })))])
    .then(([m]) => m).catch(e => { milkdownLib = null; throw e; });
}
/** 1.226.4: the header of properties of a Markdown file (« --- », « key: value » lines, « --- » at the very top; the rule of
 *  src/Library/Markdown.php), with the blank lines under it: '' when there is none. The visual editor knows nothing of it (it made it
 *  a heading), so it never sees it: the header is put back as it was. */
function mdFront(text) {
  const lines = String(text || '').split('\n');
  if (lines[0].trim() !== '---') return '';
  const end = lines.slice(0, 80).findIndex((l, i) => i > 0 && /^(---|\.\.\.)\s*$/.test(l));
  if (end < 2) return '';
  let keys = 0;
  for (const l of lines.slice(1, end)) {
    if (!l.trim() || /^\s*#/.test(l)) continue; // a blank line, a YAML comment
    if (/^[\p{L}\p{N}_][\p{L}\p{N}_ .-]{0,40}:(\s|$)/u.test(l)) keys++; else if (!keys) return '';
  }
  if (!keys) return '';
  let n = end + 1; while (n < lines.length && !lines[n].trim()) n++;
  return n < lines.length ? lines.slice(0, n).join('\n') + '\n' : text;
}
/**
 * A Markdown file edited like a document, its source one click away (toggleSource). value is the file to save:
 * the text it was opened with as long as nothing changed, so a file is never reformatted just by opening it.
 * Without the editor (the script failed to load), its source is edited as plain text.
 * field: a small one inside a form or a page (mdField): label, hint are its own words.
 */
async function makeMdEditor(box, text, { source = false, reading = false, locked = false, pictures = null, assistant = null, onReview = () => {}, label = '', hint = '', field = false, onChange = () => {}, onScroll = () => {} } = {}) {
  let M;
  try { M = await loadMilkdown(); } catch {
    if (locked) { box.innerHTML = `<div class="extracted">${md(text)}</div>`; return { value: text, saved() {}, focus() {}, destroy() {}, source: false }; }
    box.innerHTML = `<textarea class="md-src editor" spellcheck="true" aria-label="${esc(label || t('Content (Markdown)'))}"></textarea>`;
    const a = box.firstChild; a.value = text; a.readOnly = reading; a.addEventListener('input', () => onChange());
    return {
      get value() { return a.value; }, saved() {}, focus: () => a.focus(), destroy() {}, source: true,
      append(x) { a.value = a.value.replace(/\s*$/, '\n\n') + x; onChange(); }, replace(x) { a.value = x; onChange(); }, // the assistant's answer, its accepted changes
    };
  }
  box.className = 'md-editor';
  box.innerHTML = '<div class="md-bar"><div class="md-tools"></div><div class="md-acts"></div></div><div class="md-visual"></div><textarea class="md-src editor" hidden spellcheck="true" aria-label="Content (Markdown)"></textarea>';
  const vis = box.querySelector('.md-visual'), bar = box.querySelector('.md-tools'), src = box.querySelector('.md-src');
  let ed = null, loaded = text, srcMode = source, front = '', crlf = false, quiet = false;
  src.addEventListener('input', () => onChange());
  const build = async markdown => {
    await ed?.destroy(); ed = null;
    crlf = /\r\n/.test(markdown); // a file with Windows line ends keeps them
    const lf = markdown.replace(/\r\n?/g, '\n');
    front = mdFront(lf); loaded = markdown;
    ed = await TalixioMd.create(M, vis, lf.slice(front.length), { bar, reading, locked, onChange: () => { if (!quiet) onChange(); }, onScroll, openFile, pictures, onReview, label, hint, field,
      assistant: assistant && (async (q, passage) => { const x = await assistant(q, passage); return x == null || passage ? x : x.replace(/\r\n?/g, '\n').slice(mdFront(x.replace(/\r\n?/g, '\n')).length); }) });
    if (front) { // the file's properties: shown, and edited in the source only
      const h = document.createElement('p'); h.className = 'md-front no-i18n'; h.title = t('The file\'s properties: edit them in the Markdown source');
      h.textContent = front.split('\n').slice(1).filter(l => l.trim() && !/^(---|\.\.\.)\s*$/.test(l)).join(' · ');
      vis.querySelector('.mde-page').prepend(h);
    }
  };
  /** Another text put in the page where it differs: the caret, the scroll and the pictures shown stay. False when it cannot. */
  const swap = markdown => {
    const lf = markdown.replace(/\r\n?/g, '\n');
    if (!ed || mdFront(lf) !== front) return false;
    quiet = true; try { if (!ed.swap(lf.slice(front.length))) return false; } finally { quiet = false; }
    crlf = /\r\n/.test(markdown); loaded = markdown; ed.settle();
    return true;
  };
  const visual = () => {
    if (!ed?.changed) return loaded;
    const now = front + ed.markdown.replace(/\n*$/, '\n');
    return crlf ? now.replace(/\n/g, '\r\n') : now;
  };
  if (srcMode) { src.value = text; vis.hidden = bar.hidden = true; src.hidden = false; } else await build(text);
  return {
    acts: box.querySelector('.md-acts'), // where the owner puts its own buttons, beside the tools
    get reading() { return reading; },
    read(on) { reading = on; src.readOnly = on; ed?.read(on); },
    find() { if (srcMode) return false; ed.find(); return true; },
    /** The page's headings and its text without the Markdown; null in the source. */
    headings: () => (srcMode ? null : ed.headings()),
    get text() { return srcMode ? null : ed.text; },
    get value() { return srcMode ? src.value : visual(); },
    get source() { return srcMode; },
    saved() { if (srcMode) return; loaded = visual(); ed.settle(); },
    async toggleSource() {
      if (srcMode) { await build(src.value); srcMode = false; } else { src.value = visual(); srcMode = true; }
      vis.hidden = bar.hidden = srcMode; src.hidden = !srcMode; this.focus();
      return srcMode;
    },
    focus() { srcMode ? src.focus() : ed?.focus(); },
    /** 1.93.0: text added at the end (the assistant's answer); the file then has unsaved changes. */
    async append(x) {
      const now = (srcMode ? src.value : visual()).replace(/\s*$/, '\n\n') + x.replace(/\s*$/, '\n');
      if (srcMode) src.value = now; else await build(now);
      onChange();
    },
    /** 1.98.0: the whole text replaced (the assistant's changes accepted); it is what is saved, as given, until the next edit. */
    async replace(x) {
      if (srcMode) src.value = x; else if (!swap(x)) await build(x);
      onChange();
    },
    /** 1.232.0: the assistant's version, its changes shown in the page to accept or refuse: how many; null when the page cannot show them (the source, the header changed). */
    review(x) { const lf = x.replace(/\r\n?/g, '\n'); return srcMode || mdFront(lf) !== front ? null : ed.review(lf.slice(front.length)); },
    /** 1.229.0: the version saved elsewhere, put in place of this one: not a change of this window. */
    async sync(x) { if (srcMode) src.value = x; else if (!swap(x)) await build(x); },
    destroy() { ed?.destroy(); ed = null; },
  };
}
/**
 * 1.233.0: the Markdown editor as a field: a task's description, a memory file. value can be read and set at any time: the
 * editor loads behind, and until it is there the text it was given is the value. The text comes back as it was when nothing changed.
 */
function mdField(box, { label, hint = '', folder = null, onChange = () => {} }) {
  let ed = null, text = '', n = 0;
  box.className = 'mdf';
  return {
    get value() { return ed ? ed.value : text; },
    set value(v) {
      const mine = ++n, inner = document.createElement('div'); text = v; ed?.destroy(); ed = null; box.replaceChildren(inner);
      makeMdEditor(inner, v, { field: true, label, hint, pictures: folder && { add: f => mdPictures(folder()).add(f), pick: () => mdPictures('').pick() }, onChange: () => onChange() }).then(e => {
        if (mine !== n) { e.destroy(); return; } // another text was given meanwhile
        ed = e; if (!e.acts) return;
        e.acts.innerHTML = `<button type="button" class="mde-btn" aria-pressed="false" title="${esc(t('Markdown source'))}" aria-label="${esc(t('Markdown source'))}">${icon('file-text')}</button>`;
        const b = e.acts.firstChild; b.onclick = async () => { b.setAttribute('aria-pressed', String(await e.toggleSource())); };
      });
    },
    focus() { ed?.focus(); },
  };
}
/** The three appearances of a Markdown page, kept on this device; an export takes the one on screen. */
const MD_LOOKS = [['', 'Standard'], ['report', 'Report'], ['dense', 'Dense']];
const mdLook = () => { try { const k = localStorage.getItem(LSK + 'talixio.mdlook') || ''; return MD_LOOKS.some(l => l[0] === k) ? k : ''; } catch { return ''; } };
function mdLookSet(k) { try { localStorage.setItem(LSK + 'talixio.mdlook', k); } catch {} const e = $('#viewer-rte'); if (e) e.dataset.look = k; planSpy(); }
/** 1.228.0: the buttons beside the tools of a Markdown page: the outline, the search, the menu (reading, the source), then what
 *  it is saved by. tab: the file's tab, which remembers whether it is being read. */
function mdActions(rte, tab, editable) {
  if (!rte.acts) { // the engine did not load: the plain editor, and its Save button
    if (editable) $('#viewer-edit-box').insertAdjacentHTML('beforeend', '<div class="row"><button id="viewer-save" class="btn btn-primary" type="button">Save</button><span id="viewer-state" class="muted small"></span></div>');
    return;
  }
  $('#viewer-rte').dataset.look = mdLook();
  const act = (id, ic, label, more = '') => `<button id="${id}" class="mde-btn" type="button" title="${esc(t(label))}" aria-label="${esc(t(label))}"${more}>${icon(ic)}</button>`;
  rte.acts.innerHTML = act('viewer-plan', 'list-tree', 'Outline', ' aria-pressed="false"') + act('viewer-find', 'search', 'Find and replace (Ctrl+F)') + act('viewer-mode', 'ellipsis', 'Display', ' aria-haspopup="menu"')
    + '<span id="viewer-state" class="muted small" role="status"></span>'
    + (editable ? '<button id="viewer-write" class="btn small" type="button">Edit</button>' : '');
  if (editable) $('#viewer-write').hidden = !rte.reading;
  rte.write = on => { tab.reading = !on; rte.read(!on); if (editable) $('#viewer-write').hidden = on; if (on) rte.focus(); };
  const source = async () => { if (rte.reading && editable) rte.write(true); await rte.toggleSource(); $('#viewer-find').disabled = rte.source; viewerChrome(); };
  $('#viewer-plan').onclick = () => planToggle();
  $('#viewer-find').onclick = () => rte.find();
  if (editable) $('#viewer-write').onclick = () => rte.write(true);
  $('#viewer-mode').onclick = e => { e.stopPropagation(); openRowMenu(e.currentTarget, [
    ...(editable && !rte.source ? [{ label: t(rte.reading ? 'Edit the page' : 'Reading view'), run: () => rte.write(rte.reading) }] : []),
    { label: t(rte.source ? 'Back to the page' : 'Markdown source'), run: source },
    ...(rte.source ? [] : [{ sep: true }, { label: t('Appearance'), head: true }, ...MD_LOOKS.map(([k, l]) => ({ label: t(l), on: mdLook() === k, run: () => mdLookSet(k) }))]),
    { sep: true },
    { label: t('Export to Word'), run: () => mdExport(lib.file, 'docx') },
    { label: t('Export to PDF'), run: () => mdExport(lib.file, 'pdf') },
  ]); };
}
/** 1.230.0: the page as a Word or PDF file, made on the server from what is saved, then downloaded. */
async function mdExport(f, format) {
  if (await viewerFlush() === false) return toast(t('Not saved'));
  const say = () => toast(t('Making the file…')), wait = setInterval(say, 3000); say(); // LibreOffice takes a few seconds
  let text;
  try {
    const r = await post(`api/files/${f.id}/export/${format}`, { look: mdLook() });
    const a = document.createElement('a'); a.href = r.url; a.download = r.name; document.body.append(a); a.click(); a.remove();
    text = t('{name} is ready.', { name: r.name });
  } catch (e) { text = t(e.message); }
  clearInterval(wait); toast(text);
}
/**
 * 1.229.0: a Markdown page saves itself: a moment after the last key, at the latest every few seconds while one types, and
 * as soon as the page is left (another file, another window, the phone locked). The server keeps one version per session.
 * tab.failed: what could not be saved; it is tried again, and the tab shows its dot until it is.
 */
const AUTOSAVE = { pause: 1200, most: 8000, again: [3000, 10000, 30000] };
function mdAutosave(rte, f, tab) {
  const session = TAB_ID + '-' + (tab.session ||= Date.now().toString(36));
  let timer = 0, since = 0, tries = 0, busy = null, merging = false;
  const say = (text, title = '') => { if (viewerEd !== rte) return; const s = $('#viewer-state'); if (s) { s.textContent = text; s.title = title; } };
  const later = ms => { clearTimeout(timer); timer = setTimeout(save, ms); };
  const failed = on => { if (!!tab.failed !== on) { tab.failed = on; renderFtabs(); } };
  async function send(mine) {
    if (mine === tab.base) { ftabDirty(f.id, false); failed(false); say(t('Saved')); return true; }
    say(t('Saving…'));
    try {
      const r = await post('api/library/note', { id: f.id, folder: f.folder, name: f.name, content: mine, rev: tab.rev || '', draft: session });
      tab.base = mine; tab.rev = r.rev || ''; tab.typed = Date.now(); tries = 0; failed(false); lib.wrote = true;
      if (viewerEd !== rte) { if (tab.draft == null || tab.draft === mine) ftabDirty(f.id, false); return true; }
      if (rte.value === mine) { rte.saved(); ftabDirty(f.id, false); say(t('Saved')); }
      return true;
    } catch (e) {
      if (e.status === 409 && viewerEd === rte) {
        const was = tab.rev;
        merging = true; try { await coeditMerge(f, tab, mine); } finally { merging = false; }
        if (tab.rev !== was) later(0); else { failed(true); say(t('Not saved')); } // put off by the person: asked again at the next key
        return false;
      }
      failed(true); say(t('Not saved'), e.message);
      if (e.status && e.status < 500) { if (!tries++) toast(t('Not saved: {error}', { error: e.message })); } // said once; the next key tries again
      else if (viewerEd === rte) later(AUTOSAVE.again[Math.min(tries++, AUTOSAVE.again.length - 1)]); // the connection, the server: again in a moment
      return false;
    }
  }
  /** The text now, saved after the save under way if there is one: true once the file holds it. */
  function save() {
    clearTimeout(timer); since = 0;
    if (merging) { later(AUTOSAVE.pause); return Promise.resolve(false); }
    if (!tab.dirty) return busy || Promise.resolve(true);
    const mine = rte.value; // read now: the page may be gone by the time its turn comes
    const p = (busy || Promise.resolve()).then(() => send(mine)).finally(() => { if (busy === p) busy = null; });
    return busy = p;
  }
  tab.auto = true;
  rte.typed = () => { tab.typed = Date.now(); since ||= tab.typed; if (!merging) later(Math.max(0, Math.min(AUTOSAVE.pause, since + AUTOSAVE.most - Date.now()))); };
  rte.save = save;
  /** The window closes: the text sent on its own, which a browser lets go on up to 64 KB. False when it cannot be. */
  rte.last = () => {
    const body = JSON.stringify({ id: f.id, folder: f.folder, name: f.name, content: rte.value, rev: tab.rev || '', draft: session });
    if (busy || tab.failed || merging || new Blob([body]).size > 60000) return false;
    fetch('api/library/note', { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' }, body }).catch(() => {});
    return true;
  };
}
/** What the open page has not saved yet, saved now (it is left, or the server is about to be asked for its text). */
const viewerFlush = () => (viewerEd?.save && ftabOf(lib.file?.id)?.dirty ? viewerEd.save() : Promise.resolve(true));
document.addEventListener('visibilitychange', () => { if (document.hidden) viewerFlush(); });
$('#viewer').addEventListener('pointerdown', e => { if (e.target.closest('.viewer-actions, #viewer-versions, #viewer-assist, #viewer-refs, #viewer-pii')) viewerFlush(); });
addEventListener('beforeunload', e => { // what cannot be sent on its own, or was refused: the browser asks before leaving
  const L = ftabs.list.filter(x => x.auto && x.dirty);
  if (!L.length || (L.length === 1 && L[0].id === lib.file?.id && viewerEd?.last?.())) return;
  viewerFlush(); e.preventDefault();
});
/** The open file, ready to be written in: its Edit tab, or its page out of reading. */
function viewerEdit() {
  const b = $('#viewer-body [data-tab=edit]');
  if (b) b.click(); else if (viewerEd?.write && viewerContent) viewerEd.write(true); else if (viewerContent) viewerEd?.focus?.();
}
function fullViewer(on) {
  const v = $('#viewer'), b = $('#viewer-full'), fs = $('#viewer-fs');
  v.classList.toggle('full', on);
  if (b) { b.textContent = on ? 'Exit full screen' : 'Full screen'; b.setAttribute('aria-pressed', String(on)); }
  if (fs) {
    fs.setAttribute('aria-pressed', String(on)); fs.setAttribute('aria-label', t(on ? 'Exit full screen' : 'Full screen'));
    fs.title = t(on ? 'Exit full screen (Esc)' : 'Full screen (F)'); fs.innerHTML = icon(on ? 'minimize' : 'maximize');
  }
  viewerChrome();
}
function closeViewer() {
  const saved = viewerFlush();
  presenceStop(saved);
  saved.then(() => { if (lib.wrote) { lib.wrote = false; loadLibrary(); } }); // sizes and dates, once the page is left
  ftabStash(); fullViewer(false); viewerEd?.destroy(); viewerEd = null; viewerContent = null; unmountPdf(); unmountOffice();
  $('#viewer').hidden = true; lib.file = null; document.body.classList.remove('viewer-open'); renderFtabs();
  assistRender();
}
