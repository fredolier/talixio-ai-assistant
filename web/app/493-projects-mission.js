// Projects: one mission in full (steps, documents, cost, what its agent may do, the decisions), and the table of them all.

// ---- one mission ----
const PJD = { d: null, doc: null, seq: 0 };
async function pjOpen(id) {
  const seq = ++PJD.seq, of = pjOf(id), talk = pjTalks(of) && PJ.view !== 'table';
  if (talk) pjAgent(of); else pjAgentLeave();
  if (talk && !PJ.details) { PJD.d = PJD.doc = null; $('#pj-pane').hidden = true; pjWide(); return; }
  if (PJD.d?.id !== id) { PJD.d = null; PJD.doc = null; delete PJ.sig['pj-pane']; const p = $('#pj-pane'); p.hidden = false; p.innerHTML = '<span class="skeleton title"></span><span class="skeleton line"></span><span class="skeleton line"></span>'; pjWide(); }
  try {
    const d = (await api(`api/projects/missions/${encodeURIComponent(id)}`)).mission;
    if (seq !== PJD.seq || PJ.sel !== id) return;
    const first = PJD.d?.id !== id; PJD.d = d; pjPane(first);
  } catch (e) { if (seq === PJD.seq) { toast(t(e.message)); pjGo(''); } }
}
function pjClose() { PJD.seq++; pjAgentLeave(); PJ.sel = ''; PJD.d = PJD.doc = null; $('#pj-pane').hidden = true; pjWide(); pjAbout(''); pjPart('pj-groups', ['closed', PJ.list.length], pjGroups); }
function pjWide() { $('#view-projects').classList.toggle('with-pane', !$('#pj-pane').hidden); $('#view-projects').classList.toggle('with-doc', !!PJD.doc); }
const pjRow = (label, value) => `<div><dt>${esc(label)}</dt><dd>${value}</dd></div>`;
const pjSect = (label, html) => html ? `<section class="pj-sect"><h4>${esc(t(label))}</h4>${html}</section>` : '';

