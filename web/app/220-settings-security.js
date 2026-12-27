// Two-step sign-in, devices, passkeys.

// ---- two-step sign-in ----
async function loadSecurity() {
  try { const s = await api('api/security'); showTotp(s.totp); showMailStep(s.mail); } catch { /* shown elsewhere */ }
}
function showTotp(on) {
  setInfo('totp', !!on);
  $('#totp-badge').textContent = on ? '· on' : '· off';
  $('#totp-off').hidden = on; $('#totp-disable').hidden = !on; $('#totp-enable').hidden = true;
}
function loadScript(src) {
  return new Promise((ok, ko) => {
    if (document.querySelector(`script[src="${src}"]`)) return ok();
    const s = document.createElement('script'); s.src = src; s.onload = ok; s.onerror = ko; document.head.append(s);
  });
}
/** A QR code as an SVG, with the white border of 4 squares the standard asks for: thinner, phones' cameras miss it on a dark page. */
async function qrSvg(text) {
  await loadScript('vendor/qrcode.js');
  const qr = qrcode(0, 'M'); qr.addData(text); qr.make();
  return qr.createSvgTag({ cellSize: 4, scalable: true });
}
$('#totp-setup').onclick = async () => {
  try {
    const d = await post('api/security/totp/setup');
    $('#totp-secret').textContent = d.secret.replace(/(.{4})/g, '$1 ').trim();
    $('#totp-link').href = d.uri;
    $('#totp-off').hidden = true; $('#totp-enable').hidden = false; $('#totp-state').textContent = '';
    try {
      $('#totp-qr').innerHTML = await qrSvg(d.uri);
    } catch { $('#totp-qr').textContent = ''; }
    $('#totp-code').focus();
  } catch (e) { toast(e.message); }
};
$('#totp-enable').onsubmit = async e => {
  e.preventDefault();
  try { await post('api/security/totp/enable', { code: $('#totp-code').value, password: $('#totp-pw').value }); $('#totp-code').value = $('#totp-pw').value = ''; showTotp(true); toast('Two-step sign-in is on.'); }
  catch (err) { $('#totp-state').textContent = err.message; }
};
$('#totp-disable').onsubmit = async e => {
  e.preventDefault();
  try { await post('api/security/totp/disable', { password: $('#totp-dis-pw').value, code: $('#totp-dis-code').value }); $('#totp-dis-pw').value = $('#totp-dis-code').value = ''; showTotp(false); toast('Two-step sign-in is off.'); }
  catch (err) { $('#totp-dis-state').textContent = err.message; }
};

// ---- the code by email (1.249.0) ----
function showMailStep(m) {
  setInfo('mailstep', m.on);
  $('#mailstep-badge').textContent = m.on ? '· on' : '· off';
  $('#mailstep-locked').hidden = !(m.on && m.locked); $('#mailstep-locked').textContent = t('Set by your administrator. The codes go to {email}.', { email: m.email });
  $('#mailstep-nomail').hidden = m.on || m.can_send;
  $('#mailstep-setup').hidden = m.on || !m.can_send; $('#mailstep-enable').hidden = true; $('#mailstep-disable').hidden = !m.on || m.locked;
  $('#mailstep-to').textContent = t('On. The codes go to {email}.', { email: m.email });
  if (!$('#mailstep-email').value) $('#mailstep-email').value = m.suggested || '';
}
$('#mailstep-setup').onsubmit = async e => {
  e.preventDefault(); const st = $('#mailstep-setup-state'), b = e.submitter; st.textContent = t('Sending…'); if (b) b.disabled = true;
  try {
    const r = await post('api/security/mail/setup', { email: $('#mailstep-email').value });
    st.textContent = ''; $('#mailstep-sent').textContent = t('A code was sent to {email}.', { email: r.email });
    $('#mailstep-setup').hidden = true; $('#mailstep-enable').hidden = false; $('#mailstep-code').focus();
  } catch (err) { st.textContent = err.message; } finally { if (b) b.disabled = false; }
};
$('#mailstep-back').onclick = () => { $('#mailstep-enable').hidden = true; $('#mailstep-setup').hidden = false; };
$('#mailstep-enable').onsubmit = async e => {
  e.preventDefault();
  try { const r = await post('api/security/mail/enable', { code: $('#mailstep-code').value, password: $('#mailstep-pw').value }); $('#mailstep-code').value = $('#mailstep-pw').value = $('#mailstep-state').textContent = ''; showMailStep(r.mail); toast(t('The code by email is on.')); }
  catch (err) { $('#mailstep-state').textContent = err.message; }
};
$('#mailstep-disable').onsubmit = async e => {
  e.preventDefault();
  try { const r = await post('api/security/mail/disable', { password: $('#mailstep-dis-pw').value }); $('#mailstep-dis-pw').value = $('#mailstep-dis-state').textContent = ''; showMailStep(r.mail); toast(t('The code by email is off.')); }
  catch (err) { $('#mailstep-dis-state').textContent = err.message; }
};

