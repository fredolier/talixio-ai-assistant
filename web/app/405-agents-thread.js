// The agent board: a session's conversation, the sign that it works, and staying at the end of it (1.274.0).

const AB_SYS = ['permission', 'notice', 'end', 'stop', 'stopped'];
const AB_KIND = () => ({ started: t('started from the board'), stop: t('asked to stop'), stopped: t('stopped'), prompt: t('typed in the session'), permission: t('asks for permission'),
  notice: t('notice'), end: t('session ended'), reopened: t('resumed from the board'), queued: t('queued'), delivered: t('delivered'), file: t('sent a file') });
// a command left running in the background has ended: a note of Claude Code to itself (HarnessNote.php)
const AB_TASK = () => ({ task_done: t('Background task finished'), task_failed: t('Background task failed'), task_stopped: t('Background task stopped') });

/** Its commands and its code are folded: they are never something the person has to type. */
const abFold = html => html.replace(/<pre>[\s\S]*?<\/pre>/g, x => `<details class="ab-code"><summary>${esc(t('Commands or code, for information: nothing to do on your side'))}</summary>${x}</details>`);
function abBody(e) {
  if (e.kind === 'file') {
    let f = {}; try { f = JSON.parse(e.text) || {}; } catch {}
    const fid = +f.file || 0, name = String(f.name || 'file');
    return `<div class="ab-file">${/\.(png|jpe?g|webp|gif)$/i.test(name) && fid ? `<a class="ab-shot" href="#file/${fid}" data-file="${+fid}" data-name="${esc(name)}" data-v="${+e.id}"><img src="api/files/${fid}/thumb?v=${+e.id}" alt="${esc(name)}" loading="lazy"></a>` : ''}<span class="ab-file-name no-i18n">📄 ${esc(name)}</span> <span class="muted small no-i18n">${esc(fmtSize(+f.size || 0))} · ${esc(f.folder || '')}</span>
      <span><a class="btn small" href="api/files/${fid}/view/${encodeURIComponent(name)}" target="_blank" rel="noopener">${esc(t('Open'))}</a> <a class="btn btn-quiet small" href="api/files/${fid}/file/${encodeURIComponent(name)}?download=1" download="${esc(name)}">${esc(t('Download'))}</a></span></div>`;
  }
  if (e.kind === 'permission') return `<code class="no-i18n">${esc(e.text)}</code>`;
  if (e.who === 'agent' && e.kind === 'message') return `<div class="ab-md no-i18n">${abFold(md(e.text))}</div>`; // what the agent wrote, formatted (md escapes it first)
  return e.text ? `<div class="ab-txt no-i18n">${esc(e.text)}</div>` : '';
}
/** The conversation, one piece of HTML (one element) per line of it. last: the last line seen the time before. */
function abRows(events, s, last = 0) {
  const who = { agent: abTitle(s), you: t('You'), assistant: t('Assistant') }, kind = AB_KIND(), task = AB_TASK();
  // 1.49.1: one bubble per reply sent from here: "queued" gives way to "delivered" once the session has it, and the
  // echo Claude Code sends back (the hook's feedback, seen as a prompt; kept by boards before 1.49.1) is not shown again
  const done = events.filter(e => e.kind === 'delivered').map(e => e.who + '\n' + e.text);
  const shown = events.filter(e => {
    if (e.kind === 'prompt' && e.text.includes('Message from the user, sent from Talixio:')) return false;
    if (e.kind !== 'queued') return true;
    const i = done.indexOf(e.who + '\n' + e.text); if (i < 0) return true;
    done.splice(i, 1); return false;
  });
  const since = last ? shown.findIndex(e => +e.id > last && e.who !== 'you') : -1;
  const rows = shown.map(e => {
    if (task[e.kind]) return `<details class="ab-ev ab-sys ab-task"><summary class="ab-ev-meta muted small">${esc(task[e.kind])} · ${esc(abWhen(e.ts))}</summary>${e.text ? `<code class="no-i18n">${esc(e.text)}</code>` : ''}</details>`;
    const sys = AB_SYS.includes(e.kind), mine = !sys && (e.who === 'you' || e.who === 'assistant');
    return `<div class="ab-ev ab-${esc(e.who)} ab-k-${esc(e.kind)}${sys ? ' ab-sys' : mine ? ' ab-mine' : ''}"><span class="ab-ev-meta muted small">${esc(who[e.who] || e.who)}${kind[e.kind] ? ' · ' + esc(kind[e.kind]) : ''} · ${esc(abWhen(e.ts))}</span>${abBody(e)}</div>`;
  });
  if (since > 0) rows.splice(since, 0, `<p class="ab-since"><span>${esc(t('Since your last visit'))}</span></p>`);
  return rows;
}

