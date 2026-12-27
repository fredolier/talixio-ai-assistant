// Talia: its page, meeting bar, voices, the apps to download.

async function loadTalia() {
  taliaGestures().catch(() => {});
  taliaMeetingBar();
  if (window.TaliaNative?.wakeIsOn) $('#talia-wake').checked = !!window.TaliaNative.wakeIsOn();
  taliaCtx(); talia.todoAt = Date.now(); taliaTodoCount();
  if (talia.wired) { taliaGetOpen(); return; }
  talia.wired = true;
  $('#talia-settings').innerHTML = icon('settings');
  $('#talia-todo .talia-dock-i').innerHTML = icon('inbox');
  $('#talia-goals .talia-dock-i').innerHTML = icon('gauge');
  $('#talia-todo').href = '#' + 'inbox'; // the inbox is the script's own (built by it)
  // 1.224.0 (lot 4): « For you » and « Objectives » open Talia's own lists; a click with a modifier still opens the page
  for (const [id, kind] of [['#talia-todo', 'todo'], ['#talia-goals', 'goals']]) {
    $(id).setAttribute('aria-controls', 'talia-list'); $(id).setAttribute('aria-expanded', 'false');
    $(id).onclick = e => { if (e.metaKey || e.ctrlKey || e.shiftKey || e.button) return; e.preventDefault(); taliaList(kind); };
  }
  $('#talia-list-close').onclick = () => taliaListClose();
  // Escape closes the list, even once its button was used up (the focus then falls back to the page)
  $('#view-talia').addEventListener('keydown', e => { if (e.key === 'Escape' && !$('#talia-list').hidden && $('#talia-sheet').hidden) { e.stopPropagation(); taliaListClose(); } });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('#view-talia').hidden && !$('#talia-list').hidden && $('#talia-sheet').hidden && document.activeElement === document.body) taliaListClose(); });
  try { $('#talia-buzz').checked = localStorage.getItem('taliaBuzz') !== '0'; } catch {}
  $('#talia-buzz').onchange = e => { try { localStorage.setItem('taliaBuzz', e.target.checked ? '1' : '0'); } catch {} };
  $('#talia-settings').onclick = () => taliaSheet($('#talia-sheet').hidden);
  $('#talia-sheet-close').onclick = () => taliaSheet(false);
  $('#talia-sheet').addEventListener('keydown', e => { if (e.key === 'Escape') { e.stopPropagation(); taliaSheet(false); } });
  taliaFirst();
  $('#talia-orb').onclick = () => taliaToggle().catch(e => taliaSet('erreur', e.message));
  $('#talia-stop').onclick = () => taliaHalt();
  $('#talia-drive').onchange = e => taliaDriving(e.target.checked);
  talia.offers = taliaAndroid().catch(() => {});
  taliaGetOpen();
  taliaWakeRow();
  taliaVoices().catch(() => {});
  // 1.200.0: « Quick answers »: what is said aloud goes to the fast model (Settings → Model and budget), kept on this device
  try { $('#talia-quick').checked = localStorage.getItem('taliaQuick') === '1'; } catch {}
  $('#talia-quick').onchange = e => { try { localStorage.setItem('taliaQuick', e.target.checked ? '1' : '0'); } catch {} };
  $('#talia-check').onclick = () => taliaCheck().catch(e => toast(e.message));
  // 1.222.0: the day's thread: « Earlier today », or pull the screen down from the top; Escape closes it
  taliaBefore();
  $('#talia-before').onclick = () => taliaThreadOpen($('#talia-thread').hidden);
  $('#talia-thread-close').onclick = () => taliaThreadOpen(false);
  $('#talia-thread').addEventListener('keydown', e => { if (e.key === 'Escape') { e.stopPropagation(); taliaThreadOpen(false); } });
  const hold = () => { if (talia.shown) { talia.shown.held = true; clearTimeout(talia.tidyT); } };
  for (const ev of ['pointerdown', 'focusin', 'wheel']) $('#talia-results').addEventListener(ev, hold, { passive: true });
  let pull = null;
  $('#view-talia').addEventListener('touchstart', e => { pull = (document.scrollingElement.scrollTop || 0) <= 0 && $('#view-talia').scrollTop <= 0 ? e.touches[0].clientY : null; }, { passive: true });
  $('#view-talia').addEventListener('touchmove', e => {
    if (pull != null && e.touches[0].clientY - pull > 80 && $('#talia-thread').hidden && taliaThread().length) { pull = null; taliaThreadOpen(true); }
  }, { passive: true });
}
/** 1.206.0 (R253): while a meeting is recorded, Talia's screen says so, and how to end it. */
function taliaMeetingBar() {
  const el = $('#talia-meeting'); if (!el) return;
  el.hidden = !rec.media;
  const live = $('#talia-meeting-live'); // 1.221.0: the last line transcribed, as the meeting goes
  live.hidden = !rec.media || !rec.live?.last; live.textContent = rec.live?.last || '';
}
/** 1.167.0: how long hearing and answering took, and the version, under the orb: what to tell when it feels slow. */
function taliaTimes(heard, answered, model, more = {}) {
  const el = $('#talia-times'); if (!el) return;
  el.hidden = false;
  const s = ms => (ms / 1000).toFixed(1);
  // 1.203.0: where the wait went: the transcription alone (the rest of « heard » is the sending), and the first word
  el.textContent = t('Heard in {h} s · answered in {a} s', { h: s(heard), a: s(answered) })
    + (more.transcribed != null ? ' · ' + t('transcription {s} s', { s: s(more.transcribed) }) : '')
    + (more.first != null ? ' · ' + t('first word at {s} s', { s: s(more.first) }) : '')
    + (model ? ' · ' + model : '') + (state.status?.version ? ' · ' + state.status.version : '');
}
/** 1.203.0: « Check Talia »: the server's answer, row by row (what to change when one is the cause). */
async function taliaCheck() {
  const q = new URLSearchParams({ space: String(state.space ?? 0), quick: $('#talia-quick')?.checked ? '1' : '' });
  const { rows } = await api('api/talia/check?' + q), ul = $('#talia-check-list');
  ul.innerHTML = (rows || []).map(r => `<li class="${esc(r.state)} no-i18n" data-key="${esc(r.key)}"><b>${esc(r.label)}</b> <span class="no-i18n">${esc(r.value)}</span>${r.hint ? `<p class="no-i18n">${esc(r.hint)}</p>` : ''}</li>`).join('');
  ul.hidden = false;
}
/** 1.166.0 (J0-3): the voice that reads the answers: this phone's, or one of the server's Piper voices; kept on this device. */
async function taliaVoices() {
  const { voices } = await api('api/talia/voices'), sel = $('#talia-voice');
  const lang = document.documentElement.lang === 'fr' ? 'fr' : 'en';
  const list = (voices || []).slice().sort((a, b) => (b.lang.startsWith(lang) - a.lang.startsWith(lang)) || a.id.localeCompare(b.id));
  sel.innerHTML = `<option value="">${esc(t('This phone\'s voice'))}</option>` + list.map(v => `<option value="${esc(v.id)}" class="no-i18n">${esc(v.name)} · ${esc(v.lang)}</option>`).join('');
  let saved = ''; try { saved = localStorage.getItem('taliaVoice') || ''; } catch {}
  sel.value = list.some(v => v.id === saved) ? saved : '';
  $('#talia-voice-row').hidden = !list.length;
  sel.onchange = () => { try { localStorage.setItem('taliaVoice', sel.value); } catch {} talia.voiceWarned = false; };
}
/** 1.164.0 (J6-1): in the Android app, the wake word « Talia », listened for on the phone by the app (WakeService). */
function taliaWakeRow() {
  const n = window.TaliaNative;
  if (!n?.wakeSupported?.()) return;
  $('#talia-wake-row').hidden = false;
  $('#talia-wake').checked = !!n.wakeIsOn();
  $('#talia-wake').onchange = e => { n.wake(e.target.checked); setTimeout(() => { $('#talia-wake').checked = !!n.wakeIsOn(); }, 3000); };
}
/** « 1.10.0 » > « 1.9.3 » */
const newerVersion = (a, b) => { const x = String(a).split('.').map(Number), y = String(b).split('.').map(Number); for (let i = 0; i < 3; i++) if ((x[i] || 0) !== (y[i] || 0)) return (x[i] || 0) > (y[i] || 0); return false; };
/**
 * The Android app (1.126.1, J6-3): on an Android phone in the browser, a link to the APK this server holds; in the app, the
 * update when the server holds a newer version.
 */
