// Agents: under the board, the developments given to my agent team, several at once, and who codes each.

const PMISSION_ST = { running: 'working', queued: 'waiting', achieved: 'done', done: 'done', impossible: 'could not be done', failed: 'failed', stopped: 'stopped', cancelled: 'stopped', expired: 'expired' };
const PDEV = { models: null, timer: 0 };
const PDEV_REFRESH = 60000; // the worker reads the team every two minutes: asking more often shows nothing new
const pdevWho = d => d.by === 'worker' ? t('Our own agent') + (d.model ? ` · ${d.model}` : '') : 'Claude Code';
const pdevCls = st => st === 'running' ? 'run' : st === 'achieved' ? 'ok' : st === 'stopped' ? '' : 'warn';

async function pilotDevelopments() {
  clearTimeout(PDEV.timer);
  const box = $('#pdev'); if (!box) return;
  let d;
  try { d = await api('api/team/dev'); } catch (e) { d = { error: e.message }; }
  box.hidden = d.configured === false;
  if (box.hidden) return;
  $('#pdev-new').onclick = () => pdevOpen(d);
  renderDevelopments(d);
  if ((d.developments || []).some(x => x.state === 'running')) PDEV.timer = setTimeout(() => { if ($('#pdev').offsetParent) pilotDevelopments(); }, PDEV_REFRESH);
}

/** The same launch side by side: that is where two ways of coding the same work are compared. */
function renderDevelopments(d) {
  const box = $('#pdev-list'), list = d.developments || [], groups = [];
  for (const x of list) {
    const g = x.group && groups.find(y => y[0].group === x.group);
    if (g) g.push(x); else groups.push([x]);
  }
  $('#pdev-h').textContent = list.some(x => x.state === 'running') ? t('Developments of my agent team ({n} under way)', { n: list.filter(x => x.state === 'running').length }) : t('Developments of my agent team');
  box.innerHTML = d.error ? `<div class="placeholder">${esc(d.error)}</div>`
    : groups.length ? groups.map(g => g.length > 1 ? `<div class="pdev-group">${g.map(pdevCard).join('')}</div>` : pdevCard(g[0])).join('')
      : `<div class="placeholder">${esc(t('No development yet. Give one, or several at once: each works on its own branch, and you review its pull request.'))}</div>`;
  for (const b of box.querySelectorAll('[data-pdev-stop]')) b.onclick = async () => {
    if (!confirm(t('Stop this development? What it already pushed stays on its branch.'))) return;
    b.disabled = true;
    try { toast((await post(`api/team/dev/${b.dataset.pdevStop}/stop`, {})).said); } catch (e) { toast(e.message); }
    pilotDevelopments();
  };
}

function pdevCard(x) {
  const running = x.state === 'running', end = running ? Date.now() / 1000 : x.ended, min = end ? Math.max(1, Math.round((end - x.created) / 60)) : 0;
  const facts = [`<span class="no-i18n">${esc(x.project)}</span>`, `<span class="no-i18n">${esc(pdevWho(x))}</span>`, esc(pilotAgo(x.created)), min ? esc(t('{n} min of work', { n: nf.format(min) })) : '',
    // the master counts what the whole team spent while the mission ran: said as such, or two developments side by side would each seem to cost the sum
    x.tokens ? `<span title="${esc(t('What the whole team spent while this development ran, Claude Code\'s sessions apart. With several at once, it is not the cost of this one alone.'))}">${esc(t('{n} tokens (whole team)', { n: nf.format(x.tokens) }))}</span>` : ''];
  return `<div class="pobj ${pdevCls(x.state)}" data-pdev="${esc(x.id)}"><div class="pobj-top"><b class="no-i18n">${esc(x.title)}</b> <span class="pobj-st">${esc(t(PMISSION_ST[x.state] || x.state))}</span></div>
    <div class="muted small">${facts.filter(Boolean).join(' · ')}</div>
    ${x.aloud ? `<div class="small no-i18n">${esc(x.aloud)}</div>` : ''}
    ${x.pull_request ? `<a class="small" href="${esc(x.pull_request)}" target="_blank" rel="noopener noreferrer">${esc(t('Open the pull request'))}</a>` : x.branch ? `<div class="muted small no-i18n">${esc(x.branch)}</div>` : ''}
    <details class="pmission-res"><summary>${esc(t('What was asked, and the report'))}</summary><div class="no-i18n">${esc([x.objective, x.done_when && `→ ${x.done_when}`, x.result].filter(Boolean).join('\n\n'))}</div></details>
    ${running ? `<button type="button" class="btn btn-quiet small" data-pdev-stop="${esc(x.id)}">${esc(t('Stop'))}</button>` : ''}</div>`;
}

