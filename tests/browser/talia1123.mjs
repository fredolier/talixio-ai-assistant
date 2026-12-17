// 1.123.0 (Talia, J6a): the Android app shows the Talia screen in a WebView, which has no speechSynthesis: the page speaks
// through the app's bridge (window.TaliaNative) and is told when the voice ends (taliaSpokenNative); the app's « Speak »
// shortcut and the headset button call taliaToggle().
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'fr-FR' });
  await phone.addInitScript(track);
  await phone.addInitScript(() => {
    window.__said = []; window.__states = [];
    window.__mic = { on: false };
    // the WebView of the Android app: no speechSynthesis, the app's bridge instead
    Object.defineProperty(window, 'speechSynthesis', { value: undefined, configurable: true });
    window.TaliaNative = { ready: () => true, speak(text, lang, id) { window.__said.push(lang + ':' + text); setTimeout(() => window.taliaSpokenNative(id), 30); }, stop() { window.__stopped = true; }, version: () => '1.123.0' };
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
  await p.route('**/api/talia/app', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ available: true, version: '1.200.0', size: 1, sha256: 'x' }) }));
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    await p.evaluate(() => taliaToggle()); // what the app's « Speak » shortcut and the headset button call
    await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'ecoute', null, { timeout: 5000 });
    await p.evaluate(() => window.__speak(700));
    await p.waitForFunction(() => window.__said.length > 0 && document.querySelector('#talia-orb').dataset.state === 'veille', null, { timeout: 20000 });
    const said = await p.evaluate(() => window.__said);
    check('talia android: in the app, the answer is said by the phone\'s voice through the bridge, in French, then Talia is idle', said.length === 1 && said[0].startsWith('fr-FR:') && /project|projet/i.test(said[0]), JSON.stringify(said));
    // 1.125.0 (J6-3): in the app, a newer APK on the server is offered
    const upd = await p.evaluate(() => { const b = document.querySelector('#talia-android'); return { hidden: b.hidden, text: b.textContent, href: b.querySelector('a')?.getAttribute('href') }; });
    check('talia android: the app offers the update when the server holds a newer version', !upd.hidden && /1\.200\.0/.test(upd.text) && /Mettre à jour/.test(upd.text) && upd.href === 'api/talia/app.apk', JSON.stringify(upd));
  } finally { await phone.close(); }
};