async function taliaAndroid() {
  const box = $('#talia-android');
  const info = await api('api/talia/app');
  if (!window.TaliaNative) await taliaGet(info).catch(() => {}); // 1.219.0: where to get Talia, on the phone and the PC
  if (!info.available) return;
  const mine = window.TaliaNative?.version?.() || '';
  const link = text => `<a href="api/talia/app.apk" download>${esc(text)}</a>`;
  if (mine && newerVersion(info.version, mine)) box.innerHTML = link(t('Update Talia for Android to version {v}', { v: info.version }));
  else if (!mine && /Android/i.test(navigator.userAgent)) box.innerHTML = link(t('Get Talia for Android (version {v})', { v: info.version }));
  else return;
  box.hidden = false;
}

/** 1.265.0: in the Android app, a way to change the assistant's address, on Talia's settings and on the sign-in page. */
if (window.TaliaNative?.changeAddress) document.querySelectorAll('.talia-address').forEach(b => { b.hidden = false; b.onclick = () => window.TaliaNative.changeAddress(); });

/**
 * 1.219.0: « Talia on your phone and your PC », on Talia's screen: the Android app (on a computer, a QR code to open this
 * on the phone), talia-pc.exe and the command that connects it. 1.258.0: a file this server does not hold yet is taken at
 * the press of the same button, then downloaded.
 */
