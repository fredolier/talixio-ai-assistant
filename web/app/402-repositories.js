// The agent board: « Git repositories », which repositories my agent team may open sessions on (GitHub and GitLab).
/**
 * 1.273.0 (agent-network 0.75.0): every repository the team's git tokens reach. The master keeps what is chosen here, beside
 * its own settings; what those settings forbid is shown, and only changed there.
 */
const RP = { list: null, silent: [], error: '', busy: '', q: '' };
const RP_STATE = { open: 'Open to sessions', listed: 'Short sessions only', closed: 'Closed', client: "A client's", europe: 'Stays in Europe', new: 'Not open' };
const rpIsOpen = r => r.state === 'open' || r.state === 'listed';
async function rpLoad() {
  RP.error = ''; RP.busy = 'list'; rpRender();
  try { const d = await api('api/team/repositories'); RP.list = d.repositories || []; RP.silent = d.silent || []; }
  catch (e) { RP.error = e.message; }
  RP.busy = ''; rpRender();
}
/** The buttons a repository in this state offers: [state asked for, label]. */
function rpActs(r) {
  if (r.locked) return [];
  if (r.state === 'open') return [['closed', 'Close'], ['client', "A client's"]];
  if (r.state === 'listed') return [['open', 'Open'], ['closed', 'Close'], ['client', "A client's"]];
  return r.state === 'client' ? [['open', 'Open'], ['closed', 'Close']] : [['open', 'Open'], ['client', "A client's"]];
}
function rpRow(r) {
  const acts = rpActs(r).filter(([s]) => !(s === 'closed' && r.state === 'closed'));
  return `<li class="rp-row" data-address="${esc(r.address)}"><div class="rp-who"><b class="no-i18n">${esc(r.path)}</b>
      <span class="muted small"><span class="no-i18n">${esc(r.forge)}</span> · ${esc(t(RP_STATE[r.state] || r.state))}${r.locked ? ' · ' + esc(t('set in the team\'s own settings')) : ''}</span></div>
    <div class="rp-acts">${RP.busy === r.address ? `<span class="muted small" role="status">${esc(t('One moment…'))}</span>`
      : acts.map(([s, label]) => `<button type="button" class="btn small${s === 'open' ? ' btn-primary' : ' btn-quiet'}" data-rp="${s}" ${RP.busy ? 'disabled' : ''} aria-label="${esc(t(label))} : ${esc(r.path)}">${esc(t(label))}</button>`).join('')}</div></li>`;
}
function rpRender() {
  const box = $('#ab-repos-body'); if (!box) return;
  if (RP.error) { box.innerHTML = `<p role="status" class="no-i18n">${esc(RP.error)}</p><button type="button" class="btn small" data-rp-again>${esc(t('Try again'))}</button>`; return; }
  if (!RP.list) { box.innerHTML = `<p class="muted small" role="status">${esc(t('Asking GitHub and GitLab…'))}</p>`; return; }
  const q = RP.q.trim().toLowerCase(), hit = RP.list.filter(r => !q || `${r.path} ${r.forge} ${r.name}`.toLowerCase().includes(q));
  const part = (title, list) => list.length ? `<h5>${esc(title)} <span class="muted">${list.length}</span></h5><ul class="rp-list">${list.map(rpRow).join('')}</ul>` : '';
  const byDate = list => [...list].sort((a, b) => b.active.localeCompare(a.active));
  box.innerHTML = RP.silent.map(s => `<p class="small" role="status">${esc(t('{forge} did not answer: its repositories are missing here.', { forge: s.forge }))} <span class="muted no-i18n">${esc(s.reason)}</span></p>`).join('')
    + part(t('To add'), byDate(hit.filter(r => !rpIsOpen(r) && r.state === 'new'))) + part(t('Open to sessions'), hit.filter(rpIsOpen))
    + part(t('Closed or a client\'s'), hit.filter(r => !rpIsOpen(r) && r.state !== 'new'))
    + (hit.length ? '' : `<p class="muted small">${esc(t('No repository matches.'))}</p>`);
}
async function rpSet(address, state) {
  const r = RP.list.find(x => x.address === address); if (!r || RP.busy) return;
  const ask = state !== 'open' ? '' : r.state === 'client' ? t('{name} is marked as a client\'s. Open it all the same? Its code will go through your Claude account.', { name: r.path })
    : r.via ? t('Open {name}? The team will use the token you gave for {via}. If that token is your own GitLab one, it can write to every branch: protect main in GitLab.', { name: r.path, via: r.via })
      : t('Open {name} to Claude Code sessions? Each works on its own branch; merging stays yours until you allow it in Agents\' rights. Its CI runs on those branches with its secrets, and the work is public if the repository is.', { name: r.path });
  if (ask && !confirm(ask)) return;
  RP.busy = address; rpRender();
  try {
    const { warning } = await post('api/team/repositories', { address, state });
    toast(warning || (state === 'open' ? t('Open. Say « open a session on {name} ».', { name: r.name }) : t('Saved. Sessions already open there go on until you stop them.')));
    RP.busy = ''; await rpLoad();
  } catch (e) { toast(e.message); RP.busy = ''; rpRender(); }
}
function rpWire() {
  $('#ab-repos-btn').onclick = () => abTool('ab-repos', () => { rpLoad(); $('#ab-repos-q').focus(); });
  gtWire(); siWire();
  $('#ab-repos-q').oninput = e => { RP.q = e.target.value; rpRender(); };
  $('#ab-repos-body').addEventListener('click', e => {
    if (e.target.closest('[data-rp-again]')) { rpLoad(); return; }
    const b = e.target.closest('[data-rp]'); if (b) rpSet(b.closest('.rp-row').dataset.address, b.dataset.rp);
  });
}