// ---- devices (1.102.0): where you are signed in, each one signed out on its own; a phone paired by QR code ----
function signedDeviceName(d) {
  return d && d.browser && d.os ? t('{browser} on {os}', { browser: d.browser, os: d.os }) : d && (d.browser || d.os) ? (d.browser || d.os) : t('Unknown device');
}
function deviceVia(d, all) {
  if (d.via === 'pair') { const by = all.find(x => x.id === d.by); return by ? t('paired from {name}', { name: signedDeviceName(by) }) : t('paired from another device'); }
  if (d.via === 'link') { const a = (state.assistants || []).find(x => x.id === d.by); return t('opened from {name}', { name: a ? a.name || a.id : d.by }); }
  if (d.via === 'earlier') return t('signed in before this list existed');
  if (d.via === 'passkey') return t('signed in with a passkey');
  return t('signed in with the password');
}
/** The devices, in both places that list them: Settings → Security and My account. */
async function loadDevices() {
  const r = await api('api/devices'), list = r.devices || [];
  const rows = list.map(d => `<li class="device${d.id === r.current ? ' current' : ''}">
    ${icon(['Android', 'iPhone', 'iPad'].includes(d.os) ? 'smartphone' : 'monitor')}
    <div class="device-main"><b class="no-i18n">${esc(signedDeviceName(d))}</b>${d.id === r.current ? ` <span class="muted small">· ${esc(t('this device'))}</span>` : ''}
      <div class="muted small">${esc(deviceVia(d, list))} · ${esc(t('last active {when}', { when: pilotAgo(d.last) }))}</div></div>
    ${d.id === r.current ? '' : `<button class="btn small btn-quiet danger" type="button" data-revoke="${esc(d.id)}">${esc(t('Sign out'))}</button>`}</li>`).join('');
  document.querySelectorAll('[data-devices]').forEach(box => { box.innerHTML = rows; });
  document.querySelectorAll('[data-devices] [data-revoke]').forEach(b => b.onclick = async () => {
    const d = list.find(x => x.id === b.dataset.revoke);
    if (!confirm(t('Sign out {name}? It will ask for the password again.', { name: signedDeviceName(d) }))) return;
    try { await post(`api/devices/${encodeURIComponent(b.dataset.revoke)}/revoke`); toast(t('Signed out.')); } catch (e) { toast(e.message); }
    devicesAgain();
  });
  document.querySelectorAll('[data-devices-others]').forEach(b => { b.hidden = list.length < 2; });
}
const devicesAgain = () => loadDevices().catch(e => toast(e.message));
const signOutOthers = async () => {
  if (!confirm(t('Sign out every device but this one? They will ask for the password again.'))) return;
  try { const r = await post('api/devices/revoke-others'); toast(t('{n} devices signed out.', { n: r.count })); } catch (e) { toast(e.message); }
  devicesAgain();
};
document.querySelectorAll('[data-devices-others]').forEach(b => { b.onclick = signOutOthers; });
const pairing = { timer: 0 };
function pairStop() { clearInterval(pairing.timer); pairing.timer = 0; }
const pairShown = on => { for (const id of ['#pair-qr', '#pair-howto', '#pair-short', '#pair-pc', '#pair-cmd-row']) $(id).hidden = !on; };
$('#pair-start').onclick = async () => {
  pairStop();
  let p; try { p = await post('api/devices/pair'); } catch (e) { toast(e.message); return; }
  const url = new URL('./#pair=' + p.token, document.baseURI).href; // the hash never reaches a server log nor a Referer
  try {
    $('#pair-qr').innerHTML = await qrSvg(url);
  } catch { $('#pair-qr').textContent = url; }
  $('#pair-short-code').textContent = p.short.replace(/(...)/, '$1 '); // typed in Talia's Android app when the camera cannot
  // 1.205.0: the same code for a PC's talia-pc (Talia's ears on Windows), as a command to paste
  $('#pair-cmd').textContent = `./talia-pc.exe pair ${new URL('./', document.baseURI).href.replace(/\/$/, '')} ${p.token}`;
  $('#pair-cmd-copy').onclick = () => navigator.clipboard?.writeText($('#pair-cmd').textContent).then(() => toast(t('Copied')), () => {});
  pairShown(true); $('#pair-box').hidden = false; $('#pair-start').textContent = t('Show a new code');
  const state_ = $('#pair-state');
  const secondsLeft = () => Math.max(0, p.expires - Math.floor(Date.now() / 1000));
  const waiting = left => { state_.textContent = t('Waiting for the phone… {n} s left', { n: left }); };
  const tick = async () => {
    const left = secondsLeft();
    let s; try { s = await api('api/devices/pair/' + p.id); } catch { return; }
    if (s.state === 'done') {
      pairStop(); pairShown(false);
      state_.textContent = t('{name} is connected.', { name: signedDeviceName(s.device) }); devicesAgain();
    } else if (s.state === 'expired' || left === 0) {
      pairStop(); pairShown(false); state_.textContent = t('The code expired. Show a new one.');
    } else waiting(left);
  };
  waiting(secondsLeft()); tick(); pairing.timer = setInterval(tick, 2000);
};
$('#pair-cancel').onclick = () => { pairStop(); $('#pair-box').hidden = true; $('#pair-qr').innerHTML = ''; $('#pair-start').textContent = t('Connect a phone or a PC'); };
window.addEventListener('hashchange', () => { if (!location.hash.startsWith('#settings')) $('#pair-cancel').click(); });

