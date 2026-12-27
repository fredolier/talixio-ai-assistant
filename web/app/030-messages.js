// The conversation: a message drawn, its buttons, older messages, the polling of new ones.

const CHANNEL = { web: null, approval: 'Approval', learn: 'Learning', cli: 'Terminal', telegram: 'Telegram', email: 'Email', signal: 'Signal', schedule: 'Scheduled', heartbeat: 'Heartbeat', job: 'Job result', mission: 'News' };
/** Dollars as the interface language writes them ("$2.00", "2,00 $"): one format everywhere (audit U18) */
const usdf = (v, d = 2) => new Intl.NumberFormat(LOCALE.length ? LOCALE : 'en-US', { style: 'currency', currency: 'USD', currencyDisplay: 'narrowSymbol', minimumFractionDigits: d, maximumFractionDigits: d }).format(+v || 0);
const money = v => v == null ? '' : v === 0 ? usdf(0, 0) : v < 0.01 ? '< ' + usdf(0.01) : usdf(v, v < 1 ? 3 : 2);
const ktok = n => n >= 1000 ? new Intl.NumberFormat(LOCALE.length ? LOCALE : 'en-US', { maximumFractionDigits: n >= 10000 ? 0 : 1, minimumFractionDigits: n >= 10000 ? 0 : 1 }).format(n / 1000) + (LANG === 'en' ? 'k' : ' k') : String(n);
const fmtTime = ts => new Date(ts * 1000).toLocaleString(LOCALE, { weekday: 'short', hour: '2-digit', minute: '2-digit' });

/**
 * Words said aloud (1.117.0, J1-7): a voice note's transcript and what Talia heard carry the mark « 🎤 » at the start of a
 * line; the chat shows a « Said aloud » label instead of the mark. Talia's answers to them say « Answered aloud ».
 */
