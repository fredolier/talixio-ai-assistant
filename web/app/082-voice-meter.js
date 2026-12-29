// The bars that move with the voice, beside every microphone: it has started, and it hears.

// ---- the voice meter (1.301.0) ----
// Drawn from the microphone's own sound, never an animation: when it hears nothing, nothing moves, and after a few seconds it says so.
const METER = { bars: 24, every: 70, floor: 1.5, full: 32, quiet: 4000 };
let meterAudio = null;
/** How loud the microphone is now, from 0 to 1; 0 under the noise of a silent room. */
function meterLevel(analyser, buf) {
  analyser.getByteTimeDomainData(buf);
  let sum = 0; for (const v of buf) sum += (v - 128) * (v - 128);
  const rms = Math.sqrt(sum / buf.length);
  return rms <= METER.floor ? 0 : Math.min(1, (rms - METER.floor) / (METER.full - METER.floor)) ** 0.6;
}
/**
 * Shows the meter of this microphone at the end of host. say: what is written beside it, once the sound arrives.
 * @returns what takes it away
 */
function voiceMeter(host, stream, say = '') {
  const el = document.createElement('span'); el.className = 'vmeter';
  el.innerHTML = `<span class="vmeter-bars" aria-hidden="true">${'<i></i>'.repeat(METER.bars)}</span><span class="vmeter-say" role="status">${esc(say)}</span>`;
  host.append(el);
  const bars = [...el.querySelectorAll('i')], note = el.querySelector('.vmeter-say'), past = Array(METER.bars).fill(0);
  let source, timer = 0, heard = Date.now();
  try {
    const ac = meterAudio ||= new (window.AudioContext || window.webkitAudioContext)();
    if (ac.state === 'suspended') ac.resume().catch(() => {}); // refused: the bars stay flat, the recording goes on
    const an = ac.createAnalyser(); an.fftSize = 1024; source = ac.createMediaStreamSource(stream); source.connect(an);
    const buf = new Uint8Array(an.fftSize);
    timer = setInterval(() => {
      const level = meterLevel(an, buf); past.push(level); past.shift();
      bars.forEach((b, i) => { b.style.transform = past[i] ? `scaleY(${(0.12 + past[i] * 0.88).toFixed(2)})` : ''; });
      if (level) { heard = Date.now(); el.dataset.heard = '1'; }
      const words = Date.now() - heard > METER.quiet && ac.state === 'running' ? t('I hear nothing. Is the microphone covered or muted?') : say;
      if (note.textContent !== words) { note.textContent = words; el.classList.toggle('deaf', words !== say); }
    }, METER.every);
  } catch { el.querySelector('.vmeter-bars').hidden = true; } // a browser that cannot measure it: the words are enough
  try { navigator.vibrate?.(25); } catch {}
  return () => { clearInterval(timer); try { source?.disconnect(); } catch {} el.remove(); };
}
