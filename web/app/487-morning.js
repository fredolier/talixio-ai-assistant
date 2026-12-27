// The morning in Projects: what the agents did alone since the evening before, and what waits elsewhere.

// ---- the morning point (1.302.0, docs/design/projects.md) ----
// The server gives it until noon (src/Automation/MorningPoint.php). It is drawn in « where everything stands », under the
// questions: numbers first, then, unfolded, each answer the assistant gave in the person's place, with the way to correct it.
const MP = { data: null, at: 0, open: false };
const MP_EVERY = 60000;
/** Read again every minute at most, and only by the page of everything: a project's conversation has its own missions. */
function morningLoad(then) {
  if (PJ.room || Date.now() - MP.at < MP_EVERY) return;
  MP.at = Date.now();
  api('api/projects/morning').then(d => { MP.data = d.morning; then(); }).catch(() => {}); // the page stands without it
}
const morningOf = () => (PJ.room ? null : MP.data);
/** What waits in To handle and has no button here. */
const morningElsewhere = () => [IX.teamN ? pN('1 request from my agent team', '{n} requests from my agent team', IX.teamN) : '', IX.mailN ? pN('1 mail to deal with', '{n} mails to deal with', IX.mailN) : ''].filter(Boolean);
function morningDraw(box) {
  const d = morningOf(); if (!d) return;
  const figures = [[d.done.length, 'mission finished', 'missions finished'], [d.answered.length, 'question settled for you', 'questions settled for you'], [d.merged.length, 'merge made', 'merges made']].filter(x => x[0]);
  const rest = morningElsewhere();
  if (!figures.length && !rest.length) return;
  const sec = document.createElement('section'); sec.className = 'pj-night'; sec.setAttribute('aria-labelledby', 'pj-night-h');
  const line = (at, main, sub, act = '') => `<li><span class="pj-night-at no-i18n">${esc(homeClock(at))}</span><div>${main}${sub}</div>${act}</li>`;
  const rows = [
    ...d.answered.map((a, i) => line(a.ts, `<b class="no-i18n">${esc(a.name)}</b>`, `<p class="no-i18n">${esc(a.question)}</p><p class="pj-night-said"><span class="sr-only">${esc(t('Answered:'))}</span>${icon('arrow-right')}<span class="no-i18n">${esc(a.answer)}</span></p>`, `<button type="button" class="btn small" data-i="${i}">${esc(t('Correct'))}</button>`)),
    ...d.merged.map(m => line(m.ts, `<b class="no-i18n">${esc(m.session)}</b>`, `<p>${esc(t('Merged into {branch}', { branch: m.branch || '?' }))}</p>`, m.url ? `<a class="btn small" href="${esc(m.url)}" target="_blank" rel="noopener noreferrer">${esc(t('See the request'))}</a>` : ''))];
  sec.innerHTML = `<h4 id="pj-night-h">${esc(t(figures.length ? 'Since yesterday evening, without you' : 'Elsewhere'))}</h4>
    ${figures.length ? `<ul class="pj-night-n">${figures.map(([n, one, many]) => `<li><b class="no-i18n">${n}</b> <span>${esc(t(n === 1 ? one : many))}</span></li>`).join('')}</ul>` : ''}
    ${rows.length ? `<details${MP.open ? ' open' : ''}><summary>${esc(t('See what was decided'))}</summary><ul class="pj-night-list">${rows.join('')}</ul></details>` : ''}
    ${rest.length ? `<p class="pj-night-also"><a href="#inbox">${esc(t('Also: {list}.', { list: rest.join(', ') }))}</a></p>` : ''}`;
  const det = sec.querySelector('details'); if (det) det.ontoggle = () => { MP.open = det.open; };
  sec.querySelectorAll('[data-i]').forEach(b => b.onclick = () => inboxOpenAgent(d.answered[+b.dataset.i].session));
  const lines = box.querySelector('.pj-lines'); if (lines) lines.before(sec); else box.append(sec);
}
// ---- end of the morning point ----
