// Find in the conversation, send(), the messages that wait their turn, drafts, approvals, attachments.

// ---- find in the conversation ----
$('#chat-search-btn').onclick = () => {
  const p = $('#chat-search'); p.hidden = !p.hidden;
  if (!p.hidden) { $('#chat-search-q').focus(); $('#chat-search-q').select(); }
};
$('#chat-search-close').onclick = () => { $('#chat-search').hidden = true; twoPassStop('chat'); };
$('#chat-search-q').addEventListener('keydown', e => { if (e.key === 'Escape') { $('#chat-search').hidden = true; twoPassStop('chat'); } });
$('#chat-search-q').addEventListener('input', () => { clearTimeout(chatSearch.t); chatSearch.t = setTimeout(chatSearch, 300); });

/**
 * A search in two passes: the words at once, then by meaning (a few seconds), which completes the list.
 * render(results, phase): phase 'wait' (nothing yet), 'meaning' (first results, more coming), 'done', 'error'.
 * A newer search with the same key cancels the running one: late answers are dropped.
 */
const twoPassCtl = {};
function twoPassStop(key) { twoPassCtl[key]?.abort(); delete twoPassCtl[key]; }
async function twoPass(key, url, render) {
  twoPassStop(key);
  const ctl = twoPassCtl[key] = new AbortController();
  render(null, 'wait');
  try {
    const quick = await api(url + '&mode=quick', { signal: ctl.signal });
    render(quick.results, quick.more ? 'meaning' : 'done');
    if (quick.more) render((await api(url, { signal: ctl.signal })).results, 'done');
  } catch (e) { if (!ctl.signal.aborted) render(null, 'error', e); }
  finally { if (twoPassCtl[key] === ctl) delete twoPassCtl[key]; }
}
const searchWait = text => `<div class="search-wait" role="status">${SPIN_SVG}<span>${esc(t(text))}</span></div>`;

function chatSearch() {
  const q = $('#chat-search-q').value.trim(); const box = $('#chat-search-results');
  if (q.length < 2) { twoPassStop('chat'); box.innerHTML = ''; return; }
  const mark = x => esc(x).replace(new RegExp(q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\s+/g, '\\s+'), 'gi'), m => `<mark>${m}</mark>`);
  twoPass('chat', `api/messages/search?space=${state.space}&q=` + encodeURIComponent(q), (results, phase, err) => {
    if (phase === 'error') { box.innerHTML = `<p class="error small">${esc(err.message)}</p>`; return; }
    if (!results) { box.innerHTML = searchWait('Searching…'); return; }
    box.innerHTML = results.length || phase !== 'done' ? '' : '<p class="muted small">Nothing found.</p>';
    for (const r of results) {
      const b = document.createElement('button'); b.type = 'button'; b.className = 'sres';
      b.innerHTML = `<span class="muted small">${r.role === 'user' ? 'You' : esc(state.status?.name || 'Assistant')} · ${new Date(r.ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })}${r.exact ? '' : ' · similar'}</span><span>${mark(r.snippet)}</span>`;
      b.onclick = () => { jumpTo(r.id); if (matchMedia('(max-width: 760px)').matches) $('#chat-search').hidden = true; };
      box.append(b);
    }
    if (phase === 'meaning') box.insertAdjacentHTML('afterbegin', searchWait('Looking for similar messages…'));
  });
}

const SPIN = icon('loader-circle');