/** The list says when it moved: the head and the steps follow it; the rest was read when it opened. */
function pjPane(focus) {
  const now = pjOf(PJ.sel); if (!PJD.d) return;
  if (!focus && $('#pj-pane .pj-form:not([data-sent])')) return; // what is being written there stays; the pane catches up once it is sent or left
  if (now && (now.at !== PJD.d.at || now.state !== PJD.d.state)) { const moved = { ...PJD.d, ...now }; PJD.d = moved; pjOpen(PJ.sel); return; }
  const m = PJD.d, box = $('#pj-pane'); box.hidden = false;
  pjPart('pj-pane', [m, PJD.doc?.id, pilotAgo(m.at)], () => { if (PJD.doc) pjDocDraw(box); else pjDraw(box, m); });
  pjWide(); if (focus) { box.scrollTop = 0; if (pjPhone.matches || document.activeElement?.closest?.('#pj-side, #pj-table')) box.focus({ preventScroll: true }); }
}
function pjDraw(box, m) {
  const steps = m.steps.map(s => `<li class="${s.state}">${icon({ done: 'check', now: 'loader-circle', bad: 'x' }[s.state] || 'circle-dashed')}<span class="no-i18n">${s.code ? `<code>${esc(s.name)}</code>` : esc(s.name)}</span></li>`).join('');
  const docs = m.documents.map((d, i) => d.url ? `<a class="pj-doc" href="${esc(d.url)}" target="_blank" rel="noopener">${icon('external-link')}<span><b class="no-i18n">${esc(d.name)}</b></span></a>`
    : `<button type="button" class="pj-doc" data-doc="${i}">${d.kind === 'image' ? `<img src="api/files/${d.id}/thumb" alt="" loading="lazy">` : icon(/\.html?$/i.test(d.name) ? 'globe' : 'file-text')}<span><b class="no-i18n">${esc(d.name.replace(/\.md$/i, ''))}</b><small>${esc(t('In Files, {folder}', { folder: d.folder }))}</small></span>${icon('chevron-right')}</button>`).join('');
  const made = m.documents.map(d => /^\/Agents\/[^/]+(?=\/)/.exec(d.folder || '')?.[0]).filter(Boolean).map(f => '#library' + f.split('/').map(encodeURIComponent).join('/'))[0]; // where AgentFiles puts them away
  const cost = m.cost == null ? '' : `<p><b>${esc(usdf(m.cost))}</b> ${esc(m.cap ? t('of {cap} at most', { cap: usdf(m.cap) }) : m.estimated ? t('at list price, an estimate') : '')}</p>`;
  const since = m.ended ? t('ended {when}', { when: pilotAgo(m.at) }) : m.started ? t('for {time}', { time: pjFor(m.started) }) : '';
  const over = ['read', 'bad'].includes(m.state);
  box.innerHTML = `<header class="pj-pane-bar"><button type="button" class="btn btn-quiet icon pj-back" data-pa="close" aria-label="${esc(t('Back'))}">${icon('chevron-left')}</button><span>${esc(t('Mission'))}</span><button type="button" class="btn btn-quiet icon pj-x" data-pa="close" aria-label="${esc(t('Close'))}">${icon('x')}</button></header>
    <div class="pj-pane-body">
      <button type="button" class="pj-project" data-pa="project" title="${esc(t('Change its project'))}"><span class="no-i18n">${esc(m.project || t('File it in a project'))}</span>${icon('pencil')}</button>
      <h3 class="no-i18n">${esc(m.title)}</h3>
      <p class="pj-line-state">${pjMark(m)}<span class="pj-by">${[esc(m.agent), esc(since)].filter(Boolean).join(' · ')}</span></p>
      ${m.state === 'work' && m.note ? `<p class="pj-now no-i18n">${esc(m.note)}</p>` : ''}${m.state === 'bad' && m.note ? `<p class="pj-why no-i18n">${esc(m.note)}</p>` : ''}
      <div class="pj-pane-ask"></div>
      ${pjSect('Steps', steps ? pjBar(m) + `<ul class="pj-steplist">${steps}</ul>` : '')}
      ${pjSect('Documents', docs && docs + (made ? `<a class="pj-rules" href="${esc(made)}">${esc(t('Everything made for this project'))}</a>` : ''))}
      ${m.result && !['work', 'wait', 'bad'].includes(m.state) ? `<details class="pj-more" ${docs ? '' : 'open'}><summary>${esc(t('What the agent answered'))}</summary><div class="doc no-i18n">${md(m.result)}</div></details>` : ''}
      ${m.asked ? `<details class="pj-more"><summary>${esc(t('What was asked'))}</summary><p class="pj-asked no-i18n">${esc(m.asked)}</p></details>` : ''}
      ${pjSect('Cost', cost)}
      ${pjSect('What the agent may do', `<dl class="pj-rights">${m.rights.map(([a, b]) => pjRow(a, esc(b))).join('')}</dl><a class="pj-rules" href="#rules">${esc(t('Change the rights'))}</a>`)}
      ${m.technical.length ? `<details class="pj-more pj-tech"><summary>${esc(t('Technical details'))}</summary><dl class="pj-rights">${m.technical.map(([a, b]) => pjRow(a, `<span class="no-i18n">${esc(b)}</span>`)).join('')}</dl></details>` : ''}
    </div>
    <footer class="pj-acts">${m.state === 'read' ? `<button type="button" class="btn btn-primary" data-pa="read">${icon('check')}${esc(t('It is good'))}</button>` : ''}
      ${m.can.continue ? `<button type="button" class="btn${m.state === 'bad' ? ' btn-primary' : ''}" data-pa="continue">${esc(t('Go on'))}</button>` : ''}
      ${m.can.objective ? `<button type="button" class="btn" data-pa="objective">${icon('target')}${esc(t('Give an objective'))}</button>` : ''}
      ${m.can.installed ? `<button type="button" class="btn" data-pa="installed">${icon('globe')}${esc(t('Check what is installed'))}</button>` : ''}
      ${m.can.correct || over ? `<button type="button" class="btn" data-pa="correct">${esc(t('Ask for a correction'))}</button>` : ''}
      ${m.state === 'bad' && m.ended ? `<button type="button" class="btn btn-quiet" data-pa="read">${esc(t('Set aside'))}</button>` : ''}
      ${pjTalks(m) && !PJ.agent ? `<button type="button" class="btn" data-pa="session">${esc(t('See its conversation'))}</button>` : ''}
      ${pjOver(m) ? `<button type="button" class="btn btn-quiet" data-pa="${m.aside ? 'back' : 'aside'}">${esc(t(m.aside ? 'Put back in the list' : 'Take off the list'))}</button>` : ''}
      ${m.can.stop ? `<button type="button" class="btn" data-pa="stop">${esc(t('Stop the mission'))}</button>` : ''}
      ${!over && !m.can.correct ? `<button type="button" class="btn btn-quiet" data-pa="talk">${esc(t('Talk about it'))}</button>` : ''}</footer>`;
  if (m.state === 'wait') box.querySelector('.pj-pane-ask').append(pjAsk(pjOf(m.id) || m));
  box.querySelectorAll('[data-doc]').forEach(b => b.onclick = () => pjDoc(m.documents[+b.dataset.doc]));
  box.querySelectorAll('[data-pa]').forEach(b => b.onclick = () => pjPress(m, b.dataset.pa, b));
}
const pjFor = ts => { const d = Math.max(60, Date.now() / 1000 - ts); return d < 3600 ? t('{n} min', { n: Math.floor(d / 60) }) : d < 86400 ? t('{n} h', { n: Math.floor(d / 3600) }) : pN('1 day', '{n} days', Math.floor(d / 86400)); };