const SPOKEN_MARK = /^[ \t]*🎤[ \t]*/mu;
const unspoken = text => String(text || '').replace(SPOKEN_MARK, '');
function spokenChip(m) {
  if (m.role === 'user' && SPOKEN_MARK.test(m.content || '')) return `<span class="chip spoken">${icon('mic')}${esc(t('Said aloud'))}</span>`;
  if (m.role === 'assistant' && m.meta?.spoken) return `<span class="chip spoken">${icon('audio-lines')}${esc(t('Answered aloud'))}</span>`;
  return '';
}
function renderMessage(m) {
  const el = document.createElement('div');
  if (m.role === 'user' && m.channel === 'schedule') {
    const title = (m.content.match(/^\[Scheduled task "(.*?)"/) || [])[1] || 'Scheduled task';
    el.className = 'trigger';
    el.innerHTML = `${icon('clock')}<span>${esc(title)} · ${fmtTime(m.ts)}</span>`;
    return el;
  }
  if (m.role === 'user' && m.channel === 'job') {
    const [, num, title, status] = m.content.match(/^\[Background job #(\d+) "(.*?)" (\w+)/) || [];
    const report = m.content.replace(/^\[[^\]]*\]\s*/, '');
    el.className = 'jobcard';
    el.innerHTML = `<details><summary>${icon('activity')}<span>${esc(t('Job {a}:', { a: t(status || 'finished') }))} <b>${esc(title || 'background job')}</b> · ${fmtTime(m.ts)} · show the full report</span></summary><div class="report doc">${md(report)}</div></details>`;
    piiMarkNodes(el.querySelector('.report'), m.pii_marks);
    return el;
  }
  if (m.role === 'assistant' && m.channel === 'approval' && m.content.includes('\n\n')) { // a tool's raw result: folded, the chat stays for the conversation
    const i = m.content.indexOf('\n\n');
    el.className = 'jobcard'; if (m.id) el.dataset.id = m.id;
    el.innerHTML = `<details><summary>${icon('check')}<span>${esc(m.content.slice(0, i))} · ${fmtTime(m.ts)} · ${esc(t('show the result'))}</span></summary><div class="report doc">${md(m.content.slice(i + 2))}</div></details>`;
    piiMarkNodes(el.querySelector('.report'), m.pii_marks);
    return el;
  }
  el.className = `msg ${m.role}`;
  if (m.id) { el.dataset.id = m.id; el.dataset.channel = m.channel; }
  const chip = (CHANNEL[m.channel] ? `<span class="chip ${m.channel}">${CHANNEL[m.channel]}</span>` : '') + spokenChip(m);
  const atts = (m.files || []).map(f => f.kind === 'image'
      ? `<a href="api/files/${f.id}" target="_blank" rel="noopener"><img src="api/files/${f.id}" alt="${esc(f.name)}" loading="lazy"></a>`
      : f.kind === 'audio' ? `<audio controls preload="none" src="api/files/${f.id}"></audio>`
      : `<a class="fchip" href="api/files/${f.id}" target="_blank" rel="noopener">${f.kind === 'pdf' ? 'PDF' : 'File'} · ${esc(f.name)}</a>`).join('');
  const body = unspoken(m.content.replace(/^\[attached [^\]]*\]$/gm, '')).trim();
  const mt = m.meta;
  const usage = mt && (mt.in + mt.out) > 0 ? `<span class="tier" title="${esc(mt.model)} · ${nf.format(mt.in)} in / ${nf.format(mt.out)} out tokens">${esc(shortModel(mt.model))} · ${ktok(mt.in + mt.out)} tok${mt.cost_known ? ' · ' + money(mt.cost) : ''}</span>` : '';
  const acts = m.id && body ? `<span class="acts"><button type="button" class="act" data-act="copy" title="Copy" aria-label="Copy">${ICON.copy}</button>`
    + (m.channel === 'mission' ? '' : m.role === 'assistant' ? `<button type="button" class="act" data-act="retry" title="New answer" aria-label="New answer">${ICON.retry}</button>`
      : `<button type="button" class="act" data-act="edit" title="Edit the message" aria-label="Edit the message">${ICON.edit}</button>`) + '</span>' : '';
  const tr = mt && mt.trace;
  const trace = tr ? `<button type="button" class="trace-btn" aria-expanded="false" title="What left the server for this answer">${traceLine(tr)}</button>` : '';
  // D13: the assistant's mark beside its answer (left of the reading column from 1024 px; app.css)
  const mark = m.role === 'assistant' ? '<svg class="logo msg-logo" aria-hidden="true"><use href="#logo-mark"/></svg>' : '';
  el.innerHTML = `${mark}${atts ? `<div class="attachments">${atts}</div>` : ''}${body ? `<div class="bubble">${m.role === 'user' ? esc(body) : md(body)}</div>` : ''}<div class="meta">${chip}<span>${fmtTime(m.ts)}</span>${usage}${trace}${acts}</div>${tr ? `<div class="trace-detail" hidden>${traceDetail(tr)}</div>` : ''}`;
  piiMarkNodes(el.querySelector('.bubble'), m.pii_marks); // what the models read of this message as placeholders (Privacy → Masked data)
  if (mt?.routine && m.id && body) routineCards(el, m);
  el.querySelectorAll('.act').forEach(b => b.onclick = () => messageAction(b.dataset.act, m, el));
  el.querySelector('.trace-btn')?.addEventListener('click', e => { const dt = el.querySelector('.trace-detail'); dt.hidden = !dt.hidden; e.currentTarget.setAttribute('aria-expanded', String(!dt.hidden)); });
  return el;
}

/** A routine's message (morning briefing, weekly review...): each line is a card the user can rate 👍/👎; its next runs follow it. */
const feedbackItem = text => Array.from(text.replace(/[ \t\r\n]+/g, ' ').trim()).slice(0, 300).join('');
function routineCards(el, m) {
  const bubble = el.querySelector('.bubble');
  const lists = [...bubble.children].filter(x => x.tagName === 'UL' || x.tagName === 'OL');
  const items = lists.length ? lists.flatMap(l => [...l.children].filter(x => x.tagName === 'LI')) : [];
  const votes = m.meta.votes || {};
  const buttons = item => `<span class="rate" data-item="${esc(item)}"><button type="button" data-v="1" class="${votes[item] === 1 ? 'on' : ''}" title="${esc(t('Useful'))}" aria-label="${esc(t('Useful'))}">${icon('thumbs-up')}</button>`
    + `<button type="button" data-v="-1" class="${votes[item] === -1 ? 'on' : ''}" title="${esc(t('Not useful'))}" aria-label="${esc(t('Not useful'))}">${icon('thumbs-down')}</button></span>`;
  if (items.length) {
    bubble.classList.add('routine');
    items.forEach(li => { const item = feedbackItem(li.textContent); if (item) li.insertAdjacentHTML('beforeend', buttons(item)); });
  } else el.querySelector('.meta').insertAdjacentHTML('beforeend', buttons(feedbackItem(m.content.split('\n').find(l => l.trim()) || '').slice(0, 120) || 'message'));
  el.querySelectorAll('.rate button').forEach(b => b.onclick = async () => {
    const box = b.parentElement, v = b.classList.contains('on') ? 0 : +b.dataset.v; // clicking again removes the vote
    try {
      await post('api/feedback', { task: m.meta.routine, message: m.id, item: box.dataset.item, vote: v });
      box.querySelectorAll('button').forEach(x => x.classList.toggle('on', +x.dataset.v === v));
      if (v) { m.meta.votes = { ...(m.meta.votes || {}), [box.dataset.item]: v }; toast(t(v > 0 ? 'Noted: more like this.' : 'Noted: less of this next time.')); }
      else if (m.meta.votes) delete m.meta.votes[box.dataset.item];
    } catch (e) { toast(e.message); }
  });
}

const ICON = { copy: icon('copy'), retry: icon('refresh-cw'), edit: icon('pencil') };

async function copyText(text) {
  try { await navigator.clipboard.writeText(text); }
  catch { const t = document.createElement('textarea'); t.value = text; document.body.append(t); t.select(); document.execCommand('copy'); t.remove(); }
  toast('Copied.');
}

/** Copy any message; get a new answer to, or edit, the latest exchange. */
async function messageAction(act, m, el) {
  const body = unspoken(m.content.replace(/^\[attached [^\]]*\]$/gm, '')).trim();
  if (act === 'copy') return copyText(body);
  if (state.sending) return toast('Wait for the answer to finish (or stop it) first.');
  const userEl = act === 'edit' ? el : [...$('#thread').querySelectorAll('.msg.user[data-id]')].filter(u => +u.dataset.id < m.id).pop();
  if (!userEl) return toast('Nothing to answer again.');
  if ($('#input').value.trim() && act === 'edit' && !confirm('Replace the message you are writing?')) return;
  try {
    const d = await post(`api/messages/${userEl.dataset.id}/undo`);
    for (const id of d.removed) $(`#thread [data-id="${id}"]`)?.remove();
    state.lastId = Math.max(0, ...[...$('#thread').querySelectorAll('[data-id]')].map(x => +x.dataset.id));
    state.pending = d.files.map(f => ({ id: f.id, info: f })); renderPending();
    $('#input').value = unspoken(d.text); autosize(); markLast(); // edited, it is typed: the spoken mark stays behind
    if (act === 'retry') send(); else { $('#input').focus(); saveDraft(); }
  } catch (e) { toast(e.message); }
}

