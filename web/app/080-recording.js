// Voice notes, meeting recordings, dictation in any field.

// ---- voice notes and meeting recordings ----
// Since 1.41.0 a recording is sent to the server every few seconds while it is made: a closed tab, a dead battery or a lost
// network loses at most the last seconds, and the recording is offered back the next time the app opens. All the pieces also
// stay here until the end, so if the server never got them the whole recording is uploaded at once, as before.
const rec = { media: null, chunks: [], start: 0, timer: null, wake: null, id: null, sent: 0, starting: null, lost: false, retry: 0, pumping: false };
const REC_SLICE = 5000;
function recName(kind, type) {
  const ext = (type || '').includes('mp4') ? 'm4a' : (type || '').includes('ogg') ? 'ogg' : 'webm';
  return `${kind}-${new Date().toISOString().slice(0, 16).replace(/[T:]/g, '-')}.${ext}`;
}
function recHint() {
  const h = $('#rec-hint'); if (!h) return;
  h.textContent = t(rec.lost ? 'Recording… the connection is lost: keep this page open, it is kept here' : rec.id ? 'Recording… saved as you go' : 'Recording… keep this page open');
  h.classList.toggle('rec-lost', rec.lost);
}
/** Sends the pieces not yet on the server, in order; a refused or lost piece is sent again. */
async function recPump() {
  if (rec.pumping || !rec.id) return;
  rec.pumping = true;
  try {
    while (rec.id && rec.sent < rec.chunks.length) {
      const id = rec.id, seq = rec.sent;
      let r;
      try { r = await fetch(`api/recordings/${id}/chunk?seq=${seq}`, { method: 'POST', headers: { 'X-Talixio': '1', 'Content-Type': 'application/octet-stream' }, body: rec.chunks[seq] }); }
      catch { r = null; }
      if (r && (r.ok || r.status === 409)) {
        const d = await r.json().catch(() => ({}));
        rec.sent = Math.max(0, Math.min(rec.chunks.length, Number.isInteger(d.next) ? d.next : seq + 1));
        rec.retry = 0; if (rec.lost) { rec.lost = false; recHint(); }
        continue;
      }
      if (r && (r.status === 404 || r.status === 413)) { rec.id = null; recHint(); break; } // the server lost it: the whole recording is uploaded at the end
      rec.lost = true; recHint();
      await new Promise(res => setTimeout(res, Math.min(30000, 2000 * 2 ** rec.retry++)));
    }
  } finally { rec.pumping = false; }
}
async function startRecording(opts = {}) {
  if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) { toast('Recording needs a recent browser over HTTPS.'); return; }
  let stream;
  try { stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } }); }
  catch { toast('Microphone access was refused.'); return; }
  const type = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus'].find(t => MediaRecorder.isTypeSupported(t)) || '';
  rec.media = new MediaRecorder(stream, type ? { mimeType: type, audioBitsPerSecond: 32000 } : undefined);
  Object.assign(rec, { chunks: [], id: null, sent: 0, lost: false, retry: 0 });
  rec.media.ondataavailable = e => { if (e.data.size) { rec.chunks.push(e.data); recPump(); } };
  const mime = rec.media.mimeType || type || 'audio/webm';
  rec.starting = post('api/recordings', { name: recName('recording', mime), mime, folder: spaceOf(state.space).folder || '' })
    .then(d => { if (rec.media) { rec.id = d.recording.id; recHint(); recPump(); } else post(`api/recordings/${d.recording.id}/discard`).catch(() => {}); })
    .catch(() => {}); // an older server, or none: kept here and uploaded at the end
  rec.media.start(REC_SLICE); rec.start = Date.now();
  rec.live = opts.live && $('#talia-meeting') ? { seq: 0, queue: [], ok: new Set(), failed: false, last: '', mime: type } : null;
  if (rec.live) recLiveSegment(stream); // 1.221.0: Talia's meeting, transcribed as it goes
  try { rec.wake = await navigator.wakeLock?.request('screen'); } catch {}
  $('#recorder').hidden = false; $('#composer').hidden = true; recHint();
  rec.meter?.(); rec.meter = voiceMeter($('#rec-meter'), stream);
  const tick = () => { const s = Math.floor((Date.now() - rec.start) / 1000); $('#rec-time').textContent = `${Math.floor(s / 3600) ? Math.floor(s / 3600) + ':' : ''}${String(Math.floor(s / 60) % 60).padStart(Math.floor(s / 3600) ? 2 : 1, '0')}:${String(s % 60).padStart(2, '0')}`; };
  tick(); rec.timer = setInterval(tick, 1000);
}
/**
 * 1.221.0: a meeting started from Talia is also cut into standalone pieces of about 30 s (a second recorder on the same
 * microphone), each sent to be transcribed at once: the summary then starts as soon as it ends, and Talia can answer
 * « what did we decide? » during it. The recording itself is sent as before, piece by piece, and stays the reference.
 */
