// Talia: its page, meeting bar, voices, the apps to download.

async function loadTalia() {
  taliaGestures().catch(() => {});
  taliaMeetingBar();
  if (window.TaliaNative?.wakeIsOn) $('#talia-wake').checked = !!window.TaliaNative.wakeIsOn();
  taliaCtx(); talia.todoAt = Date.now(); taliaTodoCount();
  if (talia.wired) return;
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
  taliaAndroid().catch(() => {});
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
  if (!window.TaliaNative) taliaGet(info).catch(() => {}); // 1.219.0: where to get Talia, on the phone and the PC
  if (!info.available) return;
  const mine = window.TaliaNative?.version?.() || '';
  const link = text => `<a href="api/talia/app.apk" download>${esc(text)}</a>`;
  if (mine && newerVersion(info.version, mine)) box.innerHTML = link(t('Update Talia for Android to version {v}', { v: info.version }));
  else if (!mine && /Android/i.test(navigator.userAgent)) box.innerHTML = link(t('Get Talia for Android (version {v})', { v: info.version }));
  else return;
  box.hidden = false;
}

/**
 * 1.219.0: « Talia on your phone and your PC », on Talia's screen (Fred could not find where to get them): the Android
 * app's link (on a computer, a QR code to open this page on the phone), talia-pc.exe and the command that connects it,
 * or why either is not there yet.
 */
async function taliaGet(app) {
  const pc = await api('api/talia/pc').catch(() => ({ available: false }));
  const onPhone = /Android/i.test(navigator.userAgent), size = n => Math.max(1, Math.round(n / 1048576)) + ' MB';
  const missing = x => `<p class="muted">${esc(t('Not on this server yet.'))} <span class="no-i18n tech-only">${esc(x.why || '')}</span></p>`;
  const andro = $('#talia-get-android');
  if (app.available) {
    andro.innerHTML = `<a class="btn small" href="api/talia/app.apk" download>${esc(t('Download Talia for Android (version {v})', { v: app.version }))}</a> <span class="muted no-i18n">${esc(size(app.size))}</span>`
      + `<p class="muted">${esc(onPhone ? t('Then open the downloaded file and allow installs from this browser once.') : t('On your phone: open this page signed in (scan the code), tap the link, then open the file and allow installs from the browser once.'))}</p>`
      + (onPhone ? '' : '<div id="talia-get-qr" class="qr talia-get-qr"></div>');
    if (!onPhone) {
      try { await loadScript('vendor/qrcode.js'); const qr = qrcode(0, 'M'); qr.addData(new URL('./#talia', document.baseURI).href); qr.make(); $('#talia-get-qr').innerHTML = qr.createSvgTag({ cellSize: 3, margin: 2, scalable: true }); } catch {}
    }
  } else andro.innerHTML = missing(app);
  const pcBox = $('#talia-get-pc');
  if (pc.available) {
    pcBox.innerHTML = `<a class="btn small" href="api/talia/pc.exe" download>${esc(t('Download talia-pc.exe (version {v})', { v: pc.version }))}</a> <span class="muted no-i18n">${esc(size(pc.size))}</span>`
      + ` <button id="talia-pc-connect" class="btn small btn-quiet" type="button">${esc(t('Connect this PC'))}</button>`
      + `<p class="muted">${esc(t('It listens for « Talia » on the PC\'s microphone and answers aloud; nothing leaves the PC before the word.'))}</p>`;
    $('#talia-pc-connect').onclick = async () => {
      let p; try { p = await post('api/devices/pair'); } catch (e) { toast(e.message); return; }
      $('#talia-pc-cmd').textContent = `talia-pc pair ${new URL('./', document.baseURI).href.replace(/\/$/, '')} ${p.token}`;
      $('#talia-pc-pair').hidden = false;
    };
    $('#talia-pc-copy').onclick = () => navigator.clipboard?.writeText($('#talia-pc-cmd').textContent).then(() => toast(t('Copied')), () => {});
  } else pcBox.innerHTML = missing(pc);
  $('#talia-get').hidden = simpleOn() && !app.available && !pc.available; // nothing this person could do about it
}
