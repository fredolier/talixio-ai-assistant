// Automations: what the assistant does without being asked again, in one list, and one of them in full.

// ---- Automations (1.280.0, docs/design/automations.md) ----
// Whatever runs them (a schedule, a watcher, the regular check), one list (src/Automation/Automations.php). The address says
// what is open: #tasks, #tasks/<id>, #tasks/new; so the phone's back button closes it. On a wide window the first one is
// shown beside the list; on a narrow one, the list, one of them or the form each take the page. The form is 488.
const AM = { list: [], models: [], base: '', filter: 'all', sel: '', one: null, seq: 0, sig: '', secret: null };
const AM_ICON = { page: 'zap', cert: 'zap', webhook: 'zap', date: 'zap', checks: 'refresh-cw' };
const AM_NAME = { briefing: 'Morning briefing', weekly: 'Weekly review', checks: 'Regular check' };
const AM_EVENT = { page: 'As soon as the page stops answering', webhook: 'When another program calls' };
const amNarrow = matchMedia('(max-width:1023px)');
const amGo = id => { location.hash = id ? '#tasks/' + id : '#tasks'; };
const amIcon = a => AM_ICON[a.type] || (['minutes', 'hours'].includes(a.rhythm?.every) ? 'refresh-cw' : 'clock');
const amName = a => AM_NAME[a.type] && !a.renamed ? t(AM_NAME[a.type]) : a.title;

// ---- the words ----
const amWeekday = d => new Date(2024, 0, 7 + d % 7).toLocaleDateString(LOCALE, { weekday: 'long' });
/** « 1-5 », « 2,4 » → « on weekdays », « Tuesday, Thursday ». */
function amDays(days) {
  if (days === '1-5') return t('on weekdays');
  const m = /^(\d)-(\d)$/.exec(days);
  return m ? t('from {a} to {b}', { a: amWeekday(+m[1]), b: amWeekday(+m[2]) }) : days.split(',').map(d => amWeekday(+d)).join(', ');
}
function amWhen(a) {
  const r = a.rhythm;
  if (a.type === 'checks') return t('Every {n} minutes', { n: a.each });
  if (a.type === 'cert') return t('{n} days before it expires', { n: a.days_left });
  if (AM_EVENT[a.type]) return t(AM_EVENT[a.type]);
  const at = r.time;
  return r.every === 'day' ? t('Every day at {at}', { at }) : r.every === 'week' ? (r.days === '1-5' ? t('On weekdays at {at}', { at }) : r.days.length === 1 ? t('Every {day} at {at}', { day: amWeekday(+r.days), at }) : t('Every week, {days}, at {at}', { days: amDays(r.days), at }))
    : r.every === 'month' ? t('On day {d} of the month at {at}', { d: r.dom, at }) : r.every === 'first' ? t('On the first {day} of the month at {at}', { day: amWeekday(+r.days), at })
    : r.every === 'minutes' ? t('Every {n} minutes', { n: r.n }) : r.every === 'hours' ? (r.n === 1 ? t('Every hour') : t('Every {n} hours', { n: r.n }))
    : r.every === 'cron' ? t('On the schedule {cron}', { cron: r.cron }) : r.date ? t('Once, {date} at {at}', { date: new Date(r.date + 'T12:00').toLocaleDateString(LOCALE, { weekday: 'long', day: 'numeric', month: 'long' }), at }) : t('Once');
}
/** A moment to come or gone: « today, 07:30 », « Monday, 09:00 », « 14 March, 09:00 ». */
function amAt(ts) {
  const d = new Date(ts * 1000), day = x => new Date(x.getFullYear(), x.getMonth(), x.getDate()), n = Math.round((day(d) - day(new Date())) / 864e5);
  const word = Math.abs(n) <= 1 ? new Intl.RelativeTimeFormat(LOCALE, { numeric: 'auto' }).format(n, 'day') : d.toLocaleDateString(LOCALE, Math.abs(n) < 7 ? { weekday: 'long' } : { day: 'numeric', month: 'long' });
  return `${word}, ${d.toLocaleTimeString(LOCALE, { hour: '2-digit', minute: '2-digit' })}`;
}
function amNext(a) {
  if (a.state !== 'on') return t(a.state === 'off' ? 'paused' : 'finished');
  if (['page', 'cert', 'webhook'].includes(a.type)) return t('continuously');
  if (!a.next) return '';
  const min = Math.round((a.next - Date.now() / 1000) / 60);
  return min < 1 ? t('in a moment') : min < 60 ? t('in {n} min', { n: min }) : amAt(a.next);
}
const amRun = r => r.outcome === 'quiet' ? (r.text && r.text !== 'Nothing needs attention.' ? r.text : t('nothing to report')) : r.outcome === 'error' ? t('did not work') + (r.text ? ` : ${r.text}` : '') : r.outcome === 'skipped' ? t('skipped') : r.outcome === 'job' ? t('mission started') : r.text || t('done');
/** What a watcher sees now, or what the last time gave. */
function amLast(a) {
  if (a.type === 'page') return a.status ? `${t(a.status === 'up' ? 'Answers' : 'Does not answer')}, ${pilotAgo(a.checked)}` : t('Not looked at yet');
  if (a.type === 'cert') return a.status === '' ? t('Not looked at yet') : t('{n} day(s) left', { n: a.status });
  if (a.type === 'webhook') return a.fired ? `${pilotAgo(a.last.at)}, ${t('{n} event(s)', { n: a.fired })}` : t('Waiting for its first event');
  return a.last ? `${pilotAgo(a.last.at)}, ${amRun(a.last)}` : t('Not yet');
}

