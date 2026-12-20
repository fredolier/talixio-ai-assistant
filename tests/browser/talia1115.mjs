// 1.115.0 (Talia, J1-1 and J1-2): the Talia screen on a phone. The microphone is a tone the test turns on and off (the
// page's getUserMedia is replaced), the transcriber answers « statut ? » (the request is caught), the voice is the
// browser's speechSynthesis replaced by one that records what it is told to say. Hands-free: the orb goes écoute →
// pense → parle → veille on its own once the tone stops; the spoken part is read, the details after « --- » are not;
// when a request was just read back, Talia waits for the answer (attend) and listens again; Stop ends it all.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'fr-FR' });
  await phone.addInitScript(track);
  await phone.addInitScript(() => {
    window.__said = []; window.__states = [];
    window.__mic = { on: false };
    const fake = { speak(u) { window.__said.push(u.text); setTimeout(() => u.onend && u.onend(), 30); }, cancel() {}, getVoices: () => [] };
    Object.defineProperty(window, 'speechSynthesis', { value: fake, configurable: true });
    navigator.mediaDevices.getUserMedia = async () => {
      const ac = new AudioContext(), o = ac.createOscillator(), g = ac.createGain(), dst = ac.createMediaStreamDestination();
      o.frequency.value = 300; g.gain.value = 0; o.connect(g).connect(dst); o.start();
      window.__mic.gain = g; window.__mic.ac = ac;
      return dst.stream;
    };
    window.__speak = ms => { window.__mic.gain.gain.value = 0.6; setTimeout(() => { window.__mic.gain.gain.value = 0; }, ms); };
  });
  const p = await phone.newPage();
  let transcript = 'statut ?', readBack = false;
  await p.route('**/api/transcribe', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ text: transcript }) }));
  await p.route('**/api/talia/hear', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ text: transcript }) }));
  await p.route('**/api/approvals', async r => {
    if (r.request().method() !== 'GET') return r.continue();
    const approvals = readBack ? [{ id: 7, tool: 'kb_save_note', summary: 'x', status: 'pending', read_channel: 'web', read_at: Math.floor(Date.now() / 1000), args: '{}' }] : [];
    await r.fulfill({ contentType: 'application/json', body: JSON.stringify({ approvals }) });
  });
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    await p.evaluate(() => new MutationObserver(() => { const s = document.querySelector('#talia-orb').dataset.state; if (window.__states.at(-1) !== s) window.__states.push(s); })
      .observe(document.querySelector('#talia-orb'), { attributes: true, attributeFilter: ['data-state'] }));
    check('talia screen: the orb waits, idle, in French', await p.getAttribute('#talia-orb', 'data-state') === 'veille' && (await p.textContent('#talia-state')).includes('Dis « Talia », ou touche la lumière'),
      await p.textContent('#talia-state'));

    await p.click('#talia-orb');
    await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'ecoute', null, { timeout: 5000 });
    check('talia screen: tapped, it listens and shows Stop', await p.isVisible('#talia-stop'));
    await p.evaluate(() => window.__speak(700));
    await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'veille', null, { timeout: 20000 });
    const states = await p.evaluate(() => window.__states);
    check('talia screen: hands-free, the end of the sentence is heard by itself: écoute, pense, parle, then veille',
      JSON.stringify(states) === JSON.stringify(['ecoute', 'pense', 'parle', 'veille']), JSON.stringify(states));
    const said = await p.evaluate(() => window.__said);
    check('talia screen: « statut ? » is answered and read aloud', said.length === 1 && /project|projet/i.test(said[0]), JSON.stringify(said));
    check('talia screen: the answer stays on screen as a card, the words heard as a subtitle', /project|projet/i.test(await p.textContent('#talia-results')) && (await p.textContent('#talia-sub')).length > 5);

    // a request read back: Talia waits for « oui », and listens again on its own
    transcript = 'lis-moi la demande'; readBack = true;
    await p.evaluate(() => { window.__states = []; window.__said = []; });
    await p.click('#talia-orb');
    await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'ecoute', null, { timeout: 5000 });
    await p.evaluate(() => window.__speak(700));
    await p.waitForFunction(() => window.__states.includes('attend') && document.querySelector('#talia-orb').dataset.state === 'ecoute', null, { timeout: 20000 });
    check('talia screen: when a request was read back, Talia waits for the answer (attend) and listens again', true);
    await p.click('#talia-stop');
    check('talia screen: Stop ends it: idle, Stop hidden', await p.getAttribute('#talia-orb', 'data-state') === 'veille' && !await p.isVisible('#talia-stop'));
    await p.waitForTimeout(1600);
    check('talia screen: and nothing more is sent after Stop', await p.getAttribute('#talia-orb', 'data-state') === 'veille');
  } finally { await phone.close(); }
};
