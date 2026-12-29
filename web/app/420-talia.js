// Talia: tones, voices, its state, its thread.

// ---- Talia (1.114.0 trial, 1.115.0 screen: J1-1, J1-2) ----
// One orb and six states (PRD R186): veille (idle), ecoute (listening), pense (thinking), parle (speaking), attend (waits for
// your answer: a request was read back to you), erreur. Four sounds: listening, thinking, waiting, error. Hands-free, the
// recording stops after a silence once you have spoken, and Talia listens again when it waits for your answer. What is
// said goes to the chat as spoken (voice: true): the answer's part before a « --- » line is read aloud, the rest shown.
const talia = { rec: null, wired: false, busy: false, ac: null };
const TALIA_STATES = { veille: 'Say « Talia », or tap the light.', ecoute: 'Listening…', pense: 'Thinking…', parle: 'Speaking…', attend: 'Your answer?', erreur: '' };
function taliaTone(state) {
  taliaBuzz(state);
  // 1.224.0 (lot 4): five sounds, « fait » added (an action really carried out); during a meeting, sounds off, vibrations only
  if (!$('#talia-sounds').checked || rec.media) return;
  const f = { ecoute: [660, 880], pense: [520], attend: [880, 660, 880], erreur: [330, 220], fait: [784] }[state];
  if (!f) return;
  try {
    const ac = talia.ac ||= new (window.AudioContext || window.webkitAudioContext)();
    f.forEach((hz, i) => {
      const o = ac.createOscillator(), g = ac.createGain(), t0 = ac.currentTime + i * 0.11;
      o.type = 'sine'; o.frequency.value = hz;
      g.gain.setValueAtTime(0, t0); g.gain.linearRampToValueAtTime(state === 'fait' ? 0.1 : 0.08, t0 + 0.02); g.gain.exponentialRampToValueAtTime(0.001, t0 + (state === 'fait' ? 0.3 : 0.22));
      o.connect(g).connect(ac.destination); o.start(t0); o.stop(t0 + 0.32);
    });
  } catch { /* no audio: the orb still shows the state */ }
}
/**
 * 1.224.0 (lot 4): vibrations, the sounds' grammar: one short = listening; two short = your turn; one long = failed; one
 * short and firm = done. The Android app vibrates natively (TaliaNative.vibrate); a browser on Android, navigator.vibrate.
 */
