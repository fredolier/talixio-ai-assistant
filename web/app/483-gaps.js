// What the assistant was asked and cannot do yet, in Projects: each want has its improvement prepared, or is taken off.

// ---- what I cannot do yet (1.305.0, docs/design/gaps.md) ----
// The server keeps the list (src/Automation/Gaps.php). It is folded under where everything stands, never in a project's conversation.
const GP = { data: null, at: 0, open: false };
const GP_EVERY = 60000;
const GP_WORDS = { noted: 'Noted', preparing: 'Being prepared', ready: 'Ready to look at' };
function gapsLoad(then) {
  if (PJ.room || Date.now() - GP.at < GP_EVERY) return;
  GP.at = Date.now();
  api('api/projects/gaps').then(d => { GP.data = d; then(); }).catch(() => {}); // the page stands without it
}
const gapsOf = () => (PJ.room || !GP.data?.gaps.length ? null : GP.data);
function gapsDraw(box) {
  const d = gapsOf(); if (!d) return;
  const row = g => `<li><div><b class="no-i18n">${esc(g.asked)}</b><p class="no-i18n">${esc(g.missing)}</p>
      <p>${esc(t(GP_WORDS[g.state]))}${g.times > 1 ? ` · ${esc(t('asked for {n} times', { n: g.times }))}` : ''}</p>${g.why ? `<p class="no-i18n">${esc(g.why)}</p>` : ''}</div>
    <div class="pj-gap-acts">${g.mission ? `<a class="btn small" href="#projects/m/${encodeURIComponent(g.mission)}">${esc(t('See the work'))}</a>` : ''}${g.state === 'noted' && d.repository ? `<button type="button" class="btn small" data-act="prepare" data-id="${g.id}">${esc(t('Prepare it'))}</button>` : ''}
      <button type="button" class="btn btn-quiet small" data-act="drop" data-id="${g.id}">${esc(t('Take it off'))}</button></div></li>`;
  const how = d.repository ? (d.auto ? 'Your agent team prepares them by itself, one at a time. You review each one before it is installed.' : 'One touch opens a session of your agent team, which prepares it as a draft for you to review.') : '';
  const sec = document.createElement('section'); sec.className = 'pj-night pj-gaps';
  sec.innerHTML = `<details${GP.open ? ' open' : ''}><summary>${esc(t('What I cannot do yet'))} (<span class="no-i18n">${d.gaps.length}</span>)</summary>
    <p class="pj-night-also">${how ? esc(t(how)) : `<a href="#settings/accounts">${esc(t('Choose in My agent team the repository where they are prepared.'))}</a>`}</p>
    <ul class="pj-night-list">${d.gaps.map(row).join('')}</ul></details>`;
  const det = sec.querySelector('details'); det.ontoggle = () => { GP.open = det.open; };
  sec.querySelectorAll('[data-act]').forEach(b => b.onclick = () => gapsAct(b));
  box.append(sec);
}
/** Preparing opens a session: it can take a minute, the button says so. */
async function gapsAct(b) {
  const all = b.closest('ul').querySelectorAll('button'), word = b.textContent;
  all.forEach(x => { x.disabled = true; }); if (b.dataset.act === 'prepare') b.textContent = t('Opening…');
  try { toast((await post(`api/projects/gaps/${b.dataset.id}/${b.dataset.act}`)).say); GP.at = 0; gapsLoad(pjBriefDraw); if (b.dataset.act === 'prepare') await pjLoad(); }
  catch (e) { toast(e.message); }
  finally { all.forEach(x => { x.disabled = false; }); b.textContent = word; }
}
// ---- end of what I cannot do yet ----
