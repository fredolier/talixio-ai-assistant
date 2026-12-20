// 1.164.0 (Talia, J6-1): in the Android app, Talia's screen turns the wake word « Talia » on and off through the app's
// bridge (window.TaliaNative.wake), and tells the app to listen again once Talia is back to rest (wakeIdle). In a
// browser, where nothing can listen for the word, the switch is not shown.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const signIn = async p => {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
  };
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'fr-FR' });
  await phone.addInitScript(track);
  await phone.addInitScript(() => {
    window.__wake = { on: false, calls: [], idle: 0 };
    Object.defineProperty(window, 'speechSynthesis', { value: undefined, configurable: true });
    window.TaliaNative = {
      ready: () => true, speak(text, lang, id) { setTimeout(() => window.taliaSpokenNative(id), 30); }, stop() {}, version: () => '1.164.0',
      wakeSupported: () => true, wakeIsOn: () => window.__wake.on,
      wake(on) { window.__wake.calls.push(on); window.__wake.on = on; }, wakeIdle() { window.__wake.idle++; },
    };
    navigator.mediaDevices.getUserMedia = async () => {
      const ac = new AudioContext(), o = ac.createOscillator(), g = ac.createGain(), dst = ac.createMediaStreamDestination();
      o.frequency.value = 300; g.gain.value = 0; o.connect(g).connect(dst); o.start();
      window.__gain = g; return dst.stream;
    };
  });
  const p = await phone.newPage();
  await p.route('**/api/talia/hear', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ text: 'statut ?' }) }));
  try {
    await signIn(p);
    const row = await p.evaluate(() => ({ hidden: document.querySelector('#talia-wake-row').hidden, text: document.querySelector('#talia-wake-row').textContent, on: document.querySelector('#talia-wake').checked }));
    check('wake: in the app, the switch « Talia » is shown, off, in French', !row.hidden && /Mot d.éveil/.test(row.text) && !row.on, JSON.stringify(row));
    await p.click('#talia-settings'); // 1.220.0: in Talia's settings
    await p.click('#talia-wake');
    check('wake: turning it on asks the app to listen for the word', JSON.stringify(await p.evaluate(() => window.__wake.calls)) === '[true]');
    const before = await p.evaluate(() => window.__wake.idle);
    await p.evaluate(() => taliaToggle()); // what « Talia » heard does in the app
    await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'ecoute', null, { timeout: 5000 });
    await p.evaluate(() => { window.__gain.gain.value = 0.6; setTimeout(() => { window.__gain.gain.value = 0; }, 700); });
    await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'veille', null, { timeout: 20000 });
    check('wake: back to rest, the app is told to listen for « Talia » again', await p.evaluate(b => window.__wake.idle > b, before));
    await p.click('#talia-wake');
    check('wake: turning it off stops the listening', JSON.stringify(await p.evaluate(() => window.__wake.calls)) === '[true,false]');
  } finally { await phone.close(); }

  const web = await browser.newContext({ locale: 'fr-FR' });
  await web.addInitScript(track);
  const q = await web.newPage();
  try {
    await signIn(q);
    check('wake: in a browser, no switch (nothing can listen for the word there)', await q.evaluate(() => document.querySelector('#talia-wake-row').hidden));
  } finally { await web.close(); }
};
