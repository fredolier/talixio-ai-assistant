// Agents: its pages (sessions, my team, rights, roles), the agents' autonomy.

// ---- Agents (1.287.0, docs/design/pilotage.md): what the agents run on; what they do is followed in Projects ----
/** The bar of the four pages says which one is shown: #agents, #agents/team, #agents/roles, #rules. */
function agMark(page) {
  for (const a of document.querySelectorAll('.ag-tabs a')) if (a.dataset.ag === page) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
  abTeam();
}
async function loadAgentsPage() {
  const sub = location.hash.split('/')[1], page = ['roles', 'team'].includes(sub) ? sub : 'agents';
  agMark(page);
  for (const p of document.querySelectorAll('#view-agents .pilot-panel')) p.hidden = p.dataset.ppanel !== page;
  await (page === 'roles' ? pilotRoles() : page === 'team' ? teamPage() : pilotAgents());
}
function pilotAgo(ts) {
  if (!ts) return t('never');
  const d = Math.max(0, Date.now() / 1000 - ts);
  return d < 90 ? t('just now') : d < 3600 ? t('{n} min ago', { n: Math.floor(d / 60) })
    : d < 86400 ? t('{n} h ago', { n: Math.floor(d / 3600) }) : t('{n} d ago', { n: Math.floor(d / 86400) });
}
// one plural helper for the pilot roster strings
const pN = (one, many, v) => t(v === 1 ? one : many, { n: v });
// ---- the board autonomy editor (Agents → Autonomy): what remains of the relay cockpit (1.18.0), which went in 1.45.0
const PL = { auto: null };
/** A one-line preview: the Markdown marks go ("**Dev A**", "[link](…)", "# title"), the text stays (audit U20) */
const plainLine = s => String(s || '').replace(/```[\s\S]*?```/g, ' ').replace(/!?\[([^\]]*)\]\([^)]*\)/g, '$1').replace(/^\s{0,3}(#{1,6}|>|[-*+]|\d+[.)])\s+/gm, '')
  .replace(/(\*\*|__|~~|`)/g, '').replace(/(^|\W)[*_]([^*_\n]+)[*_](?=\W|$)/g, '$1$2');
const plClip = (s, n) => { s = plainLine(s).replace(/\s+/g, ' ').trim(); return s.length > n ? s.slice(0, n - 1) + '…' : s; };
async function plLoadAuto() { try { PL.auto = await api('api/pilot'); } catch (e) { PL.auto = null; } plRenderAuto(); }
// 1.52.0: the coding agents' ladder, with the PO's level (you) apart from the business
const AUTO_LEVELS = { L1: ['Technical', 'bugs, tests, clarity'], L2: ['Design', 'architecture, structure'], L3: ['Solution', 'specs, what it does for its users'],
  L4: ['Product (you, the PO)', 'planning, priorities, a small drift'], L5: ['Business', 'direction, revenue, pricing, policy'], L6: ['Values', 'honesty, harm, anything irreversible'] };
// the options an agent offers in its message (« A) … », « 1. … », one per line or inline), for one-click answers
function abOptions(msg) {
  const text = String(msg || '').slice(-3000), out = [];
  for (const line of text.split('\n')) { const m = line.match(/^\s*(?:[-*]\s*)?\**\(?([A-F]|[1-6])[).:]\**\s+(.+)$/); if (m) out.push([m[1], m[2].replace(/\*+/g, '').trim().slice(0, 200)]); }
  if (out.length < 2) {
    out.length = 0;
    const parts = text.split(/(?:^|\s)\(?([A-F])\)\s+/);
    for (let i = 1; i + 1 < parts.length; i += 2) out.push([parts[i], parts[i + 1].split('\n')[0].trim().slice(0, 200)]);
  }
  const keys = out.map(o => o[0]);
  return out.length >= 2 && out.length <= 6 && new Set(keys).size === keys.length && out.every(o => o[1]) && !out.every(o => o[1].endsWith('?')) ? out : []; // several questions are no choice
}
/** 1.238.0: a question as To handle and Today show it: what is asked, its options, the one the agent recommends. */
function abAsk(msg) {
  const text = String(msg || ''), all = abOptions(text), opts = all.length && (/[A-F]/.test(all[0][0]) || text.includes('?')) ? all : []; // « 1. 2. 3. » alone is a report
  if (!opts.length) return { ask: abTail(abPlain(text), 200), opts, best: '' };
  const at = text.search(new RegExp(`(?:^|\\s)[-*\\s]*\\(?${opts[0][0]}\\**[).:]`)), rec = text.match(/(?:recommand|recommend|préconis|reco)[\p{L}]*\s*:?\s*\**\s*(?:l['’]option\s+|option\s+)?\(?([A-F1-6])(?![\p{L}\d])/iu);
  const best = opts.find(([k, v]) => rec ? k === rec[1].toUpperCase() : /\((?:recommand|recommend)/i.test(v));
  return { ask: abTail(abPlain(at > 0 ? text.slice(0, at) : ''), 300), opts, best: best ? best[0] : '' };
}
/** 1.308.0: what a session asks, for a reader who has not seen the code: the server's plain words, one question at a time, when the agent's are not. */
function abPlainAsk(s) {
  const p = s.plain; if (!p) return abAsk(s.last_message);
  if (p.form) return { ask: t(p.form.length === 1 ? 'One question for you.' : '{n} questions for you.', { n: p.form.length }), opts: [], best: '', plain: true, points: [], context: p.context, form: p.form };
  return { ask: (p.of > 1 ? t('Question {n} of {of}. {ask}', { n: p.step, of: p.of, ask: p.ask }) : p.ask), opts: Object.entries(p.options), best: p.recommended || '', plain: true, points: p.points, context: p.context };
}
function plRenderAuto() {
  const box = $('#pl-auto'), a = PL.auto; if (!box) return;
  if (!a) { box.innerHTML = `<div class="pl-empty">${esc(t('Not available.'))}</div>`; return; }
  const modes = [['ask', 'I propose, you answer'], ['tell', 'I answer if sure, then tell you'], ['auto', 'I answer if sure, quietly']];
  box.innerHTML = `<section class="pl-card pl-hero">
      <label class="pl-switch"><input type="checkbox" id="pa-read" ${a.analyse ? 'checked' : ''}><span class="pl-sw-t"><b>${esc(t('The assistant reads each finished turn and proposes what to do next'))}</b>
        <span class="muted small">${esc(t('When an agent ends its turn, the assistant sums up where it stands, proposes a reply (a choice among its options, or the next step) and tells you it waits for your decision.'))}</span></span></label>
      <label class="pl-switch"><input type="checkbox" id="pa-on" ${a.enabled ? 'checked' : ''}><span class="pl-sw-t"><b>${esc(t('It may answer by itself, within the limits below'))}</b>
        <span class="muted small">${esc(t('When an agent asks something, the assistant reads it, weighs your past decisions and priorities, then answers within the limits below — or proposes an answer and waits for you. Each of its answers is written down with a confidence and scored against yours.'))}</span></span></label>
      ${a.enabled && !a.by_rule && Object.values(a.levels).every(v => v.kept || v.mode === 'ask') ? `<p class="pl-warn small" id="pa-all-ask">${esc(t('Every level is on « I propose, you answer »: it will not answer by itself until you give a level more room below.'))}</p>` : ''}
      <p class="small"><a href="#rules">${esc(t('Every rule of your agents, on one page'))}</a></p>
    </section>
    <section class="pl-card"><h5>${esc(t('Autonomy'))}</h5>
      <table class="pl-lv"><thead><tr><th>${esc(t('Level'))}</th><th>${esc(t('Autonomy'))}</th><th>${esc(t('Right so far'))}</th></tr></thead><tbody>${Object.entries(a.levels).map(([l, v]) => `<tr>
        <td><b class="no-i18n">${l}</b> ${esc(t(AUTO_LEVELS[l][0]))} <span class="muted small">${esc(t(AUTO_LEVELS[l][1]))}</span></td>
        <td>${v.kept ? `<span class="pl-kept">🔒 ${esc(t('Always yours'))}</span>` : `<select data-auto-lv="${l}" aria-label="${esc(t('Autonomy') + ' · ' + l)}">${modes.map(([m, n]) => `<option value="${m}" ${v.mode === m ? 'selected' : ''}>${esc(t(n))}</option>`).join('')}</select>`}
          ${v.suggest ? `<button type="button" class="btn small" data-auto-up="${l}" data-to="${v.suggest}">${esc(t('Give it more room'))} → ${esc(t(modes.find(m => m[0] === v.suggest)[1]))}</button>` : ''}</td>
        <td class="no-i18n">${v.n ? `${Math.round(v.rate * 100)}% <span class="muted small">(${v.n})</span>` : '—'}</td></tr>`).join('')}</tbody></table>
      <div class="pl-nums">
        <label>${esc(t('It only answers alone above'))} <span class="pl-num"><input type="number" id="pa-th" min="50" max="99" step="5" value="${Math.round(a.threshold * 100)}" class="no-i18n"> %</span> ${esc(t('sure'))}</label>
        <label>${esc(t('At most'))} <span class="pl-num"><input type="number" id="pa-cap" min="0" max="200" value="${+a.daily_cap}" class="no-i18n"></span> ${esc(t('answers sent by itself per day'))} <span class="muted small no-i18n">(${+a.sent_today} ${esc(t('today'))})</span></label>
      </div>
      <div class="pl-promote">
        <label class="pl-chk"><input type="checkbox" id="pa-sp" ${a.self_promote ? 'checked' : ''}> ${esc(t('It gives itself more room on L1–L3 once its answers match yours at least'))}
          <select id="pa-pa" class="no-i18n" aria-label="${esc(t('Self-promotion threshold'))}">${[80, 85, 90, 95].map(v => `<option value="${v}" ${Math.round(a.promote_at * 100) === v ? 'selected' : ''}>${v} %</option>`).join('')}</select>
          ${esc(t('of the time (over 10 answers, then 20)'))}</label>
        <label class="pl-chk"><input type="checkbox" id="pa-po" ${a.promote_po ? 'checked' : ''}> ${esc(t('L4 Product too: it learns your PO calls and takes them over'))}</label>
        <label class="pl-chk"><input type="checkbox" id="pa-rule" ${a.by_rule ? 'checked' : ''}> ${esc(t('L4 Product, one question at a time: it answers alone when a rule you confirmed covers it, and tells you'))}</label>
        <p class="muted small">${esc(t('Only once it may answer by itself. A miss lowers the level again at once. L5 Business gets more room only from you; L6 Values always stays yours, and pushes (but a work branch you allowed in Agents\' rights), deploys, deletions, e-mails, credentials and payments are never sent alone.'))}</p>
      </div>
      ${a.calibration ? `<p class="muted small no-i18n">${esc(t('Calibration'))}: ${esc(t('says'))} ${Math.round(a.calibration.confidence * 100)}% · ${esc(t('is right'))} ${Math.round(a.calibration.hit_rate * 100)}% (${a.calibration.n})</p>` : ''}
    </section>
    <div class="pl-two">
      <section class="pl-card"><h5>${esc(t('Your priorities, most important first'))}</h5>
        <div class="pl-dict"><textarea id="pa-pr" rows="5" class="no-i18n" placeholder="${esc(t('One per line: e.g. client deliveries before internal tools'))}">${esc((a.priorities || []).join('\n'))}</textarea><button type="button" class="btn btn-quiet icon dictate-btn" data-dictate-for="pa-pr" aria-label="${esc(t('Dictate'))}" title="${esc(t('Dictate: speak and I type it here'))}">🎙️</button></div></section>
      <section class="pl-card"><h5>${esc(t('Standing rules'))}</h5>
        <div class="pl-dict"><textarea id="pa-ru" rows="5" class="no-i18n" placeholder="${esc(t('One lasting preference per line: e.g. never touch billing without asking me'))}">${esc((a.rules || []).join('\n'))}</textarea><button type="button" class="btn btn-quiet icon dictate-btn" data-dictate-for="pa-ru" aria-label="${esc(t('Dictate'))}" title="${esc(t('Dictate: speak and I type it here'))}">🎙️</button></div>
        <p class="muted small">${esc(t('The assistant follows these when it answers, and adds the ones you tell it in the chat.'))}</p></section>
    </div>
    ${abSetAside(a.dropped)}
    <div class="row"><button type="button" class="btn btn-primary" data-auto-save>${esc(t('Save'))}</button></div>
    ${a.recent?.length ? `<section class="pl-card"><h5>${esc(t('Its latest answers'))}</h5><div class="pl-rec">${a.recent.map(p => `<div class="pl-rw"><span class="pilot-dot pstate-${p.hit === undefined ? 'idle' : p.hit ? 'active' : 'error'}"></span>
      <div><div class="pl-n no-i18n">${esc(p.name)} · ${esc(p.level)} · ${Math.round(p.confidence * 100)}%</div><div class="pl-s no-i18n">${esc(plClip(p.answer, 70))} — <span>${esc(p.action === 'sent' ? t('sent') : t('proposed'))}${p.hit === undefined ? '' : ' · ' + esc(p.hit ? t('right') : t('wrong'))}</span></div></div>
      <div class="pl-r">${p.action === 'sent' && p.hit === undefined ? `<button type="button" class="btn small" data-verdict="1" data-did="${esc(p.id)}">✓</button> <button type="button" class="btn small danger" data-verdict="0" data-did="${esc(p.id)}">✗</button>` : esc(pilotAgo(p.ts))}</div></div>`).join('')}</div></section>` : ''}`;
  box.querySelectorAll('.dictate-btn').forEach(b => b.onclick = () => toggleDictate(document.getElementById(b.dataset.dictateFor), b));
  box.querySelectorAll('[data-auto-up]').forEach(b => b.onclick = async () => { try { PL.auto = await post('api/pilot', { autonomy: { [b.dataset.autoUp]: b.dataset.to } }); toast(t('Saved.')); plRenderAuto(); } catch (e) { toast(e.message); } });
}
async function plSaveAuto() {
  const autonomy = {}; document.querySelectorAll('#pl-auto [data-auto-lv]').forEach(s => { autonomy[s.dataset.autoLv] = s.value; });
  try { PL.auto = await post('api/pilot', { analyse: $('#pa-read').checked, enabled: $('#pa-on').checked, threshold: Math.max(50, Math.min(99, +$('#pa-th').value || 75)) / 100, autonomy,
    self_promote: $('#pa-sp').checked, promote_po: $('#pa-po').checked, by_rule: $('#pa-rule').checked, promote_at: (+$('#pa-pa').value || 85) / 100, priorities: $('#pa-pr').value, rules: $('#pa-ru').value, daily_cap: +$('#pa-cap').value || 0 }); toast(t('Saved.')); plRenderAuto(); }
  catch (e) { toast(e.message); }
}
async function plVerdict(el) {
  el.disabled = true;
  try {
    const ok = el.dataset.verdict === '1';
    PL.auto = await post('api/pilot/verdict', { decision_id: el.dataset.did, ok, note: ok ? '' : (prompt(t('What should it have answered?')) || '') });
    toast(ok ? t('Noted, thank you.') : t('Noted: I will take that into account.')); plRenderAuto();
  } catch (e) { toast(e.message); el.disabled = false; }
}