const TALIA_BUZZ = { ecoute: [25], attend: [25, 90, 25], erreur: [320], fait: [45] };
function taliaBuzz(state) {
  const p = TALIA_BUZZ[state]; if (!p || $('#talia-buzz')?.checked === false) return;
  try { if (window.TaliaNative?.vibrate) window.TaliaNative.vibrate(p.join(',')); else navigator.vibrate?.(p); } catch {}
  talia.buzzed = state; // the tests read what would have vibrated
}
/** An action really carried out (1.224.0): the « fait » sound and vibration. Never before the server said so. */
function taliaDone() { taliaTone('fait'); }
function taliaSet(state, text) {
  const orb = $('#talia-orb');
  if (orb.dataset.state !== state) taliaTone(state);
  orb.dataset.state = state; orb.setAttribute('aria-pressed', state === 'ecoute' ? 'true' : 'false');
  const mini = $('#talia-mini'); if (mini) { mini.dataset.state = state; mini.setAttribute('aria-pressed', state === 'ecoute' ? 'true' : 'false'); } // 1.225.0
  if (['veille', 'erreur'].includes(state)) { taliaMic('later'); try { window.TaliaNative?.wakeIdle?.(); } catch {} } // 1.164.0: the app listens for « Talia » again
  else if (state === 'ecoute') clearTimeout(talia.micTimer);
  $('#talia-state').textContent = text ?? t(TALIA_STATES[state] || '');
  pjVoice(state, $('#talia-state').textContent); // 1.301.0: spoken to from Projects
  $('#talia-send').hidden = state !== 'ecoute';
  $('#talia-stop').hidden = !['ecoute', 'pense', 'parle', 'attend'].includes(state);
  clearTimeout(talia.tidyT); // 1.222.0: back at rest, the answer goes to the day's thread after a while, unless you hold it
  if (state === 'veille' && talia.shown && !talia.shown.held) talia.tidyT = setTimeout(() => taliaTidy(), TALIA_TIDY_MS());
}
/** The part of an answer to read aloud: before a « --- » line, without Markdown, links and code. */
function taliaSpoken(text) {
  const head = String(text || '').split(/\n\s*-{3,}\s*\n/)[0];
  return head.replace(/```[\s\S]*?```/g, ' ').replace(/!\[[^\]]*\]\([^)]*\)/g, ' ').replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
    .replace(/[*_`#>|]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 1200);
}
function taliaSay(text) {
  if (!$('#talia-speak').checked || !text) return Promise.resolve();
  const voice = $('#talia-voice')?.value;
  if (voice) return taliaPiper(voice, text).catch(e => { // 1.166.0 (J0-3): the server's voice failed: the phone's, this time
    if (talia.stopped) return;
    if (!talia.voiceWarned) { talia.voiceWarned = true; toast(t('The server\'s voice did not answer ({error}): the phone\'s voice reads instead.', { error: e.message })); }
    return taliaPhone(text);
  });
  return taliaPhone(text);
}
/**
 * 1.167.0: the browser's voice for the language, chosen rather than left to the phone's default (Fred's first try: a
 * Samsung phone read French with a Spanish accent). A voice of the language itself (fr-FR before fr-CA), Google's
 * before the others, one on the device before one on the network; none of the language: the browser's choice.
 */
function taliaBrowserVoice(lang) {
  const all = window.speechSynthesis?.getVoices?.() || [], want = lang.toLowerCase(), base = want.slice(0, 2);
  const score = v => { const l = String(v.lang || '').toLowerCase().replace('_', '-');
    if (!l.startsWith(base)) return -1;
    return (l === want ? 4 : 0) + (/google/i.test(v.name + ' ' + v.voiceURI) ? 2 : 0) + (v.localService ? 1 : 0); };
  let best = null, top = -1;
  for (const v of all) { const s = score(v); if (s > top) { top = s; best = v; } }
  return top >= 0 ? best : null;
}
try { window.speechSynthesis?.getVoices(); } catch {} // the list fills late on Chrome: asked once early
/** 1.166.0 (J0-3): a Piper voice of the server: the text read there, the sound played here (the sounds' AudioContext). */
async function taliaPiper(voice, text) {
  const res = await fetch('api/talia/say', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' }, credentials: 'same-origin', body: JSON.stringify({ voice, text }) });
  if (!res.ok) { let m = `HTTP ${res.status}`; try { m = (await res.json()).error || m; } catch {} throw new Error(m); }
  const bytes = await res.arrayBuffer();
  if (talia.stopped) return;
  const ac = talia.ac ||= new (window.AudioContext || window.webkitAudioContext)();
  if (ac.state === 'suspended') await ac.resume().catch(() => {});
  const buf = await ac.decodeAudioData(bytes);
  return new Promise(done => {
    const src = ac.createBufferSource(); src.buffer = buf; src.connect(ac.destination);
    talia.piper = { src, done };
    src.onended = () => { if (talia.piper?.src === src) talia.piper = null; done(); };
    src.start();
  });
}
function taliaPhone(text) {
  if (window.TaliaNative?.ready?.()) return new Promise(done => { // the Android app (1.123.0): the phone's own voice, the WebView has none
    const id = 's' + Date.now(); talia.native = { id, done };
    window.TaliaNative.speak(text, document.documentElement.lang === 'fr' ? 'fr-FR' : 'en-US', id);
  });
  if (!window.speechSynthesis) return Promise.resolve();
  return new Promise(done => {
    const u = new SpeechSynthesisUtterance(text);
    u.lang = document.documentElement.lang === 'fr' ? 'fr-FR' : 'en-US'; u.rate = 1.05;
    const v = taliaBrowserVoice(u.lang); if (v) u.voice = v;
    u.onend = u.onerror = () => done();
    speechSynthesis.cancel(); speechSynthesis.speak(u);
  });
}
/**
 * What Talia waits for after speaking: 'answer' when a request was read back to you in the last 30 seconds (« oui » or
 * « non »), 'stop' while something you just approved aloud is held (1.116.0: « stop » still cancels it), else ''.
 */
async function taliaWaits() {
  try {
    const { approvals, held } = await api('api/approvals');
    const now = Date.now() / 1000;
    if ((approvals || []).some(a => a.read_channel === 'web' && +a.read_at > now - 30)) return 'answer';
    return (held || []).some(a => +a.hold_until > now) ? 'stop' : '';
  } catch { return ''; }
}
/** « silence », « chut », « tais-toi » alone (1.223.0): quiet, nothing cancelled. */
const taliaIsSilence = said => /^\s*(?:talia[\s,]*)?(?:silence|chut+|tais[\s-]toi|ta g[uu]eule|quiet|hush|shush)(?:[\s,]*talia)?\s*[.!]*\s*$/iu.test(said);
/** « répète », « redis » alone (1.223.0): the last answer said again. */
const taliaIsRepeat = said => /^\s*(?:talia[\s,]*)?(?:r[ée]p[èeé]te(?:[\s-]+(?:s'il te pla[iî]t|stp))?|redis(?:[\s-]+le)?|tu peux r[ée]p[ée]ter\s*\??|repeat(?: that)?|say (?:it )?again)(?:[\s,]*talia)?\s*[.!?]*\s*$/iu.test(said);
/** « stop », « arrête », « annule » alone (as Agent::isStop on the server). */
const taliaIsStop = said => /^\s*(?:talia[\s,]*)?(?:stop+|stoppe|arr[êe]te(?:[\s-]+tout)?|annule(?:[\s-]+(?:tout|ça|ca))?|cancel|halt)(?:[\s,]*talia)?\s*[.!]*\s*$/iu.test(said);
/** Mode trajet (1.116.0): « je conduis » turns it on, « je suis arrivé » off. */
function taliaDriveWord(said) {
  const x = said.toLowerCase().replace(/[.!,]/g, ' ').replace(/\s+/g, ' ').trim().replace(/^talia /, '');
  if (/^(je conduis|je prends la route|mode trajet|i'?m driving|driving mode)$/.test(x)) return 'on';
  if (/^(je suis arrivée?|fin du trajet|i'?ve arrived|i'?m here|end of the drive)$/.test(x)) return 'off';
  return '';
}
/** « mode réunion », « enregistre la réunion » (1.122.0, J2-5): the meeting recorder of the chat starts, visible there. */
function taliaMeetingWord(said) {
  const x = said.toLowerCase().replace(/[.!,]/g, ' ').replace(/\s+/g, ' ').trim().replace(/^talia /, '');
  if (/^(fin de la réunion|fin de la reunion|fin de réunion|fin de reunion|la réunion est finie|la réunion est terminée|arrête la réunion|end of the meeting|end the meeting|stop the meeting)$/.test(x)) return 'end'; // 1.206.0 (R253)
  return /^(mode réunion|enregistre la réunion|enregistre la reunion|on commence la réunion|meeting mode|record the meeting)$/.test(x) ? 'start' : '';
}
function taliaDriving(on) {
  $('#talia-drive').checked = on;
  if (on) $('#talia-loop').checked = true;
  $('#view-talia').classList.toggle('driving', on);
  taliaCtx();
}
/** 1.220.0: the one line at the top of Talia's screen: a situation that lasts (driving), else nothing. */
function taliaCtx() {
  const el = $('#talia-ctx'); if (!el) return;
  el.textContent = $('#talia-drive')?.checked ? t('Driving · nothing to look at') : '';
}
/** 1.220.0: « For you »: what waits for you (approvals, agents' questions), the count on the dock. */
function taliaTodo() { // 1.224.0: the count of « For you » (gestures included), read again at most every 10 s while Talia shows
  if (!$('#talia-todo-n') || $('#view-talia').hidden || Date.now() - (talia.todoAt || 0) < 10000) return;
  talia.todoAt = Date.now(); taliaTodoCount();
}
/** 1.220.0: Talia's settings, a sheet: everything that was under the orb (options, devices, diagnostics). */
function taliaSheet(open) {
  const sh = $('#talia-sheet'), btn = $('#talia-settings');
  sh.hidden = !open; btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  if (open) $('#talia-sheet-close').focus(); else btn.focus();
}
/** 1.220.0: the first time, « Talia on your phone and your PC » sits under the orb; « Later » puts it in the settings. */
function taliaFirst() {
  let seen = false; try { seen = localStorage.getItem('taliaGetSeen') === '1'; } catch {}
  const get = $('#talia-get'), later = $('#talia-get-later');
  if (seen || window.TaliaNative) { $('#talia-devices').append(get); later.hidden = true; $('#talia-devices-note').hidden = true; return; }
  $('#talia-first').append(get); later.hidden = false; $('#talia-devices-note').hidden = false;
  later.onclick = () => { try { localStorage.setItem('taliaGetSeen', '1'); } catch {} taliaFirst(); };
}
/** The Stop button and the word « stop » (J1-6): Talia goes quiet and the server cancels what you just approved aloud. */
async function taliaStop(spoken) {
  let out = null;
  try { out = await post('api/talia/stop', {}); } catch { /* offline: the voice is cut all the same */ }
  const said = out && (out.stopped?.length || out.gone?.length || spoken) ? out.say : '';
  if (out?.stopped?.length) document.querySelectorAll('.talia-held').forEach(c => c.dispatchEvent(new CustomEvent('talia-stopped', { detail: out.say }))); // 1.223.0
  $('#talia-sub').textContent = said || '';
  if (said) { taliaSet('parle'); await taliaSay(said); }
  taliaSet('veille', said || undefined);
}
/**
 * 1.222.0 (lot 2 of docs/design/talia/presence.md): one answer at a time. The answer shown is a « turn »: its cards come
 * up while the light steps aside into the dock; the turn before goes to the day's thread (« Earlier today », or pull the
 * screen down). Back at rest, the turn leaves for the thread after TALIA_TIDY_MS, unless you touched it or it waits for
 * your decision. The thread keeps today only, on this device.
 */
const TALIA_TIDY_MS = () => window.TALIXIO_TIDY_MS || 10000;
const TALIA_WIDE = () => matchMedia('(min-width: 1100px)').matches; // 1.225.0 (lot 5): the big screen's three zones
const taliaDay = () => new Date().toLocaleDateString('sv');
function taliaThread() {
  try { const d = JSON.parse(localStorage.getItem('taliaThread') || '{}'); return d.day === taliaDay() && Array.isArray(d.items) ? d.items : []; } catch { return []; }
}
function taliaThreadSave(items) { try { localStorage.setItem('taliaThread', JSON.stringify({ day: taliaDay(), items: items.slice(0, 40) })); } catch {} }
function taliaShow(said = '') {
  taliaTidy(true);
  const el = document.createElement('div'); el.className = 'talia-turn';
  $('#talia-results').append(el);
  talia.shown = { el, said, parts: [], held: false };
  $('#view-talia').classList.add('showing');
  if (!TALIA_WIDE()) $('#talia-dock-orb').append($('#talia-orb')); // the light steps aside, into the dock (on a big screen it never moves)
  if ($('#view-talia').hidden && !PJ.on) $('#talia-mini .talia-mini-dot').hidden = false; // 1.225.0: an answer waits on Talia's screen
  return el;
}
function taliaTidy(now = false) {
  clearTimeout(talia.tidyT);
  const s = talia.shown; if (!s) return;
  talia.shown = null;
  if (s.parts.length) { taliaThreadSave([{ at: Date.now(), said: s.said, parts: s.parts }, ...taliaThread()]); taliaBefore(); }
  if (now || matchMedia('(prefers-reduced-motion: reduce)').matches) s.el.remove();
  else { s.el.classList.add('leaving'); setTimeout(() => s.el.remove(), 220); }
  $('#view-talia').classList.remove('showing');
  $('.talia-stage').prepend($('#talia-orb')); // the light takes the centre again
}
function taliaBefore() {
  const n = taliaThread().length, b = $('#talia-before');
  b.hidden = !n; b.textContent = t('Earlier today ({n})', { n });
}
function taliaThreadOpen(open) {
  const box = $('#talia-thread');
  box.hidden = !open; $('#talia-before').setAttribute('aria-expanded', open ? 'true' : 'false');
  if (!open) { $('#talia-before').focus(); return; }
  const list = $('#talia-thread-list'); list.textContent = '';
  const items = taliaThread();
  for (const it of items) {
    const a = document.createElement('article'); a.className = 'talia-past';
    const when = new Date(it.at).toLocaleTimeString(LOCALE.length ? LOCALE : 'en-US', { hour: '2-digit', minute: '2-digit' });
    a.innerHTML = `<p class="talia-past-said small"><span class="no-i18n">${it.said ? esc('« ' + it.said + ' »') + ' · ' : ''}${esc(when)}</span></p>`
      + (it.parts || []).map(p => p.failed ? `<p class="no-i18n">${esc(p.text)}</p>` : `<div class="no-i18n md">${md(p.text)}</div>`).join('');
    list.append(a);
  }
  taliaFold(list);
  if (!items.length) list.innerHTML = `<p class="muted">${esc(t('Nothing yet today.'))}</p>`;
  $('#talia-thread h3').focus();
}
