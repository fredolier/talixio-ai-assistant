// One file open in several windows: who is there, merging.

// ---- 1.99.0, co-editing (docs/design/explorateur.md, task 4.2): one person, several windows and devices ----
/** This page's id, for the server to tell its windows apart (Presence), and the device's name as people read it. */
const TAB_ID = globalThis.crypto?.randomUUID?.() || (Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12));
function deviceName() {
  const u = navigator.userAgent;
  const browser = /Edg\//.test(u) ? 'Edge' : /OPR\//.test(u) ? 'Opera' : /Firefox\//.test(u) ? 'Firefox' : /Chrome\//.test(u) ? 'Chrome' : /Safari\//.test(u) ? 'Safari' : t('a browser');
  const os = /iPhone/.test(u) ? 'iPhone' : /iPad/.test(u) ? 'iPad' : /Android/.test(u) ? 'Android' : /Windows/.test(u) ? 'Windows'
    : /Mac OS X/.test(u) ? 'Mac' : /CrOS/.test(u) ? 'ChromeOS' : /Linux/.test(u) ? 'Linux' : '';
  return os ? t('{browser} on {os}', { browser, os }) : browser;
}
let DEVICE = ''; // set on first use: the dictionary is loaded by then
const device = () => DEVICE ||= deviceName();
/** The open file's presence: every 20 seconds (and on coming back to the page) the window says it has it open; the answer
 *  is the other windows that do, and the file's content now, so a change made elsewhere is seen before saving. */
const pres = { id: 0, tab: null, timer: 0, seq: 0, rev: '', dirty: false, reloading: false };
function presenceStart(f, tab) {
  if (pres.id && pres.id !== f.id) presenceGone(pres.id);
  pres.id = f.id; pres.tab = tab; pres.rev = ''; pres.dirty = false; pres.reloading = false; clearInterval(pres.timer);
  pres.timer = setInterval(presenceBeat, 20000);
  $('#viewer-presence').hidden = true;
  presenceBeat();
}
/** $after: the last save, which the server must have before it reads the file again (Presence::beat). */
function presenceStop(after = Promise.resolve()) {
  const id = pres.id; if (id) after.finally(() => { if (pres.id !== id) presenceGone(id); });
  pres.id = 0; pres.tab = null; pres.rev = ''; pres.seq++; clearInterval(pres.timer);
  $('#viewer-presence').hidden = true;
}
function presenceGone(id) { // sent as the page goes away too: keepalive
  fetch(`api/files/${id}/presence`, { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' },
    body: JSON.stringify({ tab: TAB_ID, gone: true }) }).catch(() => {});
}
/** Being edited: unsaved changes, or a page that saves itself typed in a minute ago at most. */
const ftabEditing = tb => !!tb && (tb.dirty || (tb.typed || 0) > Date.now() - 60000);
async function presenceBeat() {
  const id = pres.id; if (!id) return;
  const n = ++pres.seq;
  let r; try { r = await post(`api/files/${id}/presence`, { tab: TAB_ID, device: device(), editing: ftabEditing(ftabOf(id)) }); } catch { return; }
  if (n === pres.seq && pres.id === id) presenceRender(r);
}
function presenceRender(r) {
  const el = $('#viewer-presence'), tab = pres.tab, parts = [];
  // 1.107.0: a new version written by the assistant shows at once when nothing here is unsaved (a text's tab, or Collabora
  // saying so); the editor's own saves (Collabora's) move the version this window has without a word
  pres.rev ||= r.rev;
  const base = tab?.rev || pres.rev, dirty = tab ? !!ftabOf(pres.id)?.dirty : pres.dirty;
  const byAssistant = !!(base && r.rev && r.rev !== base && r.origin === 'assistant');
  if (tab?.auto && r.rev && base && r.rev !== base) { if (!dirty) presencePull(byAssistant); r = { ...r, rev: '' }; } // 1.229.0: the other version comes in by itself; with something unsaved here, the save under way merges both
  else if (byAssistant && !dirty) { if (!pres.reloading) { pres.reloading = true; presenceReload(true); } return; }
  if (!tab && r.rev && !byAssistant) pres.rev = r.rev;
  const others = r.others || [];
  if (others.length) {
    const who = others.map(o => (o.device || t('another window')) + (o.editing ? ' ' + t('(editing)') : '')).join(', ');
    parts.push(`<span class="vp-item">${icon('users')}<span class="no-i18n">${esc(t('Also open on {devices}', { devices: who }))}</span></span>`);
  }
  if (tab?.rev && r.rev && r.rev !== tab.rev) { // changed elsewhere: another window, the assistant, Collabora, a share
    const dirty = !!ftabOf(pres.id)?.dirty;
    parts.push(`<span class="vp-item vp-changed">${icon('rotate-cw')}<span>${esc(t(dirty ? 'Changed elsewhere since you opened it: saving will merge both versions.' : 'Changed elsewhere since you opened it.'))}</span>`
      + (dirty ? '' : `<button type="button" class="btn small btn-quiet" data-pres-reload>${esc(t('Reload'))}</button>`) + '</span>');
  } else if (!tab && byAssistant) // Collabora with unsaved changes: reloading would lose them, so the person chooses
    parts.push(`<span class="vp-item vp-changed">${icon('rotate-cw')}<span>${esc(t('The assistant saved a new version: reloading it drops what you typed since your last save.'))}</span>`
      + `<button type="button" class="btn small btn-quiet" data-pres-reload>${esc(t('Reload'))}</button></span>`);
  el.innerHTML = parts.join('');
  el.hidden = !parts.length;
}
$('#viewer-presence').addEventListener('click', e => { if (e.target.closest('[data-pres-reload]') && pres.id) presenceReload(false); });
/** 1.229.0: the version saved elsewhere, put in the page while nothing here is unsaved: the caret and the place stay. */
async function presencePull(byAssistant) {
  const f = lib.file, tab = pres.tab, ed = viewerEd; if (!f || pres.pulling) return;
  pres.pulling = true;
  try {
    const d = await api(`api/files/${f.id}/text`);
    if (lib.file !== f || viewerEd !== ed || tab.dirty) return;
    tab.base = d.text; tab.rev = d.rev || ''; await ed.sync(d.text); ftabDirty(f.id, false); viewerChromeSoon();
    if (byAssistant) toast(t('The assistant saved a new version of this file.'));
  } catch {} finally { pres.pulling = false; }
}
/** The open file again, on its version now; the Edit tab stays open. $auto: the assistant's version, shown by itself. */
async function presenceReload(auto) {
  const editing = !!$('#viewer-body [data-tab=edit][aria-selected=true]');
  const page = $('#viewer .mde-page'), top = page?.scrollTop, caret = page?.contains(document.activeElement);
  await openFile(pres.id);
  if (editing || caret) viewerEdit();
  if (top) $('#viewer .mde-page')?.scrollTo(0, top); // 1.228.0: a document read or written stays at the same place
  if (auto) toast(t('The assistant saved a new version of this file.'));
}
document.addEventListener('visibilitychange', () => { if (!document.hidden) presenceBeat(); });
addEventListener('pagehide', () => { if (pres.id) presenceGone(pres.id); });
/** A save refused because the file changed meanwhile (409): the other version fetched, both merged line by line from the
 *  text this edit started from (docdiff.js, merge3). Where both changed the same lines, the person chooses which wins. The
 *  merge goes into the editor, unsaved: the person checks it, then saves. */
