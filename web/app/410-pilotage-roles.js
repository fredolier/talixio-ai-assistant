// Agents → Roles: the map of the roles, one role in full, what is done with it.

const PILOT_TREND = { up: '↑', down: '↓', flat: '→', new: '·' };
function pRing(acc) { // acceptance 0..1 (or null) → a small donut showing the accept rate
  if (acc == null) return `<span class="pring none no-i18n" title="${esc(t('no rated runs yet'))}">—</span>`;
  const pct = Math.round(acc * 100), c = 2 * Math.PI * 15.9;
  return `<svg class="pring" viewBox="0 0 36 36" aria-hidden="true"><circle class="pring-bg" cx="18" cy="18" r="15.9"/>`
    + `<circle class="pring-fg" cx="18" cy="18" r="15.9" stroke-dasharray="${(pct / 100 * c).toFixed(1)} ${c.toFixed(1)}" transform="rotate(-90 18 18)"/>`
    + `<text class="pring-t no-i18n" x="18" y="22">${pct}</text></svg>`;
}
function pSpark(series) { // recent accepted (1) / rejected (0) runs, oldest→newest → a tiny bar strip
  if (!series || !series.length) return '';
  const w = 3, g = 1, h = 14, pts = series.slice(-24);
  const bars = pts.map((v, i) => `<rect x="${i * (w + g)}" y="${v ? 0 : h - 3}" width="${w}" height="${v ? h : 3}" class="${v ? 'sp1' : 'sp0'}"/>`).join('');
  const width = pts.length * (w + g) - g;
  return `<svg class="pspark" viewBox="0 0 ${width} ${h}" width="${width}" height="${h}" aria-hidden="true">${bars}</svg>`;
}
// A role in the specialization map: a compact, clickable node (ring sized by run volume) that opens the detail card below.
function roleNode(r, scale) {
  const meta = r.runs ? t('{n} runs', { n: r.runs }) : t('no runs yet');
  const proto = r.protected ? ` <span class="chip proto">${esc(t('Protected'))}</span>` : '';
  return `<button type="button" class="pnode" data-role-select="${esc(r.name)}" aria-pressed="false">
    <span class="pnode-ring" style="--s:${scale.toFixed(2)}">${pRing(r.acceptance)}</span>
    <span class="pnode-id"><b class="no-i18n">${esc(r.name)}</b><span class="muted small no-i18n">${esc(meta)}${proto}</span></span>
  </button>`;
}
// The detail card shown at the bottom for the selected role: ring, metrics, sparkline, specialization editor, lifecycle actions.
function roleDetail(r) {
  const acc = r.acceptance == null ? t('no rated runs yet') : `${Math.round(r.acceptance * 100)}% ${t('accepted')}`;
  const chips = [];
  if (r.protected) chips.push(`<span class="chip proto">${esc(t('Protected'))}</span>`);
  if (r.published) chips.push(`<span class="chip schedule">${esc(t('Published'))}</span>`);
  chips.push(`<span class="chip tier no-i18n">${esc(tierLabel(r.tier))}</span>`);
  const trendTitle = { up: 'rising', down: 'falling', flat: 'steady', new: 'too new to tell' }[r.trend] || '';
  const trend = PILOT_TREND[r.trend] ? `<span class="ptrend t-${esc(r.trend)}" title="${esc(t(trendTitle))}">${PILOT_TREND[r.trend]}</span>` : '';
  const bits = [
    r.runs ? t('{n} runs', { n: r.runs }) : t('no runs yet'),
    r.cost_mean != null ? t('{c}/run', { c: money(r.cost_mean) }) : '',
    t('{n} cases', { n: r.cases }),
  ].filter(Boolean).join(' · ');
  const overlap = r.overlap && r.overlap.length
    ? `<p class="poverlap small">${esc(t('Overlaps {names}', { names: r.overlap.join(', ') }))}</p>` : '';
  // the assessor (role #0) is protected: no publish, no improve-by-promotion, no archive — only read and evaluate
  const publish = r.protected ? '' : `<button class="btn btn-quiet small" data-role-pub="${esc(r.name)}">${esc(t('Publish'))}</button>`;
  const lifecycle = r.protected ? '' :
    `<button class="btn btn-quiet small" data-role-improve="${esc(r.name)}">${esc(t('Improve'))}</button>`
    + `<button class="btn btn-quiet small" data-role-archive="${esc(r.name)}">${esc(t('Archive'))}</button>`;
  return `<div class="prole-detail-card">
    <div class="prole-head">${pRing(r.acceptance)}<div class="prole-id"><b class="no-i18n">${esc(r.name)}</b> <span class="muted small no-i18n">v${r.version}</span><div class="prole-chips">${chips.join('')}</div></div></div>
    <p class="muted small prole-desc">${esc(r.description || '')}</p>
    <div class="prole-metrics small"><span>${esc(acc)}</span>${trend}<span class="muted">${esc(bits)}</span>${pSpark(r.series)}</div>
    ${overlap}
    <form class="prole-spec" data-role-spec="${esc(r.name)}"><label class="muted small">${esc(t('Specialization'))}</label><input class="prole-spec-in no-i18n" aria-label="${esc(t('Specialization'))}" value="${esc(r.specialization || '')}" placeholder="${esc(t('none'))}"><button type="submit" class="btn btn-quiet small">${esc(t('Set'))}</button></form>
    <div class="prole-actions">
      <button class="btn btn-quiet small" data-role-eval="${esc(r.name)}">${esc(t('Evaluate'))}</button>
      ${publish}
      ${lifecycle}
    </div>
  </div>`;
}
async function roleAction(btn, url) {
  btn.disabled = true;
  try { const r = await post(url, {}); toast(r.message || t('Done')); pilotRoles().catch(() => {}); }
  catch (e) { toast(e.message); }
  finally { btn.disabled = false; }
}
// Overlap is a suggestion, never an auto-merge: compare the two briefs, then hand a draft to the pilot to approve.
async function roleCompare(a, b) {
  const panel = $('#prole-merge');
  panel.hidden = false;
  panel.innerHTML = `<div class="muted small">${esc(t('Loading…'))}</div>`;
  panel.scrollIntoView({ block: 'nearest' });
  try {
    const [ca, cb] = await Promise.all([api(`api/skills/${encodeURIComponent(a)}`), api(`api/skills/${encodeURIComponent(b)}`)]);
    panel.innerHTML = `<div class="prole-merge-head"><b>${esc(t('Compare & merge'))}</b><button class="btn icon" data-merge-close aria-label="${esc(t('Close'))}">✕</button></div>`
      + `<div class="prole-merge-cols"><div><h4 class="no-i18n">${esc(a)}</h4><pre class="no-i18n">${esc(ca.content || '')}</pre></div>`
      + `<div><h4 class="no-i18n">${esc(b)}</h4><pre class="no-i18n">${esc(cb.content || '')}</pre></div></div>`
      + `<p class="muted small">${esc(t('Merging is never automatic. Hand the pilot a draft and approve it before anything is saved.'))}</p>`
      + `<button class="btn btn-primary small" data-merge-propose>${esc(t('Propose a merged role to the pilot'))}</button>`;
    panel.querySelector('[data-merge-close]').onclick = () => { panel.hidden = true; panel.innerHTML = ''; };
    panel.querySelector('[data-merge-propose]').onclick = () => {
      $('#input').value = t('Roles "{a}" and "{b}" look like near-duplicates. Review both briefs; if they truly overlap, propose ONE merged role that covers both (keep the stronger brief, union their skills and tools) and tell me before saving. Do not change anything automatically.', { a, b });
      location.hash = '#chat';
      setTimeout(() => send(), 0);
    };
  } catch (e) { panel.innerHTML = `<div class="placeholder">${esc(e.message)}</div>`; }
}
// Améliorer: edit the brief into a candidate and hand it to the Assessor's own A/B — it is promoted only if it wins on
// the golden cases, the same decision the engine already makes. No parallel evaluator; the result lands in the chat.
async function roleImprove(name) {
  const panel = $('#prole-improve');
  panel.hidden = false;
  panel.innerHTML = `<div class="muted small">${esc(t('Loading…'))}</div>`;
  panel.scrollIntoView({ block: 'nearest' });
  try {
    const cur = await api(`api/skills/${encodeURIComponent(name)}`);
    const brief = (cur.content || '').replace(/^---\n[\s\S]*?\n---\n?/, '').trim(); // the body only — the candidate is a brief, not a header
    panel.innerHTML = `<div class="prole-merge-head"><b class="no-i18n">${esc(t('Improve'))} — ${esc(name)}</b><button class="btn icon" data-imp-close aria-label="${esc(t('Close'))}">✕</button></div>`
      + `<p class="muted small">${esc(t('The candidate runs against this role’s golden cases and is promoted only if it clearly beats the current brief. The result comes back in the chat.'))}</p>`
      + `<label class="muted small">${esc(t('Candidate brief'))}</label>`
      + `<textarea class="prole-imp-in no-i18n" rows="12">${esc(brief)}</textarea>`
      + `<button class="btn btn-primary small" data-imp-run>${esc(t('Run the A/B'))}</button>`;
    panel.querySelector('[data-imp-close]').onclick = () => { panel.hidden = true; panel.innerHTML = ''; };
    panel.querySelector('[data-imp-run]').onclick = async e => {
      const btn = e.currentTarget, content = panel.querySelector('.prole-imp-in').value.trim();
      btn.disabled = true;
      try { const r = await post(`api/roles/${encodeURIComponent(name)}/improve`, { content }); toast(r.message || t('Done')); panel.hidden = true; panel.innerHTML = ''; }
      catch (err) { toast(err.message); btn.disabled = false; }
    };
  } catch (e) { panel.innerHTML = `<div class="placeholder">${esc(e.message)}</div>`; }
}
async function roleNew() {
  const panel = $('#prole-new');
  panel.hidden = false;
  panel.scrollIntoView({ block: 'nearest' });
  // offer the specializations already in use, so a new role joins an existing cluster rather than spawning a near-duplicate one
  let specs = [];
  try { const r = await api('api/roles'); specs = [...new Set((r.roles || []).map(x => (x.specialization || '').trim()).filter(Boolean))].sort(); } catch {}
  const opts = specs.map(s => `<option value="${esc(s)}"></option>`).join('');
  panel.innerHTML = `<div class="prole-merge-head"><b>${esc(t('New role'))}</b><button class="btn icon" data-new-close aria-label="${esc(t('Close'))}">✕</button></div>`
    + `<label class="muted small">${esc(t('Name'))}</label><input class="prole-new-name no-i18n" placeholder="${esc(t('e.g. meeting-notes'))}">`
    + `<label class="muted small">${esc(t('Purpose (one line)'))}</label><input class="prole-new-purpose" placeholder="${esc(t('what this role is for, in one line'))}">`
    + `<label class="muted small">${esc(t('Specialization'))}</label><input class="prole-new-spec no-i18n" list="prole-new-specs" placeholder="${esc(t('optional'))}"><datalist id="prole-new-specs">${opts}</datalist>`
    + `<label class="muted small">${esc(t('Brief'))}</label><textarea class="prole-new-brief no-i18n" rows="8" placeholder="${esc(t('Describe the role: what it does, its standards, its guardrails…'))}"></textarea>`
    + `<p class="muted small">${esc(t('On creation the pilot checks for duplicates and warns if a close role already exists.'))}</p>`
    + `<button class="btn btn-primary small" data-new-save>${esc(t('Create the role'))}</button>`;
  panel.querySelector('[data-new-close]').onclick = () => { panel.hidden = true; panel.innerHTML = ''; };
  panel.querySelector('[data-new-save]').onclick = async e => {
    const btn = e.currentTarget;
    const name = panel.querySelector('.prole-new-name').value.trim();
    const purpose = panel.querySelector('.prole-new-purpose').value.trim();
    const content = panel.querySelector('.prole-new-brief').value.trim();
    const specialization = panel.querySelector('.prole-new-spec').value.trim();
    if (!name || !purpose || !content) { toast(t('A role needs a name, a one-line purpose and a brief.')); return; }
    btn.disabled = true;
    try {
      const r = await post('api/roles', { name, purpose, content, specialization });
      toast(r.message || t('Role created'));
      panel.hidden = true; panel.innerHTML = '';
      pilotRoles().catch(() => {});
    } catch (err) { toast(err.message); btn.disabled = false; }
  };
}
async function pilotRoles() {
  const box = $('#pilot-roles');
  const { roles, overlaps, archived } = await api('api/roles');
  const archBtn = archived && archived.length
    ? `<button class="btn btn-quiet small" id="prole-arch-btn">${esc(t('Archived'))} (${archived.length})</button>` : '';
  // only the assistant's own role: nothing to manage yet, so the page says what a role is and folds that one
  const own = (roles || []).filter(r => !r.protected), bare = !own.length;
  const header = `<div class="prole-toolbar">
      <div class="prole-toolbar-txt">
        <h3>${esc(t('Roles of your agents'))}</h3>
        <p class="muted small">${esc(t('A role is a way of working given once, like "meeting notes": the assistant takes it when the work calls for it.'))}${bare ? '' : ' ' + esc(t('The ring shows how often you accepted its work.'))}</p>
      </div>
      <div class="prole-toolbar-btns"><button class="btn btn-primary small" id="prole-new-btn">+ ${esc(t('New role'))}</button>${archBtn}</div>
    </div>
    <div id="prole-new" hidden></div>`;
  const wireNew = () => { const b = $('#prole-new-btn'); if (b) b.onclick = () => roleNew(); };
  if (!roles || !roles.length) {
    box.innerHTML = header + `<div class="placeholder">${esc(t('No roles yet. The director and the fleet seed roles as they work; they will appear here as a managed catalogue.'))}</div>`;
    wireNew(); return;
  }
  const banner = overlaps && overlaps.length
    ? `<div class="poverlap-banner"><b>${esc(t('Overlap detected'))}</b><ul>` + overlaps.map(o =>
        `<li><span class="no-i18n">${esc(o.a)} ≈ ${esc(o.b)}</span> <span class="muted small">${esc(t('{p}% close', { p: Math.round(o.score * 100) }))}</span> <button class="btn btn-quiet small" data-merge-a="${esc(o.a)}" data-merge-b="${esc(o.b)}">${esc(t('Compare'))}</button></li>`
      ).join('') + `</ul></div>` : '';
  // group by specialization; roles with none fall into a trailing "Unspecialized" group. Ring size scales with run volume.
  const groups = new Map();
  for (const r of roles) { const k = r.specialization || ''; (groups.get(k) || groups.set(k, []).get(k)).push(r); }
  const keys = [...groups.keys()].sort((a, b) => a === '' ? 1 : b === '' ? -1 : a.localeCompare(b));
  const maxRuns = Math.max(1, ...roles.map(r => r.runs || 0));
  const scaleOf = n => 0.82 + 0.5 * Math.sqrt((n || 0) / maxRuns);
  const sections = bare ? `<p class="placeholder">${esc(t('No role yet. Create the first one with « New role ».'))}</p>` : keys.map(k => {
    const list = groups.get(k);
    const count = t(list.length === 1 ? '{n} role' : '{n} roles', { n: list.length });
    return `<div class="pspec-card${k ? '' : ' none'}">
      <div class="pspec-head"><span class="pspec-name no-i18n">${esc(k || t('Unspecialized'))}</span><span class="pspec-count muted small">· ${esc(count)}</span></div>
      <div class="pnode-row">${list.map(r => roleNode(r, scaleOf(r.runs))).join('')}</div>
    </div>`;
  }).join('');
  // archived roles keep their file and all their Assessor history; they are just out of the map and the director's search
  const archivedBlock = archived && archived.length
    ? `<div id="prole-arch" class="parchived" hidden><div class="pspec-name muted small">${esc(t('Archived'))}</div>`
      + archived.map(a => `<div class="parch-row"><div class="parch-id"><b class="no-i18n">${esc(a.name)}</b> <span class="muted small">${esc(a.runs ? t('{n} runs', { n: a.runs }) : t('no runs yet'))}</span><p class="muted small no-i18n">${esc(a.description || '')}</p></div>`
        + `<div class="parch-actions"><button class="btn btn-quiet small" data-role-reactivate="${esc(a.name)}">${esc(t('Reactivate'))}</button>`
        + (a.runs
          ? `<button class="btn btn-quiet small" disabled title="${esc(t('This role has history; archive keeps it. Delete is only for a role that never ran.'))}">${esc(t('Delete'))}</button>`
          : `<button class="btn btn-quiet small danger" data-role-delete="${esc(a.name)}">${esc(t('Delete'))}</button>`)
        + `</div></div>`).join('')
      + `</div>` : '';
  box.innerHTML = header + banner
    + `<div id="prole-merge" hidden></div><div id="prole-improve" hidden></div>`
    + `<div class="pspec-grid">${sections}</div>`
    + (bare ? `<details class="prole-built"><summary>${esc(t('The role the assistant keeps for itself'))}${icon('chevron-down')}</summary><div class="pnode-row">${roles.map(r => roleNode(r, 1)).join('')}</div><div id="prole-detail" class="prole-detail"></div></details>`
      : `<div id="prole-detail" class="prole-detail"></div>`)
    + archivedBlock;
  wireNew();
  const ab = $('#prole-arch-btn');
  if (ab) ab.onclick = () => { const p = $('#prole-arch'); if (p) { p.hidden = !p.hidden; if (!p.hidden) p.scrollIntoView({ block: 'nearest' }); } };
  // wire the lifecycle controls that live inside the currently-rendered detail card (scoped so a re-render re-wires cleanly)
  function wireDetail(scope) {
    scope.querySelectorAll('[data-role-eval]').forEach(b => b.onclick = () => roleAction(b, `api/roles/${encodeURIComponent(b.dataset.roleEval)}/evaluate`));
    scope.querySelectorAll('[data-role-pub]').forEach(b => b.onclick = () => {
      if (!confirm(t('Send this role to the store for review, so other assistants can install it?'))) return;
      roleAction(b, `api/roles/${encodeURIComponent(b.dataset.rolePub)}/publish`);
    });
    scope.querySelectorAll('[data-role-improve]').forEach(b => b.onclick = () => roleImprove(b.dataset.roleImprove));
    scope.querySelectorAll('[data-role-archive]').forEach(b => b.onclick = async () => {
      if (!confirm(t('Archive this role? It leaves the catalogue and the director’s search, but its file and all its history are kept — you can reactivate it any time.'))) return;
      b.disabled = true;
      try { await post(`api/roles/${encodeURIComponent(b.dataset.roleArchive)}/archive`, { on: true }); toast(t('Archived.')); pilotRoles().catch(() => {}); }
      catch (err) { toast(err.message); b.disabled = false; }
    });
    scope.querySelectorAll('form[data-role-spec]').forEach(f => f.onsubmit = async e => {
      e.preventDefault();
      const name = f.dataset.roleSpec, val = f.querySelector('.prole-spec-in').value.trim();
      try { await post(`api/roles/${encodeURIComponent(name)}/specialization`, { specialization: val }); toast(t('Specialization saved')); pilotRoles().catch(() => {}); }
      catch (err) { toast(err.message); }
    });
  }
  // master → detail: clicking a node renders its card below and marks it selected; the choice survives a refresh
  const byName = new Map(roles.map(r => [r.name, r]));
  const detail = $('#prole-detail');
  const showDetail = name => {
    const r = byName.get(name); if (!r) return;
    pilotRoles._sel = name;
    box.querySelectorAll('.pnode').forEach(n => { const on = n.dataset.roleSelect === name; n.classList.toggle('sel', on); n.setAttribute('aria-pressed', on ? 'true' : 'false'); });
    detail.innerHTML = roleDetail(r);
    wireDetail(detail);
  };
  box.querySelectorAll('[data-role-select]').forEach(b => b.onclick = () => { showDetail(b.dataset.roleSelect); detail.scrollIntoView({ block: 'nearest' }); });
  // the archived controls and the overlap "Compare" buttons live outside the detail card
  box.querySelectorAll('[data-role-reactivate]').forEach(b => b.onclick = async () => {
    b.disabled = true;
    try { await post(`api/roles/${encodeURIComponent(b.dataset.roleReactivate)}/archive`, { on: false }); toast(t('Reactivated.')); pilotRoles().catch(() => {}); }
    catch (err) { toast(err.message); b.disabled = false; }
  });
  box.querySelectorAll('[data-role-delete]').forEach(b => b.onclick = async () => {
    if (!confirm(t('Delete this role for good? This cannot be undone. Only a role that was never run can be deleted.'))) return;
    b.disabled = true;
    try { await post(`api/roles/${encodeURIComponent(b.dataset.roleDelete)}/delete`, {}); toast(t('Deleted.')); pilotRoles().catch(() => {}); }
    catch (err) { toast(err.message); b.disabled = false; }
  });
  box.querySelectorAll('[data-merge-a]').forEach(b => b.onclick = () => roleCompare(b.dataset.mergeA, b.dataset.mergeB));
  // open the previously-selected role if it still exists, else the first one, so the detail card is never empty
  showDetail(byName.has(pilotRoles._sel) ? pilotRoles._sel : (own[0] || roles[0]).name);
}
