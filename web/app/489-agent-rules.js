// Agents' rights: every rule imposed on the agents, who set it, how often it made them ask, and the choice.

// ---- agents' rights (1.284.0, docs/design/agent-rules.md) ----
// The list comes from the server (src/Coding/AgentRules.php), which applies each change where the rule lives: nothing is decided
// here. The same list is given to the assistant (agents_rules), so a rule has one name on the page and in the conversation.
// The repositories come apart (AR.merge): the agent team asks each forge before it answers.
const AR = { d: null, merge: null, later: false };
const AR_OWN = ['habits', 'words', 'automations', 'merge']; // their names are the person's own words, or commands: shown as they are
const AR_TOP = 3;
const arName = r => AR_OWN.includes(r.group) ? r.name : t(r.name);
const arAsked = n => n ? pN('asked once', 'asked {n} times', n) : '';
const AR_UNTOUCHED = ['Set at the start', 'Built in']; // nobody changed it: not worth a line under each rule
const arAlone = r => r.id === 'by_rule' || r.id.startsWith('level.'); // what it may answer alone: counts once it answers for you

async function loadRules() {
  agMark('rules');
  try { AR.d = await api('api/agents/rules'); $('#ar-error').hidden = true; } catch (e) { $('#ar-error').textContent = e.message; $('#ar-error').hidden = false; if (!AR.d) $('#ar-list').textContent = ''; return; }
  arDraw();
  if (!AR.d.team) return;
  try { AR.merge = await api('api/agents/rules/merge'); } catch (e) { AR.merge = { rules: [], last: AR.merge?.last || [], error: e.message }; }
  const at = document.activeElement?.closest('.ar-row') && [document.activeElement.closest('.ar-row').dataset.rule, document.activeElement.dataset.set];
  arDraw();
  if (at) arFocus(...at);
}
/** The keyboard stays where it was, once the list is drawn again. */
function arFocus(id, set) {
  const row = [...document.querySelectorAll('.ar-row')].find(x => x.dataset.rule === id);
  ((set && row?.querySelector(`[data-set="${set}"]`)) || row?.querySelector('[aria-pressed=true], select') || $('#ar-title')).focus({ preventScroll: true });
}
/** What was merged or refused, under the repositories; a pull request is where a merge is taken back. */
const arMerged = l => `<li><span class="no-i18n">${esc([l.session, l.branch].filter(Boolean).join(' → '))}</span><small>${esc(t(l.done ? 'Merged' : 'Not merged'))} · ${l.reason ? `<span class="no-i18n">${esc(l.reason)}</span> · ` : ''}${esc(pilotAgo(l.ts))}${l.url ? ` · <a href="${esc(l.url)}" target="_blank" rel="noopener noreferrer">${esc(t(l.done ? 'Open it, or take it back' : 'Open'))}</a>` : ''}</small></li>`;
function arMerge() {
  const m = AR.merge;
  if (!m) return `<p>${esc(t('Asking your agent team…'))}</p>`;
  if (m.error) return `<p class="no-i18n">${esc(m.error)}</p>`;
  if (m.warning) return `<p class="error no-i18n" role="status">${esc(m.warning)}</p>`; // stays in sight: a no that did not reach an open session
  return m.rules.length ? '' : `<p>${esc(t('No repository is open to its sessions.'))}</p>`;
}
/** Two choices: both in sight. More: a list. None: a lock, and the row says who holds it. */
function arControl(r) {
  const options = Object.entries(r.options), label = esc(arName(r));
  if (!options.length) return `<span class="ar-lock">${icon('lock')}${esc(t(r.group === 'kept' ? 'Asks you' : 'Fixed'))}</span>`;
  if (r.group === 'words') return `<button type="button" class="btn small btn-quiet" data-set="remove">${esc(t('Remove'))}</button>`;
  if (options.length === 1) return `<button type="button" class="btn small" data-set="${esc(options[0][0])}">${esc(t(options[0][1]))}</button>`;
  if (options.length === 2) return `<div class="seg" role="group" aria-label="${label}">${options.map(([v, l]) => `<button type="button" data-set="${esc(v)}" aria-pressed="${v === r.value}">${esc(t(l))}</button>`).join('')}</div>`;
  return `<select aria-label="${label}">${options.map(([v, l]) => `<option value="${esc(v)}"${v === r.value ? ' selected' : ''}>${esc(t(l))}</option>`).join('')}</select>`;
}
const arNote = r => { const bits = [r.detail && `<span class="no-i18n">${esc(r.detail)}</span>`, AR_UNTOUCHED.includes(r.from) ? '' : esc(t(r.from)), r.asked ? `<span class="ar-asked">${esc(arAsked(r.asked))}</span>` : ''].filter(Boolean); return bits.length ? `<small>${bits.join(' · ')}</small>` : ''; };
const arRow = r => `<li class="ar-row" data-rule="${esc(r.id)}"><div class="ar-t"><b class="${AR_OWN.includes(r.group) ? 'no-i18n' : ''}${r.group === 'habits' ? ' ar-code' : ''}">${esc(arName(r))}</b>${r.about ? `<span>${esc(t(r.about))}</span>` : ''}
  ${arNote(r)}</div>${arControl(r)}</li>`;
