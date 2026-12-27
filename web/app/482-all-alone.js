// Every open agent told at once to go on alone, from Projects.

// ---- all the agents go on alone (1.315.0, docs/design/projects.md) ----
// Shown from two agents up: a single one has « Let it go on alone… » on its card. The server decides who gets it (src/Automation/AllAlone.php).
const AL = { open: false, stop: '' };
const AL_FROM = 2;
/** The names of those that can hear it, or null when there are not enough. */
function aloneOf() {
  const list = pjMine().filter(m => m.kind === 'session' && m.can.correct && m.asks !== 'permission');
  return list.length < AL_FROM ? null : [...new Set(list.map(m => m.project || m.title))];
}
function aloneDraw(box) {
  const names = aloneOf(); if (!names) return;
  const det = document.createElement('details'); det.className = 'pj-alone'; det.open = AL.open;
  det.innerHTML = `<summary class="btn">${icon('play')}${esc(t('Let them all go on alone'))}</summary>
    <form class="pj-form"><label>${esc(t('Up to where?'))}<input type="text" maxlength="200" class="no-i18n" placeholder="${esc(t('the end of their plan'))}"></label>
      <p>${esc(t('It goes to {list}. They keep their questions for the end, and what cannot be undone stays yours.', { list: names.join(', ') }))}</p>
      <div class="pj-ask-acts"><button type="submit" class="btn btn-primary">${esc(t('Send'))}</button></div></form>`;
  const stop = det.querySelector('input'); stop.value = AL.stop;
  stop.oninput = () => { AL.stop = stop.value; };
  det.ontoggle = () => { AL.open = det.open; };
  det.querySelector('form').onsubmit = e => { e.preventDefault(); aloneSend(e.submitter); };
  box.append(det);
}
async function aloneSend(b) {
  if (b) b.disabled = true;
  try {
    const r = await post('api/projects/alone', { stop: AL.stop, project: PJ.room });
    toast(r.say); AL.open = false; AL.stop = ''; delete PJ.sig['pj-brief'];
    await pjLoad();
  } catch (e) { toast(e.message); } finally { if (b) b.disabled = false; }
}
// ---- end of all the agents go on alone ----