const LIVE_MS = () => window.TALIXIO_LIVE_MS || 30000; // a test shortens it
function recLiveSegment(stream) {
  const L = rec.live; if (!L || !rec.media) return;
  const mr = new MediaRecorder(stream, L.mime ? { mimeType: L.mime, audioBitsPerSecond: 32000 } : undefined);
  const parts = [], seq = L.seq++;
  mr.ondataavailable = e => { if (e.data.size) parts.push(e.data); };
  mr.onstop = () => { L.queue.push({ seq, blob: new Blob(parts, { type: mr.mimeType || L.mime || 'audio/webm' }), last: !rec.media }); recLivePump(); };
  mr.start(); L.mr = mr;
  L.timer = setTimeout(() => { if (mr.state !== 'inactive') mr.stop(); recLiveSegment(stream); }, LIVE_MS());
}
async function recLivePump() {
  const L = rec.live; if (!L || L.pumping) return;
  L.pumping = true;
  try {
    await rec.starting;
    while (L.queue.length && rec.live === L) {
      const { seq, blob, last } = L.queue[0];
      if (!rec.id) { L.failed = true; L.queue.shift(); continue; }
      if (last && blob.size < 2000) { L.seq = Math.min(L.seq, seq); L.queue.shift(); continue; } // the last breath of a meeting: nothing to hear
      const ext = (blob.type || '').includes('mp4') ? 'm4a' : (blob.type || '').includes('ogg') ? 'ogg' : 'webm';
      let done = false;
      for (let i = 0; i < 3 && !done; i++) {
        const fd = new FormData(); fd.append('file', blob, `live-${seq}.${ext}`); fd.append('space', String(state.space ?? 0));
        try {
          const r = await fetch(`api/recordings/${rec.id}/live?seq=${seq}`, { method: 'POST', headers: { 'X-Talixio': '1' }, credentials: 'same-origin', body: fd });
          if (r.ok) { const d = await r.json(); L.ok.add(seq); done = true; const line = String(d.text || '').trim().split('\n').pop(); if (line) { L.last = line; taliaMeetingBar(); } }
          else if (r.status === 404 || r.status === 400) break;
        } catch {}
        if (!done) await new Promise(res => setTimeout(res, 2000 * (i + 1)));
      }
      if (!done) L.failed = true;
      L.queue.shift();
    }
  } finally { L.pumping = false; }
}
/** How many live pieces the server has, all of them, or 0 (then the whole recording is transcribed, as before). */
async function recLiveCount() {
  const L = rec.live; if (!L) return 0;
  for (let i = 0; i < 240 && (L.queue.length || L.pumping || (L.mr && L.mr.state !== 'inactive')); i++) await new Promise(res => setTimeout(res, 250));
  const n = L.seq; let all = !L.failed && n > 0;
  for (let k = 0; k < n && all; k++) all = L.ok.has(k);
  return all ? n : 0;
}
function stopRecording(cancel = false) {
  return new Promise(resolve => {
    clearInterval(rec.timer); rec.meter?.(); rec.meter = null; try { rec.wake?.release(); } catch {}
    if (rec.live) { clearTimeout(rec.live.timer); if (cancel) rec.live = null; }
    $('#recorder').hidden = true; $('#composer').hidden = false;
    if (!rec.media) return resolve(null);
    rec.media.onstop = () => {
      if (rec.live?.mr && rec.live.mr.state !== 'inactive') rec.live.mr.stop(); // its last piece, before the microphone goes
      rec.media.stream.getTracks().forEach(t => t.stop());
      const b = new Blob(rec.chunks, { type: rec.media.mimeType || 'audio/webm' }); rec.media = null;
      taliaMeetingBar(); // Talia's screen: the meeting is over as soon as the microphone is
      if (cancel && rec.id) { post(`api/recordings/${rec.id}/discard`).catch(() => {}); rec.id = null; }
      resolve(b);
    };
    rec.media.stop();
  });
}
/** Waits until every piece is on the server (at most a minute); false when it is not. */
async function recFlush() {
  await rec.starting;
  for (let i = 0; i < 120 && rec.id && rec.sent < rec.chunks.length; i++) { recPump(); await new Promise(res => setTimeout(res, 500)); }
  return !!rec.id && rec.sent >= rec.chunks.length;
}
async function finishRecording(meeting) {
  const blob = await stopRecording();
  if (!blob || blob.size < 1000) { if (rec.id) post(`api/recordings/${rec.id}/discard`).catch(() => {}); rec.id = null; toast('Nothing was recorded.'); return; }
  const name = recName(meeting ? 'meeting' : 'voice-note', blob.type);
  toast(meeting ? 'Uploading the recording…' : 'Sending your voice note…');
  try {
    let info;
    const live = await recLiveCount(); rec.live = null;
    if (await recFlush()) info = (await post(`api/recordings/${rec.id}/finish`, { name, live })).file;
    else {
      if (rec.id) post(`api/recordings/${rec.id}/discard`).catch(() => {}); // what part of it got there is not needed: the whole of it is sent now
      info = await uploadFile(blob, name, spaceOf(state.space).folder || '');
    }
    rec.id = null;
    await send({ files: [info.id], shownFiles: [info], meeting });
  } catch (e) { toast(e.message); }
}
/** A recording that was interrupted (the page closed, the phone died) and saved up to then: summarise it, send it, or drop it. */
async function offerSavedRecordings() {
  const box = $('#rec-saved'); if (!box) return;
  let list = [];
  try { list = (await api('api/recordings')).recordings || []; } catch {}
  box.hidden = !list.length; box.innerHTML = '';
  for (const r of list) {
    const el = document.createElement('div'); el.className = 'rec-saved-it';
    const len = r.duration ? Math.max(1, Math.round(r.duration / 60)) + ' min' : '';
    el.innerHTML = `<span class="rec-dot" aria-hidden="true"></span><span>${esc(t('An interrupted recording was saved'))} · <span class="no-i18n">${esc(new Date(r.updated * 1000).toLocaleString())}${len ? ' · ' + esc(len) : ''}</span></span><span class="spacer"></span>
      <button class="btn small btn-quiet" type="button" data-rs="discard">${esc(t('Discard'))}</button><button class="btn small" type="button" data-rs="voice">${esc(t('Send as voice note'))}</button><button class="btn small btn-primary" type="button" data-rs="meeting">${esc(t('Summarise meeting'))}</button>`;
    el.querySelectorAll('button').forEach(b => b.onclick = async () => {
      el.querySelectorAll('button').forEach(x => x.disabled = true);
      try {
        if (b.dataset.rs === 'discard') { await post(`api/recordings/${r.id}/discard`); toast('Recording discarded'); }
        else {
          const meeting = b.dataset.rs === 'meeting';
          const info = (await post(`api/recordings/${r.id}/finish`, { name: recName(meeting ? 'meeting' : 'voice-note', r.mime) })).file;
          await send({ files: [info.id], shownFiles: [info], meeting });
        }
      } catch (e) { toast(e.message); }
      offerSavedRecordings();
    });
    box.append(el);
  }
}