const TALIA_GET = {
  app: { box: '#talia-get-android', take: 'api/talia/app', href: 'api/talia/app.apk', label: 'Download Talia for Android', ready: 'Download Talia for Android (version {v})', then: taliaGetAndroid },
  pc: { box: '#talia-get-pc', take: 'api/talia/pc', href: 'api/talia/pc.exe', label: 'Download talia-pc.exe', ready: 'Download talia-pc.exe (version {v})', then: taliaGetPc },
};
async function taliaGet(app) {
  const pc = await api('api/talia/pc').catch(() => ({ available: false }));
  taliaGetPart('app', app); taliaGetPart('pc', pc);
  $('#talia-get').hidden = simpleOn() && ![app, pc].some(x => x.available || x.can); // nothing this person could do about it
}
function taliaGetPart(what, x) {
  const g = TALIA_GET[what], box = $(g.box), size = n => Math.max(1, Math.round(n / 1048576)) + ' MB';
  if (x.available) box.innerHTML = `<a class="btn small btn-primary" href="${g.href}" download>${esc(t(g.ready, { v: x.version }))}</a> <span class="muted no-i18n">${esc(size(x.size))}</span>`;
  else if (x.can) {
    box.innerHTML = `<button class="btn small btn-primary" type="button">${esc(t(g.label))}</button> <span class="muted" role="status"></span>`;
    box.querySelector('button').onclick = e => taliaGetTake(what, e.target, box.querySelector('[role=status]'));
  } else { box.innerHTML = `<p class="muted">${esc(t('Not on this server yet.'))} <span class="no-i18n tech-only">${esc(x.why || '')}</span></p>`; return; }
  g.then(box);
}
/** The server takes the file (a few seconds), then the download starts by itself; the link stays, to start it again. */
async function taliaGetTake(what, button, say) {
  button.disabled = true; say.textContent = t('Your server is preparing it: a few seconds.');
  try {
    taliaGetPart(what, await post(TALIA_GET[what].take));
    $(TALIA_GET[what].box + ' a[download]').click();
  } catch (e) { button.disabled = false; say.textContent = e.message; }
}
function taliaGetAndroid(box) {
  const onPhone = /Android/i.test(navigator.userAgent), address = new URL('./', document.baseURI).href.replace(/\/$/, '');
  box.insertAdjacentHTML('beforeend', (onPhone ? '' : `<p class="muted">${esc(t('On your phone: scan this code, sign in, then tap the same button there.'))}</p><div id="talia-get-qr" class="qr talia-get-qr"></div>`)
    + `<ol class="talia-get-steps"><li>${esc(t('Open the downloaded file, and allow installs from this browser when Android asks.'))}</li>`
    + `<li>${esc(t('A Samsung may refuse: turn off Settings → Security and privacy → Auto Blocker, install, then turn it on again.'))}</li>`
    + `<li>${esc(onPhone ? t('Once it is installed, connect it to your assistant with this button.') : t('Open Talia and scan the code of Settings → Security → Connect a phone.'))}`
    + (onPhone ? ` <button class="btn small" type="button" data-pair>${esc(t('Connect Talia on this phone'))}</button>` : '') + `</li>`
    + `<li>${esc(t('If Talia asks for the address:'))} <code class="no-i18n">${esc(address)}</code> <button class="btn small btn-quiet" type="button" data-copy>${esc(t('Copy'))}</button></li></ol>`);
  if (onPhone) box.querySelector('[data-pair]').onclick = () => taliaPairHere(address);
  box.querySelector('[data-copy]').onclick = () => navigator.clipboard?.writeText(address).then(() => toast(t('Copied')), () => {});
  if (!onPhone) qrSvg(new URL('./#talia/get', document.baseURI).href).then(svg => { $('#talia-get-qr').innerHTML = svg; }).catch(() => { /* without the code, the steps still say where to go */ });
}
/**
 * The app on this same phone, which cannot scan its own screen: a one-use code handed to it. The link names the app's
 * package, so no other app can take the code; the app shows the address and asks before it connects.
 */
