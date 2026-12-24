// The start after sign-in, the sign-in form, the composer's and the search's wiring.

let start = startApp;
/** Asked together when the page opens, not one after the other: each wait counts on a phone far from the server. The
 *  messages are those of the space used last; another one in the address (#chat/<space>) is known only with the spaces. */
function askEarly() {
  const early = { status: api('api/status'), spaces: api('api/spaces'), id: savedSpace(), first: null };
  if (!/^#chat\/./.test(location.hash)) early.first = openingMessages(early.id);
  early.spaces.catch(() => {}); early.first?.catch(() => {}); // said by the status, which start() waits for
  return early;
}
async function startApp(early) {
  $('#login').hidden = true; $('#shell').hidden = false;
  await Promise.all([refreshStatus(await early?.status), loadSpaces(early?.spaces)]);
  renderSpaceHead(); // the assistant's name comes with the status
  const fromHash = location.hash.match(/^#chat\/([\w-]+)/);
  let sp = fromHash ? state.spaces.find(x => x.slug === fromHash[1]) : null;
  if (!sp) { const saved = savedSpace(); sp = state.spaces.find(x => x.id === saved && !x.archived); }
  const id = sp ? sp.id : 0;
  await switchSpace(id, { keepHash: !fromHash, first: early?.id === id ? early.first : null });
  loadApprovals();
  offerSavedRecordings();
  homeFirst();
  route();
  clearInterval(state.pollTimer);
  state.pollTimer = setInterval(() => { poll(); }, 4000);
  setInterval(() => refreshStatus(), 60000);
  pushSubscription().then(sub => { $('#notify-btn').hidden = !!sub || !('PushManager' in window) && !/iPhone|iPad/.test(navigator.userAgent); }).catch(() => {});
}

/** Signed in (password or passkey): the person's linked assistants open too (1.100.0: each ticket is presented in the
 *  background, a session, no page), then the app. */
async function signedInNow(r) {
  for (const o of r?.open || []) if (/^https?:\/\//.test(String(o.url || ''))) fetch(o.url, { mode: 'no-cors', credentials: 'include', cache: 'no-store', keepalive: true }).catch(() => {});
  await start(); if (!previewId) handleLaunch();
}
/** 1.249.0: the sign-in form asking for the code sent by email (d: the server's answer), or back to the password (null). */
function mailCodeStep(d, said = '') {
  const again = $('#login-form').classList.contains('mail-code');
  $('#login-form').classList.toggle('mail-code', !!d); $('#mail-code').hidden = $('#mail-code-acts').hidden = !d;
  $('#login-form label[for=login-code]').textContent = d ? t('Code sent to {email}', { email: d.by_mail }) : t('Code from your authenticator app');
  if (!d) { $('#code-row').hidden = true; $('#login-code').value = ''; return; }
  $('#login-remember-row').hidden = !d.days;
  $('#login-remember-text').textContent = t('Do not ask again in this browser for {n} days', { n: d.days });
  $('#login-error').textContent = again ? said : ''; // the first time, the label says it
}
$('#mail-code-again').onclick = async () => {
  const b = $('#mail-code-again'); b.disabled = true;
  try { await post('api/login', { password: $('#password').value, resend: true }); }
  catch (err) { $('#login-error').textContent = err.data?.by_mail ? t('A new code is on its way. Only the last one works.') : err.message; }
  $('#login-code').value = ''; $('#login-code').focus();
  setTimeout(() => { b.disabled = false; }, 30000); // MailCode::RESEND
};
$('#mail-code-back').onclick = () => { mailCodeStep(null); $('#login-error').textContent = ''; $('#password').value = ''; $('#password').focus(); };
$('#login-code').addEventListener('input', () => { // the six digits typed or filled in by the phone: no button to press
  if ($('#login-form').classList.contains('mail-code') && /^\d{6}$/.test($('#login-code').value.replace(/\s/g, '')) && !$('#login-form button[type=submit]').disabled) $('#login-form').requestSubmit();
});
$('#login-form').onsubmit = async e => {
  e.preventDefault(); $('#login-error').textContent = '';
  const btn = $('#login-form button[type=submit]'); btn.disabled = true; // 1.99.2: a tap is seen at once, and not sent twice
  let signedIn = false;
  try {
    const r = await post('api/login', { password: $('#password').value, code: $('#login-code').value, remember: $('#login-remember').checked });
    signedIn = true;
    $('#password').value = $('#login-code').value = ''; mailCodeStep(null); $('#code-row').hidden = true;
    await signedInNow(r);
    offerPasskey();
  } catch (err) {
    // 1.99.2: the password was right but the next request came back signed out: this window does not keep the session
    // cookie (seen in apps installed on a phone). Said, rather than the sign-in shown again as if nothing happened.
    $('#login-error').textContent = signedIn && err.status === 401
      ? t('The password is right, but this window does not keep the sign-in. Open the address in the browser, sign in there, then install the app again from its menu.')
      : err.message;
    if (err.data?.by_mail) mailCodeStep(err.data, err.message);
    if (err.data?.need_code) { $('#code-row').hidden = false; $('#login-code').value = ''; $('#login-code').focus(); }
  } finally { btn.disabled = false; }
};
// S3 (Q25): a sign-out the server did not do is said; the sign-in screen would have hidden a session still open there
$('#logout').onclick = async () => {
  try { await post('api/logout'); } catch (e) { if (e.status !== 401) { toast(t('Not signed out: {e}', { e: e.message })); return; } } // 401: already signed out
  showLogin();
};
$('#composer').onsubmit = e => { e.preventDefault(); if (state.sending && !composerHasContent()) stopAnswer(); else send(); };
$('#input').addEventListener('input', () => { if (state.sending) sendMode(true); });
$('#attach').onclick = () => $('#file-input').click();
$('#file-input').onchange = e => { addFiles([...e.target.files]); e.target.value = ''; };
$('#mic').onclick = startRecording;
$('#rec-cancel').onclick = () => stopRecording(true);
$('#rec-voice').onclick = () => finishRecording(false);
$('#rec-meeting').onclick = () => finishRecording(true);
$('#input').addEventListener('paste', e => { const f = [...(e.clipboardData?.files || [])]; if (f.length) { e.preventDefault(); addFiles(f); } });
['dragover', 'dragenter'].forEach(t => $('#composer').addEventListener(t, e => { e.preventDefault(); $('#composer').classList.add('drag'); }));
['dragleave', 'drop'].forEach(t => $('#composer').addEventListener(t, () => $('#composer').classList.remove('drag')));
$('#composer').addEventListener('drop', e => { e.preventDefault(); addFiles([...(e.dataTransfer?.files || [])]); });
$('#input').addEventListener('input', () => { autosize(); clearTimeout(saveDraft.t); saveDraft.t = setTimeout(saveDraft, 400); });
$('#input').addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(); } });
$('#test-notify').onclick = async () => {
  $('#test-result').textContent = 'Sending…';
  try {
    const { results } = await post('api/notify/test');
    const shown = Object.entries(results).filter(([, r]) => r === 'sent' || r.startsWith('error'));
    $('#test-result').innerHTML = shown.length ? shown.map(([k, r]) => `<div><span class="no-i18n">${esc(k)}:</span> <span>${esc(r === 'sent' ? 'sent' : r.replace(/^error: /, ''))}</span></div>`).join('')
      : esc('No notification channel is set up yet.');
    loadChannels();
  } catch (e) { $('#test-result').textContent = e.message; }
};
$('#search-form').onsubmit = e => {
  e.preventDefault();
  const q = $('#search-q').value.trim(); const box = $('#search-results');
  if (!q) { memSearchClear(); return; }
  $('#view-memory').classList.add('searching'); $('#mem-results').hidden = false;
  document.querySelectorAll('#view-memory .set-sec[data-sec]').forEach(s => { s.hidden = true; });
  const hit = r => `<div class="hit"><div class="meta"><span class="chip">${esc(r.label)}</span><span>${new Date(r.ts * 1000).toLocaleString(LOCALE, { dateStyle: 'medium', timeStyle: 'short' })}</span>${r.sim != null ? `<span>${Math.round(r.sim * 100)}% similar</span>` : ''}</div>${esc(r.text.slice(0, 600))}</div>`;
  twoPass('memory', 'api/search?q=' + encodeURIComponent(q), (results, phase, err) => {
    if (phase === 'error') { box.innerHTML = `<div class="placeholder">${esc(err.message)}</div>`; return; }
    if (!results) { box.innerHTML = searchWait('Searching…'); return; }
    box.innerHTML = (phase === 'meaning' ? searchWait('Searching by meaning…') : '') + results.map(hit).join('') + (phase === 'done' && !results.length ? '<div class="placeholder">Nothing found.</div>' : '');
  });
};
$('#search-q').addEventListener('input', e => { if (!e.target.value.trim() && !$('#mem-results').hidden) memSearchClear(); });
$('#search-q').addEventListener('keydown', e => { if (e.key === 'Escape') memSearchClear(); });
$('#search-clear').onclick = () => memSearchClear();
