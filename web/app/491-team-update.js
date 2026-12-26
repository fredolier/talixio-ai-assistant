// The agent team's own version: is there a newer one, install it, how the last update went (To handle → My agent team).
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
  if (!$('#team-update')) return;
  if (Date.now() < TU.until || tuLooking(TU.info)) TU.timer = setTimeout(() => teamUpdateLoad(true), 5000);
  else if (TU.look || TU.info?.can_check === false) { TU.look = null; teamUpdateRender(); TU.timer = setTimeout(() => teamUpdateLoad(true), 60000); }
}
function teamUpdateRender() {
  const box = $('#team-update'), u = TU.info; if (!box || !u) return;
  const line = (text, cls = 'muted small') => `<p class="${cls}">${esc(text)}</p>`;
  if (u.error) { box.innerHTML = `<p class="inbox-intro no-i18n" role="status">${esc(u.error)}</p>`; return; }
  if (!u.supported) { box.innerHTML = line(t('The team is updated by hand on its machine (sudo fleet-update). From its version 0.66.0 it can be done from here.')); return; }
  if (u.mode === 'off') {
    box.innerHTML = line(t('Version {v}. To update it from here, someone allows it once on its machine: sudo fleet-auto button (you press) or sudo fleet-auto auto (by itself when nothing runs).', { v: u.version }));
    return;
  }
  const looking = tuLooking(u), time = s => new Date(s * 1000).toLocaleString(LOCALE, { dateStyle: 'medium', timeStyle: 'short' });
  const last = u.last, how = last && TU_LAST[last.state], busy = tuBusy(u);
  box.innerHTML = `${busy ? `<p role="status">${esc(t('Update under way. The team stops answering for a few minutes, then comes back.'))}</p>`
    : u.available ? `<p>${esc(t('Version {v} is out; the team is on {now}.', { v: u.available, now: u.version }))}</p>` : line(t('Version {v}, the latest one.', { v: u.version }))}
    ${!busy && how ? `${line(t(how, { from: last.from, to: last.to }))}${last.detail ? `<div class="team-text no-i18n muted">${esc(last.detail)}</div>` : ''}` : ''}
    ${busy ? '' : `<div class="team-line"><span class="muted small" role="status">${esc(looking ? t('Looking for a new version…') : u.checked_at ? t('Last look for a new version: {time}.', { time: time(u.checked_at) }) : t('No look for a new version yet.'))}</span>
      ${u.can_check === null ? '' : `<button id="team-update-check" class="btn small" type="button"${looking || !u.can_check ? ' disabled' : ''}>${icon('refresh-cw')}${esc(t('Check now'))}</button>`}</div>`}
    ${u.check_error && !looking ? line(t('The latest version could not be looked up at the last try.')) : ''}
    ${!busy && u.planned_at ? `<p><strong>${esc(u.planned && u.planned !== u.available ? t('Version {v} will be installed by itself from {time}, once nothing runs.', { v: u.planned, time: time(u.planned_at) }) : t('It will be installed by itself from {time}, once nothing runs.', { time: time(u.planned_at) }))}</strong> ${esc(t('If you did not publish this version, stop it.'))}</p>`
      : u.mode === 'auto' ? line(t('It also updates by itself, the night after announcing the version here.')) : ''}
    ${!busy && u.available ? `<div class="team-acts"><button id="team-update-go" class="btn small btn-primary" type="button">${esc(t('Update the team'))}</button>
      ${u.planned_at && !u.holding ? `<button id="team-update-hold" class="btn small" type="button">${esc(t('Do not install it'))}</button>` : ''}</div>` : ''}`;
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
