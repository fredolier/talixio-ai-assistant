// Talia: listening, a turn, the answer read aloud.

/** Stops what Talia is doing: the recording (dropped), the voice, the hands-free loop for this turn. */
/** The Android app says when the phone's voice has finished (MainActivity.spoken). */
// taliaToggle is global already (a classic script): the app calls it for its « Speak » shortcut and the headset button
window.taliaSpokenNative = id => { if (talia.native?.id === id) { const d = talia.native.done; talia.native = null; d(); } };
function taliaHalt() {
  if (talia.rec) { const r = talia.rec; talia.rec = null; r.dropped = true; try { r.media.stop(); } catch {} clearInterval(r.watch); }
  taliaMic(true);
  if (window.speechSynthesis) speechSynthesis.cancel();
  if (talia.native) { try { window.TaliaNative.stop(); } catch {} window.taliaSpokenNative(talia.native.id); }
  if (talia.piper) { const p = talia.piper; talia.piper = null; try { p.src.stop(); } catch {} p.done(); }
  talia.stopped = true;
  taliaSet('veille');
  taliaStop(false);
}
/**
 * The answer as it is written (1.132.0): the chat's stream; each text piece goes to onText. Returns what /api/chat returns.
 */
async function taliaChat(body, onText) {
  const res = await fetch('api/chat', { method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', 'X-Talixio': '1', Accept: 'text/event-stream' }, body: JSON.stringify({ ...body, stream: true }) });
  if (res.status === 401) { showLogin(); throw new Error(t('Please sign in.')); }
  if (!res.ok || !res.body) throw new Error(t('Server error (HTTP {code})', { code: res.status }));
  if ((res.headers.get('Content-Type') || '').includes('application/json')) return res.json(); // an answer in one piece
  const reader = res.body.getReader(), dec = new TextDecoder(); let buf = '', done = null;
  while (true) {
    const { value, done: end } = await reader.read();
    if (end) break;
    buf += dec.decode(value, { stream: true });
    let i;
    while ((i = buf.indexOf('\n\n')) >= 0) {
      const block = buf.slice(0, i); buf = buf.slice(i + 2);
      const ev = (block.match(/^event: (.*)$/m) || [])[1], data = (block.match(/^data: (.*)$/m) || [])[1];
      if (!ev || !data) continue;
      const d = JSON.parse(data);
      if (ev === 'text') onText(d.text);
      else if (ev === 'tool') onText('\n\n');
      else if (ev === 'done') done = d;
      else if (ev === 'fail') throw new Error(d.error);
    }
  }
  if (!done) throw new Error(t('The connection was interrupted. The answer will appear when ready.'));
  return done;
}
/**
 * Talia speaks as the answer is written (1.132.0): each sentence of the spoken part (before « --- ») is said once it is
 * complete, while the rest is still coming. At the end, what was not said yet of the final answer is said; if the answer
 * was rewritten on the way (another model took over), nothing is said twice.
 */
function taliaSpeech() {
  let raw = '', done = 0, said = '', cut = false, chain = Promise.resolve();
  const say = s => { said = (said + ' ' + s).trim(); chain = chain.then(() => { if (talia.stopped) return; taliaSet('parle'); return taliaSay(s); }); };
  return {
    feed(delta) {
      if (cut) return;
      raw += delta;
      const parts = raw.split(/\n\s*-{3,}\s*(?:\n|$)/);
      if (parts.length > 1) cut = true;
      const head = parts[0];
      if ((head.match(/```/g) || []).length % 2) return; // inside a code block: wait for its end
      const clean = taliaSpoken(head);
      const rest = clean.slice(done);
      const m = cut ? [rest] : rest.match(/^[\s\S]*?[.!?…](?=\s)(?:[\s\S]*[.!?…](?=\s))?/);
      if (!m || !m[0].trim()) return;
      done += m[0].length;
      say(m[0].trim());
    },
    finish(final) {
      const f = String(final || '').trim();
      if (!said) say(f);
      else if (f.startsWith(said) && f.slice(said.length).trim()) say(f.slice(said.length).trim());
      return chain;
    },
  };
}
/** What is spoken of: the one thing in the list open beside Talia, else what her last cards were about. */
function taliaAbout() {
  const list = $('#talia-list'), one = list.hidden || list.dataset.kind !== 'todo' ? null : $('#talia-list-items').querySelectorAll('[data-about]');
  if (one) { talia.about = one.length === 1 ? one[0].dataset.about : ''; talia.aboutTurn = one.length === 1 ? one[0].dataset.turn : ''; }
  return talia.about || '';
}
/** The sentence heard, in one request (1.131.0): the audio goes with the request and is never kept. */
async function taliaHear(blob, ext) {
  const fd = new FormData(); fd.append('file', blob, `talia-${Date.now()}.${ext}`); fd.append('space', String(state.space ?? 0));
  const res = await fetch('api/talia/hear', { method: 'POST', body: fd, headers: { 'X-Talixio': '1' }, credentials: 'same-origin' });
  let d = {}; try { d = await res.json(); } catch {}
  if (res.status === 401) showLogin();
  if (!res.ok) throw new Error(d.error || t('Transcription failed (HTTP {code})', { code: res.status }));
  return { text: d.text || '', ms: d.ms ?? null };
}
/**
 * The microphone stays open between sentences (1.131.0): asking for it again each time cost a moment on phones. It is let
 * go 20 seconds after Talia goes idle, when you leave the page or the app, and on Stop.
 */
function taliaMic(release) {
  clearTimeout(talia.micTimer);
  if (release === 'later') { talia.micTimer = setTimeout(() => taliaMic(true), 20000); return; }
  if (release && talia.stream) { talia.stream.getTracks().forEach(tr => tr.stop()); talia.stream = null; talia.level = null; }
}
document.addEventListener('visibilitychange', () => { if (document.hidden && !talia.rec) taliaMic(true); });
window.addEventListener('hashchange', () => { if (!location.hash.startsWith('#talia') && !talia.rec) taliaMic(true); });
async function taliaTurn(r) {
  const blob = new Blob(r.chunks, { type: r.media.mimeType || 'audio/webm' });
  if (blob.size < 800 || !r.spoke) { taliaSet('veille', r.spoke ? t('Nothing was recorded. Tap and speak.') : t('Tap and speak.')); return; }
  const trial = $('#talia-trial').checked, t0 = performance.now();
  talia.heardMs = null;
  talia.stopped = false;
  taliaSet('pense', t('Transcribing…'));
  const ext = blob.type.includes('mp4') ? 'm4a' : blob.type.includes('ogg') ? 'ogg' : 'webm';
  let said = '', results = null;
  if (trial) {
    const info = await uploadFile(blob, `talia-${Date.now()}.${ext}`, '');
    results = (await post('api/talia/trial', { id: info.id, space: state.space })).results;
    said = (results.find(x => x.text) || {}).text || '';
  } else { const h = await taliaHear(blob, ext); said = h.text; talia.heardMs = h.ms; }
  const heard = performance.now() - t0;
  if (talia.stopped) return;
  const turn = talia.turnN = (talia.turnN || 0) + 1, show = () => { if (talia.shown?.turn !== turn) { taliaShow(said); talia.shown.turn = turn; } };
  if (results) show();
  if (results) for (const x of results) taliaCard(x.label, x.ms, `<p class="no-i18n">${esc(x.error || x.text || t('Nothing was recognised.'))}</p>`, x.error ? 'failed' : '');
  if (!said) { taliaSet('veille', t('Nothing was recognised.')); return; }
  $('#talia-sub').textContent = '« ' + said + ' »';
  if (taliaIsStop(said)) { await taliaStop(true); return; }
  // 1.223.0 (lot 3): « silence » quiets Talia and cancels nothing; « répète » says the last answer again (no new turn)
  if (taliaIsSilence(said)) { taliaSet('veille', t('Quiet. Nothing was cancelled.')); return; }
  if (taliaIsRepeat(said)) {
    if (!talia.lastSpoken) { taliaSet('veille', t('Nothing to repeat yet.')); return; }
    $('#talia-sub').textContent = talia.lastSpoken; taliaSet('parle'); await taliaSay(talia.lastSpoken); taliaSet('veille'); return;
  }
  const drive = taliaDriveWord(said);
  if (drive === 'on') {
    taliaDriving(true);
    const say = t('Driving mode: I tell you everything, nothing to read. Say « I have arrived » at the end.');
    $('#talia-sub').textContent = say; taliaSet('parle'); await taliaSay(say); taliaSet('veille'); return;
  }
  if (drive === 'off') { taliaDriving(false); said = t("What's waiting for me?"); }
  const meeting = taliaMeetingWord(said);
  if (meeting === 'start') { // 1.206.0 (R253): the people in the room are told it is recorded, and how it ends
    const say = t('Recording the meeting: tell everyone in the room that it is recorded. At the end, say « fin de la réunion » to me, or tap « Summarise meeting ».');
    $('#talia-sub').textContent = say; taliaSet('parle'); await taliaSay(say); taliaSet('veille');
    await startRecording({ live: true }); taliaMeetingBar(); return; // 1.221.0: it stays on Talia's screen
  }
  if (meeting === 'end') { // 1.206.0: the meeting ends by voice: summarised as with the button
    const on = !!rec.media;
    const say = on ? t('Meeting over: I summarise it, the summary comes in the chat.') : t('No meeting is being recorded.');
    $('#talia-sub').textContent = say; taliaSet('parle'); await taliaSay(say); taliaSet('veille');
    if (on) { await finishRecording(true); taliaMeetingBar(); }
    return;
  }
  taliaSet('pense');
  const t1 = performance.now();
  const speech = taliaSpeech();
  // 1.167.0: a long wait shows itself (« still thinking… 12 s ») instead of looking stuck
  const tick = setInterval(() => { const s = Math.round((performance.now() - t1) / 1000);
    if (s >= 5 && $('#talia-orb').dataset.state === 'pense') $('#talia-state').textContent = t('Still thinking… {s} s', { s }); }, 1000);
  let out;
  try { out = await taliaChat({ text: said, voice: true, drive: $('#talia-drive').checked, space: state.space, ...(taliaAbout() ? { about: talia.about, ...(talia.aboutTurn ? { about_turn: +talia.aboutTurn } : {}) } : {}), ...(rec.live && rec.id ? { live: rec.id } : {}), ...($('#talia-quick')?.checked ? { tier: 'fast' } : {}) }, d => speech.feed(d)); }
  finally { clearInterval(tick); }
  const answered = performance.now() - t1;
  if (talia.stopped) return;
  const reply = [...(out.messages || [])].reverse().find(m => m.role === 'assistant');
  const content = reply ? String(reply.content) : '';
  taliaTimes(heard, answered, reply?.meta?.model, { transcribed: talia.heardMs, first: out.timing?.first_ms });
  if (!content.trim()) { // 1.167.0: no answer came back: said, never a silent return to rest
    const say = t('No answer came back. Look in the chat: it shows the answer when it arrives, or why it failed.');
    show(); taliaCard('Talia', answered, `<p>${esc(say)} <a href="#chat">${esc(t('See it in the chat'))}</a></p>`, 'failed', { text: say, failed: true });
    taliaCheck().catch(() => {}); // 1.203.0: the check says why, when the cause is on this server
    $('#talia-sub').textContent = say; taliaSet('parle'); await taliaSay(say); taliaSet('erreur', say); return;
  }
  show();
  if (reply?.meta?.question || reply?.meta?.approval || reply?.meta?.confirm || reply?.meta?.gesture) talia.aboutTurn = reply.meta.question?.seq || '';
  if (reply?.meta?.question) talia.about = `question:${reply.meta.question.id}`; else if (reply?.meta?.approval || reply?.meta?.confirm) talia.about = `approval:${reply.meta.approval?.id ?? reply.meta.confirm}`; else if (reply?.meta?.gesture) talia.about = `gesture:${reply.meta.gesture.id}`;
  const card = taliaCard('Talia', trial ? answered : null, `<div class="no-i18n md">${md(content)}</div>`, 'talia-answer', { text: content });
  if (reply?.meta?.confirm || reply?.meta?.question || reply?.meta?.gesture || reply?.meta?.approval) talia.shown.held = true; // a decision waits: it stays
  if (reply?.meta?.confirm) taliaConfirm(card, +reply.meta.confirm);
  if (reply?.meta?.question) taliaOptions(card, reply.meta.question);
  if (reply?.meta?.approval) taliaDecision(card, reply.meta.approval);
  if (reply?.meta?.gesture) card.append(taliaGestureCard(reply.meta.gesture, () => taliaGestures().catch(() => {})));
  if (reply?.meta?.waiting === 'gesture_done') taliaGestures().catch(() => {});
  if (trial) {
    $('#talia-measure-box').hidden = false;
    const row = document.createElement('tr');
    const cells = [said, results.map(x => `${x.label} ${x.error ? '✕' : (x.ms / 1000).toFixed(1) + ' s'}`).join(' · '), (answered / 1000).toFixed(1) + ' s', ((heard + answered) / 1000).toFixed(1) + ' s'];
    for (const c of cells) { const td = document.createElement('td'); td.className = 'no-i18n'; td.textContent = c; row.append(td); }
    $('#talia-measures tbody').prepend(row);
  }
  const spoken = taliaSpoken(content);
  talia.lastSpoken = spoken;
  $('#talia-sub').textContent = spoken;
  taliaSet('parle');
  const waiting = reply?.meta?.question ? Promise.resolve('answer') : taliaWaits(); // asked while Talia speaks (1.131.0)
  await speech.finish(spoken);
  if (talia.stopped) return;
  const waits = await waiting;
  if (waits === 'stop') taliaHeld().catch(() => {}); // 1.223.0: the ten seconds, visible
  if (waits) {
    taliaSet('attend', waits === 'stop' ? t('Say « stop » to cancel.') : undefined);
    // the microphone is still open (1.131.0): a short pause lets the « your turn » tone play out before listening, so it is
    // heard, and not recorded as the start of your answer
    if ($('#talia-loop').checked) { await new Promise(res => setTimeout(res, 400)); if (!talia.stopped) await taliaListen(); }
  } else taliaSet('veille');
}
/** Records until tapped again, or, hands-free, until 1.1 s of silence after you spoke (30 s at most). */
async function taliaListen() {
  if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) { taliaSet('erreur', t('Dictation needs a recent browser over HTTPS.')); return; }
  let stream = talia.stream?.active ? talia.stream : null;
  if (!stream) {
    try { stream = talia.stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } }); talia.level = null; }
    catch { taliaSet('erreur', t('Microphone access was refused.')); return; }
  }
  if (window.speechSynthesis) speechSynthesis.cancel();
  const type = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus'].find(ty => MediaRecorder.isTypeSupported(ty)) || '';
  const media = new MediaRecorder(stream, type ? { mimeType: type, audioBitsPerSecond: 32000 } : undefined);
  const r = { media, chunks: [], stream, spoke: false, quiet: 0, started: Date.now() };
  media.ondataavailable = e => e.data.size && r.chunks.push(e.data);
  media.onstop = () => { clearInterval(r.watch); pjEar(null); if (!r.dropped) taliaTurn(r).catch(e => taliaSet('erreur', e.message)); };
  try { // the level of the voice, to find the end of the sentence (and whether anything was said at all)
    const ac = talia.ac ||= new (window.AudioContext || window.webkitAudioContext)();
    if (ac.state === 'suspended') ac.resume().catch(() => {});
    if (!talia.level) { const a = ac.createAnalyser(); a.fftSize = 1024; ac.createMediaStreamSource(stream).connect(a); talia.level = a; } // one per open microphone
    const an = talia.level;
    const buf = new Uint8Array(an.fftSize);
    r.watch = setInterval(() => {
      an.getByteTimeDomainData(buf);
      let sum = 0; for (const v of buf) sum += (v - 128) * (v - 128);
      const rms = Math.sqrt(sum / buf.length), loud = rms > 6;
      $('#talia-orb').style.setProperty('--talia-level', Math.min(1, rms / 40).toFixed(2)); // 1.220.0: the ring follows the real voice
      if (loud) { r.spoke = true; r.quiet = 0; } else r.quiet += 100;
      const hands = $('#talia-loop').checked;
      if (talia.rec === r && ((hands && r.spoke && r.quiet >= 1100) || Date.now() - r.started > 30000 || (hands && !r.spoke && Date.now() - r.started > 8000))) { talia.rec = null; media.stop(); }
    }, 100);
  } catch { r.spoke = true; } // no level to read: the tap ends the sentence
  talia.rec = r;
  media.start(250); taliaSet('ecoute'); pjEar(stream);
}
async function taliaToggle() {
  if (talia.rec) { const r = talia.rec; talia.rec = null; r.spoke = true; r.media.stop(); return; }
  if (['pense', 'parle'].includes($('#talia-orb').dataset.state)) { taliaHalt(); return; }
  await taliaListen();
}
