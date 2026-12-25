// The legal references of the open file, looked up at their source.

/** 1.260.0 (docs/design/law-references.md): a panel beside the file, in the place of the assistant's. The server finds the references
 *  (api/files/<id>/references), then looks them up a few at a time (…/check): the panel shows each answer as it comes.
 *  Three answers only: found, missing, to check by hand. "Found" never says that the document quotes it rightly. */
const refs = { open: false, files: new Map() };
/** The order of the panel: what needs the person first. */
const REF_VERDICTS = [
  ['missing', 'circle-x', 'Not found at the source'],
  ['check', 'hand', 'To check by hand'],
  ['found', 'circle-check-big', 'Found at the source'],
  ['', 'hourglass', 'Not looked up yet'],
];
const REF_LIMITS = 'Found means that the text or the decision exists, not that it says what the document makes it say. A reference written in an unusual way may not be listed.';
const refsOffered = f => !!state.status?.law_check && !['image', 'audio', 'video'].includes(f.kind);
const refsOf = (r, verdict) => r.list.filter(x => (r.answers.get(x.id)?.verdict || '') === verdict);

function refItem(r, x) {
  const a = r.answers.get(x.id);
  return `<li class="vr-item"><div class="vr-label no-i18n">${esc(x.label)}</div>`
    + (a?.reason ? `<div class="small">${esc(t(a.reason))}</div>` : '')
    + (a?.title && a.title !== x.label ? `<div class="small muted no-i18n">${esc(a.title)}</div>` : '')
    + `<details class="small"><summary>${esc(x.count > 1 ? t('In the document ({n} times)', { n: x.count }) : t('In the document'))}</summary><q class="no-i18n">${esc(x.quote)}</q></details>`
    + (a?.url ? `<a class="small" href="${esc(a.url)}" target="_blank" rel="noopener noreferrer">${icon('external-link')}${esc(t('Read it at the source'))}</a>` : '') + '</li>';
}
function refsSummary(r) {
  if (r.state === 'reading') return `<p class="va-wait">${SPIN}${esc(t('Looking for the references in the document…'))}</p>`;
  if (!r.list.length) return `<p>${esc(t('No legal reference was found in this document.'))}</p>`;
  const n = r.answers.size, all = r.list.length;
  if (r.state === 'checking') return `<p class="va-wait">${SPIN}${esc(t('{n} of {all} references looked up…', { n, all }))}</p><progress max="${all}" value="${n}"></progress>`;
  return `<p>${esc(n < all ? t('{n} of {all} references looked up.', { n, all }) : all === 1 ? t('1 reference looked up on {date}.', { date: r.date }) : t('{n} references looked up on {date}.', { n: all, date: r.date }))}</p>`;
}
function refsNotes(r) {
  const notes = [];
  if (r.error) notes.push(`<p class="va-err" role="alert">${esc(t(r.error))}</p>`);
  if (r.secret) notes.push(`<p>${esc(t('This document is in a Secret space: nothing leaves the server.'))}</p>`);
  else if (r.connected === false && r.list.length) notes.push(`<p>${esc(t('French law is not connected yet: only European texts can be looked up.'))} <a href="#settings/accounts">${esc(t('Connect French law (a free PISTE account)'))}</a></p>`);
  if (r.total > r.list.length) notes.push(`<p>${esc(t('This document has {total} references: the first {n} are listed.', { total: r.total, n: r.list.length }))}</p>`);
  return notes.join('');
}
function refsRender() {
  const box = $('#viewer-refs'), btn = $('#viewer-refs-btn'), f = lib.file;
  btn.hidden = !f || !refsOffered(f);
  if (btn.hidden) refs.open = false;
  btn.setAttribute('aria-expanded', String(refs.open));
  box.hidden = !refs.open;
  if (box.hidden) { box.innerHTML = ''; return; }
  const r = refs.files.get(f.id); if (!r) return;
  const at = box.querySelector('.va-thread')?.scrollTop || 0, wide = new Set([...box.querySelectorAll('details[open]')].map(d => d.closest('[data-ref]').dataset.ref));
  const done = r.state === 'done', left = r.list.length - r.answers.size;
  const groups = REF_VERDICTS.map(([v, ic, name]) => [v, ic, name, refsOf(r, v)]).filter(g => g[3].length);
  box.innerHTML = `<div class="va-head"><b>${esc(t('Legal references'))}</b><span class="muted small no-i18n">${esc(f.name)}</span><span class="spacer"></span><button type="button" class="btn btn-quiet icon small" data-vr="close" aria-label="${esc(t('Close'))}">${icon('x')}</button></div>`
    + `<div class="va-thread"><div class="vr-sum" role="status">${refsSummary(r)}</div>${refsNotes(r)}`
    + groups.map(([v, ic, name, list]) => `<section class="vr-group" data-verdict="${v}"><h4>${icon(ic)}${esc(t(name))} <span class="muted">${list.length}</span></h4><ul>${list.map(x => refItem(r, x).replace('<li ', `<li data-ref="${x.id}" `)).join('')}</ul></section>`).join('') + '</div>'
    + (done && r.list.length ? `<div class="va-acts vr-acts"><button type="button" class="btn small" data-vr="copy">${icon('copy')}${esc(t('Copy the report'))}</button>`
      + `<button type="button" class="btn small btn-quiet" data-vr="${left ? 'go' : 'again'}">${icon('refresh-cw')}${esc(t(left ? 'Look up the others' : 'Check again'))}</button></div>` : '')
    + `<p class="muted small va-note">${esc(t(REF_LIMITS))}</p>`;
  box.querySelectorAll('[data-ref]').forEach(li => { if (wide.has(li.dataset.ref)) li.querySelector('details').open = true; });
  box.querySelector('.va-thread').scrollTop = at;
}
/** The references of the file as it is saved, then their answers, a few at a time; closing the panel stops after the current ones. */
async function refsCheck(f) {
  const r = { state: 'reading', list: [], answers: new Map(), total: 0, changed: f.changed };
  refs.files.set(f.id, r); refsRender();
  try {
    const d = await api(`api/files/${f.id}/references`);
    Object.assign(r, { list: d.references, total: d.total, batch: d.batch, connected: d.connected, secret: d.secret });
  } catch (e) { r.error = e.message; }
  await refsLookUp(f, r);
}
async function refsLookUp(f, r) {
  r.state = 'checking'; if (r.list.length) r.error = '';
  const mine = () => refs.open && lib.file?.id === f.id && refs.files.get(f.id) === r;
  for (let next; mine() && (next = refsOf(r, '').slice(0, r.batch)).length;) {
    refsRender();
    try {
      const { results } = await post(`api/files/${f.id}/references/check`, { ids: next.map(x => x.id) });
      if (!results.length) throw new Error(t('The document changed: check again.'));
      for (const a of results) r.answers.set(a.id, a);
    } catch (e) { r.error = e.message; break; }
  }
  r.state = 'done'; r.date = new Date().toLocaleDateString(document.documentElement.lang || undefined);
  if (lib.file?.id === f.id) refsRender();
}
/** The answers as plain text, for a note or an email. */
function refsReport(f, r) {
  const lines = [`${t('Legal references')} : ${f.name} (${r.date})`];
  for (const [v, , name] of REF_VERDICTS) {
    const list = refsOf(r, v); if (!list.length) continue;
    lines.push('', `${t(name)} (${list.length})`, ...list.map(x => { const a = r.answers.get(x.id); return `- ${[x.label, a && t(a.reason), a?.url].filter(Boolean).join(' · ')}`; }));
  }
  return [...lines, '', t(REF_LIMITS)].join('\n');
}
$('#viewer-refs-btn').addEventListener('click', () => {
  const f = lib.file; refs.open = !refs.open;
  if (refs.open && assist.open) { assist.open = false; assistRender(); } // one panel beside the file
  const r = refs.files.get(f.id);
  if (refs.open && (!r || r.changed !== f.changed)) return refsCheck(f);
  refsRender();
  if (refs.open && r.state === 'done' && r.answers.size < r.list.length) refsLookUp(f, r);
});
$('#viewer-assist-btn').addEventListener('click', () => { if (assist.open && refs.open) { refs.open = false; refsRender(); } });
$('#viewer-refs').addEventListener('click', async e => {
  const what = e.target.closest('[data-vr]')?.dataset.vr, f = lib.file, r = f && refs.files.get(f.id); if (!what || !r) return;
  if (what === 'close') { refs.open = false; refsRender(); $('#viewer-refs-btn').focus(); }
  else if (what === 'again') refsCheck(f);
  else if (what === 'go') refsLookUp(f, r);
  else { try { await navigator.clipboard.writeText(refsReport(f, r)); toast(t('Copied')); } catch { toast(t('Copy did not work in this browser.')); } }
});
/** Another file is shown: the panel follows it only where it was already asked for. */
function refsFollow() { if (refs.open && !refs.files.has(lib.file?.id)) refs.open = false; refsRender(); }