/** Retry and edit only make sense on the latest exchange. */
function markLast() {
  const msgs = [...$('#thread').querySelectorAll('.msg[data-id]')];
  msgs.forEach(x => x.classList.remove('last-turn'));
  const lastUser = msgs.filter(x => x.classList.contains('user')).pop();
  if (!lastUser) return;
  const after = msgs.slice(msgs.indexOf(lastUser) + 1);
  if (after.every(x => x.classList.contains('assistant') && x.dataset.channel === lastUser.dataset.channel)) {
    lastUser.classList.add('last-turn'); after.forEach(x => x.classList.add('last-turn'));
  }
}

function shortModel(m) {
  const x = String(m).replace(/^claude-code:/, '');
  const fam = x.match(/(haiku|sonnet|opus)/i);
  return fam ? fam[1][0].toUpperCase() + fam[1].slice(1) : x;
}

function emptyState() {
  const n = state.status?.name || 'Talixio';
  const ideas = state.status?.trade?.ideas?.length ? state.status.trade.ideas : ['What can you do?', 'Remind me tomorrow at 9:00 to call the bank', 'Every weekday at 8:00, send me a short briefing', 'Research the 3 best-rated bakeries near me and compare them'];
  const el = document.createElement('div');
  el.className = 'empty'; el.id = 'empty';
  el.innerHTML = `<div class="mark" aria-hidden="true"><svg class="logo" aria-hidden="true"><use href="#logo-mark"/></svg></div><h3>Hi, I'm ${esc(n)}.</h3><p class="muted">I run on your server around the clock, remember what matters to you, and can message you first. Try one of these:</p><div class="suggest"></div>`;
  for (const t of ideas) {
    const b = document.createElement('button'); b.className = 'btn small'; b.type = 'button'; b.textContent = t;
    b.onclick = () => { $('#input').value = t; send(); };
    el.querySelector('.suggest').append(b);
  }
  return el;
}

