// The assistant beside a file: changes proposed, read and applied.

/** The assistant beside the open file: a question about it, the answer under it, to copy or to add at the end of the file.
 *  It is a message of the conversation of the space you are in, the file attached (the saved version of it).
 *  1.98.0 (task 4.1): or a change to make: the assistant gives the document back changed (api/files/<id>/propose, the
 *  text as it is in the editor), and its changes are shown one by one (docdiff.js) to accept or refuse; the accepted
 *  ones go into the editor, saved as usual. */
const assist = { open: false, threads: new Map() };
const assistEditable = f => !!viewerContent && /\.(md|markdown|txt|csv|tsv)$/i.test(f.name);
function assistLine(cls, sign, parts) {
  const body = parts.map(([w, ch]) => ch ? `<mark>${esc(w)}</mark>` : esc(w)).join('');
  return `<div class="${cls}"><span class="va-sign" aria-hidden="true">${sign}</span><span class="no-i18n">${body || '&nbsp;'}</span></div>`;
}
function assistHunk(x, h, k) {
  const pair = h.del.length === h.add.length && h.del.length <= 20 ? h.del.map((d, i) => TalixioDiff.words(d.replace(/\r$/, ''), h.add[i].replace(/\r$/, ''))) : null;
  const del = h.del.map((l, i) => assistLine('va-del', '−', pair ? pair[i][0] : [[l.replace(/\r$/, ''), false]]));
  const add = h.add.map((l, i) => assistLine('va-add', '+', pair ? pair[i][1] : [[l.replace(/\r$/, ''), false]]));
  const st = x.ok[k], done = x.state !== 'review';
  return `<div class="va-hunk${st === true ? ' ok' : st === false ? ' no' : ''}" role="group" aria-label="${esc(t('Change {n} of {total}', { n: k + 1, total: x.hunks.length }))}">`
    + `<div class="va-hunk-head muted small">${esc(t('Line {n}', { n: h.at + 1 }))}</div><div class="va-lines">${del.join('')}${add.join('')}</div>`
    + (done ? '' : `<div class="va-acts"><button type="button" class="btn small btn-quiet" data-va-ok="${k}" aria-pressed="${st === true}">${icon('check')}${esc(t('Accept'))}</button><button type="button" class="btn small btn-quiet" data-va-no="${k}" aria-pressed="${st === false}">${icon('x')}${esc(t('Refuse'))}</button></div>`)
    + '</div>';
}
function assistEditHtml(x, i) {
  if (x.err) return `<div class="va-a"><p class="va-err">${esc(x.err)}</p></div>`;
  if (x.state === 'page') return `<div class="va-a va-edit" data-va-edit="${i}"><p>${esc(x.total === 1 ? t('1 change proposed, shown in the page: accept or refuse it there.') : t('{n} changes proposed, shown in the page: accept or refuse each one there.', { n: x.total }))}</p></div>`;
  if (x.state === 'paged') return `<div class="va-a va-edit" data-va-edit="${i}"><p class="muted">${esc(x.applied || !x.lost ? (x.applied ? t('{n} of {total} changes accepted.', { n: x.applied, total: x.total }) : t('Changes refused.')) : t('Changes set aside.'))}</p></div>`;
  if (!x.hunks) return `<div class="va-a va-wait">${SPIN}${esc(t('The assistant is writing its changes…'))}</div>`;
  if (!x.hunks.length) return `<div class="va-a"><p class="muted">${esc(t('The assistant proposes no change.'))}</p></div>`;
  const n = x.hunks.length, ok = x.ok.filter(v => v === true).length;
  const head = x.state === 'applied' ? t('{n} of {total} changes applied: save to keep them.', { n: x.applied, total: n })
    : x.state === 'refused' ? t('Changes refused.') : n === 1 ? t('1 change proposed') : t('{n} changes proposed', { n });
  return `<div class="va-a va-edit" data-va-edit="${i}"><div class="va-edit-head"><b>${esc(head)}</b></div>${x.hunks.map((h, k) => assistHunk(x, h, k)).join('')}`
    + (x.state === 'review' ? `<div class="va-acts"><button type="button" class="btn small btn-primary" data-va-apply="${i}"${ok ? '' : ' disabled'}>${esc(t('Apply the accepted changes ({n})', { n: ok }))}</button>`
      + `<button type="button" class="btn small" data-va-all="${i}">${esc(t('Accept all'))}</button><button type="button" class="btn small btn-quiet" data-va-none="${i}">${esc(t('Refuse all'))}</button></div>` : '')
    + '</div>';
}
function assistRender() {
  const box = $('#viewer-assist'), btn = $('#viewer-assist-btn'), f = lib.file;
  btn.setAttribute('aria-pressed', String(assist.open)); btn.classList.toggle('on', assist.open);
  box.hidden = !assist.open || !f;
  if (box.hidden) { box.innerHTML = ''; return; }
  const th = assist.threads.get(f.id) || [];
  const canInsert = !!viewerContent && !/\.(csv|tsv)$/i.test(f.name), canEdit = assistEditable(f);
  const keep = box.dataset.file === String(f.id) ? box.querySelector('.va-form textarea')?.value || '' : ''; // 1.99.1: a half-typed request stays with its file
  box.dataset.file = String(f.id);
  box.innerHTML = `<div class="va-head"><b>${esc(t('Assistant'))}</b><span class="muted small no-i18n">${esc(f.name)}</span><span class="spacer"></span><button type="button" class="btn btn-quiet icon small" data-va-close aria-label="${esc(t('Close'))}" title="${esc(t('Close'))}">${icon('x')}</button></div>`
    + `<div class="va-thread" role="log" aria-live="polite">${th.length ? th.map((x, i) => `<div class="va-q no-i18n">${x.edit ? icon('pencil') : ''}${esc(x.q)}</div>`
      + (x.edit ? assistEditHtml(x, i) : x.a == null ? `<div class="va-a va-wait">${SPIN}${esc(t('Reading the file…'))}</div>`
        : `<div class="va-a"><div class="va-text no-i18n">${md(x.a)}</div><div class="va-acts"><button type="button" class="btn small btn-quiet" data-va-copy="${i}">${icon('copy')}${esc(t('Copy'))}</button>${canInsert ? `<button type="button" class="btn small btn-quiet" data-va-insert="${i}">${esc(t('Insert at the end'))}</button>` : ''}</div></div>`
          + (x.aps || []).map((p, k) => assistApprovalHtml(p, i, k)).join(''))).join('')
      : `<p class="muted small">${esc(t(canEdit ? 'Ask about this file, or say what to change in it: the assistant shows its changes, you accept or refuse each one.' : 'Ask about this file: a summary, what it says about a point, a paragraph to add…'))}</p>`}</div>`
    + `<form class="va-form"><textarea rows="2" aria-label="${esc(t('Your question'))}" placeholder="${esc(t(canEdit ? 'Ask, or say what to change…' : 'Ask about this file…'))}"></textarea><div class="va-btns"><button class="btn btn-primary small" type="submit" value="ask">${esc(t('Ask'))}</button>`
    + (canEdit ? `<button class="btn small" type="submit" value="edit" data-va-propose>${icon('pencil')}${esc(t('Change'))}</button>` : '') + '</div></form>'
    + `<p class="muted small va-note">${esc(t(canEdit ? 'A question and its answer are also kept in the conversation; a change is not.' : 'The question and the answer are also kept in the conversation.'))}</p>`;
  box.querySelector('.va-form textarea').value = keep;
  const log = box.querySelector('.va-thread'); log.scrollTop = log.scrollHeight;
}
/** 1.105.0: an approval the assistant asked for while answering beside the file: decided here, the file stays open. */
function assistApprovalHtml(p, i, k) {
  const a = p.a, done = p.state !== 'waiting';
  const st = p.state === 'approved' ? `<span class="status status-done">${icon('check')}${esc(t('Approved'))}</span>` : p.state === 'rejected' ? `<span class="status">${icon('x')}${esc(t('Rejected'))}</span>`
    : `<span class="status status-waiting">${icon('hand')}${esc(t('Waiting for approval'))}</span>`;
  const args = a.args_decoded && Object.keys(a.args_decoded).length ? `<details class="what-args"><summary>${esc(t('Show the details'))}</summary><pre class="no-i18n">${esc(JSON.stringify(a.args_decoded, null, 2))}</pre></details>` : '';
  return `<div class="va-a va-approval" data-va-ap="${i}:${k}"><div class="va-ap-head">${st}<code class="tech no-i18n">#${a.id} · ${esc(a.tool)}</code></div><div class="no-i18n">${esc(a.summary)}</div>${done ? '' : args}`
    + (p.more ? `<div class="va-text no-i18n">${md(p.more)}</div>` : '')
    + (done ? '' : `<div class="va-acts"><button type="button" class="btn small" data-va-d="reject">${esc(t('Reject'))}</button><button type="button" class="btn small btn-primary" data-va-d="approve">${icon('check')}${esc(t('Approve'))}</button></div>`) + '</div>';
}
const pendingIds = async () => { try { return new Set((await api('api/approvals')).approvals.map(a => a.id)); } catch { return new Set(); } };
/** The approvals asked since $seen (ids already waiting before), added to the question's thread. */
async function assistCatch(x, seen) {
  let list = []; try { list = (await api('api/approvals')).approvals; } catch { return; }
  for (const a of list) if (!seen.has(a.id)) { seen.add(a.id); (x.aps ||= []).push({ a, state: 'waiting' }); }
}
/** A new version of the open file written by the assistant (shell_save with file_id): the reader shows it. */
function assistReloadIf(f, messages) {
  if ((messages || []).some(m => typeof m.content === 'string' && m.content.includes(`(file #${f.id};`)) && lib.file?.id === f.id) { toast(t('The assistant saved a new version of this file.')); openFile(f.id); }
}
async function assistAsk(f, q) {
  const th = assist.threads.get(f.id) || []; assist.threads.set(f.id, th);
  const x = { q, a: null }; th.push(x); assistRender();
  const seen = x.seen = await pendingIds();
  try {
    const r = await post('api/chat', { text: q, files: [f.id], editing: f.id, space: state.space });
    const a = [...(r.messages || [])].reverse().find(m => m.role === 'assistant');
    x.a = typeof a?.content === 'string' ? a.content : '';
    await assistCatch(x, seen);
    assistReloadIf(f, r.messages);
  } catch (e) { th.splice(th.indexOf(x), 1); toast(e.message); }
  if (lib.file?.id === f.id) assistRender();
}
async function assistDecide(f, x, p, d) {
  try {
    const r = await post(`api/approvals/${p.a.id}/${d}`);
    p.state = d === 'approve' ? 'approved' : 'rejected';
    const a = [...(r.messages || [])].reverse().find(m => m.role === 'assistant');
    if (typeof a?.content === 'string' && a.content.trim()) p.more = a.content;
    await assistCatch(x, x.seen || new Set());
    assistReloadIf(f, r.messages);
  } catch (e) { toast(e.message); if (/not found|already/i.test(e.message)) p.state = 'gone'; }
  loadApprovals();
  if (lib.file?.id === f.id) assistRender();
}
/** 1.232.0: what the assistant makes of a Markdown page, or of the words selected in it (passage); null when it could not. */
async function mdAssist(f, instruction, passage) {
  const base = viewerContent();
  try {
    const [r] = await Promise.all([post(`api/files/${f.id}/propose`, { instruction, content: base, passage, space: state.space }), loadDiff()]);
    return passage ? r.content : assistOnto(base, r.content);
  } catch (e) { toast(t(e.message)); return null; }
}
/** The assistant's version of a text, on what the page holds now: what was typed while it was writing stays. */
const assistOnto = (base, theirs) => { const now = viewerContent?.() ?? base; return now === base ? theirs : TalixioDiff.merge3(base, now, theirs).text; };
/** The changes shown in the page are all decided: said, and in the panel when they were asked for there. */
function assistReviewed(f, { accepted, total, lost }) {
  const x = (assist.threads.get(f.id) || []).find(x => x.state === 'page');
  if (x) { x.state = 'paged'; x.applied = accepted; x.lost = lost; }
  toast(lost ? t('The document changed since this proposal: ask again.') : !total ? t('The assistant proposes no change.') : accepted ? t('{n} of {total} changes accepted.', { n: accepted, total }) : t('Changes refused.'));
  if (lib.file?.id === f.id) assistRender();
}
/** 1.98.0: the change asked for, proposed by the assistant on the text as it is in the editor, shown change by change. */
async function assistPropose(f, q) {
  const th = assist.threads.get(f.id) || []; assist.threads.set(f.id, th);
  const base = viewerContent();
  const x = { q, edit: true, base, hunks: null, ok: [], state: 'review' }; th.push(x); assistRender();
  try {
    const [r] = await Promise.all([post(`api/files/${f.id}/propose`, { instruction: q, content: base, space: state.space }), loadDiff()]);
    if (lib.file?.id === f.id && viewerEd?.review && r.content !== base) { // 1.232.0: a Markdown page shows them itself
      for (const y of th) if (y.state === 'page') { y.state = 'paged'; y.lost = true; }
      const n = viewerEd.review(assistOnto(base, r.content));
      if (n) { x.state = 'page'; x.total = n; assistRender(); return; }
    }
    x.hunks = TalixioDiff.hunks(base.split('\n'), r.content.split('\n'));
    x.ok = x.hunks.map(() => null);
  } catch (e) { x.err = e.message; }
  if (lib.file?.id === f.id) assistRender();
}
/** The accepted changes put into the editor, if it still holds the text they were proposed on. */
async function assistApply(x, all = false) {
  if (all) x.ok = x.hunks.map(() => true);
  if (viewerContent?.() !== x.base) { toast(t('The document changed since this proposal: ask again.')); return; }
  const text = TalixioDiff.apply(x.base.split('\n'), x.hunks, x.ok).join('\n');
  x.applied = x.ok.filter(v => v === true).length;
  if (!await viewerReplace(text)) return;
  x.state = 'applied'; assistRender();
  toast(t(ftabOf(lib.file?.id)?.auto ? 'Changes applied.' : 'Changes applied: save to keep them.'));
}
/** Text added at the end of the file being edited (it then has unsaved changes); false when it cannot be edited here. */
async function viewerAppend(text) {
  if (!viewerContent) return false;
  viewerEdit();
  if (viewerEd?.append) await viewerEd.append(text);
  else { const ta = $('#viewer-editor'); if (!ta) return false; ta.value = ta.value.replace(/\s*$/, '\n\n') + text.replace(/\s*$/, '\n'); ta.dispatchEvent(new Event('input', { bubbles: true })); }
  return true;
}
/** 1.98.0: the whole text of the file being edited replaced (the assistant's changes accepted); unsaved until saved. */
async function viewerReplace(text) {
  if (!viewerContent) return false;
  viewerEdit();
  if (viewerEd?.replace) await viewerEd.replace(text);
  else { const ta = $('#viewer-editor'); if (!ta) return false; ta.value = text; ta.dispatchEvent(new Event('input', { bubbles: true })); }
  return true;
}
$('#viewer-assist-btn').addEventListener('click', () => { assist.open = !assist.open; assistRender(); if (assist.open) $('#viewer-assist textarea')?.focus(); });
$('#viewer-assist').addEventListener('click', async e => {
  const b = e.target.closest('button'); if (!b) return;
  const f = lib.file, th = f && assist.threads.get(f.id);
  if (b.matches('[data-va-close]')) { assist.open = false; assistRender(); $('#viewer-assist-btn').focus(); return; }
  if (b.dataset.vaD) { // 1.105.0: an approval decided beside the file
    const [i, k] = b.closest('.va-approval').dataset.vaAp.split(':').map(Number), x = th?.[i], p = x?.aps?.[k]; if (!p || p.state !== 'waiting') return;
    b.closest('.va-approval').querySelectorAll('button').forEach(e => e.disabled = true);
    return assistDecide(f, x, p, b.dataset.vaD);
  }
  if (b.closest('.va-edit')) { // a proposal: a change accepted or refused, all at once, or the accepted ones applied
    const x = th?.[+b.closest('.va-edit').dataset.vaEdit]; if (!x || x.state !== 'review') return;
    if (b.dataset.vaOk != null) x.ok[+b.dataset.vaOk] = x.ok[+b.dataset.vaOk] === true ? null : true;
    else if (b.dataset.vaNo != null) x.ok[+b.dataset.vaNo] = x.ok[+b.dataset.vaNo] === false ? null : false;
    else if (b.dataset.vaAll != null) return assistApply(x, true);
    else if (b.dataset.vaNone != null) x.state = 'refused';
    else if (b.dataset.vaApply != null) return assistApply(x);
    const sel = b.dataset.vaOk != null ? `[data-va-ok="${b.dataset.vaOk}"]` : b.dataset.vaNo != null ? `[data-va-no="${b.dataset.vaNo}"]` : '';
    assistRender();
    if (sel) $(`#viewer-assist .va-edit[data-va-edit="${th.indexOf(x)}"] ${sel}`)?.focus(); // the focus stays where it was
    return;
  }
  const x = th?.[+(b.dataset.vaCopy ?? b.dataset.vaInsert)]; if (!x) return;
  if (b.dataset.vaCopy != null) { try { await navigator.clipboard.writeText(x.a); toast(t('Copied')); } catch { toast(t('Copy did not work in this browser.')); } return; }
  if (await viewerAppend(x.a)) toast(t('Added at the end: save to keep it.'));
});
$('#viewer-assist').addEventListener('submit', e => {
  e.preventDefault();
  const ta = e.target.querySelector('textarea'), q = ta.value.trim(); if (!q || !lib.file) return;
  const edit = e.submitter?.value === 'edit' && assistEditable(lib.file);
  ta.value = ''; (edit ? assistPropose : assistAsk)(lib.file, q);
});
$('#viewer-assist').addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && e.target.matches('textarea')) { e.preventDefault(); e.target.form.requestSubmit(e.ctrlKey || e.metaKey ? e.target.form.querySelector('[data-va-propose]') || undefined : undefined); } });

renderFtabs();
function viewerForm(value, onOk, folders = false) {
  const form = $('#viewer-form'), input = $('#viewer-input');
  form.hidden = false; input.value = value; folderPicker(input, folders); input.focus(); input.select();
  form.onsubmit = async e => { e.preventDefault(); try { await onOk(input.value.trim()); form.hidden = true; } catch (err) { toast(err.message); } };
}
function pdfPageHtml(id, n, total) {
  return `<figure class="pdf-page"><img src="api/files/${id}/page/${n}" alt="Page ${n}" loading="lazy"><figcaption>Page ${n} of ${total}</figcaption></figure>`;
}
async function newNote(where) {
  const folder = (typeof where === 'string' ? where : lib.folder) === '/' ? '/Notes' : (typeof where === 'string' ? where : lib.folder);
  try { const { file } = await post('api/library/note', { folder, name: '', content: '# ' }); await loadLibrary(); await openFile(file.id); viewerEdit(); }
  catch (e) { toast(e.message); }
}
