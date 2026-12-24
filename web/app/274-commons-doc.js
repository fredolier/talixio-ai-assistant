// One document of the firm's common library: read, written by several people, its versions.

// A text saves by itself a moment after a change, from the content it started from (rev): the library refuses it when a colleague
// saved meanwhile, and nothing is lost (commConflict). While it is open, each window says so, and shows who else is there.
const COMM_BEAT = 20000, COMM_SAVE = 2000, COMM_AGAIN = 5000;
const commLeft = new Set(); // documents left whose last words are not saved yet
let commDoc = null; // { f, level, rev, edit, text, ed, writing, dirty, saving, held, timers }

/** Leaves the document on the screen, saved. */
function commLeave() {
  const d = commDoc; if (!d) return;
  commDoc = null; clearInterval(d.beat); clearTimeout(d.wait);
  d.left = d.ed?.value; commLeft.add(d);
  commSave(d).finally(() => { d.ed?.destroy(); if (!d.dirty) commLeft.delete(d); commDo('presence', { id: d.f.id, tab: TAB_ID, gone: true }).catch(() => {}); });
}
async function commOpen(id) {
  commLeave();
  $('#comm-tools').hidden = $('#comm-list').hidden = true;
  const box = $('#comm-doc'); box.hidden = false; box.innerHTML = '';
  let r; try { r = await commGet('text/' + id); } catch (e) { box.innerHTML = `<div class="placeholder"><p>${esc(e.message)}</p><a class="btn small" href="#commons">${esc(t('All the folders'))}</a></div>`; return; }
  if (location.hash !== '#commons/doc/' + id) return; // gone elsewhere meanwhile
  const f = r.file, d = commDoc = { f, level: r.level, rev: r.rev, edit: r.edit, text: r.text }, note = f.note || f.kind === 'text';
  const may = r.edit || (await commGet('list', { folder: f.folder }).catch(() => ({}))).edit;
  if (commDoc !== d) return;
  box.innerHTML = `<header class="comm-head"><a class="btn btn-quiet icon" href="#commons/in/${encodeURIComponent(f.folder)}" aria-label="${esc(t('Back to the folder'))}" title="${esc(t('Back to the folder'))}">${icon('chevron-left')}</a>
      <div class="comm-title"><h3 class="no-i18n">${esc(f.name)}</h3><p class="muted small"><span class="no-i18n">${esc(f.folder)}</span> · <span id="comm-by">${esc(t('changed on {date} by {who}', { date: fmtDate(f.changed), who: f.by ? byWho(f.by) : '?' }))}</span>${r.level === 'confidential' ? ` · ${esc(t('Confidential'))}` : ''} <span id="comm-state" role="status"></span></p></div>
      ${r.edit ? `<button id="comm-edit" class="btn btn-primary" type="button">${esc(t('Edit'))}</button>` : ''}
      ${may && !note ? `<button id="comm-new" class="btn" type="button">${esc(t('New version'))}</button><input id="comm-new-file" type="file" hidden>` : ''}
      ${f.viewable && !note ? `<a class="btn btn-primary" href="api/commons/view/${f.id}" target="_blank" rel="noopener">${esc(t('Open'))}</a>` : ''}
      <a class="btn" href="api/commons/download/${f.id}" download="${esc(f.name)}">${esc(t('Download'))}</a>
      <button id="comm-menu" class="btn btn-quiet icon" type="button" aria-haspopup="menu" aria-label="${esc(t('Actions'))}">${icon('ellipsis')}</button></header>
    <p id="comm-others" class="comm-others" role="status" hidden></p><div id="comm-body" class="comm-body"></div><details id="comm-versions" class="comm-versions" hidden></details>`;
  $('#comm-menu').onclick = e => { e.stopPropagation(); commFileMenu(e.currentTarget, d.f, may, true); };
  if (r.edit) $('#comm-edit').onclick = () => commWrite(d, !d.writing);
  if (may && !note) {
    $('#comm-new').onclick = () => $('#comm-new-file').click();
    $('#comm-new-file').onchange = async e => {
      const file = e.target.files[0]; if (!file) return;
      try { await commSend('replace', file, { id: f.id, rev: d.rev }); toast(t('New version saved: the earlier one is kept for 30 days.')); commOpen(id); }
      catch (err) { toast(err.message); if (err.status === 409) commOpen(id); }
    };
  }
  const body = $('#comm-body');
  if (note && fileFt(f) === 'md' && /\.(md|markdown)$/i.test(f.name)) {
    d.ed = await makeMdEditor(body, r.text, { reading: true, locked: !r.edit, onChange: () => commChanged(d) });
    if (commDoc !== d) { d.ed.destroy(); return; }
  } else if (note) {
    body.innerHTML = `<textarea class="md-src editor no-i18n" rows="20" readonly aria-label="${esc(f.name)}"></textarea>`;
    const a = body.firstChild; a.value = r.text; a.oninput = () => commChanged(d);
    d.ed = { get value() { return a.value; }, read: on => { a.readOnly = on; }, focus: () => a.focus(), saved() {}, destroy() {}, sync(x) { a.value = x; } };
  } else body.innerHTML = (['image', 'pdf'].includes(f.kind) ? `<img class="comm-thumb" src="api/commons/${f.kind === 'image' ? 'view' : 'thumb'}/${f.id}" alt="">` : '')
    + (r.text.trim() ? `<div class="extracted no-i18n">${esc(r.text)}</div>` : `<p class="muted">${esc(t('No text could be read in this document: open or download it.'))}</p>`);
  body.querySelector('img')?.addEventListener('error', e => e.target.remove());
  commVersions(d, may); commBeat(d); d.beat = setInterval(() => commBeat(d), COMM_BEAT);
  if (COMM.edit === id) { COMM.edit = 0; if (r.edit) commWrite(d, true); }
}

