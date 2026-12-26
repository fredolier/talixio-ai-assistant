// Automations: the form. One sentence, what was understood in fields the person corrects, then it is on.

// ---- the form (1.280.0) ----
// AF.draft holds the fields Automations::save() takes. The server reads the sentence (src/Automation/Sentence.php, no model);
// a field the person changed is not changed back by what they write after. The same fields edit one that exists: what it is
// (AF.id's type) then stays.
const AF = { draft: null, id: '', touched: new Set(), t: 0, seq: 0, busy: false };
const AF_NEW = { type: 'task', title: '', what: '', every: '', days: '1', dom: 1, time: '09:00', date: '', n: 30, cron: '', quiet: false, space: 0, url: '', each: 15, days_left: 14, filter: '', notify: true, then: '', extra: '', folder: '', topics: '', sources: '', audience: '', format: '' };
const AF_TIMES = { day: 'Every day', week: 'Every week', month: 'Every month', first: 'The first of the month, on a day', once: 'Once', minutes: 'Every so many minutes', hours: 'Every so many hours', cron: 'On its present schedule' };
const AF_EVENTS = { page: 'When a page stops answering', cert: 'Before a certificate expires', webhook: 'When another program calls' };
/** The ready-made ones: their fields, and the times each one can take. */
const AF_MODELS = {
  briefing: { icon: 'sun', times: ['day', 'week'], fields: { every: 'week', days: '1-5', time: '07:30' }, text: 'Your day at a glance: calendar, emails to handle, reminders, weather.' },
  weekly: { icon: 'calendar', times: ['week'], fields: { every: 'week', days: '0', time: '18:00' }, text: 'What was done, what slipped, the week ahead and 3 priorities. The full review is saved as a note.' },
  watch: { icon: 'globe', times: ['week', 'day', 'first'], fields: { every: 'week', days: '1', time: '08:00' }, text: 'Follows subjects for you and writes a draft in your files.' },
  checks: { icon: 'list-checks', times: [], fields: { each: 30 }, text: 'Reads a list of things to look at, and writes only when something needs you.' },
};
const AF_IDEAS = ['Every Monday at 9:00, list my emails without an answer', 'Tell me if my site goes down', 'Remind me tomorrow at 9:00 to call the bank'];
const afIdeas = () => AF_IDEAS.map(x => `<button type="button" class="btn small am-idea">${esc(t(x))}</button>`).join('');
function afIdeasPress(box) { box.querySelectorAll('.am-idea').forEach(b => b.onclick = () => { AF.draft = { ...AF_NEW, say: b.textContent }; if (location.hash === '#tasks/new') afOpen(null); else amGo('new'); }); }

