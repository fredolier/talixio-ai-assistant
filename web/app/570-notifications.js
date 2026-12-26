// The notifications page, what another app or a shortcut opened.

// ---- notifications: everything sent to the phone and the other channels, kept in the app ----
/** The text of a notice. The whole notice is one link: an address in its text stays text, since a link inside a link breaks both. */
const notifBody = text => md(text).replace(/<a\b[^>]*>/g, '<span>').replace(/<\/a>/g, '</span>');
async function loadNotifications() {
  const d = await api('api/notifications');
  state.notifUnread = d.unread; setBadge();
  navigator.serviceWorker?.getRegistration().then(r => r?.getNotifications()).then(ns => (ns || []).forEach(n => n.close())).catch(() => {}); // seen here: off the lock screen
  const list = $('#notif-list'); list.innerHTML = '';
  $('#notif-empty').hidden = d.notifications.length > 0;
  $('#notif-all-read').disabled = !d.unread; $('#notif-clear').hidden = !d.notifications.length;
  for (const n of d.notifications) {
    const sp = n.space ? state.spaces.find(x => x.id === n.space) : null;
    const li = document.createElement('li'); li.className = 'notif' + (n.read_at ? '' : ' unread');
    li.innerHTML = `<a href="${esc(n.url)}"><div class="notif-head">${sp ? `<span class="notif-space no-i18n"><i style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i>${esc(sp.name)}</span>` : ''}<b class="no-i18n">${esc(n.title)}</b><time datetime="${new Date(n.created * 1000).toISOString()}">${fmtTime(n.created)}</time></div><div class="notif-body md no-i18n">${notifBody(n.body)}</div></a>`;
    li.querySelector('a').addEventListener('click', () => { if (!n.read_at) post('api/notifications/read', { id: n.id }).then(r => { state.notifUnread = r.unread; setBadge(); }).catch(() => {}); });
    list.append(li);
  }
}
$('#notif-all-read').onclick = async () => { try { const r = await post('api/notifications/read'); state.notifUnread = r.unread; await loadNotifications(); } catch (e) { toast(e.message); } };
$('#notif-clear').onclick = async () => {
  const b = $('#notif-clear');
  if (!b.dataset.sure) { b.dataset.sure = '1'; b.textContent = 'Clear all?'; setTimeout(() => { delete b.dataset.sure; b.textContent = 'Clear'; }, 4000); return; }
  delete b.dataset.sure; b.textContent = 'Clear';
  try { await post('api/notifications/clear'); state.notifUnread = 0; await loadNotifications(); } catch (e) { toast(e.message); }
};

/**
 * 1.265.0: Talixio installed and already open, then opened by a link (a scanned QR code, a mail) or a shortcut: the browser
 * only brings the window to the front and gives the address here (manifest.json, launch_handler: focus-existing). Without
 * this, nothing happened. The window's own first address comes too: it is where the page is already.
 */
let launchSeen = false;
function launched(target) {
  const first = !launchSeen; launchSeen = true;
  const u = new URL(target, document.baseURI);
  if (u.origin !== location.origin || (first && u.href === OPENED_AT) || u.searchParams.get('source') === 'app') return; // the icon: where the person was
  if (u.pathname !== location.pathname || $('#shell').hidden || u.hash.startsWith('#pair=')) { // another assistant, or not signed in yet: the page opens anew
    const same = u.pathname + u.search === location.pathname + location.search;
    location.href = u.href; if (same) location.reload();
    return;
  }
  history.replaceState(null, '', u.pathname + u.search + location.hash);
  if (u.hash) location.hash = u.hash;
  handleLaunch();
}
window.launchQueue?.setConsumer(p => { if (p.targetURL) launched(p.targetURL); });

/** Shared from another app, or launched from a shortcut. */
async function handleLaunch() {
  const params = new URLSearchParams(location.search);
  const token = params.get('share');
  // back from a sign-in page: the address says only which one; its message is read once from the server, so a link made
  // elsewhere (?google=any words) cannot show its own text in the app (audit, lot 6)
  const back = ['google', 'microsoft', 'mcp', 'spotify'].find(k => params.has(k));
  if (back) {
    history.replaceState(null, '', './#settings');
    post('api/oauth/back', {}).then(r => { if (r?.for === back) oauthBack(back, String(r.msg || ''), r.purpose || ''); }).catch(() => {});
  }
  if (params.has('connector')) { // "▶ Install" in the FAQ connector list (opens here in a new tab)
    history.replaceState(null, '', location.pathname + location.hash);
    installFromLink(params.get('connector'), params.get('name'), (params.get('headers') || '').split(',').filter(Boolean)).catch(e => toast(e.message));
  }
  // the address without its query, in this assistant's folder (/fred-work/), never the site's root: the next reload
  // or sign-in would open the bare domain
  if (params.has('share') || params.has('action') || params.has('source') || params.has('go')) history.replaceState(null, '', location.pathname + location.hash);
  // 1.100.0: come here from another assistant's sign-in page ("Come in through it"): signed in here, send a ticket back
  const go = params.get('go');
  if (go && (state.assistants || []).some(a => a.id === go)) { openAssistant(go); return; }
  if (token) {
    // a share is only looked at first: nothing is stored nor written in the message box before the user says yes
    // (a link to /?share=… can come from somewhere else than this browser's share sheet)
    try {
      const p = await post('api/share/claim', { token, peek: true });
      const names = p.files.map(f => f.name);
      const what = names.length ? t(names.length === 1 ? '1 shared file: add it?' : '{n} shared files: add them?', { n: names.length }) : t('Shared text: add it to your message?');
      location.hash = '#chat';
      banner(`${what}${names.length ? ' ' + names.join(', ') : p.text ? ' ' + Array.from(p.text).slice(0, 80).join('') : ''}`, t('Add'), async () => {
        banner('');
        try {
          const d = await post('api/share/claim', { token });
          if (d.text) { $('#input').value = d.text; autosize(); }
          for (const f of d.files) { state.pending.push({ id: f.id, info: f }); }
          renderPending();
          toast(d.skipped ? `${d.skipped} file(s) were too large to share this way (max ${d.max_mb} MB): attach them with the paperclip.` : 'Shared content ready: add a message if you like, then send.');
          $('#input').focus();
        } catch (e) { toast(e.message); }
      });
    } catch (e) { toast(e.message); }
  }
  if (params.get('action') === 'capture') { location.hash = '#chat'; openCapture(); }
  if (params.get('action') === 'record') {
    location.hash = '#chat';
    banner('Ready to record a meeting.', 'Start recording', () => { banner(''); startRecording(); });
  }
}
