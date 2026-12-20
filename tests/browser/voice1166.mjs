// 1.166.0 (Talia, J0-3): the voice that reads Talia's answers: the phone's, or a Piper voice of the server. The choice is
// shown only when the server has voices, kept on the device; the server's sound is played, and when it does not answer
// the phone's voice reads instead, with one notice.
import { idle, track } from './flows.mjs';

const wav = (() => { // 0.2 s of silence, 22.05 kHz mono
  const pcm = Buffer.alloc(8820), h = Buffer.alloc(44);
  h.write('RIFF', 0); h.writeUInt32LE(36 + pcm.length, 4); h.write('WAVE', 8); h.write('fmt ', 12); h.writeUInt32LE(16, 16); h.writeUInt16LE(1, 20); h.writeUInt16LE(1, 22);
  h.writeUInt32LE(22050, 24); h.writeUInt32LE(44100, 28); h.writeUInt16LE(2, 32); h.writeUInt16LE(16, 34); h.write('data', 36); h.writeUInt32LE(pcm.length, 40);
  return Buffer.concat([h, pcm]);
})();

export default async ({ browser, base, check }) => {
  const signIn = async p => {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
  };
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'fr-FR' });
  await ctx.addInitScript(track);
  await ctx.addInitScript(() => {
    window.__spoken = [];
    window.TaliaNative = { ready: () => true, speak(text, lang, id) { window.__spoken.push(text); setTimeout(() => window.taliaSpokenNative(id), 30); }, stop() {}, version: () => '1.166.0' };
  });
  const said = []; let down = false;
  const p = await ctx.newPage();
  await p.route('**/api/talia/voices', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ piper: true, voices: [
    { id: 'en_US-amy-medium', name: 'Amy (medium)', lang: 'en-US', speakers: 1 }, { id: 'fr_FR-siwis-medium', name: 'Siwis (medium)', lang: 'fr-FR', speakers: 1 }] }) }));
  await p.route('**/api/talia/say', r => { said.push(JSON.parse(r.request().postData() || '{}'));
    return down ? r.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ error: 'Piper took too long.' }) }) : r.fulfill({ contentType: 'audio/wav', body: wav }); });
  try {
    await signIn(p);
    await p.click('#talia-settings'); // 1.220.0: in Talia's settings
    await p.waitForSelector('#talia-voice-row:not([hidden])', { timeout: 5000 });
    const row = await p.evaluate(() => ({ text: document.querySelector('#talia-voice-row').textContent, opts: [...document.querySelectorAll('#talia-voice option')].map(o => o.value), val: document.querySelector('#talia-voice').value,
      h: document.querySelector('#talia-voice').getBoundingClientRect().height }));
    check('voice: the server has voices: the choice is shown, in French, the phone\'s voice first and chosen, the French voices before the others, a 40 px target',
      /Voix de Talia/.test(row.text) && /La voix du téléphone/.test(row.text) && row.opts.join(',') === ',fr_FR-siwis-medium,en_US-amy-medium' && row.val === '' && row.h >= 40, JSON.stringify(row));
    await p.evaluate(() => taliaSay('Bonjour Fred.'));
    check('voice: with the phone\'s voice, the server is not asked', said.length === 0 && (await p.evaluate(() => window.__spoken)).join('|') === 'Bonjour Fred.');
    await p.selectOption('#talia-voice', 'fr_FR-siwis-medium');
    const t0 = Date.now();
    await p.evaluate(() => taliaSay('La sauvegarde est passée.'));
    check('voice: with a Piper voice, the server reads the text and the sound is played to its end', said.length === 1 && said[0].voice === 'fr_FR-siwis-medium' && said[0].text === 'La sauvegarde est passée.'
      && Date.now() - t0 >= 150 && (await p.evaluate(() => window.__spoken.length)) === 1, JSON.stringify(said));
    await p.reload(); await idle(p); await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    await p.click('#talia-settings'); // 1.220.0: in Talia's settings
    await p.waitForSelector('#talia-voice-row:not([hidden])', { timeout: 5000 });
    check('voice: the choice is kept on the device', await p.evaluate(() => document.querySelector('#talia-voice').value) === 'fr_FR-siwis-medium');
    down = true;
    await p.evaluate(() => { window.__toasts = []; const o = window.toast; window.toast = m => { window.__toasts.push(m); o(m); }; });
    await p.evaluate(() => taliaSay('Deux mails attendent.'));
    await p.evaluate(() => taliaSay('Rien d\'autre.'));
    const after = await p.evaluate(() => ({ spoken: window.__spoken, toasts: window.__toasts.join('|') }));
    check('voice: the server does not answer: the phone\'s voice reads, with one notice in French', after.spoken.join('|') === 'Deux mails attendent.|Rien d\'autre.' && /La voix du serveur n’a pas répondu/.test(after.toasts)
      && (after.toasts.match(/La voix du serveur/g) || []).length === 1, JSON.stringify(after));
  } finally { await ctx.close(); }

  const none = await browser.newContext({ locale: 'fr-FR' });
  await none.addInitScript(track);
  const q = await none.newPage();
  try {
    await signIn(q); await idle(q);
    check('voice: no Piper on the server (the tests\' own), no choice shown', await q.evaluate(() => document.querySelector('#talia-voice-row').hidden));
  } finally { await none.close(); }
};
