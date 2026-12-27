// The agent board: what a proposed answer comes from, to forget or to keep.

const AB_SOURCE = () => ({ priority: t('Your priorities'), rule: t('Standing rules'), night: t('Night mandate'), learned: t('A rule you confirmed'), trial: t('A rule on trial, from one answer of yours'), belief: t('What it knows of you'),
  decision: t('An earlier answer of yours'), words: t('What you said lately'), task: t('What you asked this session'), dossier: t('The dossier of this project') });
/** 1.278.0: one source on a line: its kind, its words, what you said since that sets it aside, and what you can do with it. */
function abSource(x) {
  const act = (a, label) => `<button type="button" class="btn btn-quiet small" data-source-act="${a}" data-ref="${esc(x.ref)}" data-text="${esc(x.text)}">${esc(label)}</button>`;
  return `<li><div><span class="muted small">${esc(AB_SOURCE()[x.kind] || x.kind)}${x.ts ? ' · ' + esc(abWhen(x.ts)) : ''}</span> <span class="no-i18n">${esc(x.text)}</span>
    ${x.dropped ? `<div class="muted small">${esc(t('Set aside by your words ({date}):', { date: abWhen(x.dropped.ts) }))} <span class="no-i18n">« ${esc(x.dropped.by)} »</span></div>` : ''}</div>
    ${x.forget ? `<span class="ab-src-acts">${act('forget', t('Forget'))}${x.dropped ? act('keep', t('It still counts')) : ''}</span>` : ''}</li>`;
}
/** The rule on trial a proposal rests on first: sending that proposal confirms it. */
function abTrial(list) {
  const x = list?.[0], id = +(/^trial:(\d+)$/.exec(x?.ref || '')?.[1] || 0);
  return id && !x.dropped ? { id, text: x.text } : null;
}
/** The card's « Comes from »: nothing for an answer kept from before its sources were. */
function abSources(list) {
  if (!list) return '';
  return `<div class="ab-src"><span class="muted small">${esc(list.length ? t('Comes from:') : t('Its own judgement: nothing you said covers it.'))}</span>${list.length ? `<ul>${list.map(abSource).join('')}</ul>` : ''}</div>`;
}
/** Autonomy: what your later words set aside, still written in your lists. */
function abSetAside(list) {
  return list?.length ? `<section class="pl-card"><h5>${esc(t('Set aside by what you said since'))}</h5><div class="ab-src"><ul>${list.map(abSource).join('')}</ul></div></section>` : '';
}
/** « Forget » and « It still counts », on a card or in Autonomy. */
document.addEventListener('click', async e => {
  const b = e.target.closest('[data-source-act]'); if (!b) return;
  const forget = b.dataset.sourceAct === 'forget';
  if (forget && !confirm(t('Forget this for all your agents?') + '\n\n' + b.dataset.text)) return;
  b.disabled = true;
  try {
    PL.auto = await post('api/pilot/source', { ref: b.dataset.ref, action: b.dataset.sourceAct });
    toast(forget ? t('Forgotten. The answers that rested on it are worked out again.') : t('Kept: it counts again.'));
    if ($('#pl-auto .pl-card')) plRenderAuto();
    AB.rev = -1; await abRefresh();
  } catch (err) { toast(err.message); b.disabled = false; }
});
