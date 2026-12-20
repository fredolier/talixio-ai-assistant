// 1.167.0 (Fred's first try of Talia): the browser's voice is a real French one (Google's, of France, before a phone's
// own engine), a long wait shows itself, an answer that does not come back is said, and the times and version show.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'fr-FR' });
  await ctx.addInitScript(track);
  await ctx.addInitScript(() => {
    window.__said = [];
    const voices = [{ name: 'Samsung español', lang: 'es-ES', localService: true, voiceURI: 's-es' }, { name: 'Samsung français', lang: 'fr_FR', localService: true, voiceURI: 's-fr' },
      { name: 'Google français', lang: 'fr-FR', localService: false, voiceURI: 'g-fr' }, { name: 'Google français (Canada)', lang: 'fr-CA', localService: true, voiceURI: 'g-ca' }];
    window.SpeechSynthesisUtterance = class { constructor(text) { this.text = text; } };
    Object.defineProperty(window, 'speechSynthesis', { configurable: true, value: { getVoices: () => voices, cancel() {}, speak(u) { window.__said.push({ text: u.text, voice: u.voice?.name || '', lang: u.lang }); setTimeout(() => u.onend?.(), 10); } } });
    navigator.mediaDevices.getUserMedia = async () => {
      const ac = new AudioContext(), o = ac.createOscillator(), g = ac.createGain(), dst = ac.createMediaStreamDestination();
      o.frequency.value = 300; g.gain.value = 0; o.connect(g).connect(dst); o.start(); window.__gain = g; return dst.stream;
    };
  });
  const p = await ctx.newPage();
  let mode = 'empty'; const bodies = [];
  await p.route('**/api/talia/hear', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ text: 'bonjour Talia', ...(mode === 'slow' ? { ms: 800 } : {}) }) }));
  await p.route('**/api/chat', async r => {
    bodies.push(JSON.parse(r.request().postData() || '{}'));
    if (mode === 'slow') { await new Promise(res => setTimeout(res, 6500)); return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ messages: [{ role: 'assistant', content: 'Bonjour Fred.', meta: { model: 'Fast model X' } }], timing: { first_ms: 1200, total_ms: 6400 } }) }); }
    return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ messages: [] }) });
  });
  const turn = async () => {
    await p.evaluate(() => taliaToggle());
    await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'ecoute', null, { timeout: 5000 });
    await p.evaluate(() => { window.__gain.gain.value = 0.6; setTimeout(() => { window.__gain.gain.value = 0; }, 700); });
  };
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    await p.evaluate(() => taliaSay('Bonjour.'));
    const first = await p.evaluate(() => window.__said.at(-1));
    check('talia 1.167: a French voice of France, Google\'s, is chosen rather than the phone\'s first one', first?.voice === 'Google français' && first?.lang === 'fr-FR', JSON.stringify(first));

    await turn();
    await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'erreur', null, { timeout: 20000 });
    const empty = await p.evaluate(() => ({ said: window.__said.map(x => x.text).join('|'), card: document.querySelector('.talia-answer.failed, .talia-card.failed')?.textContent || '',
      link: !!document.querySelector('.talia-card.failed a[href="#chat"]'), times: document.querySelector('#talia-times').hidden ? '' : document.querySelector('#talia-times').textContent }));
    check('talia 1.167: no answer back: Talia says so aloud, in French, with the way to the chat, never a silent rest', /Aucune réponse n’est revenue/.test(empty.said) && /Aucune réponse/.test(empty.card) && empty.link, JSON.stringify(empty));
    check('talia 1.167: the times of the turn and the version show under the orb', /^Entendu en \d+,?\.?\d* s · réponse en \d+[.,]\d s · \d+\.\d+\.\d+$/.test(empty.times), empty.times);

    await p.click('#talia-settings'); // 1.220.0: the diagnostics live in Talia's settings
    await p.waitForSelector('#talia-check-list:not([hidden]) li', { timeout: 10000 });
    const rows = await p.evaluate(() => [...document.querySelectorAll('#talia-check-list li')].map(li => li.className + ':' + li.textContent));
    check('talia 1.203: no answer back: the check shows what the voice goes through here, the test model flagged', rows.length === 7 && rows.some(r => /^warn.*Modèle de test/.test(r)), JSON.stringify(rows));

    mode = 'slow';
    await turn();
    await p.waitForFunction(() => /Je réfléchis encore… \d+ s/.test(document.querySelector('#talia-state').textContent), null, { timeout: 20000 });
    await p.waitForFunction(() => window.__said.some(x => x.text === 'Bonjour Fred.'), null, { timeout: 20000 });
    check('talia 1.167: a long wait says « still thinking » with its seconds, then the answer is read', true);
    const slowTimes = await p.evaluate(() => document.querySelector('#talia-times').textContent);
    check('talia 1.200: the model that answered shows with the times', /· Fast model X ·/.test(slowTimes), slowTimes);
    check('talia 1.203: the transcription alone and the first word show with the times', /· transcription 0[.,]8 s · premier mot à 1[.,]2 s ·/.test(slowTimes), slowTimes);
    check('talia 1.200: without « Quick answers », no tier is asked', bodies.every(b => !('tier' in b)) && bodies.every(b => b.voice === true), JSON.stringify(bodies.map(b => b.tier)));
    if (!await p.isVisible('#talia-quick')) await p.click('#talia-settings');
    await p.click('#talia-quick');
    await p.reload(); await idle(p); await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    const kept = await p.evaluate(() => document.querySelector('#talia-quick').checked);
    await turn();
    await p.waitForFunction(() => window.__said.filter(x => x.text === 'Bonjour Fred.').length >= 1, null, { timeout: 25000 });
    check('talia 1.200: « Quick answers » is kept on the device and asks the fast tier for what is said aloud', kept && bodies.at(-1)?.tier === 'fast', JSON.stringify(bodies.at(-1)));
  } finally { await ctx.close(); }
};
