// Projects: the conversation of one agent, its question, its forms, and who one is writing to.

// ---- one agent (1.326.0, docs/design/projects.md) ----
// The conversation of a session is the one of Agents (400-agents-sessions.js, 405-agents-thread.js): its element is lent to this
// page while an agent is open, as the chat's thread is, and given back after. There is one conversation of a session, not two.
const pjTalks = m => !!m?.open && !tradeOff().includes('agents');
async function pjAgent(m) {
  if (PJ.agent === m.open) { pjAgentHead(); return; }
  const box = $('#ab-detail');
  abWire(); pjVoiceEnd();
  PJ.agentHome ??= [box.parentNode, box.nextSibling];
  PJ.agent = m.open; delete PJ.sig['pj-agent-bar']; delete PJ.sig['pj-agent-ask'];
  $('#pj-agent').hidden = false; $('#pj-agent').append(box); $('#view-projects').classList.add('agented');
  box.innerHTML = '<span class="skeleton line"></span><span class="skeleton line"></span>'; delete box.dataset.id;
  AB.sel = null; abPane('ab-detail'); pjAgentHead();
  await abOpen(m.open);
  if (PJ.agent === m.open && !box.querySelector('.ab-dock')) box.innerHTML = `<p class="pj-none">${esc(t('This conversation could not be read.'))}</p>`;
  if (PJ.agent === m.open) { pjAgentHead(); if (m.state === 'read') pjLoad(); } // opened, it is read
}
function pjAgentLeave() {
  if (!PJ.agent) return;
  const box = $('#ab-detail'); PJ.agent = '';
  PJ.agentHome[0].insertBefore(box, PJ.agentHome[1]); PJ.agentHome = null;
  $('#pj-agent').hidden = true; $('#view-projects').classList.remove('agented');
  box.innerHTML = ''; delete box.dataset.id; AB.sel = AB.stick = null; abPane('ab-empty');
}
/** The state of an agent, in words that say whose turn it is. */
function pjWord(m) {
  if (m.asks === 'permission') return t('Asks for your permission');
  if (m.state === 'wait') { const n = m.session?.plain?.form?.length || 1; return pN('Waits for your answer', 'Waits for {n} answers', n); }
  return pjRest(m) ? t('At rest') : m.state === 'work' ? t('At work') : m.word;
}
function pjAgentHead() {
  const m = pjOf(PJ.sel); if (!m || !PJ.agent) return;
  const next = PJ.list.filter(x => x.state === 'wait' && x.id !== m.id);
  pjPart('pj-agent-bar', [m.id, m.title, m.project, m.state, pjWord(m), PJ.details, m.aside, next.map(x => x.id)], box => {
    box.innerHTML = `<a class="btn btn-quiet icon pj-to-list" href="${esc(pjHome(PJ.room))}" aria-label="${esc(t('Back to the list'))}">${icon('chevron-left')}</a>${pjAvatar(pjName(m))}
      <div class="pj-agent-who"><h2 class="no-i18n">${esc(pjName(m))}</h2><p><span class="pj-state ${m.state}">${icon(PJ_STATE[m.state][0])}<span>${esc(pjWord(m))}</span></span>${pjName(m) === m.title ? '' : `<span class="pj-sum no-i18n">${esc(m.title)}</span>`}</p></div>
      ${next.length ? `<a class="btn small pj-next" href="#projects/m/${encodeURIComponent(next[0].id)}">${esc(pN('Next: 1 waiting', 'Next: {n} waiting', next.length))}</a>` : ''}
      ${pjOver(m) && !pjRest(m) && !m.aside ? `<button type="button" class="btn small" data-g="aside">${esc(t('Take off the list'))}</button>` : ''}
      <button type="button" class="btn small" data-g="details" aria-pressed="${PJ.details}">${esc(t('Details'))}</button>`;
    box.querySelectorAll('[data-g]').forEach(b => b.onclick = () => b.dataset.g === 'aside' ? pjAct(m.id, 'aside', '', b) : pjGo(m.id, !PJ.details));
  });
  // an objective asks by itself: its question is above the conversation of the session that works on it
  const asks = m.kind === 'goal' && m.state === 'wait' && !AB.sessions.find(s => s.id === m.open)?.asks, ask = $('#pj-agent-ask');
  if (ask.contains(document.activeElement) && asks) return; // being answered
  pjPart('pj-agent-ask', [m.id, asks && [m.at, m.note]], box => { box.innerHTML = ''; if (asks) box.append(pjAsk(m)); });
}