function pjPress(m, a, b) {
  if (a === 'close') return pjGo(PJ.agent ? m.id : '');
  if (['read', 'continue', 'aside', 'back'].includes(a)) return pjAct(m.id, a, '', b);
  if (a === 'session') { PJ.view = 'point'; pjTabs(); return PJ.details ? pjGo(m.id) : pjOpen(m.id); }
  if (a === 'talk') return pjTalk(m);
  if (a === 'correct') return m.can.correct ? pjForm(b.closest('.pj-acts'), t('What should be corrected?'), t('Send'), 'textarea', '', v => pjAct(m.id, 'correct', v)) : pjTalk(m);
  if (a === 'objective') return pjForm(b.closest('.pj-acts'), t('What must be true for it to be finished? The assistant follows the session until then.'), t('Give the objective'), 'textarea', '', v => pjFollow(m, v));
  if (a === 'installed') return pjForm(b.closest('.pj-acts'), t('Once you have installed it, where can it be seen? Its session looks there, and changes nothing.'), t('Check it'), 'input', '', v => pjFollow(m, v, `api/agents/goals/${m.key}/check`));
  if (a === 'project') return pjForm(b, t('Project'), t('Save'), 'input', m.project, v => pjAct(m.id, 'project', v), true);
  if (a === 'stop') { // a stop cannot be taken back: the same button asks once
    if (b.dataset.sure) return pjAct(m.id, 'stop', '', b);
    b.dataset.sure = '1'; b.classList.add('btn-danger'); b.textContent = t('Really stop?');
    setTimeout(() => { if (b.isConnected) { delete b.dataset.sure; b.classList.remove('btn-danger'); b.textContent = t('Stop the mission'); } }, 5000);
  }
}
/** An open session gets an objective: its first line names it. The mission becomes the objective's. */
async function pjFollow(m, done, check = '') {
  try {
    const g = (await (check ? post(check, { at: done }) : post('api/agents/goals', { session: m.open, title: done.split('\n')[0].slice(0, 120), done }))).goal;
    toast(t('The assistant follows this session until it is reached.')); await pjLoad(); pjGo(`goal-${g.id}`);
    return true;
  } catch (e) { toast(e.message); return false; }
}
/** The conversation, with the mission named in the message: on a phone the pane gives way to it. */
function pjTalk(m) {
  const id = m.id;
  if (pjPhone.matches) { location.hash = pjHome(PJ.room) + '/talk'; setTimeout(() => { pjAbout(id); $('#input').focus(); }, 60); return; }
  pjTalkView(); pjAbout(id); $('#input').focus();
}
/** One field in place of what was pressed; Escape puts it back. */
function pjForm(at, label, go, tag, value, then, empty = false) {
  if (at.nextElementSibling?.classList.contains('pj-form')) return;
  const f = document.createElement('form'); f.className = 'pj-form';
  f.innerHTML = `<label>${esc(label)}</label>${tag === 'input' ? '<input class="no-i18n" list="pj-names" maxlength="60"><datalist id="pj-names"></datalist>' : '<textarea rows="3" class="no-i18n"></textarea>'}<div class="pj-ask-acts"><button type="button" class="btn btn-quiet small">${esc(t('Cancel'))}</button><button type="submit" class="btn btn-primary small">${esc(go)}</button></div>`;
  const field = f.querySelector(tag), shut = () => { f.remove(); at.hidden = false; at.querySelector?.('button')?.focus(); };
  field.setAttribute('aria-label', label); field.value = value;
  if (tag === 'input') f.querySelector('datalist').append(...PJ.projects.map(p => Object.assign(document.createElement('option'), { value: p })));
  f.querySelector('button[type=button]').onclick = shut;
  f.onkeydown = e => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); shut(); } };
  f.onsubmit = async e => { e.preventDefault(); if (!empty && !field.value.trim()) { field.focus(); return; } f.dataset.sent = '1'; e.submitter && (e.submitter.disabled = true); if (await then(field.value.trim())) return f.remove(); delete f.dataset.sent; if (e.submitter) e.submitter.disabled = false; };
  at.after(f); at.hidden = true; field.focus();
}

