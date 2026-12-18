// 1.132.0 (Talia, faster): Talia speaks as the answer is written. Each complete sentence of the spoken part is said while
// the rest still comes; nothing after « --- » is said; nothing is said twice; an answer in one piece is said whole.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'fr-FR' });
  await phone.addInitScript(track);
  await phone.addInitScript(() => {
    window.__said = []; window.__mic = {};
    const fake = { speak(u) { window.__said.push({ text: u.text, at: performance.now() }); setTimeout(() => u.onend && u.onend(), 30); }, cancel() {}, getVoices: () => [] };
    Object.defineProperty(window, 'speechSynthesis', { value: fake, configurable: true });
    navigator.mediaDevices.getUserMedia = async () => {
      const ac = new AudioContext(), o = ac.createOscillator(), g = ac.createGain(), dst = ac.createMediaStreamDestination();
      o.frequency.value = 300; g.gain.value = 0; o.connect(g).connect(dst); o.start();
      window.__mic.gain = g; return dst.stream;
    };
    window.__speak = ms => { window.__mic.gain.gain.value = 0.6; setTimeout(() => { window.__mic.gain.gain.value = 0; }, ms); };
  });
  const p = await phone.newPage();
  await p.route('**/api/talia/hear', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ text: 'comment vont les projets ?' }) }));
  await p.route('**/api/approvals', r => r.request().method() === 'GET' ? r.fulfill({ contentType: 'application/json', body: '{"approvals":[]}' }) : r.continue());
  const full = 'Bonjour Fred. Tout va bien ce soir. Trois projets avancent.\n---\nDétails : le site, la sauvegarde, Talia.';
  const ev = (e, d) => `event: ${e}\ndata: ${JSON.stringify(d)}\n\n`;
  let mode = 'stream';
  await p.route('**/api/chat', async r => {
    if (mode === 'json') return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ messages: [{ role: 'assistant', content: 'Rien ne vous attend.', meta: { spoken: true } }] }) });
    const body = ': stream\n\n' + ev('text', { text: 'Bonjour Fred. Tout va' }) + ev('text', { text: ' bien ce soir. Trois projets' }) + ev('text', { text: ' avancent.\n---\nDétails : le site,' })
      + ev('text', { text: ' la sauvegarde, Talia.' }) + ev('done', { messages: [{ role: 'assistant', content: full, meta: { spoken: true } }] });
    await r.fulfill({ contentType: 'text/event-stream', body });
  });
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    const turn = async () => {
      await p.evaluate(() => { window.__said = []; });
      await p.click('#talia-orb');
      await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'ecoute', null, { timeout: 5000 });
      await p.evaluate(() => window.__speak(600));
      await p.waitForFunction(() => window.__said.length > 0 && document.querySelector('#talia-orb').dataset.state === 'veille', null, { timeout: 20000 });
      return p.evaluate(() => window.__said.map(s => s.text));
    };
    const said = await turn();
    check('talia stream: the sentences are said as they come, in order, each once', said.length >= 2 && said.join(' ') === 'Bonjour Fred. Tout va bien ce soir. Trois projets avancent.', JSON.stringify(said));
    check('talia stream: nothing after « --- » is said, the details stay on screen', !said.join(' ').includes('Détails') && (await p.textContent('#talia-results')).includes('sauvegarde'));
    mode = 'json';
    const one = await turn();
    check('talia stream: an answer in one piece is said whole', JSON.stringify(one) === JSON.stringify(['Rien ne vous attend.']), JSON.stringify(one));
  } finally { await phone.close(); }
};