async function coeditMerge(f, tab, mine) {
  let d; try { [d] = await Promise.all([api(`api/files/${f.id}/text`), loadDiff()]); } catch (e) { toast(e.message); return; }
  if (lib.file !== f) return;
  // 1.99.1: line ends compared alike (a text area gives \n, a Windows file has \r\n); the editor's own kept
  const lf = x => String(x ?? '').replace(/\r\n/g, '\n');
  const base = lf(tab.base), theirs = lf(d.text);
  const merge = prefer => { const now = viewerContent ? viewerContent() : mine; // typed while the other version came: kept
    const r = TalixioDiff.merge3(base, lf(now), theirs, prefer); return { ...r, text: /\r\n/.test(now) ? r.text.replace(/\n/g, '\r\n') : r.text }; };
  let m = merge('mine');
  if (m.conflicts) {
    const pick = await mergeAsk(m.conflicts);
    if (!pick || lib.file !== f) return;
    m = merge(pick);
  }
  tab.base = d.text; tab.rev = d.rev || ''; // the next save is checked against the version just merged in
  await viewerReplace(m.text);
  const msg = t(tab.auto ? 'Merged with the version saved elsewhere.' : 'Merged with the version saved elsewhere: check it, then save.');
  const st = $('#viewer-state'); if (st && !tab.auto) st.textContent = msg;
  toast(msg); presenceBeat();
}
function mergeAsk(n) {
  const d = $('#merge-dialog');
  $('#merge-text').textContent = t('You and the other version changed the same lines in {n} place(s). Everything else from both is kept. Which version should win in those places?', { n });
  d.returnValue = '';
  d.showModal();
  return new Promise(res => d.addEventListener('close', () => res(d.returnValue), { once: true }));
}