// ---- dictation: speak into any text field; the recording is transcribed and never kept ----
let dictating = null;
async function toggleDictate(input, btn) {
  if (!input) return;
  if (dictating) {
    const d = dictating; dictating = null; d.words(); d.btn.classList.remove('rec'); d.btn.setAttribute('aria-pressed', 'false'); d.meter(); d.strip.remove();
    d.media.onstop = async () => {
      d.stream.getTracks().forEach(t => t.stop());
      const blob = new Blob(d.chunks, { type: d.media.mimeType || 'audio/webm' });
      if (blob.size < 800) return;
      d.btn.classList.add('busy'); d.btn.disabled = true;
      try {
        const { text } = await hearSound(blob);
        if (text) { input.value = (input.value.trim() ? input.value.replace(/\s*$/, ' ') : '') + text; input.dispatchEvent(new Event('input', { bubbles: true })); input.focus(); }
        else toast(t('Nothing was recognised.'));
      } catch (e) { toast(e.message); } finally { d.btn.classList.remove('busy'); d.btn.disabled = false; }
    };
    d.media.stop();
    return;
  }
  if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) { toast(t('Dictation needs a recent browser over HTTPS.')); return; }
  let stream;
  try { stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } }); }
  catch { toast(t('Microphone access was refused.')); return; }
  const type = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus'].find(ty => MediaRecorder.isTypeSupported(ty)) || '';
  const media = new MediaRecorder(stream, type ? { mimeType: type, audioBitsPerSecond: 32000 } : undefined);
  const chunks = []; media.ondataavailable = e => e.data.size && chunks.push(e.data);
  media.start(250); btn.classList.add('rec'); btn.setAttribute('aria-pressed', 'true');
  const strip = document.createElement('div'), row = btn.closest('.composer-row'); strip.className = 'dictating';
  if (row) row.before(strip); else btn.parentElement.after(strip);
  dictating = { input, btn, media, chunks, stream, strip, meter: voiceMeter(strip, stream, t('I am listening. Touch the microphone again when you have finished.')) };
  const words = document.createElement('p'); words.className = 'dictated no-i18n'; words.setAttribute('aria-live', 'polite'); strip.append(words);
  dictating.words = hearWhile(chunks, () => !!strip.querySelector('[data-heard]'), text => { words.textContent = text; });
  input.focus();
}
document.querySelectorAll('.dictate-btn').forEach(b => b.onclick = () => toggleDictate(document.getElementById(b.dataset.dictateFor), b));

/** The composer grows with its text, up to 40% of the window (at least 200px), then scrolls. Its height counts its
 *  border (box-sizing: border-box; 2px in a Confidential or Secret space). Hidden (another view), it has no size to
 *  measure: the observer below sizes it when it shows again, and when its width changes the line count. */
function autosize() {
  const i = $('#input'); if (!i.offsetWidth) return;
  const max = Math.max(200, Math.round(innerHeight * 0.4));
  i.style.height = 'auto';
  const h = i.scrollHeight + i.offsetHeight - i.clientHeight;
  i.style.height = Math.min(h, max) + 'px';
  i.style.overflowY = h > max ? 'auto' : 'hidden';
}
{ let w = 0; new ResizeObserver(() => { const n = $('#input').offsetWidth; if (n !== w) { w = n; if (n) autosize(); } }).observe($('#input')); }
addEventListener('resize', () => autosize());