// ---- the list ----
async function loadTasks() {
  const part = decodeURIComponent(location.hash.split('/')[1] || '');
  AM.sel = part;
  if (part !== 'new') AF.draft = null;
  if (!AM.list.length) $('#am-list').innerHTML = '<span class="skeleton line"></span><span class="skeleton line"></span><span class="skeleton line"></span>';
  try {
    const d = await api('api/automations');
    AM.list = d.items; AM.models = d.models; AM.base = d.base || ''; $('#am-error').hidden = true;
  } catch (e) { const b = $('#am-error'); b.hidden = false; b.textContent = e.message; return; }
  amDraw();
  if (part === 'new') return afOpen(null);
  const id = part || (amNarrow.matches ? '' : AM.list[0]?.id || '');
  if (!id) return amClose();
  await amOpen(id, !!part);
}
function amDraw() {
  const on = AM.list.filter(a => a.state === 'on').length, F = AM.filter, open = AM.sel || (amNarrow.matches ? '' : AM.one?.id);
  $('#am-sum').textContent = AM.list.length ? pN('1 active.', '{n} active.', on) : '';
  document.querySelectorAll('#am-filters button').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.f === F)));
  $('#am-filters').hidden = !AM.list.length;
  const rows = AM.list.filter(a => F === 'all' || a.state === F);
  $('#am-list').innerHTML = rows.length ? `<div class="am-head" aria-hidden="true"><span></span><span>${esc(t('What'))}</span><span>${esc(t('When'))}</span><span>${esc(t('Last time'))}</span><span>${esc(t('Next time'))}</span></div>
    <ul>${rows.map(a => `<li><a href="#tasks/${a.id}" class="am-row ${a.state}${a.id === open ? ' on' : ''}" data-id="${a.id}"${a.id === open ? ' aria-current="true"' : ''}>${icon(amIcon(a))}<b class="no-i18n">${esc(amName(a))}</b>
      <span class="no-i18n">${esc(amWhen(a))}</span><span class="am-last no-i18n${a.status === 'down' || a.last?.outcome === 'error' ? ' bad' : ''}">${esc(amLast(a))}</span><span class="am-next no-i18n">${esc(amNext(a))}</span></a></li>`).join('')}</ul>`
    : AM.list.length ? `<p class="am-none">${esc(t(F === 'on' ? 'None is active.' : 'None is paused.'))}</p>`
    : `<div class="placeholder am-empty"><h3>${esc(t('Nothing runs by itself yet'))}</h3><p>${esc(t('Say what you want and when, in one sentence. For example:'))}</p><div class="am-ideas">${afIdeas()}</div></div>`;
  afIdeasPress($('#am-list'));
}
/** Drawn again when one of them changed, the choice kept. */
async function amRefresh(id) { AM.sig = ''; if (id && (location.hash.split('/')[1] || '') !== id) amGo(id); else await loadTasks(); }

