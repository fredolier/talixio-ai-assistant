// Signing in with Claude, moving to another server, Spotify, Google, Outlook.

// ---- signing in with Claude (Claude Code's own sign-in, driven from here) ----
async function claudeSignIn() {
  const d = $('#claude-dialog');
  $('#cl-link').hidden = true; $('#cl-wait').hidden = false; $('#cl-wait').textContent = t('Preparing the link…');
  $('#cl-state').textContent = ''; $('#cl-code').value = ''; $('#cl-form').querySelector('button').disabled = false;
  $('#cl-close').onclick = () => d.close();
  let ready = false;
  $('#cl-form').onsubmit = async e => {
    e.preventDefault();
    if (!ready) return;
    const b = $('#cl-form').querySelector('button'); b.disabled = true; $('#cl-state').textContent = t('Checking with Claude…');
    try {
      await post('api/claude-login/code', { code: $('#cl-code').value.trim() });
      d.close(); toast('Connected: the assistant now uses your Claude plan.'); refreshStatus();
      if (!$('#view-settings').hidden) loadSettings();
    } catch (err) { $('#cl-state').textContent = err.message; b.disabled = false; }
  };
  d.showModal();
  try { const { url } = await post('api/claude-login/start'); $('#cl-link').href = url; $('#cl-link').hidden = false; $('#cl-wait').hidden = true; ready = true; }
  catch (e) { $('#cl-wait').textContent = e.message; }
}
$('#setup-claude').onclick = claudeSignIn;

// ---- moving to another server ----
async function loadTransfer() {
  const t = await api('api/transfer'), box = $('#transfer-state');
  const last = t.last_export ? `<p class="muted">${esc(window.t(t.last_export.final ? 'Last copy (final) on {date}' : 'Last copy on {date}', { date: fmtTime(t.last_export.ts) }))}${t.last_export.ok ? '' : ' · ' + esc(window.t('interrupted'))}</p>` : '';
  box.innerHTML = (t.code_active ? `<p>${esc(window.t('A transfer code is active until {date}.', { date: fmtTime(t.code_expires) }))} <button class="btn small btn-quiet danger" data-a="cancel" type="button">Cancel it</button></p>` : '') + last;
  box.querySelector('[data-a=cancel]')?.addEventListener('click', async () => { await post('api/transfer/cancel'); loadTransfer(); });
}
$('#transfer-code').onclick = async () => {
  try {
    const r = await post('api/transfer/code');
    $('#transfer-state').innerHTML = `<p>${esc(t('Give these two to the new server (the code is shown only now):'))}</p>
      <p>${esc(t('Address'))}: <code>${esc(r.url || location.origin + location.pathname.replace(/\/$/, ''))}</code></p>
      <p>${esc(t('Code'))}: <code>${esc(r.code)}</code> <button class="btn small" data-a="copy" type="button">Copy</button></p>`;
    $('#transfer-state [data-a=copy]').onclick = () => copyText(r.code);
  } catch (e) { toast(e.message); }
};
/** A copy on its way here, or the old server after a move: say so above the conversation. */
function renderPaused(p) {
  const el = $('#paused');
  el.hidden = !p;
  if (!p) return;
  el.innerHTML = p.reason === 'moved'
    ? `<b>${esc(t('This assistant has moved'))}</b> <span>${esc(t('to {url}. Here it no longer answers channels or runs routines.', { url: p.url || '?' }))}</span>`
      + (p.url ? ` <a class="btn small btn-primary" href="${esc(p.url)}">${esc(t('Open the new one'))}</a>` : '')
    : `<b>${esc(t('Copy from {url}', { url: p.url || '?' }))}</b> <span>${esc(t('Paused: no channels, no routines, so the two never answer the same messages.'))}</span> <button class="btn small" data-a="resume" type="button">Use this one</button>`;
  el.querySelector('[data-a=resume]')?.addEventListener('click', async e => {
    const b = e.currentTarget;
    if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = t('Sure? Pause the old one first'); return; }
    try { await post('api/transfer/resume'); toast('This assistant is active.'); refreshStatus(); } catch (err) { toast(err.message); }
  });
}