// ---- what a session at work shows: for how long, on what, and its last sign of life when that is getting old
const AB_SILENT_S = 300;
function abLength(s) {
  const min = Math.floor(s / 60);
  return min < 60 ? t('{n} min', { n: min }) : t('{h} h {m}', { h: Math.floor(min / 60), m: String(min % 60).padStart(2, '0') });
}
function abSinceText(since, seen) {
  const now = Date.now() / 1000, work = now - since < 60 ? t('working') : t('working for {time}', { time: abLength(now - since) });
  return now - seen > AB_SILENT_S ? work + ' · ' + t('last sign {ago}', { ago: pilotAgo(seen) }) : work;
}
const abSince = s => `<span data-since="${+s.since}" data-seen="${+s.updated}">${esc(abSinceText(s.since, s.updated))}</span>`;
function abBusy(el, s) {
  el.hidden = s.state !== 'working';
  el.innerHTML = el.hidden ? '' : `<span class="typing" aria-hidden="true"><i></i><i></i><i></i></span><span class="ab-busy-t">${abSince(s)}</span>${s.doing ? `<span class="ab-busy-d muted no-i18n">${esc(s.doing)}</span>` : ''}`;
  abTick();
}
/** The times go on between two changes of the board. */
function abTick() {
  for (const el of document.querySelectorAll(':is(#ab, #ab-detail) [data-since]')) {
    el.textContent = abSinceText(+el.dataset.since, +el.dataset.seen);
    el.closest('.ab-busy')?.classList.toggle('silent', Date.now() / 1000 - el.dataset.seen > AB_SILENT_S);
  }
}

// ---- staying at the end: the conversation follows what is written, until you scroll up to read
const AB_NEAR_END = 60; // px
const abAtEnd = th => th.scrollHeight - th.scrollTop - th.clientHeight < AB_NEAR_END;
const abThreadEl = () => $('#ab-detail .ab-thread');
function abToEnd() {
  const th = abThreadEl(); if (!th) return;
  AB.follow = true; th.scrollTop = th.scrollHeight; abDown(false);
}
function abDown(news) {
  const b = $('#ab-detail .ab-down'); if (!b) return;
  b.hidden = !!AB.follow;
  if (AB.follow) b.classList.remove('news'); else if (news) b.classList.add('news');
  b.innerHTML = icon('chevron-down') + esc(b.classList.contains('news') ? t('New messages') : t('To the end'));
}
function abFollowWire() {
  // a scroll that comes with a new height (the keyboard, a taller reply) is not the reader's
  AB.sized = new ResizeObserver(() => { const th = abThreadEl(); if (th) { th.dataset.h = th.clientHeight; if (AB.follow) abToEnd(); } });
  $('#ab-detail').addEventListener('scroll', e => {
    const th = e.target; if (!th.matches?.('.ab-thread') || +th.dataset.h !== th.clientHeight) return;
    AB.follow = abAtEnd(th); abDown(false);
  }, true);
  $('#ab-detail').addEventListener('load', () => { if (AB.follow) abToEnd(); }, true); // a picture that came after its text
}
/** Draws what changed: the lines already there stay as they are, what is unfolded or selected in them too. */
function abDrawThread(box, rows, open) {
  const th = box.querySelector('.ab-thread');
  if (!rows.length) rows = [`<p class="muted small">${esc(t('Nothing yet.'))}</p>`];
  const had = th.rows || []; let same = 0;
  while (same < had.length && had[same] === rows[same]) same++;
  while (th.children.length > same) th.lastElementChild.remove();
  th.insertAdjacentHTML('beforeend', rows.slice(same).join(''));
  th.rows = rows;
  if (!had.length) { AB.sized.disconnect(); AB.sized.observe(th); }
  if (open || AB.follow) abToEnd(); else abDown(rows.length > had.length || same < had.length);
}