async function send(opts = {}) {
  const input = $('#input'), item = opts.item, from = draftKey(), typed = input.value.trim(); // item: a message that waited in line (1.40.0)
  let text = item ? item.text : input.value.trim();
  const files = item ? item.files : opts.files || state.pending.filter(f => f.id).map(f => f.id);
  if (!text && !files.length) return;
  if (!item && state.pending.some(f => !f.id)) { toast('Wait for the upload to finish.'); return; }
  if (!item) text = pjSaid(text);
  if (state.sending && !item) { // an answer is on its way: this one waits in line, and goes out after it
    queueMessage({ text, files, shownFiles: opts.shownFiles || state.pending.map(f => f.info), meeting: !!opts.meeting });
    input.value = ''; autosize(); state.pending = []; renderPending(); clearDraft();
    sendMode(true); return;
  }
  if (state.sending) return;
  if (!navigator.onLine) { if (item) { state.outbox.unshift(item); saveOutbox(); renderOutbox(); } else queueOffline(); return; }
  state.sending = true;
  const meeting = item ? item.meeting : !!opts.meeting;
  const shownFiles = item ? item.shownFiles : opts.shownFiles || state.pending.map(f => f.info);
  if (!item) { input.value = ''; autosize(); state.pending = []; renderPending(); }
  sendMode(true); // after the box is emptied: an empty box offers Stop
  let ok = false;
  $('#empty')?.remove();
  const thread = $('#thread');
  const pending = renderMessage({ id: 0, role: 'user', channel: 'web', content: text, files: shownFiles, ts: Date.now() / 1000 });
  const live = document.createElement('div'); live.className = 'msg assistant typing';
  live.innerHTML = '<div class="bubble"><i></i><i></i><i></i></div><div class="activity" hidden></div>';
  thread.append(pending, live); thread.scrollTop = thread.scrollHeight;
  let textSoFar = '';
  const approvalsTimer = setInterval(loadApprovals, 4000);
  const activity = s => { const a = live.querySelector('.activity'); a.hidden = !s; a.innerHTML = s ? SPIN + esc(t(s)) : ''; thread.scrollTop = thread.scrollHeight; };
  const livePill = d => { // what is leaving the server right now (or staying here)
    let box = live.querySelector('.live-pills');
    if (!box) { box = document.createElement('div'); box.className = 'live-pills'; live.append(box); }
    const key = (d.local ? 'l:' : 'o:') + d.label;
    if (box.querySelector(`[data-k="${CSS.escape(key)}"]`)) return;
    const s = document.createElement('span'); s.dataset.k = key; s.className = 'tp ' + (d.local ? 'local' : 'out live');
    s.textContent = (d.local ? '● ' : '→ ') + (d.local ? d.label : shortService(d.label)); box.append(s);
  };
  try {
    const res = await fetch('api/chat', { method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-Talixio': '1', Accept: 'text/event-stream' },
      body: JSON.stringify({ text, files, meeting, stream: true, space: state.space }) });
    if (res.status === 401) { showLogin(); throw new Error('Please sign in.'); }
    if (!res.ok || !res.body) throw new Error(`Server error (HTTP ${res.status})`);
    const reader = res.body.getReader(); const dec = new TextDecoder(); let buf = ''; let done = null;
    while (true) {
      const { value, done: end } = await reader.read();
      if (end) break;
      buf += dec.decode(value, { stream: true });
      let i;
      while ((i = buf.indexOf('\n\n')) >= 0) {
        const block = buf.slice(0, i); buf = buf.slice(i + 2);
        const ev = (block.match(/^event: (.*)$/m) || [])[1]; const data = (block.match(/^data: (.*)$/m) || [])[1];
        if (!ev || !data) continue;
        const d = JSON.parse(data);
        if (ev === 'text') {
          textSoFar += d.text; live.classList.remove('typing');
          live.querySelector('.bubble').innerHTML = md(textSoFar); live.querySelector('.bubble').classList.add('cursor'); activity('');
          thread.scrollTop = thread.scrollHeight;
        } else if (ev === 'tool') { activity(TOOL_LABEL(d.name, d.input)); if (textSoFar) { textSoFar += '\n\n'; } }
        else if (ev === 'status') activity(d.text);
        else if (ev === 'privacy') livePill(d);
        else if (ev === 'done') done = d;
        else if (ev === 'fail') throw new Error(d.error);
      }
    }
    if (!done) throw new Error('The connection was interrupted. The answer will appear when ready.');
    pending.remove(); live.remove();
    appendMessages(done.messages);
    loadApprovals();
    if (!item) clearDraft(from, typed);
    ok = true;
  } catch (e) {
    live.remove();
    if (!textSoFar && item) { // one that waited in line: it goes back to the head of the line, which waits for you
      pending.remove(); state.outbox.unshift(item); state.outboxHeld = true; saveOutbox(); renderOutbox();
    } else if (!textSoFar) {
      pending.remove(); input.value = text; autosize();
      state.pending = shownFiles.map((info, i) => ({ id: files[i], info })).filter(f => f.id); renderPending();
      if (!navigator.onLine || e instanceof TypeError) { state.sending = false; queueOffline(); return; }
    }
    toast(e.message);
  } finally {
    clearInterval(approvalsTimer);
    state.sending = false; sendMode(false); if (!state.queued) input.focus();
    if (ok) setTimeout(drainOutbox, 0);
  }
}