/** Opens the form: empty, or filled with one that exists. */
function afOpen(a) {
  const box = $('#am-pane'); AM.seq++; AM.sig = ''; AF.id = a?.id || ''; AF.touched = new Set();
  if (a) { AF.draft = { ...AF_NEW, ...a, ...a.rhythm, ...(a.settings || {}), title: a.title }; if (['briefing', 'weekly'].includes(a.type) && !a.settings) AF.draft.type = 'task'; if (a.type === 'checks') AF.draft.what = amWhatRaw(a); }
  else { AF.draft ??= { ...AF_NEW }; AM.one = null; amDraw(); }
  box.hidden = false; amWide(); afDraw();
  if (!a && AF.draft.say) afRead(); else if (!a) $('#af-say')?.focus({ preventScroll: true });
  if (a && amNarrow.matches) box.focus({ preventScroll: true });
}
const amWhatRaw = a => (a.what || '').replace(/^# Heartbeat checklist\s*/, '').replace(/<!--[\s\S]*?-->\s*/g, '').trim();
function afClose() { const id = AF.id; AF.draft = null; AF.id = ''; if (id) { AM.sig = ''; amOpen(id, true); } else amGo(''); }

function afDraw() {
  const box = $('#am-pane'), d = AF.draft, isNew = !AF.id, model = AF_MODELS[d.type];
  const say = isNew && !model ? `<label class="am-say"><b>${esc(t('Say what you want'))}</b><span class="am-saybox"><textarea id="af-say" class="no-i18n" rows="2" placeholder="${esc(t('For example: every Monday at 9:00, list my emails without an answer'))}">${esc(d.say || '')}</textarea>
      <button type="button" class="btn btn-quiet icon dictate-btn" aria-label="${esc(t('Dictate'))}" title="${esc(t('Dictate'))}">${icon('mic')}</button></span></label>` : '';
  box.innerHTML = `${amBar(isNew ? 'New automation' : 'Change the automation')}<div class="pj-pane-body"><form id="af-form" class="am-form">${say}<div id="af-fields"></div></form></div>
    <footer class="pj-acts"><button type="submit" form="af-form" id="af-save" class="btn btn-primary">${esc(t(isNew ? 'Turn on' : 'Save'))}</button><button type="button" id="af-cancel" class="btn btn-quiet">${esc(t('Cancel'))}</button></footer>`;
  box.scrollTop = 0; box.querySelector('[data-am=close]').onclick = $('#af-cancel').onclick = afClose;
  $('#af-form').onsubmit = e => { e.preventDefault(); afSave(); };
  const ta = $('#af-say');
  if (ta) {
    ta.oninput = () => { d.say = ta.value; clearTimeout(AF.t); AF.t = setTimeout(afRead, 350); };
    ta.onkeydown = e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); clearTimeout(AF.t); afRead(); } };
    box.querySelector('.dictate-btn').onclick = e => toggleDictate(ta, e.currentTarget);
  }
  afFields();
}
/** What the server understands of the sentence, in the fields the person has not touched. */
async function afRead() {
  const d = AF.draft, say = (d?.say || '').trim(), seq = ++AF.seq; if (!d) return;
  if (!say) { AF.touched.clear(); AF.draft = { ...AF_NEW, say: d.say }; return afFields(); }
  try {
    const { draft } = await post('api/automations/understand', { text: say });
    if (seq !== AF.seq || AF.draft !== d) return;
    for (const [k, v] of Object.entries(draft)) if (!AF.touched.has(k)) d[k] = v;
    d.read = true; afFields();
  } catch (e) { toast(e.message); }
}