// ---- one of them ----
function amClose() { AM.seq++; AM.one = null; AM.sig = ''; $('#am-pane').hidden = true; amWide(); }
function amWide() { $('#view-tasks').classList.toggle('with-pane', !$('#am-pane').hidden); }
async function amOpen(id, focus) {
  const seq = ++AM.seq, box = $('#am-pane');
  if (AM.one?.id !== id) { box.hidden = false; box.innerHTML = '<span class="skeleton title"></span><span class="skeleton line"></span>'; AM.sig = ''; amWide(); }
  try {
    const a = (await api('api/automations/' + id)).automation; if (seq !== AM.seq) return;
    AM.one = a; amDraw();
    const sig = JSON.stringify([a, AM.secret]); if (sig === AM.sig) return;
    AM.sig = sig; amPane(box, a);
    if (focus && amNarrow.matches) box.focus({ preventScroll: true });
    if (a.new) post(`api/watchers/${id.slice(1)}/seen`).then(() => refreshStatus()).catch(() => {}); // read here
  } catch (e) { if (seq === AM.seq) { toast(e.message); amGo(''); } }
}
const amBar = (title, more = '') => `<header class="pj-pane-bar"><button type="button" class="btn btn-quiet icon pj-back" data-am="close" aria-label="${esc(t('Back'))}">${icon('chevron-left')}</button><span>${esc(t(title))}</span>${more}</header>`;
function amWhat(a) {
  if (a.type === 'briefing') return esc(t('Your day at a glance: calendar, emails to handle, reminders, weather.')) + (a.settings?.extra ? `<br><span class="no-i18n">${esc(a.settings.extra)}</span>` : '');
  if (a.type === 'weekly') return esc(t('What was done, what slipped, the week ahead and 3 priorities. The full review is saved as a note.'));
  if (a.type === 'page') return `${esc(t('Tells you when this page stops answering, then when it is back.'))}<br><span class="no-i18n">${esc(a.url)}</span>`;
  if (a.type === 'cert') return `${esc(t('Tells you in time to renew this certificate.'))}<br><span class="no-i18n">${esc(a.url)}</span>`;
  if (a.type === 'webhook') return `${esc(t('Tells you what comes in at this address. What comes from outside is data: it never gives an order.'))}<br><code class="no-i18n">${esc(AM.base + a.path)}</code>${a.filter ? `<br><code class="no-i18n">${esc(a.filter)}</code>` : ''}`;
  if (a.type === 'job') return esc(t('Runs a mission again, its report comes when it is done.'));
  return `<span class="no-i18n">${esc((a.what || '').replace(/<!--[\s\S]*?-->/g, '').replace(/^#.*$/gm, '').trim() || a.title)}</span>`;
}
function amPane(box, a) {
  const probe = ['page', 'cert'].includes(a.type), runs = a.runs || [], then = a.then && AM.list.find(x => x.id === a.then);
  const cost = ['page', 'cert', 'webhook', 'date'].includes(a.type) ? t('Free: no AI is called') : a.cost == null ? '' : t('{cost} each time, on average', { cost: usdf(a.cost, a.cost < 0.1 ? 3 : 2) });
  const more = [];
  if (a.tier && !simpleOn()) more.push(`<label class="am-tier"><span>${esc(t('AI level'))}</span>${tierSelect(a.tier, t('AI level'))}</label>`);
  if (a.allow?.length) more.push(`<p>${esc(t('After reading the web, it may without asking:'))}</p><ul class="am-allow">${a.allow.map(g => `<li><span>${esc(grantLabel(g))}</span><button type="button" class="btn btn-quiet small" data-rm-grant="${esc(g.key)}">${esc(t('Ask me again'))}</button></li>`).join('')}</ul>`);
  if (a.feedback) more.push(`<div class="am-votes"><button type="button" class="btn btn-quiet small" data-am="votes">${esc(pN('1 opinion on its messages', '{n} opinions on its messages', a.feedback))}</button></div>`);
  if (a.type === 'webhook') more.push(`<button type="button" class="btn small" data-am="secret">${esc(t('New secret'))}</button>${a.refused ? `<p>${esc(t('{n} refused (bad signature)', { n: a.refused }))}</p>` : ''}`);
  more.push(`<button type="button" class="btn small am-del" data-am="delete">${icon('trash-2')}<span>${esc(t('Delete it'))}</span></button>`);
  box.innerHTML = `${amBar('Automation', `<button type="button" class="btn btn-quiet small" data-am="edit">${icon('pencil')}<span>${esc(t('Edit'))}</span></button>`)}<div class="pj-pane-body">
      <h3 class="no-i18n">${esc(amName(a))}</h3><p class="am-state no-i18n ${a.state}">${esc(t({ on: 'Turned on', off: 'Paused', done: 'Is over' }[a.state]))}</p>
      ${AM.secret?.id === a.id ? amSecret() : ''}
      ${pjSect('When', `<p class="no-i18n">${esc(amWhen(a))}</p>${a.state === 'on' && a.next && !probe ? `<p class="am-sub">${esc(t('Next time: {when}', { when: amNext(a) }))}</p>` : ''}${a.space_name ? `<p class="am-sub">${esc(t('Answers in {space}', { space: a.space_name }))}</p>` : ''}`)}
      ${pjSect('What', `<p class="am-what">${amWhat(a)}</p>${a.quiet ? `<p class="am-sub">${esc(t('Tells you only when there is something new.'))}</p>` : ''}${a.notify === false ? `<p class="am-sub">${esc(t('Without a notice.'))}</p>` : ''}${then ? `<p class="am-sub">${esc(t('Then runs:'))} <a class="no-i18n" href="#tasks/${then.id}">${esc(amName(then))}</a></p>` : ''}`)}
      ${probe ? pjSect('Now', `<p class="no-i18n">${esc(amLast(a))}</p>`) : ''}
      ${pjSect('Last times', runs.length ? `<ul class="am-runs">${runs.map(r => `<li class="${r.outcome}${r.new ? ' new' : ''}"><span>${esc(amAt(r.at))}</span>${r.job ? `<a href="#projects/m/job-${r.job}">${esc(amRun(r))}</a>` : `<span class="no-i18n">${esc(amRun(r))}</span>`}</li>`).join('')}</ul>` : `<p class="am-sub">${esc(t(probe ? 'Nothing happened yet.' : 'Not yet'))}</p>`)}
      ${pjSect('Cost', cost && `<p>${esc(cost)}</p>`)}
      <details class="pj-more"><summary>${esc(t('More settings'))}</summary><div class="am-more">${more.join('')}</div></details>
    </div><footer class="pj-acts">
      ${['webhook', 'date'].includes(a.type) ? '' : `<button type="button" class="btn" data-am="run">${esc(t(probe ? 'Look now' : 'Start it now'))}</button>`}
      ${a.state === 'done' ? '' : `<button type="button" class="btn" data-am="toggle">${esc(t(a.state === 'on' ? 'Pause it' : 'Resume'))}</button>`}</footer>`;
  box.scrollTop = 0;
  box.querySelectorAll('[data-am]').forEach(b => b.onclick = () => amPress(a, b.dataset.am, b));
  box.querySelectorAll('[data-copy]').forEach(b => b.onclick = () => copyText(b.dataset.copy));
  box.querySelectorAll('[data-rm-grant]').forEach(b => b.onclick = () => amTry(b, async () => { await post(`api/tasks/${a.id.slice(1)}/allow`, { remove: b.dataset.rmGrant }); toast(t('It will ask again.')); await amRefresh(a.id); }));
  const tier = box.querySelector('.am-tier select');
  if (tier) tier.onchange = () => amTry(tier, async () => { await post(`api/tasks/${a.id.slice(1)}/tier`, { tier: tier.value }); toast(t('Saved.')); });
}
async function amTry(b, f) { b.disabled = true; try { await f(); } catch (e) { toast(e.message); } b.disabled = false; }
function amPress(a, act, b) {
  if (act === 'close') return amGo('');
  if (act === 'edit') return afOpen(a);
  if (act === 'votes') return amVotes(a, b.parentElement);
  if (act === 'hide') { AM.secret = null; return amRefresh(a.id); }
  if (act === 'secret') { if (!confirm(t('Make a new secret? The old one stops working at once.'))) return; return amTry(b, async () => { AM.secret = { id: a.id, value: (await post(`api/watchers/${a.id.slice(1)}/secret`)).secret, path: a.path }; await amRefresh(a.id); }); }
  if (act === 'delete' && !confirm(t('Delete the automation « {name} »?', { name: amName(a) }))) return;
  const label = b.textContent;
  if (act === 'run') b.textContent = t('Running…');
  amTry(b, async () => {
    try {
      const r = await post(`api/automations/${a.id}/${act}`);
      if (act === 'run') { toast(a.runs && ['page', 'cert'].includes(a.type) ? amLast(r.automation) : t('Done.')); if (r.automation.space === state.space) poll(); }
      if (act === 'delete') { toast(t('Automation deleted.')); AM.one = null; return location.hash === '#tasks' ? loadTasks() : amGo(''); }
      await amRefresh(a.id);
    } finally { b.textContent = label; }
  });
}
/** The address and the secret of a webhook, for the program that calls: shown this once. */
function amSecret() {
  const url = AM.base + AM.secret.path, line = (label, v) => `<div class="am-kv"><span>${esc(t(label))}</span><code class="no-i18n">${esc(v)}</code><button class="btn small" type="button" data-copy="${esc(v)}">${esc(t('Copy'))}</button></div>`;
  return `<section class="am-secret"><b>${esc(t('Give this to the service that sends the webhook'))}</b><p>${esc(t('The secret is shown this once. GitHub: Payload URL and Secret (content type JSON). GitLab: URL and Secret token. Anything else: the header « Authorization: Bearer <secret> ».'))}</p>
    ${line('Address', url)}${line('Secret', AM.secret.value)}<button class="btn small" type="button" data-am="hide">${esc(t('Done'))}</button></section>`;
}
/** What the person rated on its messages, with a way to remove an opinion. */
async function amVotes(a, box) {
  try {
    const { feedback } = await api(`api/tasks/${a.id.slice(1)}/feedback`);
    box.innerHTML = `<ul>${feedback.map(f => `<li><span class="muted">${esc(t(f.vote > 0 ? 'Useful' : 'Not useful'))}</span> <span class="no-i18n">${esc(f.item)}${f.note ? ` (${esc(f.note)})` : ''}</span><button class="btn small btn-quiet" type="button" data-id="${f.id}">${esc(t('Remove'))}</button></li>`).join('')}</ul>`;
    box.querySelectorAll('[data-id]').forEach(b => b.onclick = () => amTry(b, async () => { await post(`api/feedback/${b.dataset.id}/delete`); b.closest('li').remove(); }));
  } catch (e) { toast(e.message); }
}
function automationsNext() {
  const v = $('#view-tasks');
  v.innerHTML = `<div class="am-main"><header class="am-bar"><div><h2 id="am-title">${esc(t('Automations'))}</h2><p><span id="am-sum" class="no-i18n"></span> <span class="am-about">${esc(t('What your assistant does without being asked again.'))}</span></p></div><button type="button" id="am-new" class="btn btn-primary">${icon('plus')}<span class="am-long">${esc(t('New automation'))}</span><span class="am-short">${esc(t('Add'))}</span></button></header>
      <div id="am-filters" class="pj-chips" role="group" aria-label="${esc(t('What the list shows'))}">${[['all', 'Every one'], ['on', 'Active ones'], ['off', 'Paused ones']].map(([f, l]) => `<button type="button" data-f="${f}" aria-pressed="false">${esc(t(l))}</button>`).join('')}</div>
      <p id="am-error" class="error" role="status" hidden></p><div id="am-list" class="am-list"></div></div>
    <aside id="am-pane" class="pj-pane am-pane" aria-label="${esc(t('Automation'))}" tabindex="-1" hidden></aside>`;
  $('#am-new').onclick = () => { AF.draft = null; if (location.hash === '#tasks/new') loadTasks(); else amGo('new'); };
  $('#am-filters').onclick = e => { const b = e.target.closest('button'); if (b) { AM.filter = b.dataset.f; amDraw(); } };
  v.addEventListener('keydown', e => { if (e.key === 'Escape' && !e.defaultPrevented && !e.target.closest('textarea, input, select') && AM.sel) amGo(''); });
  amNarrow.addEventListener('change', () => { if (!v.hidden && AM.sel !== 'new') loadTasks(); });
}
automationsNext();
