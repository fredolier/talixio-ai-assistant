// The reader's buttons: rename, move, replace, versions, delete.

$('#viewer-close').onclick = ftabLeave; // 1.92.0: a saved file's tab closes with it, unsaved changes stay in theirs
// on a phone only the main actions show; "More" unfolds the rest
function moreActions(open) {
  $('.viewer-actions').classList.toggle('open', open);
  $('#viewer-more').setAttribute('aria-expanded', String(open));
  $('#viewer-more').textContent = open ? t('Less') : t('More') + ' ▾';
}
$('#viewer-more').onclick = () => moreActions(!$('.viewer-actions').classList.contains('open'));
// capture: seen before the Markdown editor closes its own menu, which is all Esc does then
const MD_MENUS = ['slash-menu', 'toolbar', 'link-edit', 'link-preview'].map(c => `#viewer .milkdown-${c}[data-show=true]`).join() + ',#viewer .top-bar-heading-dropdown';
let mdMenuOpen = false;
window.addEventListener('keydown', e => { mdMenuOpen = e.key === 'Escape' && !!$(MD_MENUS); }, true);
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('#viewer').hidden && !mdMenuOpen && !document.querySelector('dialog[open]')) $('#viewer').classList.contains('full') ? fullViewer(false) : ftabLeave(); });
$('#viewer-form-cancel').onclick = () => { $('#viewer-form').hidden = true; };
$('#viewer-rename').onclick = () => viewerForm(lib.file.name, async v => { const d = await withReplace(r => post(`api/files/${lib.file.id}/rename`, { name: v, ...r })); if (!d) return; await loadLibrary(); openFile(d.file.id); });
$('#viewer-move').onclick = () => viewerForm(lib.file.folder, async v => { const d = await withReplace(r => post(`api/files/${lib.file.id}/move`, { folder: v, ...r })); if (!d) return; toast('Moved to ' + d.file.folder); await loadLibrary(); openFile(d.file.id); }, true);
/**
 * A rename or move onto a name already used there: the server says so (409), the user chooses.
 * Replace: that file gets this content (what it held becomes a version). Keep both: this one is named "name (2)".
 * Resolves to the answer, or null when the user cancels.
 */
async function withReplace(send) {
  try { return await send({}); } catch (e) {
    if (e.status !== 409 || !e.data?.conflict) throw e;
    const choice = await chooseReplace();
    return choice === null ? null : send({ replace: choice });
  }
}
function chooseReplace() {
  return new Promise(resolve => {
    const d = document.createElement('dialog'); d.className = 'dialog'; d.setAttribute('aria-labelledby', 'rp-title');
    d.innerHTML = `<h3 id="rp-title">${esc(t('Replace or keep both?'))}</h3><p>${esc(t('Another file there already has this name.'))}</p>`
      + `<p class="muted small">${esc(t('Replace: that file gets this content, and what it held stays available in its Versions for 30 days. Keep both: this one gets a number, like “name (2)”.'))}</p>`
      + `<div class="row"><button class="btn btn-primary" data-c="1" type="button">${esc(t('Replace'))}</button><button class="btn" data-c="0" type="button">${esc(t('Keep both'))}</button><span class="spacer"></span><button class="btn btn-quiet" data-c="" type="button">${esc(t('Cancel'))}</button></div>`;
    let answer = null;
    d.querySelectorAll('[data-c]').forEach(b => b.onclick = () => { answer = b.dataset.c === '' ? null : b.dataset.c === '1'; d.close(); });
    d.addEventListener('close', () => { d.remove(); resolve(answer); });
    document.body.append(d); d.showModal();
  });
}
/** Earlier contents of the file open in the viewer, kept 30 days: download one, or bring it back. */
async function showVersions(f, ro) {
  const box = $('#viewer-versions'); if (!box) return;
  let list;
  try { ({ versions: list } = await api(`api/files/${f.id}/versions`)); } catch { return; }
  if (lib.file?.id !== f.id || !list.length) return;
  box.hidden = false;
  box.innerHTML = `<summary>${esc(t('Versions'))} (${list.length})</summary><p class="muted small">${esc(t('Earlier contents of this file, kept 30 days after it was replaced.'))}</p>`
    + list.map(v => `<div class="version-row"><span>${esc(new Date(v.created * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }))} · ${fmtSize(v.size)}</span><span class="spacer"></span>`
      + `<a class="btn small btn-quiet" href="api/files/${f.id}/versions/${v.id}/file" download>${esc(t('Download'))}</a>`
      + (ro ? '' : `<button class="btn small" data-v="${v.id}" type="button">${esc(t('Restore'))}</button>`) + '</div>').join('');
  box.querySelectorAll('[data-v]').forEach(b => b.onclick = async () => {
    try { await post(`api/files/${f.id}/versions/${b.dataset.v}/restore`); toast(t('Version restored; the content it replaced is now a version too')); await loadLibrary(); ftabDirty(f.id, false); openFile(f.id); } // the version asked for, not the unsaved text
    catch (e) { toast(e.message); }
  });
}
$('#viewer-reindex').onclick = async () => { try { await post(`api/files/${lib.file.id}/reindex`); toast('It will be read again in a moment'); await loadLibrary(); openFile(lib.file.id); } catch (e) { toast(e.message); } };
$('#viewer-delete').onclick = async () => {
  const b = $('#viewer-delete');
  if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Confirm delete'; return; }
  try { const gone = lib.file.id; await post(`api/files/${gone}/delete`); toast(t('Moved to the trash: restorable for {n} days', { n: 30 })); ftabRemove(gone); closeViewer(); loadLibrary(); } catch (e) { toast(e.message); }
};
$('#viewer-ask').onclick = () => {
  const f = lib.file;
  state.pending.push({ id: f.id, info: f }); renderPending();
  closeViewer(); location.hash = '#chat';
  setTimeout(() => { autosize(); $('#input').focus(); }, 50); // the document is attached: the question is enough
};