/** The choices that serve only once the assistant answers for the person: a line that opens until then, the plain list after. */
function arRows(here) {
  const alone = here.filter(arAlone), rest = here.filter(r => !arAlone(r)), on = here.find(r => r.id === 'answers')?.value === 'allow';
  if (on || !alone.length) return `<ul class="ar-rows">${here.map(arRow).join('')}</ul>`;
  return `<ul class="ar-rows">${rest.map(arRow).join('')}</ul>
    <details class="ar-later"${AR.later ? ' open' : ''}><summary><span><b>${esc(t('What it may answer alone'))}</b><span>${esc(t('{n} choices, which count once it answers for you.', { n: alone.length }))}</span></span>${icon('chevron-down')}</summary><ul>${alone.map(arRow).join('')}</ul></details>`;
}
function arDraw() {
  const { groups, days, log } = AR.d, rules = [...AR.d.rules, ...(AR.merge?.rules || [])];
  $('#ar-list').innerHTML = groups.map(g => {
    const here = rules.filter(r => r.group === g.id);
    const merge = g.id === 'merge' && AR.d.team, last = merge && AR.merge?.last?.length;
    return here.length || merge ? `<section aria-labelledby="ar-g-${g.id}"><h3 id="ar-g-${g.id}">${esc(t(g.name))}</h3><p>${esc(t(g.about))}</p>${merge ? arMerge() : ''}${here.length ? arRows(here) : ''}${last ? `<p class="ar-merged-t">${esc(t('Last merges'))}</p><ul class="ar-merged">${AR.merge.last.map(arMerged).join('')}</ul>` : ''}</section>` : '';
  }).join('');
  const top = rules.filter(r => r.asked && Object.keys(r.options).length && r.id !== 'commands').sort((a, b) => b.asked - a.asked).slice(0, AR_TOP);
  $('#ar-top').innerHTML = `<h3>${esc(t('What asks you the most'))}</h3><p>${esc(t('Over the last {n} days.', { n: days }))}</p>${top.length
    ? `<ul>${top.map(r => `<li><button type="button" data-to="${esc(r.id)}"><span class="${AR_OWN.includes(r.group) ? 'no-i18n' : ''}">${esc(arName(r))}</span><b class="no-i18n">${r.asked}</b></button></li>`).join('')}</ul>` : `<p>${esc(t('Nothing asked you anything.'))}</p>`}`;
  $('#ar-log').hidden = !log.length;
  $('#ar-log').innerHTML = `<h3>${esc(t('Last changes'))}</h3><ul>${log.map(l => `<li><span class="no-i18n">${esc((l.detail ? l.detail + ': ' : '') + t(l.name))}</span><small>${esc(t(l.from))} → ${esc(t(l.to))} · ${esc(t(l.by === 'assistant' ? 'by the assistant, with your agreement' : 'by you'))} · ${esc(pilotAgo(l.ts))}</small></li>`).join('')}</ul>`;
}
/** Loosening what acts in the person's name is confirmed; tightening never is. */
async function arSet(row, value) {
  const r = [...AR.d.rules, ...(AR.merge?.rules || [])].find(x => x.id === row.dataset.rule), merge = r?.group === 'merge';
  if (!r || r.value === value) return;
  const ask = r.group === 'words' ? t('Remove this rule? The agents will no longer follow it.') : merge && value === 'allow' ? t('Your agents will merge into {name} by themselves, once every check passed.', { name: r.name }) + ' ' + t('What a merge starts in a repository, a publication or an installation, will then start without you.') + ' ' + t('Go on?') : r.group === 'assistant' && value !== 'ask' ? t('It will do this without asking you. Go on?') : '';
  if (ask && !confirm(ask)) return arDraw();
  row.classList.add('busy');
  try {
    if (merge) { AR.merge = await post('api/agents/rules/merge', { id: r.id, value }); AR.d.log = AR.merge.log; } else AR.d = await post('api/agents/rules', { id: r.id, value });
    toast(t('Saved.'));
  } catch (e) { toast(e.message); }
  arDraw();
  arFocus(r.id);
}
/** The same thing by talking: the conversation of Projects opens with the sentence ready, never over a draft. */
async function arTalk() {
  if (!state.projects) await loadSpaces();
  const key = `${LSK}talixio.draft.${state.projects.id}`;
  try { if (!localStorage.getItem(key)) localStorage.setItem(key, JSON.stringify({ text: t('Go over the rules of my agents with me: what asks me the most, and what I could loosen safely.'), files: [] })); } catch { /* no storage: an empty box */ }
  await paletteGo('projects'); $('#input').focus();
}
function agentRulesNext() {
  const sec = document.createElement('section');
  sec.id = 'view-rules'; sec.className = 'view ar-view'; sec.hidden = true; sec.setAttribute('aria-labelledby', 'ar-title');
  sec.innerHTML = `<header class="am-bar"><div><h3 id="ar-title" tabindex="-1">${esc(t("Agents' rights"))}</h3><p>${esc(t('What your agents may do alone, and what they ask you first.'))}</p></div><button type="button" id="ar-talk" class="btn">${icon('message-square')}${esc(t('Go over them together'))}</button></header>
    <p id="ar-error" class="error" role="status" hidden></p>
    <div class="ar-cols"><div id="ar-list" class="ar-list"><div class="skeleton"></div></div><aside class="ar-side"><section id="ar-top"></section><section id="ar-log" hidden></section></aside></div>`;
  sec.prepend($('#view-agents .ag-top').cloneNode(true)); // the same bar on the three pages
  $('#view-agents').before(sec);
  VIEWS.rules = loadRules;
  $('#ar-talk').onclick = () => arTalk().catch(e => toast(e.message));
  $('#ar-list').onclick = e => { const b = e.target.closest('[data-set]'); if (b) arSet(b.closest('.ar-row'), b.dataset.set); };
  $('#ar-list').addEventListener('toggle', e => { if (e.target.matches('.ar-later')) AR.later = e.target.open; }, true);
  $('#ar-list').onchange = e => { if (e.target.matches('select')) arSet(e.target.closest('.ar-row'), e.target.value); };
  $('#ar-top').onclick = e => {
    const id = e.target.closest('[data-to]')?.dataset.to, row = id && [...document.querySelectorAll('.ar-row')].find(x => x.dataset.rule === id);
    if (row) { row.closest('details')?.setAttribute('open', ''); row.scrollIntoView({ block: 'center' }); row.querySelector('button, select')?.focus({ preventScroll: true }); }
  };
}
agentRulesNext();