/** A written report is read beside the conversation; anything else opens in the reader. */
async function pjDoc(d) {
  if (!isMd(d.name) || pjPhone.matches) { openFile(d.id); return; }
  try { const r = await api(`api/files/${d.id}/text`); PJD.doc = { ...d, text: r.text || '' }; delete PJ.sig['pj-pane']; pjPane(true); } catch (e) { toast(e.message); }
}
function pjDocDraw(box) {
  const d = PJD.doc, m = PJD.d;
  box.innerHTML = `<header class="pj-pane-bar"><button type="button" class="btn btn-quiet icon" data-pd="back" aria-label="${esc(t('Back to the mission'))}">${icon('chevron-left')}</button><span>${esc(t('In Files, {folder}', { folder: d.folder }))}</span><button type="button" class="btn small" data-pd="open" aria-label="${esc(t('Open in Files'))}">${esc(t('Open'))}</button><button type="button" class="btn btn-quiet icon pj-x" data-pd="close" aria-label="${esc(t('Close'))}">${icon('x')}</button></header>
    <article class="pj-pane-body doc no-i18n">${md(d.text)}</article>
    ${['read', 'done'].includes(m.state) ? `<footer class="pj-acts">${m.state === 'read' ? `<button type="button" class="btn btn-primary" data-pd="read">${icon('check')}${esc(t('It is good'))}</button>` : ''}<button type="button" class="btn" data-pd="correct">${esc(t('Ask for a correction'))}</button></footer>` : ''}`;
  const back = () => { PJD.doc = null; delete PJ.sig['pj-pane']; pjPane(true); };
  box.querySelectorAll('[data-pd]').forEach(b => b.onclick = () => ({ back, close: () => pjGo(PJ.agent ? m.id : ''), open: () => openFile(d.id), read: () => pjPress(m, 'read', b), correct: () => pjPress(m, 'correct', b) })[b.dataset.pd]());
}