function appendMessages(list, notify = false) {
  const thread = $('#thread');
  if (!list.length) { if (!thread.children.length) thread.append(emptyState()); return; }
  $('#empty')?.remove();
  const initial = !state.lastId, top = thread.scrollTop;
  const aside = !initial && list.every(m => m.channel === 'mission') && thread.scrollHeight - top - thread.clientHeight > 80; // news does not pull away from what is being read
  for (const m of list) {
    if (m.id <= state.lastId) continue;
    state.lastId = m.id;
    for (const old of m.meta?.replaces || []) thread.querySelector(`[data-id="${Number(old)}"]`)?.remove(); // results of approvals gathered into this one
    thread.append(renderMessage(m));
    if (!state.firstLoaded || m.id < state.firstLoaded) state.firstLoaded = m.id;
    if (notify && m.role === 'assistant' && m.channel !== 'mission' && (document.hidden || m.channel !== 'web')) notifyBrowser(m);
  }
  markLast(); earlierButton();
  if (initial) thread.style.scrollBehavior = 'auto'; // opening the app: straight to the latest message
  thread.scrollTop = aside ? top : thread.scrollHeight;
  thread.style.scrollBehavior = '';
  if (notify && list.some(m => m.channel === 'mission') && pjShown()) pjLoad().then(() => { if (!aside) pjNews(); }); // the list follows at once
}

/** Older messages, added above the ones shown (keeps the scroll position). */
async function loadEarlier() {
  if (!state.firstLoaded || state.firstLoaded <= state.firstId) return false;
  const thread = $('#thread');
  const { messages } = await api(`api/messages?space=${state.space}&before=${state.firstLoaded}`);
  if (!messages.length) { state.firstId = state.firstLoaded; earlierButton(); return false; }
  const h = thread.scrollHeight, top = thread.scrollTop;
  const anchor = thread.querySelector('.msg[data-id], .trigger, .jobcard');
  const frag = document.createDocumentFragment();
  for (const m of messages) frag.append(renderMessage(m));
  thread.insertBefore(frag, $('#earlier')?.nextSibling || anchor);
  state.firstLoaded = messages[0].id;
  earlierButton(); markLast();
  thread.style.scrollBehavior = 'auto'; thread.scrollTop = top + thread.scrollHeight - h; thread.style.scrollBehavior = '';
  return true;
}
function earlierButton() {
  const more = state.firstLoaded && state.firstId && state.firstLoaded > state.firstId;
  let b = $('#earlier');
  if (!more) { b?.remove(); return; }
  if (!b) {
    b = document.createElement('button'); b.id = 'earlier'; b.type = 'button'; b.className = 'btn small btn-quiet earlier'; b.textContent = 'Show earlier messages';
    b.onclick = () => loadEarlier().catch(e => toast(e.message));
  }
  $('#thread').prepend(b);
}