// ---- 1.40.0: messages written while an answer is on its way wait in line (kept in this browser), then go out in order ----
state.outbox = (() => { try { return JSON.parse(localStorage.getItem(LSK + 'talixio.outbox') || '[]'); } catch { return []; } })();
function saveOutbox() { try { localStorage.setItem(LSK + 'talixio.outbox', JSON.stringify(state.outbox)); } catch {} }
function queueMessage(m) { state.outbox.push({ ...m, space: state.space, key: String(Date.now()) + Math.random().toString(36).slice(2, 6) }); saveOutbox(); renderOutbox(); }
function renderOutbox() {
  const box = $('#outbox'); if (!box) return;
  const mine = state.outbox.filter(m => m.space === state.space);
  box.hidden = !mine.length;
  if (!mine.length) { box.innerHTML = ''; return; }
  const head = state.outboxHeld && !state.sending
    ? `<span class="small">${esc(t('Not sent: the message before failed.'))}</span> <button type="button" class="btn small" data-ob-retry>${esc(t('Send now'))}</button>`
    : `<span class="muted small">${esc(pN('1 message waits: it goes out when the answer ends.', '{n} messages wait: they go out one after the other when the answer ends.', mine.length))}</span>`;
  box.innerHTML = `<div class="ob-head">${head}</div>` + mine.map(m => `<div class="ob-it" data-key="${esc(m.key)}"><span class="ob-t no-i18n">${esc(m.text || (m.shownFiles || []).map(f => f?.name || '').join(', ') || t('Attachment'))}</span>
    <button type="button" class="btn btn-quiet icon small" data-ob-edit="${esc(m.key)}" aria-label="${esc(t('Edit'))}" title="${esc(t('Take it back into the box'))}">✎</button><button type="button" class="btn btn-quiet icon small" data-ob-del="${esc(m.key)}" aria-label="${esc(t('Cancel'))}" title="${esc(t('Cancel'))}">✕</button></div>`).join('');
}
function drainOutbox() {
  if (state.sending || state.outboxHeld || !navigator.onLine) { renderOutbox(); return; }
  const i = state.outbox.findIndex(m => m.space === state.space);
  if (i < 0) { renderOutbox(); return; }
  const [item] = state.outbox.splice(i, 1); saveOutbox(); renderOutbox();
  send({ item });
}
$('#outbox')?.addEventListener('click', e => {
  const b = e.target.closest('button'); if (!b) return;
  if (b.matches('[data-ob-retry]')) { state.outboxHeld = false; drainOutbox(); return; }
  const key = b.dataset.obDel || b.dataset.obEdit, i = state.outbox.findIndex(m => m.key === key); if (i < 0) return;
  const [m] = state.outbox.splice(i, 1); saveOutbox();
  if (b.dataset.obEdit) { const inp = $('#input'); inp.value = (inp.value.trim() ? inp.value.replace(/\s*$/, '\n') : '') + (m.text || ''); autosize(); inp.focus(); sendMode(state.sending); }
  if (!state.outbox.some(x => x.space === state.space)) state.outboxHeld = false;
  renderOutbox();
});

/** While an answer is being written, the send button stops it; with something typed, it puts that in line instead (1.40.0). */
const composerHasContent = () => !!$('#input').value.trim() || state.pending.length > 0;
function sendMode(busy) {
  const b = $('#send'), stop = busy && !composerHasContent(); b.disabled = false; b.classList.toggle('stop', stop);
  b.innerHTML = icon(stop ? 'square' : 'arrow-up'); // D5: the socle's arrow, Lucide
  const label = stop ? 'Stop the answer' : busy ? t('Send after the current answer') : 'Send';
  b.setAttribute('aria-label', label); b.title = busy ? label : '';
}
async function stopAnswer() {
  const b = $('#send'); b.disabled = true;
  try { await post('api/chat/stop'); } catch (e) { toast(e.message); }
}

