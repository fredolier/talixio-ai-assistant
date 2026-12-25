// The demonstration of a profession: a made-up space to try the assistant on.

/** 1.260.0: what the card of the profession and Today's first steps show about it; '' when this profession has none. $d: api/trade's demo. */
function demoCard(d) {
  if (!d?.available) return '';
  return `<div class="demo-card"><p class="muted">${esc(t('Try it on a made-up example: its documents, its tasks, nothing real. You can take it away at any time.'))}</p>
    <button type="button" class="btn small" data-demo="open">${icon('folder-open')}${esc(t('Open the demonstration'))}</button>${d.space ? `<button type="button" class="btn small btn-quiet" data-demo="remove">${icon('trash')}${esc(t('Take away the demonstration'))}</button>` : ''}</div>`;
}
function demoWire(box) {
  box.querySelectorAll('[data-demo]').forEach(b => { b.onclick = async () => {
    if (b.dataset.demo === 'remove' && !confirm(t('Take away the demonstration? Its documents and tasks go to the trash, its conversation is erased.'))) return;
    b.disabled = true;
    try { await (b.dataset.demo === 'remove' ? demoRemove() : demoOpen()); } catch (e) { toast(t(e.message)); b.disabled = false; }
  }; });
}
/** Made the first time, then only opened: its conversation in the chat, its first document in the library. */
async function demoOpen() {
  const d = await post('api/trade/demo', {});
  await loadSpaces(); await switchSpace(d.space, { keepHash: true });
  lib.folder = spaceOf(d.space).folder; location.hash = '#library' + lib.folder;
  await loadLibrary(); // its level is known before the document says it
  if (d.file) await openFile(d.file);
}
async function demoRemove() {
  await post('api/trade/demo', { remove: 1 });
  await loadSpaces(); if (!state.spaces.some(s => s.id === state.space)) await switchSpace(0, { keepHash: true });
  toast(t('The demonstration is gone.')); await loadTrade();
}