// ---- passkeys (1.108.0): the fingerprint or face instead of the password; created here, used on the sign-in page ----
const pk = {
  ok: () => !!window.PublicKeyCredential && !!navigator.credentials?.create,
  b64: buf => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''),
  bin: s => Uint8Array.from(atob(String(s).replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0)),
  // this device's own passkey (its id), remembered here so that the sign-in page offers it first
  mine: () => { try { return localStorage.getItem(LSK + 'talixio.passkey') || ''; } catch { return ''; } },
  keep: id => { try { if (id) localStorage.setItem(LSK + 'talixio.passkey', id); else localStorage.removeItem(LSK + 'talixio.passkey'); } catch {} },
};
/** The browser's words for a passkey prompt that did not finish: said plainly, nothing when the person closed it. */
function passkeyError(e) {
  if (e?.name === 'NotAllowedError' || e?.name === 'AbortError') return '';
  if (e?.name === 'InvalidStateError') return t('This device already has a passkey for this assistant.');
  if (e?.name === 'SecurityError') return t('Passkeys need the app opened at its name over HTTPS.');
  return e?.message || String(e);
}
async function passkeyCreate() {
  const o = await post('api/passkeys/options');
  const publicKey = { ...o, challenge: pk.bin(o.challenge), user: { ...o.user, id: pk.bin(o.user.id) },
    excludeCredentials: (o.excludeCredentials || []).map(c => ({ ...c, id: pk.bin(c.id) })) };
  const c = await navigator.credentials.create({ publicKey });
  const r = await post('api/passkeys', { id: c.id, clientDataJSON: pk.b64(c.response.clientDataJSON), attestationObject: pk.b64(c.response.attestationObject) });
  pk.keep(r.id);
  return r;
}
async function loadPasskeys() {
  const box = $('#passkey-list'), st = $('#passkey-state'); if (!box) return;
  let r; try { r = await api('api/passkeys'); } catch { return; }
  const list = r.passkeys || [];
  if (pk.mine() && !list.some(p => p.id === pk.mine())) pk.keep(''); // deleted, or gone with a password change
  $('#passkey-add').hidden = !pk.ok() || !r.rp;
  st.textContent = !pk.ok() ? t('This browser cannot create passkeys.') : !r.rp ? t('Passkeys need the app opened at its name over HTTPS.') : list.length ? '' : t('No passkey yet.');
  box.innerHTML = list.map(p => `<li class="device${p.id === pk.mine() ? ' current' : ''}">${icon('key-round')}
    <div class="device-main"><b class="no-i18n">${esc(signedDeviceName(p))}</b>${p.id === pk.mine() ? ` <span class="muted small">· ${esc(t('this device'))}</span>` : ''}
      <div class="muted small">${esc(t('created {when}', { when: pilotAgo(p.created) }))} · ${esc(p.last ? t('last used {when}', { when: pilotAgo(p.last) }) : t('never used'))}</div></div>
    <button class="btn small btn-quiet danger" type="button" data-pk-del="${esc(p.id)}">${esc(t('Delete'))}</button></li>`).join('');
  box.querySelectorAll('[data-pk-del]').forEach(b => b.onclick = async () => {
    const p = list.find(x => x.id === b.dataset.pkDel);
    if (!confirm(t('Delete the passkey of {name}? That device will ask for the password again.', { name: signedDeviceName(p) }))) return;
    try { await post(`api/passkeys/${encodeURIComponent(p.id)}/delete`); if (p.id === pk.mine()) pk.keep(''); toast(t('Passkey deleted.')); } catch (e) { toast(e.message); }
    loadPasskeys();
  });
}
$('#passkey-add').onclick = async () => {
  const b = $('#passkey-add'); b.disabled = true;
  try { await passkeyCreate(); toast(t('Passkey created: next time, sign in with your fingerprint or face.')); }
  catch (e) { const m = passkeyError(e); if (m) toast(m); }
  finally { b.disabled = false; loadPasskeys(); }
};
/** After signing in with the password on a device that can check a fingerprint or face: offer a passkey, once. */
async function offerPasskey() {
  if (!pk.ok() || pk.mine()) return;
  try { if (localStorage.getItem(LSK + 'talixio.passkey.offered')) return; localStorage.setItem(LSK + 'talixio.passkey.offered', '1'); } catch { return; }
  try { if (!await PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable()) return; } catch { return; }
  banner(t('Sign in with your fingerprint or face next time?'), t('Create a passkey'), async () => {
    banner('');
    try { await passkeyCreate(); toast(t('Passkey created: next time, sign in with your fingerprint or face.')); } catch (e) { const m = passkeyError(e); if (m) toast(m); }
  });
}
/** The sign-in page: « Sign in with a passkey » first when this device has one. */
function renderLoginPasskey() {
  const on = pk.ok() && !!pk.mine();
  $('#passkey-go').hidden = $('#passkey-or').hidden = !on;
  $('#login-form button[type=submit]').classList.toggle('btn-primary', !on);
  if (on && !$('#passkey-go').querySelector('.i')) $('#passkey-go').insertAdjacentHTML('afterbegin', icon('key-round'));
}
$('#passkey-go').onclick = async () => {
  $('#login-error').textContent = '';
  const btn = $('#passkey-go'); btn.disabled = true;
  try {
    const o = await post('api/passkey/options');
    const publicKey = { ...o, challenge: pk.bin(o.challenge), allowCredentials: (o.allowCredentials || []).map(c => ({ ...c, id: pk.bin(c.id) })) };
    const c = await navigator.credentials.get({ publicKey });
    const r = await post('api/passkey/login', { id: c.id, clientDataJSON: pk.b64(c.response.clientDataJSON),
      authenticatorData: pk.b64(c.response.authenticatorData), signature: pk.b64(c.response.signature) });
    await signedInNow(r);
  } catch (e) {
    if (e.status === 404) { pk.keep(''); renderLoginPasskey(); $('#password').focus(); } // none here any more: the password
    $('#login-error').textContent = e.status ? e.message : passkeyError(e);
  } finally { btn.disabled = false; }
};
