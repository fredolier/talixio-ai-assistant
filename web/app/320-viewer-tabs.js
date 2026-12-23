// The files open as tabs, the outline.

// ---- 1.92.0, the explorer (docs/design/explorateur.md, step 1): files open as tabs, full screen with an outline ----
/** The open files, in the order they were opened. A tab left with unsaved changes keeps them (draft) in this page only:
 *  never in the browser's storage, where a document's text would outlive the session. Only ids and names are kept. */
const ftabs = { list: [] };
const FTABS_KEY = LSK + 'talixio.lib.tabs';
try { ftabs.list = (JSON.parse(localStorage.getItem(FTABS_KEY) || '[]') || []).filter(x => x && Number.isInteger(+x.id) && +x.id > 0).slice(0, 30)
  .map(x => ({ id: +x.id, name: String(x.name || ''), kind: String(x.kind || 'md'), dirty: false, draft: null })); } catch { ftabs.list = []; }
const ftabOf = id => ftabs.list.find(x => x.id === id);
function ftabsSave() { try { localStorage.setItem(FTABS_KEY, JSON.stringify(ftabs.list.map(({ id, name, kind }) => ({ id, name, kind })))); } catch {} }
function ftabAdd(f) {
  let tb = ftabOf(f.id);
  if (!tb) { tb = { id: f.id, name: f.name, kind: fileFt(f), dirty: false, draft: null }; ftabs.list.push(tb); }
  tb.name = f.name; tb.kind = fileFt(f);
  ftabsSave(); renderFtabs();
  return tb;
}
function ftabRemove(id) { ftabs.list = ftabs.list.filter(x => x.id !== id); ftabsSave(); }
function ftabDirty(id, on) {
  const tb = ftabOf(id); if (!tb) return;
  if (!on) tb.draft = null;
  if (tb.dirty !== on) { tb.dirty = on; tb.confirm = false; renderFtabs(); if (id === pres.id) presenceBeat(); } // 1.99.0: the other windows see it
}
/** The open file's unsaved text goes into its tab before the reader shows something else. */
function ftabStash() {
  const f = lib.file, tb = f && ftabOf(f.id);
  if (tb?.dirty && viewerContent) { try { tb.draft = viewerContent(); } catch {} viewerFlush(); }
}
/** The reader's ✕ and Escape: a saved file's tab closes, a tab with unsaved changes stays, with them. */
function ftabLeave() {
  const f = lib.file;
  if (f) {
    const tb = ftabOf(f.id), saved = tb?.auto && viewerFlush();
    ftabStash(); if (!tb?.dirty) ftabRemove(f.id);
    else if (saved) saved.then(ok => { if (ok && lib.file?.id !== f.id && !tb.dirty) { ftabRemove(f.id); renderFtabs(); } }); // it goes once saved
  }
  closeViewer();
}
/** A tab's own ✕: unsaved changes are dropped only on a second click. */
function ftabClose(id) {
  const tb = ftabOf(id); if (!tb) return;
  if (tb.auto && tb.dirty && !tb.failed && lib.file?.id === id && !$('#viewer').hidden) { ftabLeave(); return; }
  if (tb.dirty && !tb.confirm) { tb.confirm = true; renderFtabs(); toast(t('Unsaved changes: click ✕ again to close without saving.')); return; }
  ftabRemove(id);
  if (lib.file?.id === id) { lib.file = null; closeViewer(); } else renderFtabs();
}
const FT_ICON = { md: 'file-text', xls: 'file-spreadsheet', img: 'image', pdf: 'file', doc: 'file-text' };
function renderFtabs() {
  const v = $('#viewer'), open = !v.hidden, full = v.classList.contains('full'), cur = open ? lib.file?.id : null;
  const html = `<button type="button" class="ftab ftab-lib"${open ? '' : ' aria-current="page"'}>${icon('folder')}<span>${esc(t('Library'))}</span></button>`
    + ftabs.list.map(x => `<span class="ftab${x.dirty && (!x.auto || x.failed) ? ' dirty' : ''}${x.confirm ? ' confirm' : ''}" data-id="${x.id}"${x.id === cur ? ' aria-current="page"' : ''}>`
      + `<button type="button" class="ftab-open" title="${esc(x.name)}">${icon(FT_ICON[x.kind] || 'file')}<span class="ftab-name no-i18n">${esc(x.name)}</span>`
      + (x.dirty && (!x.auto || x.failed) ? `<i class="ftab-dot" title="${esc(t('Unsaved changes'))}"></i>` : '') + '</button>'
      + `<button type="button" class="ftab-x" aria-label="${esc(t('Close {name}', { name: x.name }))}" title="${esc(t(x.confirm ? 'Click again to close without saving' : 'Close'))}">${icon('x')}</button></span>`).join('');
  for (const nav of [$('#lib-tabs'), $('#viewer-tabs')]) { if (nav) nav.innerHTML = html; }
  $('#lib-tabs').hidden = !ftabs.list.length;
  $('#viewer-tabs').hidden = !open || !(full || ftabs.list.length > 1);
}
for (const nav of [$('#lib-tabs'), $('#viewer-tabs')]) nav.addEventListener('click', e => {
  const el = e.target.closest('.ftab-lib, .ftab-open, .ftab-x'); if (!el) return;
  if (el.classList.contains('ftab-lib')) { if (!$('#viewer').hidden) closeViewer(); return; }
  const id = +el.closest('.ftab').dataset.id;
  if (el.classList.contains('ftab-x')) ftabClose(id);
  else if (!(lib.file?.id === id && !$('#viewer').hidden)) { if ($('#view-library').hidden && $('#viewer').hidden) location.hash = '#library'; openFile(id); }
});
const isMd = name => /\.(md|markdown)$/i.test(name || '');
/** The headings of a Markdown text (outside code blocks), for the outline. */
function mdHeadings(text) {
  const out = []; let fence = false;
  for (const line of String(text || '').split('\n')) {
    if (/^ {0,3}(```|~~~)/.test(line)) { fence = !fence; continue; }
    const m = !fence && line.match(/^ {0,3}(#{1,6})\s+(.+?)\s*#*\s*$/);
    if (m) out.push({ level: m[1].length, text: m[2].replace(/[*_`]/g, '') });
  }
  return out;
}
const countWords = text => (String(text || '').match(/[\p{L}\p{N}]+(?:['’-][\p{L}\p{N}]+)*/gu) || []).length;
let viewerChromeT = 0;
function viewerChromeSoon() { clearTimeout(viewerChromeT); viewerChromeT = setTimeout(viewerChrome, 400); }
/** 1.228.0: the outline of a Markdown page. With room beside the page it stays open (the choice is kept); without, it comes
 *  over the page from its button and goes once a heading is chosen. */
const PLAN_KEY = LSK + 'talixio.lib.plan', PLAN_ROOM = 940;
const plan = { side: true, over: false, room: null, pick: -1 };
try { plan.side = localStorage.getItem(PLAN_KEY) !== '0'; } catch {}
const planRoom = () => $('#viewer-body').clientWidth + ($('#viewer-outline').classList.contains('over') ? 0 : $('#viewer-outline').offsetWidth) >= PLAN_ROOM;
function planToggle() {
  if (planRoom()) { plan.side = !plan.side; try { localStorage.setItem(PLAN_KEY, plan.side ? '1' : '0'); } catch {} } else plan.over = !plan.over;
  viewerChrome();
}
new ResizeObserver(() => { if (!$('#viewer').hidden && planRoom() !== plan.room) viewerChrome(); }).observe($('#viewer-body'));
/** The heading being read, marked in the outline. */
let planT = 0;
function planSpy() {
  cancelAnimationFrame(planT);
  planT = requestAnimationFrame(() => {
    const page = $('#viewer .mde-page'), L = $('#viewer-outline').hidden ? [] : [...$('#viewer-outline').querySelectorAll('a')], H = L.length && viewerEd?.headings?.();
    if (!page || !H) return;
    const p = page.getBoundingClientRect(), top = i => H[i]?.el?.getBoundingClientRect?.().top ?? Infinity;
    if (!(top(plan.pick) >= p.top - 1 && top(plan.pick) < p.bottom)) plan.pick = -1; // the one just chosen, as long as it is on the screen (the last ones cannot reach the top)
    let n = Math.max(0, plan.pick); if (plan.pick < 0) H.forEach((h, i) => { if (top(i) < p.top + 80) n = i; });
    L.forEach((a, i) => { if (i === n) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
  });
}
/** The reader's frame: the tabs, the outline and the status bar of a Markdown page, and of any file in full screen. */
function viewerChrome() {
  const v = $('#viewer'), f = lib.file, full = !v.hidden && v.classList.contains('full'), page = !v.hidden && !!$('#viewer-rte');
  renderFtabs();
  const ol = $('#viewer-outline'), st = $('#viewer-status');
  if (!ol || !st) return;
  if (!(full || page) || !f) { ol.hidden = true; st.hidden = true; return; }
  let heads = page && viewerEd?.headings?.(), text = page && viewerEd?.text;
  if (text == null || text === false) { text = lib.viewText || ''; if (viewerContent) { try { text = viewerContent(); } catch {} } }
  heads ||= isMd(f.name) ? mdHeadings(text) : [];
  plan.room = planRoom();
  ol.classList.toggle('over', !plan.room);
  ol.hidden = !heads.length || !(plan.room ? plan.side : plan.over);
  const html = ol.hidden ? '' : `<b>${esc(t('Outline'))}</b>` + heads.map((h, i) => `<a href="#" data-h="${i}" class="no-i18n" style="padding-left:calc(var(--sp-3) * ${h.level - 1} + var(--sp-2))">${esc(h.text)}</a>`).join('');
  if (ol._html !== html) { ol.innerHTML = html; ol._html = html; }
  const pb = $('#viewer-plan'); if (pb) { pb.disabled = !heads.length; pb.setAttribute('aria-pressed', String(!ol.hidden)); }
  planSpy();
  const type = isMd(f.name) ? 'Markdown' : /\.(csv|tsv)$/i.test(f.name) ? t('Table') : f.kind === 'text' ? t('Text') : fileLabel(f);
  const words = ['text', 'office', 'pdf'].includes(f.kind) || f.note ? t('{n} words', { n: countWords(text) }) : '';
  const lvl = LEVELS[lib.level]?.label;
  st.innerHTML = [type, words, lvl && t(lvl)].filter(Boolean).map(x => `<span>${esc(x)}</span>`).join('')
    + `<span class="viewer-keys">${!full ? '' : esc(t(viewerContent ? 'Ctrl+S save · Esc leave full screen' : 'Esc leave full screen'))}</span>`;
  st.hidden = false;
}
$('#viewer-outline').addEventListener('click', e => {
  const a = e.target.closest('a[data-h]'); if (!a) return; e.preventDefault();
  const n = +a.dataset.h;
  if (!plan.room) { plan.over = false; viewerChrome(); }
  const h = viewerEd?.headings?.()?.[n]?.el;
  if (h) { h.scrollIntoView({ block: 'start', behavior: 'smooth' }); setTimeout(() => { plan.pick = n; planSpy(); }, 500); return; }
  const ta = document.querySelector('#viewer .md-src:not([hidden]), #viewer-editor');
  if (ta) { // the source: the cursor to the heading's line
    let seen = -1, pos = 0, fence = false;
    for (const line of ta.value.split('\n')) {
      if (/^ {0,3}(```|~~~)/.test(line)) fence = !fence;
      else if (!fence && /^ {0,3}#{1,6}\s+/.test(line) && ++seen === n) break;
      pos += line.length + 1;
    }
    ta.focus(); ta.setSelectionRange(pos, pos);
  }
});
$('#viewer-fs').addEventListener('click', () => fullViewer(!$('#viewer').classList.contains('full')));
const typing = el => !!el?.closest?.('input, textarea, select, [contenteditable=""], [contenteditable=true], .ProseMirror');
document.addEventListener('keydown', e => {
  if (e.defaultPrevented || e.altKey) return;
  const open = !$('#viewer').hidden;
  if ((e.ctrlKey || e.metaKey) && !e.shiftKey && e.key.toLowerCase() === 's' && open) { // Ctrl+S: save the open file
    const b = $('#viewer-save'); if (b && b.offsetParent) { e.preventDefault(); b.click(); }
    else if (viewerEd?.save) { e.preventDefault(); viewerEd.save().then(ok => { if (ok && !ftabOf(lib.file?.id)?.dirty) { const st = $('#viewer-state'); if (st && viewerEd?.save) st.textContent = t('Saved'); } }); }
    return;
  }
  if ((e.ctrlKey || e.metaKey) && !e.shiftKey && e.key.toLowerCase() === 'f' && open && !e.target.closest?.('.mde-find') && !document.querySelector('dialog[open]')) {
    if (viewerEd?.find?.()) e.preventDefault(); // Ctrl+F: the page's own search; pressed again in it, the browser's
    return;
  }
  if (e.ctrlKey || e.metaKey || e.key.toLowerCase() !== 'f' || typing(e.target) || document.querySelector('dialog[open]')) return;
  if (open) { e.preventDefault(); fullViewer(!$('#viewer').classList.contains('full')); }
  else if (!$('#view-library').hidden && lib.cur) { e.preventDefault(); openFile(lib.cur, { full: true }); }
});