async function taliaPairHere(address) {
  let p; try { p = await post('api/devices/pair'); } catch (e) { toast(e.message); return; }
  const extra = (k, v) => `S.${k}=${encodeURIComponent(v)};`;
  const a = document.createElement('a');
  a.href = 'intent://pair#Intent;scheme=talia;package=com.talixio.talia;' + extra('address', address) + extra('code', p.token)
    + extra('browser_fallback_url', new URL('./#talia/get', document.baseURI).href) + 'end';
  document.body.append(a); a.click(); a.remove();
}
function taliaGetPc(box) {
  box.insertAdjacentHTML('beforeend', `<ol class="talia-get-steps"><li>${esc(t('Open the downloaded file. If Windows protects your PC: More info, then Run anyway.'))}</li>`
    + `<li>${esc(t('This page opens again and asks whether to connect this PC: accept. Nothing to type.'))}</li>`
    + `<li>${esc(t('Leave its window open, and say « Talia ».'))}</li></ol>`
    + `<p>${esc(t('This page did not open?'))} <button id="talia-pc-connect" class="btn small btn-quiet" type="button">${esc(t('Connect by hand'))}</button></p>`
    + `<p class="muted">${esc(t('It listens for « Talia » on the PC\'s microphone and answers aloud; nothing leaves the PC before the word.'))}</p>`);
  $('#talia-pc-connect').onclick = async () => {
    let p; try { p = await post('api/devices/pair'); } catch (e) { toast(e.message); return; }
    $('#talia-pc-cmd').textContent = `./talia-pc.exe pair ${new URL('./', document.baseURI).href.replace(/\/$/, '')} ${p.token}`;
    $('#talia-pc-pair').hidden = false;
  };
  $('#talia-pc-copy').onclick = () => navigator.clipboard?.writeText($('#talia-pc-cmd').textContent).then(() => toast(t('Copied')), () => {});
}
/**
 * 1.309.0: talia-pc, started without a connection, opens this page (#talia/pc/<port>/<state>) and waits on its own PC. Once
 * the person agrees, a one-use code goes back to it, to 127.0.0.1 only, with the state it gave (desktop/talia_pc.py, Answer).
 */
async function taliaPcAsk() {
  const m = location.hash.match(/^#talia\/pc\/([1-9]\d{3,4})\/([A-Za-z0-9_-]{20,64})$/);
  history.replaceState(null, '', '#talia'); // reloaded, the page does not ask again
  if (!m || +m[1] > 65535) return;
  if (!confirm(t('Connect Talia on this PC? Accept only if you have just started talia-pc here: it will answer in your name, like this browser.'))) return;
  let p; try { p = await post('api/devices/pair'); } catch (e) { toast(e.message); return; }
  location.href = `http://127.0.0.1:${m[1]}/connect?` + new URLSearchParams({ state: m[2], code: p.token });
}
/** #talia/get (My account, Settings, the QR code): straight to the downloads, wherever « Later » put them. */
async function taliaGetOpen() {
  if (location.hash.startsWith('#talia/pc/')) return taliaPcAsk();
  if (location.hash !== '#talia/get') return;
  history.replaceState(null, '', '#talia'); // the same link touched again opens them again
  await talia.offers;
  const get = $('#talia-get'); if (get.hidden) return;
  if ($('#talia-sheet').contains(get)) taliaSheet(true);
  get.scrollIntoView({ block: 'start' });
}