const afOpt = (v, label, now) => `<option value="${esc(v)}"${String(v) === String(now) ? ' selected' : ''}>${esc(label)}</option>`;
const afField = (label, html, cls = '') => `<label class="${cls}"><span>${esc(t(label))}</span>${html}</label>`;
const afInput = (k, more = '') => `<input data-k="${k}" value="${esc(String(AF.draft[k] ?? ''))}" ${more}>`;
const afArea = (k, rows, hint = '') => `<textarea data-k="${k}" class="no-i18n" rows="${rows}"${hint ? ` placeholder="${esc(t(hint))}"` : ''}>${esc(String(AF.draft[k] ?? ''))}</textarea>`;
/** When: a choice in words, then only the fields that choice needs, in one line. */
function afWhen(d) {
  const event = !!AF_EVENTS[d.type], times = AF_MODELS[d.type]?.times || ['day', 'week', 'month', 'first', 'once', 'minutes', 'hours'], out = [];
  if (event && AF.id) out.push(`<p>${esc(t(AF_EVENTS[d.type]))}</p>`);
  else if (d.type === 'checks') { /* its minutes, below, say it all */ }
  else if (d.type === 'date') out.push(`<p>${esc(t('Once'))}</p>`);
  else {
    const now = event ? d.type : d.every, list = [...times, ...(d.every === 'cron' ? ['cron'] : [])];
    out.push(`<select data-k="when" aria-label="${esc(t('When'))}" required>${now ? '' : `<option value="" selected>${esc(t('Choose when'))}</option>`}${list.map(k => afOpt(k, t(AF_TIMES[k]), now)).join('')}${AF.id || AF_MODELS[d.type] ? '' : Object.keys(AF_EVENTS).filter(k => k !== 'webhook' || !simpleOn()).map(k => afOpt(k, t(AF_EVENTS[k]), now)).join('')}</select>`);
  }
  const every = event ? '' : d.type === 'date' ? 'once' : d.every, one = d.type === 'watch' || every === 'first';
  if (['week', 'first'].includes(every)) {
    const days = [...['1', '2', '3', '4', '5', '6', '0'].map(x => [x, amWeekday(+x)]), ...(one ? [] : [['1-5', t('from {a} to {b}', { a: amWeekday(1), b: amWeekday(5) })], ['1-6', t('from {a} to {b}', { a: amWeekday(1), b: amWeekday(6) })]])];
    if (!days.some(x => x[0] === d.days)) { if (one) d.days = '1'; else days.push([d.days, amDays(d.days)]); }
    out.push(`<select data-k="days" class="no-i18n" aria-label="${esc(t('Day'))}">${days.map(([v, l]) => afOpt(v, l, d.days)).join('')}</select>`);
  }
  if (every === 'month') out.push(`<select data-k="dom" class="no-i18n" aria-label="${esc(t('Day of the month'))}">${Array.from({ length: 28 }, (_, i) => afOpt(i + 1, t('the {n}', { n: i + 1 }), d.dom)).join('')}</select>`);
  if (every === 'once') out.push(afInput('date', `type="date" required aria-label="${esc(t('Date'))}"`));
  if (['day', 'week', 'month', 'first', 'once'].includes(every)) out.push(afInput('time', `type="time" required aria-label="${esc(t('Time'))}"`));
  if (every === 'minutes') out.push(afInput('n', `type="number" min="5" max="59" required aria-label="${esc(t('Minutes'))}"`) + `<span>${esc(t('minutes'))}</span>`);
  if (every === 'hours') out.push(afInput('n', `type="number" min="1" max="23" required aria-label="${esc(t('Hours'))}"`) + `<span>${esc(t('hours'))}</span>`);
  if (d.type === 'cert') out.push(afInput('days_left', `type="number" min="1" max="90" required aria-label="${esc(t('Days'))}"`) + `<span>${esc(t('days before'))}</span>`);
  if (d.type === 'checks') out.push(`<span>${esc(t('every'))}</span>` + afInput('each', `type="number" min="5" max="1440" required aria-label="${esc(t('Minutes'))}"`) + `<span>${esc(t('minutes'))}</span>`);
  return `<div class="am-group"><span class="am-label">${esc(t('When'))}</span><div class="am-line">${out.join('')}</div></div>`;
}
function afFields() {
  const d = AF.draft, box = $('#af-fields'); if (!box) return;
  const isNew = !AF.id, model = isNew && AF_MODELS[d.type], ready = !isNew || model || (d.read && (d.say || '').trim());
  $('#af-save').disabled = !ready;
  if (!ready) {
    box.innerHTML = `<div class="am-ideas">${afIdeas()}</div><h4>${esc(t('Ready to use'))}</h4><ul class="am-models">${AM.models.map(k => `<li><button type="button" data-model="${k}">${icon(AF_MODELS[k].icon)}<span><b>${esc(t(AM_NAME[k] || 'Watch and draft'))}</b><small>${esc(t(AF_MODELS[k].text))}</small></span></button></li>`).join('')}</ul>`;
    afIdeasPress(box);
    box.querySelectorAll('[data-model]').forEach(b => b.onclick = () => { const k = b.dataset.model; AF.draft = { ...AF_NEW, type: k, title: k === 'watch' ? t('AI watch') : '', ...AF_MODELS[k].fields }; afDraw(); $('#af-fields').querySelector('input, select, textarea')?.focus({ preventScroll: true }); });
    return;
  }
  const event = !!AF_EVENTS[d.type] || d.type === 'date', spaces = (state.spaces || []).filter(s => !s.archived), routines = AM.list.filter(a => a.id[0] === 't' && a.state === 'on'), F = [], more = [];
  const what = { briefing: ['extra', 'Also look at (optional)', 2], checks: ['what', 'What to look at', 6, 'One thing a line: an unanswered client, an overdue invoice…'], watch: ['topics', 'What to watch', 2], task: ['what', 'What it does', 3] }[d.type];
  F.push(afWhen(d));
  if (['page', 'cert'].includes(d.type)) F.push(afField(d.type === 'page' ? 'Address of the page' : 'Address of the site', afInput('url', 'inputmode="url" autocapitalize="off" autocorrect="off" placeholder="https://" class="no-i18n" required')));
  if (what) F.push(afField(what[1], afArea(what[0], what[2], what[3])));
  if (['weekly', 'watch'].includes(d.type)) F.push(afField('Folder of its documents', afInput('folder', `class="no-i18n" placeholder="${esc(d.type === 'watch' ? '/Drafts' : '/Notes')}"`)));
  if (d.type === 'task') F.push(afField('Tell me', `<select data-k="quiet">${afOpt('', t('Each time'), d.quiet ? '1' : '')}${afOpt('1', t('Only if there is something new'), d.quiet ? '1' : '')}</select>`));
  if (event) {
    F.push(afField('Tell me', `<select data-k="notify">${afOpt('1', t('Yes, a notice'), d.notify ? '1' : '')}${afOpt('', t('No, just note it here'), d.notify ? '1' : '')}</select>`));
    if (routines.length) more.push(afField('Then run', `<select data-k="then" class="no-i18n">${afOpt('', t('nothing'), d.then)}${routines.map(a => afOpt(a.id, amName(a), d.then)).join('')}</select>`));
    if (d.type === 'page') more.push(afField('Look every (minutes)', afInput('each', 'type="number" min="5" max="1440" required')));
    if (d.type === 'webhook') more.push(afField('Filter (one rule a line, optional)', `<textarea data-k="filter" class="no-i18n" rows="2" placeholder="workflow_run.conclusion = failure">${esc(d.filter)}</textarea>`));
  }
  if (d.type === 'watch') more.push(afField('Sources to look at first (optional)', afArea('sources', 2)), afField('For whom (optional)', afInput('audience')), afField('Format of the draft (optional)', afArea('format', 2)));
  if (!['briefing', 'weekly', 'checks'].includes(d.type)) more.unshift(afField('Name', afInput('title', `class="no-i18n" maxlength="${d.type === 'task' ? 120 : 80}"${d.type === 'watch' || AF.id || d.type === 'webhook' ? ' required' : ''}`)));
  if (d.type === 'task' && spaces.length) more.push(afField('Answers in', `<select data-k="space" class="no-i18n">${afOpt(0, t('Chat'), d.space)}${spaces.filter(s => +s.id).map(s => afOpt(s.id, s.name, d.space)).join('')}</select>`));
  const open = box.querySelector('details')?.open;
  box.innerHTML = `<fieldset class="am-card">${isNew ? `<legend>${esc(model ? t(AM_NAME[d.type] || 'Watch and draft') : t('Here is what I understood'))}</legend>` : ''}${model ? `<p class="am-sub">${esc(t(model.text))}</p>` : ''}${F.join('')}
    ${more.length ? `<details${open || (!isNew && d.type !== 'watch') ? ' open' : ''}><summary>${esc(t('Name and other settings'))}</summary>${more.join('')}</details>` : ''}</fieldset>`;
  box.querySelectorAll('[data-k]').forEach(el => { el.oninput = () => afSet(el); });
  const folder = box.querySelector('[data-k=folder]'); if (folder) { folderPicker(folder); folder.onchange = () => afSet(folder); }
}
function afSet(el) {
  const d = AF.draft, k = el.dataset.k, v = el.value;
  if (k === 'when') {
    const event = !!AF_EVENTS[v]; AF.touched.add('type').add('every');
    if (!AF_MODELS[d.type]) d.type = event ? v : 'task';
    d.every = event ? '' : v; if (v === 'minutes' && d.n < 5) d.n = 30; if (v === 'hours' && d.n > 23) d.n = 2;
    afFields(); return $('#af-fields [data-k=when]')?.focus();
  }
  AF.touched.add(k); d[k] = ['quiet', 'notify'].includes(k) ? v === '1' : v;
}
async function afSave() {
  if (AF.busy) return; const d = AF.draft, b = $('#af-save'); if (!d) return;
  AF.busy = true; b.disabled = true;
  try {
    if (!AF.id && !AF_MODELS[d.type] && !d.read) await afRead();
    const { automation: a } = await post(AF.id ? 'api/automations/' + AF.id : 'api/automations', d);
    AM.secret = a.secret ? { id: a.id, value: a.secret, path: a.path } : null; AF.draft = null; const was = AF.id; AF.id = '';
    toast(was ? t('Saved.') : a.next && !['page', 'cert'].includes(a.type) ? t('It is on. Next time: {when}', { when: amNext(a) }) : t('It is on.'));
    if (a.type === 'page' || a.type === 'cert') post(`api/automations/${a.id}/run`).catch(() => {}).then(() => { if (AM.one?.id === a.id) amRefresh(a.id); }); // looked at once, now
    await amRefresh(a.id);
  } catch (e) { toast(t(e.message)); if (document.contains(b)) b.disabled = false; }
  AF.busy = false;
}