/** Offline: the message waits in the box and is sent as soon as the connection is back. */
function queueOffline() {
  state.queued = true; saveDraft();
  banner('Offline: your message will be sent as soon as you are back online.', 'Cancel', () => { state.queued = false; banner(''); }, 'offline');
}
window.addEventListener('online', () => {
  setTimeout(drainOutbox, 1500);
  if (!state.queued) return;
  state.queued = false; banner('');
  setTimeout(() => send(), 800); // give the connection a moment
});

/** The message being written (and its attachments) survives closing the app. */
const draftKey = () => LSK + 'talixio.draft' + (state.space ? '.' + state.space : ''); // one draft per space
function saveDraft() {
  try {
    const text = $('#input').value; const files = state.pending.filter(f => f.id).map(f => ({ id: f.id, info: f.info }));
    if (text.trim() || files.length) localStorage.setItem(draftKey(), JSON.stringify({ text, files, queued: !!state.queued }));
    else localStorage.removeItem(draftKey());
  } catch {}
}
/** The draft of what was sent goes; one written since the send, or in another space opened meanwhile, stays. */
function clearDraft(key = draftKey(), sent = null) {
  try { if (sent === null || (JSON.parse(localStorage.getItem(key) || 'null')?.text ?? '').trim() === sent) localStorage.removeItem(key); } catch {}
}
function restoreDraft() {
  let d = null;
  try { d = JSON.parse(localStorage.getItem(draftKey()) || 'null'); } catch {}
  if (!d || $('#input').value.trim() || state.pending.length) return;
  $('#input').value = d.text || ''; autosize();
  state.pending = (d.files || []).filter(f => f.id); renderPending();
  if (d.queued) { if (navigator.onLine) send(); else queueOffline(); }
}

// ---- approvals ----
const siteOf = url => { try { return new URL(url).hostname.replace(/^www\./, ''); } catch { return ''; } };
// 1.235.0: a request in the person's language: its first line is the title (its leading words translated, the rest as the
// server wrote it: the address, the subject, the command), what follows is what will leave or be written.
const AP_LEAD = [['Send email to ', 'Send an email to'], ['Send email', 'Send an email'], ['Add to calendar: ', 'Add to the calendar:'], ['Start a Claude Code session ', 'Start a Claude Code session'],
  ['Install the connector from GitHub: ', 'Install the connector from GitHub:'], ['Fetch the web address ', 'Read the web page'], ['Open the web address ', 'Open the web page']];
const AP_TOOLS = { board_add: 'Add a task', board_update: 'Change a task', board_delete: 'Delete a task', kb_save_note: 'Save a note', kb_make_document: 'Write a document', kb_move: 'Move a file', kb_trash: 'Put a file in the trash',
  memory_append: 'Add to the memory', memory_replace: 'Change the memory', contact_save: 'Save a contact', schedule_task: 'Schedule a routine', cancel_task: 'Cancel a routine', app_save: 'Save an app', calendar_add: 'Add to the calendar' };