// ---- the table ----
const PJT = { sort: 'state', down: false, only: '', project: '', q: '' };
const PJ_COLS = [['state', 'State'], ['title', 'Mission'], ['project', 'Project'], ['steps', 'Steps'], ['cost', 'Cost'], ['at', 'Last sign']];
const PJ_ONLY = [['', 'Every mission'], ['wait', 'Questions'], ['read', 'To read'], ['bad', 'Stuck'], ['work', 'Under way'], ['ended', 'Finished'], ['aside', 'Off the list']];
const pjIn = k => k === 'aside' ? PJ.aside : PJ.list.filter(m => !k || (k === 'ended' ? pjOver(m) : m.state === k));
function pjTable() {
  const box = $('#pj-table'); if (!box || box.hidden) return;
  if (!box.firstChild) {
    box.innerHTML = `<div class="pj-tools"><div class="pj-chips" role="group" aria-label="${esc(t('State'))}"></div><select class="no-i18n" aria-label="${esc(t('Project'))}"></select><input type="search" aria-label="${esc(t('Find a mission'))}" placeholder="${esc(t('Find a mission'))}"></div>
      <div class="pj-scroll" tabindex="0" role="region" aria-label="${esc(t('Table of the missions'))}"><table><thead><tr></tr></thead><tbody></tbody></table><p class="pj-none" hidden></p></div>
      <p class="pj-history"><a href="#jobs">${esc(t('Older work, by date'))}</a> <button type="button" class="btn btn-quiet small">${esc(t('Clean up the finished missions'))}</button></p>`;
    box.querySelector('.pj-history button').onclick = e => pjTidy(e.target);
    box.querySelector('select').onchange = e => { PJT.project = e.target.value; pjTable(); };
    box.querySelector('input').oninput = e => { PJT.q = e.target.value.trim().toLowerCase(); pjTable(); };
    box.querySelector('.pj-chips').onclick = e => { const b = e.target.closest('button'); if (b) { PJT.only = b.dataset.only; pjTable(); } };
    box.querySelector('thead').onclick = e => { const b = e.target.closest('button'); if (!b) return; PJT.down = PJT.sort === b.dataset.sort ? !PJT.down : false; PJT.sort = b.dataset.sort; pjTable(); box.querySelector(`[data-sort=${PJT.sort}]`).focus(); };
    box.querySelector('tbody').onclick = e => { const r = e.target.closest('tr'); if (r && !e.target.closest('a')) pjGo(r.dataset.id); };
  }
  box.querySelector('.pj-chips').innerHTML = PJ_ONLY.map(([k, label]) => `<button type="button" data-only="${k}" aria-pressed="${PJT.only === k}">${esc(t(label))}<span class="no-i18n">${pjIn(k).length || ''}</span></button>`).join('');
  box.querySelector('.pj-history button').hidden = PJT.only === 'aside' || !pjMine().some(pjOver);
  const sel = box.querySelector('select'); if (PJT.project && !PJ.projects.includes(PJT.project)) PJT.project = '';
  sel.replaceChildren(new Option(t('Every project'), ''), ...PJ.projects.map(p => new Option(p, p))); sel.value = PJT.project; sel.hidden = !PJ.projects.length;
  box.querySelector('thead tr').innerHTML = PJ_COLS.map(([k, label]) => `<th scope="col" aria-sort="${PJT.sort !== k ? 'none' : PJT.down ? 'descending' : 'ascending'}"><button type="button" data-sort="${k}">${esc(t(label))}${PJT.sort === k ? icon(PJT.down ? 'chevron-up' : 'chevron-down') : ''}</button></th>`).join('');
  const rank = Object.keys(PJ_STATE), key = { state: m => rank.indexOf(m.state), title: m => m.title.toLowerCase(), project: m => m.project.toLowerCase() || '\uffff', steps: m => m.of ? -m.done / m.of : 1, cost: m => -(m.cost ?? -1), at: m => -m.at }[PJT.sort];
  const list = pjIn(PJT.only).filter(m => (!PJT.project || m.project === PJT.project) && (!PJT.q || [m.title, m.project, m.agent, m.note].join(' ').toLowerCase().includes(PJT.q)))
    .map((m, i) => [m, key(m), i]).sort(([, a, i], [, b, j]) => (a < b ? -1 : a > b ? 1 : 0) * (PJT.down ? -1 : 1) || i - j).map(x => x[0]);
  box.querySelector('tbody').innerHTML = list.map(m => `<tr data-id="${esc(m.id)}" class="${m.id === PJ.sel ? 'on' : ''}"><td>${pjMark(m)}</td><td><a class="no-i18n" href="#projects/m/${encodeURIComponent(m.id)}">${esc(m.title)}</a></td><td class="no-i18n">${esc(m.project)}</td>
    <td>${m.of ? `<span class="pj-count">${pjBar(m)}<span class="no-i18n" aria-hidden="true">${m.done}/${m.of}</span></span>` : ''}</td><td class="pj-num">${m.cost == null ? '' : esc(usdf(m.cost))}</td><td class="pj-num">${esc(pilotAgo(m.at))}</td></tr>`).join('');
  const none = box.querySelector('.pj-none'); none.hidden = list.length > 0; none.textContent = t(PJ.list.length ? 'No mission matches.' : 'The missions you entrust show here, with where each one stands.');
}
projectsNext();
