// 1.328.0: what is said shows while it is said, on Talia's screen and in the dictation of a field; a pause does not cut the person;
// without hands-free, nothing leaves before « Send ». The microphone is a tone, the transcriber is the test's.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'fr-FR' });
  await phone.addInitScript(track);
  await phone.addInitScript(() => {
    Object.defineProperty(window, 'speechSynthesis', { value: { speak(u) { setTimeout(() => u.onend && u.onend(), 30); }, cancel() {}, getVoices: () => [] }, configurable: true });
    navigator.mediaDevices.getUserMedia = async () => {
      const ac = new AudioContext(), o = ac.createOscillator(), g = ac.createGain(), dst = ac.createMediaStreamDestination();
      o.frequency.value = 300; g.gain.value = 0; o.connect(g).connect(dst); o.start();
      window.__mic = g.gain; return dst.stream;
    };
  });
  const p = await phone.newPage();
  let live = 0, whole = 0, chats = 0, how = 'words', answer;
  await p.route('**/api/talia/hear*', r => {
    const now = r.request().url().includes('live=1'); now ? live++ : whole++;
    r.fulfill({ contentType: 'application/json', body: JSON.stringify(!now ? { text: 'rappelle Morel demain matin' } : how === 'later' ? { text: '', later: true } : { text: 'rappelle Morel' }) });
  });
  await p.route('**/api/chat', async r => { chats++; await new Promise(res => { answer = res; });
    await r.fulfill({ contentType: 'text/event-stream', body: 'event: done\ndata: ' + JSON.stringify({ messages: [{ role: 'assistant', content: 'Noté.' }] }) + '\n\n' }); });
  const state = () => p.getAttribute('#talia-orb', 'data-state'), voice = on => p.evaluate(v => { window.__mic.value = v; }, on ? 0.6 : 0);
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    check('hearing: at rest, no Send', !await p.isVisible('#talia-send'));
    await p.click('#talia-orb'); await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'ecoute');
    await p.waitForTimeout(2200);
    check('hearing: before a voice, nothing is sent', live === 0);
    await voice(true);
    await p.waitForFunction(() => document.querySelector('#talia-sub').textContent.includes('rappelle Morel'), null, { timeout: 8000 });
    check('hearing: the words show while the person speaks', await state() === 'ecoute' && whole === 0 && await p.isVisible('#talia-send'));
    if (process.env.SHOTS) await p.screenshot({ path: `${process.env.SHOTS}/hearing-talia.png` });
    await voice(false); await p.waitForTimeout(1400);
    check('hearing: 1.4 s without a word does not cut', await state() === 'ecoute');
    await voice(true); await p.waitForTimeout(300); await p.click('#talia-send');
    await p.waitForFunction(() => document.querySelector('#talia-sub').textContent.includes('demain matin'), null, { timeout: 8000 });
    check('hearing: Send ends it at once, and the whole sound gives the words that count', whole === 1 && await state() === 'pense' && !await p.isVisible('#talia-send'));
    while (!answer) await p.waitForTimeout(50);
    answer(); await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'veille', null, { timeout: 10000 });

    await p.evaluate(() => { document.querySelector('#talia-loop').checked = false; });
    await p.click('#talia-orb'); await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'ecoute');
    await voice(true); await p.waitForTimeout(500); await voice(false); await p.waitForTimeout(3000);
    check('hearing: without hands-free, a silence never sends', await state() === 'ecoute' && chats === 1);
    await p.click('#talia-stop'); await p.waitForTimeout(400);
    check('hearing: Stop forgets it', chats === 1 && await state() === 'veille');

    await p.evaluate(() => { location.hash = '#chat'; }); await p.waitForSelector('#composer .dictate-btn:visible'); await idle(p);
    await p.click('#composer .dictate-btn'); await p.waitForSelector('.dictating .vmeter'); await voice(true);
    await p.waitForFunction(() => document.querySelector('.dictated')?.textContent === 'rappelle Morel', null, { timeout: 8000 });
    check('hearing: dictated in a field, the words show under it, not in it yet', await p.inputValue('#input') === '' && await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    if (process.env.SHOTS) await p.screenshot({ path: `${process.env.SHOTS}/hearing-field.png` });
    await p.click('#composer .dictate-btn'); await p.waitForFunction(() => document.querySelector('#input').value !== '', null, { timeout: 8000 });
    check('hearing: at the end the field has all of it, once', await p.inputValue('#input') === 'rappelle Morel demain matin' && !await p.$('.dictating'));
    how = 'later'; live = 0; await p.fill('#input', '');
    await p.click('#composer .dictate-btn'); await p.waitForSelector('.dictating .vmeter'); await voice(true); await p.waitForTimeout(5000);
    check('hearing: an assistant that writes only what is over is asked once', live === 1 && await p.textContent('.dictated') === '');
    await p.click('#composer .dictate-btn'); await p.waitForFunction(() => document.querySelector('#input').value !== '', null, { timeout: 8000 });
    check('hearing: and the words still come at the end', await p.inputValue('#input') === 'rappelle Morel demain matin');
  } finally { answer?.(); await phone.close(); }
};