// ---- Spotify ----
function showSpotify(g) {
  state.setAcc = { ...state.setAcc, spotify: !!g.connected }; setAccounts();
  $('#spotify-badge').textContent = g.connected ? `· connected${g.name ? ' as ' + g.name : ''}` : g.configured ? '· not connected' : '· not set up';
  $('#spotify-redirect').textContent = g.redirect;
  $('#spotify-status').innerHTML = g.connected
    ? `<p class="small">Connected${g.name ? ' as <b>' + esc(g.name) + '</b>' : ''}.${g.premium === false ? ' <b>This account is not Premium</b>: Spotify only lets Premium accounts be controlled; the assistant will give you buttons to open Spotify instead.' : ''}</p>`
      + (g.error ? `<p class="small error">${esc(g.error)}</p>` : `<p class="muted small">${g.devices.length ? 'Devices available now: ' + g.devices.map(esc).join(', ') : 'No device right now: open Spotify on your phone and it will appear.'}</p>`)
    : '';
  $('#spotify-steps').hidden = g.connected;
  $('#spotify-connect').hidden = g.connected; $('#spotify-disconnect').hidden = !g.connected;
  $('#spotify-connect').disabled = !g.configured; $('#spotify-connect').title = g.configured ? '' : 'Fill in the client ID and secret first (step 3)';
}
async function loadSpotify() { try { showSpotify(await api('api/spotify')); } catch {} }
async function loadLegifrance() {
  try { const g = await api('api/legifrance'); state.setAcc = { ...state.setAcc, legifrance: !!g.configured }; setAccounts();
    $('#legifrance-badge').textContent = g.configured ? t('· keys set') : t('· EU law ready, French law needs PISTE keys'); } catch {}
}
$('#legifrance-test').onclick = async () => {
  const b = $('#legifrance-test'), out = $('#legifrance-status'); b.disabled = true; out.textContent = t('Testing…'); out.className = 'small muted';
  try { const r = await post('api/legifrance/test'); out.textContent = '✓ ' + r.message; out.className = 'small'; }
  catch (e) { out.textContent = e.message; out.className = 'small error'; }
  b.disabled = false; loadLegifrance();
};
$('#spotify-copy').onclick = () => copyText($('#spotify-redirect').textContent);
$('#spotify-connect').onclick = async () => { try { location.href = (await post('api/spotify/connect')).url; } catch (e) { toast(e.message); } };
$('#spotify-disconnect').onclick = async () => { try { showSpotify(await post('api/spotify/disconnect')); toast('Spotify disconnected.'); } catch (e) { toast(e.message); } };

// ---- Google Calendar ----
function showGoogle(g) {
  state.setAcc = { ...state.setAcc, google: !!g.connected }; setAccounts();
  $('#google-badge').textContent = g.connected ? `· connected${g.email ? ' as ' + g.email : ''}` : g.configured ? '· not connected' : '· not set up';
  $('#google-redirect').textContent = g.redirect;
  $('#google-status').innerHTML = g.connected
    ? `<p class="small">Reads ${g.calendars.length ? esc(g.calendars.join(', ')) : 'your calendars'}; adds events to your main calendar after your approval.</p>${g.error ? `<p class="error small">${esc(g.error)}</p>` : ''}`
    : '';
  $('#google-steps').hidden = g.connected; simpleReady('google', g);
  $('#google-connect').hidden = g.connected; $('#google-disconnect').hidden = !g.connected;
  $('#google-connect').disabled = !g.configured; $('#google-connect').title = g.configured ? '' : 'Fill in the client ID and secret first (step 5)';
}
async function loadGoogle() { try { showGoogle(await api('api/google')); } catch {} }
$('#google-copy').onclick = () => copyText($('#google-redirect').textContent);
$('#google-connect').onclick = async () => { try { location.href = (await post('api/google/connect')).url; } catch (e) { toast(e.message); } };
$('#google-disconnect').onclick = async () => { try { showGoogle(await post('api/google/disconnect')); toast('Google Calendar disconnected.'); } catch (e) { toast(e.message); } };

// ---- Outlook (Microsoft Graph) ----
function showMicrosoft(g) {
  state.setAcc = { ...state.setAcc, outlook: !!g.connected }; setAccounts();
  state.microsoft = g; showMsMail();
  $('#microsoft-badge').textContent = g.connected ? `· connected${g.email ? ' as ' + g.email : ''}` : g.configured ? '· not connected' : '· not set up';
  $('#microsoft-redirect').textContent = g.redirect;
  $('#microsoft-status').innerHTML = g.connected ? '<p class="small">Reads your Outlook calendar; adds events to it after your approval.</p>' : g.error ? lastError(g.error, 'Last sign-in failed') : '';
  $('#microsoft-steps').hidden = g.connected; simpleReady('microsoft', g);
  $('#microsoft-connect').hidden = g.connected; $('#microsoft-disconnect').hidden = !g.connected;
  $('#microsoft-connect').disabled = !g.configured; $('#microsoft-connect').title = g.configured ? '' : 'Fill in the application ID and secret first (step 5)';
}
async function loadMicrosoft() { try { showMicrosoft(await api('api/microsoft')); } catch {} }
$('#microsoft-copy').onclick = () => copyText($('#microsoft-redirect').textContent);
$('#microsoft-connect').onclick = async () => { try { location.href = (await post('api/microsoft/connect')).url; } catch (e) { toast(e.message); } };
$('#microsoft-disconnect').onclick = async () => { try { showMicrosoft(await post('api/microsoft/disconnect')); toast('Outlook disconnected.'); } catch (e) { toast(e.message); } };