function apText(a) {
  const [first, ...rest] = String(a.summary || '').split('\n');
  let title = first;
  const run = first.match(/^Run ([a-z0-9_]+)(?:: (.*))?$/), lead = AP_LEAD.find(([k]) => first.startsWith(k));
  if (run && AP_TOOLS[run[1]]) title = t(AP_TOOLS[run[1]]) + (run[2] ? (/^fr/.test(LOCALE || document.documentElement.lang) ? ' : ' : ': ') + run[2].replace(/^(?:title|name) (?=")/, '') : '');
  else if (lead) title = `${t(lead[1])} ${first.slice(lead[0].length).replace(/ \(reply to email uid \d+\)/, ' ' + t('(a reply)'))}`.trim();
  const body = rest.join('\n').trim().replace("(Asked after reading content written by others: an email, a web page, a document, an attachment or a connector's result.)",
    () => t("(Asked after reading content written by others: an email, a web page, a document, an attachment or a connector's result.)"));
  return { title, body };
}
async function loadApprovals() {
  let list = [];
  try { list = (await api('api/approvals')).approvals; } catch { return; }
  const box = $('#approvals'); box.hidden = !list.length; box.innerHTML = '';
  state.pendingApprovals = list.length; setBadge();
  for (const a of list) {
    const el = document.createElement('div'); el.className = 'approval';
    const site = ['fetch_url', 'browser_open'].includes(a.tool) ? siteOf(a.args_decoded?.url || '') : '';
    const always = site ? t('Always allow {site}', {site}) : a.tool === 'web_search' ? t('Always allow web search')
      : a.routine_title ? t('Always allow for the routine "{title}"', { title: a.routine_title }) : '';
    const say = apText(a);
    const what = `<div class="what"><span class="no-i18n">${esc(say.title)}</span>${say.body ? `<div class="what-body no-i18n">${esc(say.body)}</div>` : ''}</div>${a.args_decoded && Object.keys(a.args_decoded).length && !['fetch_url', 'browser_open', 'web_search'].includes(a.tool)
        ? `<details class="what-args"><summary>${esc(t('Show the details'))}</summary><pre class="no-i18n">${esc(JSON.stringify(a.args_decoded, null, 2))}</pre></details>` : ''}`;
    const alw = always ? `<button class="btn small" data-d="always" type="button">${esc(always)}</button>` : '';
    // D5: the socle's card: a status with its icon, the request's number as a technical detail, the actions at the foot (primary last)
    el.classList.add('card');
    el.innerHTML = `<div class="approval-head"><span class="label status status-waiting">${icon('hand')}${esc(t('Waiting for approval'))}</span><span class="approval-age">${fmtTime(a.created)}</span><code class="tech no-i18n">#${a.id} · ${esc(a.tool)}</code></div>
      ${what}<div class="actions approval-actions">${alw}<button class="btn" data-d="reject" type="button">Reject</button><button class="btn btn-primary" data-d="approve" type="button">${icon('check')}Approve</button></div>`;
    el.querySelectorAll('button').forEach(b => b.onclick = async () => {
      el.querySelectorAll('button').forEach(x => x.disabled = true);
      try { const r = await post(`api/approvals/${a.id}/${b.dataset.d}`); appendMessages(r.messages); presenceBeat(); toast(b.dataset.d === 'reject' ? 'Rejected' : 'Approved'); }
      catch (e) { toast(e.message); }
      loadApprovals();
    });
    box.append(el);
  }
}

// ---- attachments ----
state.pending = [];
function renderPending(keep = true) { // keep: false when another space opens, whose own draft is about to be read
  const box = $('#pending-files'); box.hidden = !state.pending.length;
  box.innerHTML = '';
  state.pending.forEach((f, i) => {
    const c = document.createElement('span'); c.className = 'fchip' + (f.id ? '' : ' uploading');
    c.innerHTML = `${esc(f.info.name)}${f.id ? '' : ' · uploading…'} <button type="button" aria-label="Remove">×</button>`;
    c.querySelector('button').onclick = () => { state.pending.splice(i, 1); renderPending(); };
    box.append(c);
  });
  inputPlaceholder();
  if (keep) saveDraft();
}
function uploadFile(file, name, folder, replace = false, out = {}) {
  return new Promise((resolve, reject) => {
    const fd = new FormData(); fd.append('file', file, name || file.name);
    if (folder) fd.append('folder', folder);
    if (replace) fd.append('replace', '1'); // the library: a name already there gets this as its new content (a version is kept)
    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'api/files'); xhr.setRequestHeader('X-Talixio', '1');
    xhr.onload = () => { try { const d = JSON.parse(xhr.responseText); out.replaced = !!d.replaced; xhr.status < 300 ? resolve(d.file) : reject(new Error(d.error || 'Upload failed')); } catch { reject(new Error(`Upload failed (HTTP ${xhr.status})`)); } };
    xhr.onerror = () => reject(new Error('Upload failed: network error'));
    xhr.send(fd);
  });
}
async function addFiles(list) {
  for (const file of list) {
    const entry = { id: null, info: { name: file.name, kind: file.type.startsWith('image/') ? 'image' : 'file' } };
    state.pending.push(entry); renderPending();
    try { const info = await uploadFile(file, file.name, spaceOf(state.space).folder || ''); entry.id = info.id; entry.info = info; }
    catch (e) { state.pending.splice(state.pending.indexOf(entry), 1); toast(e.message); }
    renderPending();
  }
}