// ---- writing ----
async function commWrite(d, on) {
  if (!on) await commSave(d);
  if (commDoc !== d || d.held) return;
  d.writing = on; d.ed.read(!on); $('#comm-edit').textContent = t(on ? 'Done' : 'Edit');
  if (on) d.ed.focus();
  commBeat(d);
}
function commChanged(d) {
  d.dirty = true; if (d === commDoc) $('#comm-state').textContent = '· ' + t('changes not saved yet');
  clearTimeout(d.wait); d.wait = setTimeout(() => commSave(d), COMM_SAVE);
}
/** Saves what changed; one save at a time, the next one from its result. */
async function commSave(d) {
  if (d.saving) { await d.saving; }
  if (!d.dirty || d.held || !d.edit) return;
  const text = d.left ?? d.ed.value; d.dirty = false;
  d.saving = commDo('note', { id: d.f.id, text, rev: d.rev, draft: TAB_ID }).then(r => {
    d.rev = r.file.rev; d.text = text; if (d.left === undefined) { if (!d.dirty) d.ed.saved?.(); } else commLeft.delete(d);
    if (d === commDoc) $('#comm-state').textContent = '· ' + t('saved');
  }, e => {
    d.dirty = true;
    if (e.status === 409) return commConflict(d, text);
    if (e.status >= 400 && e.status < 500 && e.status !== 401) return commRefused(d, text, e.message);
    toast(e.message); clearTimeout(d.wait); d.wait = setTimeout(() => commSave(d), COMM_AGAIN); // the network, the server restarting, a session to open again
  }).finally(() => { d.saving = null; });
  await d.saving;
}
/** Refused for good (the right taken back, the document deleted): the text is shown, to be kept elsewhere. */
async function commRefused(d, mine, why) {
  d.held = true;
  const v = await commAsk(t('“{name}” could not be saved', { name: d.f.name }), `<textarea class="no-i18n" rows="8" readonly aria-label="${esc(t('Your text'))}">${esc(mine)}</textarea>`, t('Copy my text'), { cancel: false, other: t('Leave it'), text: why });
  if (!v?.other) await copyText(mine);
  d.dirty = false; commLeft.delete(d);
  if (d === commDoc) commOpen(d.f.id);
}
/** A colleague saved first. Both are kept, or theirs only: never decided by itself. */
async function commConflict(d, mine) {
  d.held = true;
  const v = await commAsk(t('A colleague changed “{name}” meanwhile', { name: d.f.name }), '', t('Keep both'), { other: t('Keep theirs only'), cancel: false,
    text: t('Your text was not saved over theirs. Keep both: yours is added beside, under another name, and you can compare them.') });
  const both = !v?.other; // closed without a choice: nothing is lost
  if (both) try {
    const dot = d.f.name.lastIndexOf('.'), name = t('{name} (version of {who})', { name: dot > 0 ? d.f.name.slice(0, dot) : d.f.name, who: state.status?.assistant?.name || state.status?.name || '' }) + (dot > 0 ? d.f.name.slice(dot) : '');
    const { file } = await commDo('note', { folder: d.f.folder, name, text: mine }); toast(t('Yours was saved as {name}', { name: file.name }));
  } catch (e) { return commRefused(d, mine, e.message); }
  d.dirty = false; commLeft.delete(d);
  if (d === commDoc) commOpen(d.f.id);
}

// ---- who else is there ----
async function commBeat(d) {
  let r; try { r = await commDo('presence', { id: d.f.id, tab: TAB_ID, editing: !!d.writing }); } catch (e) { if (e.status === 404 && d === commDoc) { d.held = true; $('#comm-others').hidden = false; $('#comm-others').textContent = e.message; } return; }
  if (d !== commDoc || d.saving || d.held) return;
  const who = r.others.map(o => t(o.editing ? '{name} is writing' : '{name} has it open', { name: o.name }));
  $('#comm-others').hidden = !who.length; $('#comm-others').textContent = who.join(' · ');
  if (r.rev === d.rev || d.dirty || !d.ed?.sync) return; // with a change of one's own under way, the save says it
  const now = await commGet('text/' + d.f.id).catch(() => null);
  if (!now || d !== commDoc || d.dirty || d.saving) return;
  await d.ed.sync(now.text); d.rev = now.rev; d.dirty = false;
  $('#comm-by').textContent = t('changed on {date} by {who}', { date: fmtDate(now.file.changed), who: byWho(now.file.by) });
}
async function commVersions(d, may) {
  const { versions } = await commGet('versions/' + d.f.id).catch(() => ({ versions: [] })), box = $('#comm-versions');
  if (d !== commDoc || !versions.length) return;
  box.hidden = false;
  box.innerHTML = `<summary>${esc(t('Earlier versions ({n})', { n: versions.length }))}</summary><ul>${versions.map(v => `<li><span>${esc(t('until {date}', { date: fmtDayTime(v.replaced) }))} · ${esc(fmtSize(v.size))}</span>${may ? `<button class="btn small" type="button" data-v="${v.id}">${esc(t('Put it back'))}</button>` : ''}</li>`).join('')}</ul>`;
  box.querySelectorAll('[data-v]').forEach(b => b.onclick = async () => {
    await commSave(d);
    try { await commDo('version', { id: d.f.id, version: +b.dataset.v, rev: d.rev }); toast(t('Put back: what was there is kept as a version.')); commOpen(d.f.id); } catch (e) { toast(e.message); }
  });
}
addEventListener('beforeunload', e => { for (const d of [commDoc, ...commLeft]) if (d?.dirty) { commSave(d); e.preventDefault(); } });