// ---- the form: one block per development, one button for all ----
async function pdevOpen(d) {
  const form = $('#pdev-form');
  if (!form.hidden) { form.hidden = true; return; }
  form.hidden = false;
  if (!form.children.length) pdevForm(form, d);
  form.querySelector('input').focus();
  if (PDEV.models) return;
  try { PDEV.models = await api('api/team/dev/models'); } catch (e) { PDEV.models = null; toast(e.message); }
  for (const s of form.querySelectorAll('[name=model]')) pdevModels(s);
}

function pdevModels(select) {
  const m = PDEV.models, was = select.value;
  select.innerHTML = `<option value="">${esc(m?.default ? t('The team\'s default ({m})', { m: m.default }) : t('The team\'s default'))}</option>`
    + (m?.models || []).map(x => `<option class="no-i18n" value="${esc(x.alias)}">${esc(x.alias)}${x.host ? ` (${esc(x.host)})` : ''}</option>`).join('');
  select.value = was;
}

function pdevForm(form, d) {
  form.innerHTML = `<datalist id="pdev-projects">${(d.projects || []).map(p => `<option value="${esc(p)}">`).join('')}</datalist><div class="pdev-rows"></div>
    <p class="muted small">${esc(t('Each development works on its own branch: do not give two that change the same files. With our own agent, the project\'s files go to the provider of the model chosen, at its price; Claude Code uses your plan. The team runs a few at once, the others wait their turn. Merging stays yours.'))}</p>
    <div class="pdev-acts"><button type="button" class="btn btn-quiet" id="pdev-add">${esc(t('Add another'))}</button><button type="submit" class="btn btn-primary">${esc(t('Start'))}</button></div>`;
  const rows = form.querySelector('.pdev-rows'), add = $('#pdev-add');
  const more = () => { pdevRow(rows); add.disabled = rows.children.length >= (d.max || 1); };
  add.onclick = () => { more(); rows.lastElementChild.querySelector('input').focus(); };
  rows.addEventListener('click', e => { const b = e.target.closest('[data-pdev-drop]'); if (b) { b.closest('fieldset').remove(); add.disabled = false; pdevNumber(rows); } });
  more();
  form.onsubmit = async e => {
    e.preventDefault();
    const b = form.querySelector('[type=submit]'); b.disabled = true;
    try {
      const r = await post('api/team/dev', { developments: [...rows.children].map(f => Object.fromEntries([...f.querySelectorAll('[name]')].filter(x => !x.disabled).map(x => [x.name, x.value]))) });
      toast(r.refused.length ? t('{n} started. Not started: {list}', { n: r.started.length, list: r.refused.map(x => `${x.title} (${x.why})`).join(', ') }) : t('Given to the team: a notice comes when each one ends.'));
      form.replaceChildren(); form.hidden = true; pilotDevelopments();
    } catch (err) { toast(err.message); } finally { b.disabled = false; }
  };
}

function pdevRow(rows) {
  const last = rows.lastElementChild, f = document.createElement('fieldset');
  f.className = 'pdev-row';
  f.innerHTML = `<legend></legend>
    <label>${esc(t('Project'))}<input name="project" required maxlength="60" autocomplete="off" list="pdev-projects"></label>
    <label>${esc(t('Short name'))}<input name="title" required maxlength="60" autocomplete="off" placeholder="${esc(t('CSV export'))}"></label>
    <label class="wide">${esc(t('What to do'))}<textarea name="objective" rows="3" required maxlength="5000"></textarea></label>
    <label class="wide">${esc(t('Done when'))}<input name="done_when" required maxlength="1000" autocomplete="off" placeholder="${esc(t('the tests pass, the button exports the table'))}"></label>
    <label>${esc(t('Who codes'))}<select name="by"><option value="claude" class="no-i18n">Claude Code</option><option value="worker">${esc(t('Our own agent'))}</option><option value="both">${esc(t('Both, to compare'))}</option></select></label>
    <label>${esc(t('Model of our own agent'))}<select name="model" disabled></select></label>
    <button type="button" class="btn btn-quiet small" data-pdev-drop>${esc(t('Remove'))}</button>`;
  const by = f.querySelector('[name=by]'), model = f.querySelector('[name=model]');
  by.onchange = () => { model.disabled = by.value === 'claude'; };
  pdevModels(model);
  if (last) f.querySelector('[name=project]').value = last.querySelector('[name=project]').value; // several on the same project, most of the time
  rows.append(f); pdevNumber(rows);
}

function pdevNumber(rows) {
  [...rows.children].forEach((f, i) => { f.querySelector('legend').textContent = t('Development {n}', { n: i + 1 }); f.querySelector('[data-pdev-drop]').hidden = rows.children.length < 2; });
}
