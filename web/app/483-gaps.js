// What the assistant was asked and cannot do yet, in Projects: each want has its improvement prepared, or is taken off.

// ---- what I cannot do yet (1.305.0, docs/design/gaps.md) ----
// The server keeps the list (src/Automation/Gaps.php). It is folded under where everything stands, never in a project's conversation.
const GP = { data: null, at: 0, open: null }; // open: null until the person folds or unfolds it
const GP_EVERY = 60000;
const GP_WORDS = { noted: 'Noted', preparing: 'Being prepared', ready: 'Ready to look at', failed: 'Stopped short' };
function gapsLoad(then) {
  if (PJ.room || Date.now() - GP.at < GP_EVERY) return;
  GP.at = Date.now();
  api('api/projects/gaps').then(d => { GP.data = d; then(); }).catch(() => {}); // the page stands without it
}
const gapsOf = () => (PJ.room || !GP.data?.gaps.length ? null : GP.data);
/** One want: what was asked, what was missing, and each repository where a session works on it. */
function gapsRow(g, ready) {
  const works = g.works.map(w => `<li>${w.mission ? `<a class="no-i18n" href="#projects/m/${encodeURIComponent(w.mission)}">${esc(w.repository || '?')}</a>` : `<span class="no-i18n">${esc(w.repository)}</span>`} · ${esc(t(GP_WORDS[w.state]))}</li>`).join('');
  const act = !ready || g.state === 'preparing' ? '' : g.works.some(w => w.state === 'failed') ? 'Try again' : g.state === 'noted' ? 'Prepare it' : '';
  return `<li><div><b class="no-i18n">${esc(g.asked)}</b><p class="no-i18n">${esc(g.missing)}</p>
      <p>${esc(t(GP_WORDS[g.state]))}${g.times > 1 ? ` · ${esc(t('asked for {n} times', { n: g.times }))}` : ''}</p>${works ? `<ul class="pj-gap-works">${works}</ul>` : ''}${g.why ? `<p class="no-i18n">${esc(g.why)}</p>` : ''}</div>
    <div class="pj-gap-acts">${act ? `<button type="button" class="btn small" data-act="prepare" data-id="${g.id}">${esc(t(act))}</button>` : ''}
      <button type="button" class="btn btn-quiet small" data-act="drop" data-id="${g.id}">${esc(t('Take it off'))}</button></div></li>`;
}
function gapsDraw(box) {
  const d = gapsOf(); if (!d) return;
  const chosen = d.repositories.length > 0, ask = d.team && !chosen; // nothing can be prepared before the choice: it is asked here, unfolded
  const how = d.auto ? 'Your agent team prepares them by itself, one at a time. You review each one before it is installed.' : 'One touch opens a session of your agent team, which prepares it as a draft for you to review.';
  const sec = document.createElement('section'); sec.className = 'pj-night pj-gaps';
  sec.innerHTML = `<details${GP.open ?? ask ? ' open' : ''}><summary>${esc(t('What I cannot do yet'))} (<span class="no-i18n">${d.gaps.length}</span>)</summary>
    ${chosen ? `<p class="pj-night-also">${esc(t(how))} ${esc(t('In:'))} <span class="no-i18n">${esc(d.repositories.join(', '))}</span> <button type="button" class="btn btn-quiet small" data-where>${esc(t('Change'))}</button></p>` : ''}
    <div class="pj-gap-where"${ask ? '' : ' hidden'}></div>
    <ul class="pj-night-list">${d.gaps.map(g => gapsRow(g, chosen)).join('')}</ul></details>`;
  const det = sec.querySelector('details'), where = sec.querySelector('.pj-gap-where');
  det.ontoggle = () => { GP.open = det.open; };
  sec.querySelectorAll('[data-act]').forEach(b => b.onclick = () => gapsAct(b));
  const change = sec.querySelector('[data-where]'); if (change) change.onclick = () => { where.hidden = false; gapsWhere(where); };
  box.append(sec);
  if (ask) gapsWhere(where);
}
/** The repositories of the agent team, to tick: where the improvements are prepared. */
async function gapsWhere(el) {
  el.innerHTML = '<span class="skeleton line"></span>';
  try {
    const { choices } = await api('api/projects/gaps/repositories');
    if (!choices.length) { el.innerHTML = `<p>${esc(t('Your agent team has no repository where a session can stay open.'))} <a href="#agents">${esc(t('Open one in Agents'))}</a></p>`; return; }
    el.innerHTML = `<fieldset><legend>${esc(t('Where should your agent team prepare them? The assistant\'s own repository, and those it relies on.'))}</legend>
      ${choices.map(c => `<label><input type="checkbox" value="${esc(c.name)}"${c.chosen ? ' checked' : ''}> <span class="no-i18n">${esc(c.name)}</span></label>`).join('')}</fieldset>
      <button type="button" class="btn small">${esc(t('Prepare them there'))}</button>`;
    const b = el.querySelector('button');
    b.onclick = async () => {
      b.disabled = true;
      try { toast((await post('api/projects/gaps/repositories', { names: [...el.querySelectorAll('input:checked')].map(x => x.value) })).say); GP.at = 0; gapsLoad(pjBriefDraw); }
      catch (e) { toast(e.message); } finally { b.disabled = false; }
    };
  } catch (e) { el.innerHTML = `<p>${esc(e.message)}</p>`; }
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
