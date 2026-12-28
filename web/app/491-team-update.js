// The agent team's own version: is there a newer one, install it, how the last update went (Agents → My team).
/**
 * 1.268.0 (agent-network 0.66.0): the master cannot install anything itself: this asks its machine for the latest published
 * version, which is checked there and undone if something no longer works. Off until the person allowed it on that machine.
 */
const TU = { info: null, at: 0, until: 0, timer: 0, look: null };
const TU_LOOK_MS = 60000; // a look asked for takes a few seconds; past that, the page stops waiting for it
const TU_LAST = { // how the last one went, by the state the machine wrote
  updated: 'The last update went well: {from} → {to}.',
  failed: 'The update to {to} did not go through. The version before is in place.',
  busy: 'The update to {to} did not start: the team was at work.',
  held: 'Version {to} is set aside: it is installed only if you ask.',
  interrupted: 'An update was cut half way: someone has to look at the master.',
};
/** 1.272.0 (agent-network 0.73.0): a look asked for here is not back yet. */
const tuLooking = u => !!TU.look && Date.now() < TU.look.until && u?.checked_at === TU.look.was;
const tuBusy = u => !!u && (u.asked || u.last?.state === 'running');
function teamUpdateLoad(force = false) {
  if (!force && TU.info && Date.now() - TU.at < 60000) return teamUpdateRender();
  TU.at = Date.now();
  // while it is being installed the master is stopped: no answer is then expected, not an error
  api('api/team/update').then(u => { TU.info = u; if (tuBusy(u)) TU.until = Date.now() + 180000; }).catch(e => { if (Date.now() > TU.until) TU.info = { error: e.message }; })
    .finally(() => { teamUpdateRender(); teamUpdateFollow(); });
}
/** Every five seconds while an update or a look is under way and this page is looked at; each minute until one may be asked for. */
function teamUpdateFollow() {
  clearTimeout(TU.timer);
  if (!teamShown()) return;
  if (Date.now() < TU.until || tuLooking(TU.info)) TU.timer = setTimeout(() => teamUpdateLoad(true), 5000);
  else if (TU.look || TU.info?.can_check === false) { TU.look = null; teamUpdateRender(); TU.timer = setTimeout(() => teamUpdateLoad(true), 60000); }
}
/** The version there is to install, for the tab, the board's line and Settings; '' when there is none or it was set aside. */
const teamUpdateNews = () => { const u = TU.info; return u && u.supported && u.mode !== 'off' && !tuBusy(u) && u.last?.state !== 'held' && !u.holding ? u.available : ''; };
function teamUpdateRender() {
  const box = $('#team-update'), u = TU.info; if (!box || !u) return;
  if (AB.team) abTeamRender(); // the tab's mark follows
  teamUpdateSettings();
  const line = (text, cls = 'muted small') => `<p class="${cls}">${esc(text)}</p>`;
  if (u.error) { box.innerHTML = `<p class="muted small no-i18n" role="status">${esc(u.error)}</p>`; return; }
  if (!u.supported) { box.innerHTML = line(t('The team is updated by hand on its machine (sudo fleet-update). From its version 0.66.0 it can be done from here.')); return; }
  if (u.mode === 'off') {
    box.innerHTML = line(t('Version {v}. To update it from here, someone allows it once on its machine: sudo fleet-auto button (you press) or sudo fleet-auto auto (by itself when nothing runs).', { v: u.version }));
    return;
  }
  const looking = tuLooking(u), time = s => new Date(s * 1000).toLocaleString(LOCALE, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  const last = u.last, how = last && TU_LAST[last.state], busy = tuBusy(u), next = !busy && u.available, trouble = !busy && last && ['failed', 'interrupted'].includes(last.state);
  const [ic, title] = busy ? ['loader-circle', t('Update under way')] : next ? ['download', t('Version {v} is ready', { v: u.available })] : ['circle-check', t('Your agent team is up to date')];
  box.innerHTML = `<div class="tu-row ${busy ? 'busy' : next ? 'next' : 'ok'}"><span class="tu-ic" aria-hidden="true">${icon(ic)}</span>
      <div class="tu-main"><h3>${esc(title)}</h3>
        ${busy ? `<p role="status">${esc(t('The team stops answering for a few minutes, then comes back.'))}</p>` : `<p>${esc(t('Version in place: {v}', { v: u.version }))}</p>`}
        ${!busy && u.planned_at ? `<p>${esc(u.planned && u.planned !== u.available ? t('Version {v} will be installed by itself from {time}, once nothing runs.', { v: u.planned, time: time(u.planned_at) }) : t('It will be installed by itself from {time}, once nothing runs.', { time: time(u.planned_at) }))} ${esc(t('If you did not publish this version, stop it.'))}</p>` : ''}
        ${trouble || !busy && how && last.state !== 'updated' ? `<p class="${trouble ? 'tu-bad' : ''}">${esc(t(how, { from: last.from, to: last.to }))}</p>${last.detail ? `<p class="team-text no-i18n muted small">${esc(last.detail)}</p>` : ''}` : ''}</div>
      ${next ? `<div class="tu-acts"><button id="team-update-go" class="btn btn-primary" type="button">${icon('download')}${esc(t('Update now'))}</button>
        ${u.planned_at && !u.holding ? `<button id="team-update-hold" class="btn btn-quiet" type="button">${esc(t('Do not install it'))}</button>` : ''}</div>` : ''}</div>
    ${busy ? '' : `<p class="tu-foot muted small"><span role="status">${esc(looking ? t('Looking for a new version…') : u.checked_at ? t('Last look for a new version: {time}.', { time: time(u.checked_at) }) : t('No look for a new version yet.'))}${u.check_error && !looking ? ' ' + esc(t('The latest version could not be looked up at the last try.')) : ''}${how && last.state === 'updated' ? ' ' + esc(t(how, { from: last.from, to: last.to })) : ''}</span>
      ${u.can_check === null ? '' : `<button id="team-update-check" class="btn btn-quiet small" type="button"${looking || !u.can_check ? ' disabled' : ''}>${esc(t('Check now'))}</button>`}</p>`}`;
  const go = $('#team-update-go'), hold = $('#team-update-hold'), check = $('#team-update-check');
  if (check) check.onclick = async () => {
    check.disabled = true;
    try { await post('api/team/update/check', {}); TU.look = { was: u.checked_at, until: Date.now() + TU_LOOK_MS }; teamUpdateLoad(true); }
    catch (e) { toast(e.message); check.disabled = false; }
  };
  if (hold) hold.onclick = async () => {
    hold.disabled = true;
    try { await post('api/team/update/hold', {}); toast(t('Stopped. It will not be installed by itself.')); TU.info.holding = true; TU.info.planned_at = 0; teamUpdateRender(); }
    catch (e) { toast(e.message); hold.disabled = false; }
  };
  if (go) go.onclick = async () => {
    go.disabled = true;
    try { await post('api/team/update', {}); TU.until = Date.now() + 120000; teamUpdateLoad(true); }
    catch (e) { toast(e.message); go.disabled = false; }
  };
}
/** Asked only once a team is known to be connected: otherwise its answer is an error, said on its own page. */
function teamUpdateLook() { if (AB.team) { if (AB.team.configured) teamUpdateLoad(); } else abTeam(); }
/** Settings → System → Updates: the agent team's version is looked for there too. Nothing when no team is connected. */
function teamUpdateSettings() {
  const box = $('#update'), u = TU.info; if (!box || box.hidden || !u?.supported) return;
  let p = $('#update-team'); if (!p) { p = document.createElement('p'); p.id = 'update-team'; p.className = 'row between'; box.append(p); }
  const next = teamUpdateNews();
  p.innerHTML = `<span>${esc(t('My agent team'))} · ${esc(t('Version {v}', { v: u.version }))}${next ? ` · ${esc(t('Version {v} is ready', { v: next }))}` : ''}</span><a class="btn small" href="#agents/team">${esc(t(next ? 'Update' : 'Open'))}</a>`;
}
