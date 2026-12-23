// Quick capture: a task or a note.

/** Quick capture: a task on the board or a note in the library in one step, without the assistant ("t: …" / "n: …" in the chat does the same). */
let captureKind = 'task';
function openCapture(kind) {
  const d = $('#capture-dialog');
  setCaptureKind(kind || captureKind);
  if (!d.open) d.showModal();
  $('#cap-text').focus();
}
function setCaptureKind(kind) {
  captureKind = kind;
  document.querySelectorAll('#capture-dialog .seg button').forEach(b => b.classList.toggle('on', b.dataset.kind === kind));
  const sp = spaceOf(state.space);
  $('#cap-text').placeholder = t(kind === 'task' ? 'Call the bank about the loan !2' : 'Idea for the newsletter: …');
  $('#cap-hint').textContent = kind === 'task'
    ? t('First line: the title; the next lines: the description. !1 to !5 sets the priority. Goes to the board of {space}.', { space: sp.name })
    : t('Saved as a note in {folder}. The first line gives its name.', { folder: sp.folder || '/Inbox' });
}
document.querySelectorAll('#capture-dialog .seg button').forEach(b => b.onclick = () => { setCaptureKind(b.dataset.kind); $('#cap-text').focus(); });
$('#capture-btn').onclick = () => openCapture();
$('#cap-close').onclick = () => $('#capture-dialog').close();
$('#cap-text').addEventListener('keydown', e => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); $('#capture-form').requestSubmit(); } });
$('#capture-form').onsubmit = async e => {
  e.preventDefault();
  const text = $('#cap-text').value.trim();
  if (!text) return;
  $('#cap-save').disabled = true;
  try {
    const r = await post('api/capture', { kind: captureKind, text, space: state.space });
    $('#cap-text').value = '';
    $('#capture-dialog').close();
    toast(r.reply.replace(/\[([^\]]+)\]\([^)]*\)/g, '$1'));
    if (location.hash.startsWith('#board') && typeof loadBoard === 'function') loadBoard();
  } catch (err) { toast(err.message); }
  finally { $('#cap-save').disabled = false; }
};