/** Scroll to a message, loading older ones if needed, and highlight it. */
async function jumpTo(id) {
  for (let i = 0; i < 100 && !$(`#thread [data-id="${id}"]`); i++) if (!(await loadEarlier())) break;
  const el = $(`#thread [data-id="${id}"]`);
  if (!el) return toast('That message is no longer in the conversation.');
  el.scrollIntoView({ block: 'center' });
  el.classList.remove('flash'); void el.offsetWidth; el.classList.add('flash');
}

function notifyBrowser(m) {
  if (!('Notification' in window) || Notification.permission !== 'granted' || !document.hidden) return;
  try { new Notification(state.status?.name || 'Talixio', { body: m.content.slice(0, 180), icon: document.querySelector('link[href="icon.svg"], link[rel="apple-touch-icon"]')?.href, tag: 'talixio-' + m.id }); } catch {}
}

async function poll() {
  const watched = !document.hidden || 'Notification' in window && Notification.permission === 'granted'; // else nobody would know; back in view, poll() runs at once
  if (watched && !state.sending && state.status?.pending_approvals !== undefined) loadApprovals();
  if (typeof abVisible === 'function' && abVisible()) abRefresh().catch(() => {});
  if (!document.hidden && Date.now() - (state.statusAt || 0) > 30000) refreshStatus(); // new notifications, worker state
  if (state.sending || !watched) return;
  try {
    const looking = !document.hidden && location.hash.split('/')[0] !== '#' && ($('#view-chat').hidden === false || pjShown());
    const d = await api(`api/messages?space=${state.space}&after=${state.lastId}${looking ? '&read=1' : ''}`);
    appendMessages(d.messages, true); showOtherUnread(d.unread);
  } catch {}
}

const TOOL_LABEL = (name, input = {}) => {
  const host = u => { try { return new URL(u).host; } catch { return 'a page'; } };
  return ({
    web_search: `Searching the web${input.query ? ': ' + input.query : ''}`, WebSearch: `Searching the web${input.query ? ': ' + input.query : ''}`,
    fetch_url: `Reading ${host(input.url)}`, WebFetch: `Reading ${host(input.url)}`, Read: 'Looking at the image',
    search_memory: 'Searching past conversations', memory_read: 'Reading memory', memory_append: 'Saving to memory', memory_replace: 'Updating memory',
    schedule_task: 'Scheduling', list_tasks: 'Checking scheduled tasks', cancel_task: 'Cancelling a task',
    delegate: `Starting a background job${input.title ? ': ' + input.title : ''}`, list_jobs: 'Checking jobs', cancel_job: 'Cancelling a job', archive_job: 'Archiving jobs', schedule_job: 'Scheduling a job',
    usage_report: 'Checking spending', file_read: 'Reading the attachment',
    skill_read: `Following a skill${input.name ? ': ' + input.name : ''}`, skill_save: 'Saving a skill', skill_delete: 'Removing a skill',
    calendar_events: 'Checking your calendar', calendar_add: 'Preparing a calendar event', mail_list: 'Looking through your email',
    mail_read: 'Reading an email', mail_draft: 'Writing a draft', mail_send: 'Preparing an email',
    browser_open: `Opening ${host(input.url)}`, browser_read: 'Reading the page', browser_click: 'Clicking', browser_type: 'Typing',
    browser_select: 'Choosing an option', browser_back: 'Going back', browser_screenshot: 'Looking at the page',
  })[name] || `Using ${name.replace(/_/g, ' ')}`;
};
