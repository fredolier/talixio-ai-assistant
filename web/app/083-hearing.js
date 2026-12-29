// What is said becomes words: a sound sent whole, or as it grows while the person still speaks.

/** The words of a sound, in one request (1.131.0): it goes with the request and is never kept. live: the person is still speaking. */
async function hearSound(blob, live = false) {
  const ext = blob.type.includes('mp4') ? 'm4a' : blob.type.includes('ogg') ? 'ogg' : 'webm';
  const fd = new FormData(); fd.append('file', blob, `said-${Date.now()}.${ext}`); fd.append('space', String(state.space ?? 0));
  const res = await fetch('api/talia/hear' + (live ? '?live=1' : ''), { method: 'POST', body: fd, headers: { 'X-Talixio': '1' }, credentials: 'same-origin' });
  let d = {}; try { d = await res.json(); } catch {}
  if (res.status === 401) showLogin();
  if (!res.ok) throw new Error(d.error || t('Transcription failed (HTTP {code})', { code: res.status }));
  return { text: d.text || '', ms: d.ms ?? null, later: !!d.later };
}

// The whole sound goes again each time (its pieces cannot be read alone), so the longer it is, the rarer: seconds, and part of its length.
const HEARING = { every: 1.5, grows: 0.35, look: 250 };
/**
 * Shows the words of a recording as it is made (1.328.0). chunks: its pieces, that MediaRecorder adds; spoke(): was a voice heard yet?
 * Only to be seen: the words that count come from the whole sound, at the end. When they cannot be had, nothing shows and nothing fails.
 * @returns what ends it
 */
function hearWhile(chunks, spoke, show) {
  const start = Date.now(); let on = true, sent = 0;
  (async () => {
    while (on) {
      await new Promise(res => setTimeout(res, HEARING.look));
      const long = (Date.now() - start) / 1000;
      if (!on || !chunks.length || !spoke() || long - sent < Math.max(HEARING.every, sent * HEARING.grows)) continue;
      sent = long;
      const heard = await hearSound(new Blob(chunks, { type: chunks[0].type }), true).catch(() => ({ later: true }));
      if (heard.later) return; // the assistant only writes down what is over, or cannot now
      if (on && heard.text) show(heard.text);
    }
  })();
  return () => { on = false; };
}
