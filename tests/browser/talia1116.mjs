// 1.116.0 (Talia, J1-6): « stop » and the Stop button cut what was just approved (the server is told, POST /api/talia/stop);
// while something approved aloud is held, Talia says how to cancel it and listens for « stop ». Mode trajet: « je conduis »
// hides the cards and sends drive: true, « je suis arrivé » ends it and asks what waits. Same fake microphone and voice as
// talia1115.mjs. 1.117.0 (J1-7): the chat labels what was said aloud.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'fr-FR' });
  await phone.addInitScript(track);
  await phone.addInitScript(() => {
    window.__said = []; window.__states = [];
    window.__mic = { on: false };
    const fake = { speak(u) { window.__said.push(u.text); setTimeout(() => u.onend && u.onend(), 30); }, cancel() {}, getVoices: () => [] };
    Object.defineProperty(window, 'speechSynthesis', { value: fake, configurable: true });
    navigator.mediaDevices.getUserMedia = async () => { // one microphone: Talia's ears and the meeting recorder (1.221.0) hear the same voice
      if (!window.__mic.ac) { const ac = new AudioContext(), o = ac.createOscillator(), g = ac.createGain(); o.frequency.value = 300; g.gain.value = 0; o.connect(g); o.start(); window.__mic.gain = g; window.__mic.ac = ac; }
      const dst = window.__mic.ac.createMediaStreamDestination(); window.__mic.gain.connect(dst);
      return dst.stream;
    };
    window.__speak = ms => { window.__mic.gain.gain.value = 0.6; setTimeout(() => { window.__mic.gain.gain.value = 0; }, ms); };
  });
  const p = await phone.newPage();
  let transcript = 'oui', held = true; const stops = [], chats = [];
  await p.route('**/api/transcribe', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ text: transcript }) }));
  await p.route('**/api/talia/hear', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ text: transcript }) }));
  await p.route('**/api/approvals', async r => {
    if (r.request().method() !== 'GET') return r.continue();
    const list = held ? [{ id: 7, summary: 'x', hold_until: Math.floor(Date.now() / 1000) + 10 }] : [];
    await r.fulfill({ contentType: 'application/json', body: JSON.stringify({ approvals: [], held: list }) });
  });
  await p.route('**/api/talia/stop', async r => { stops.push(1); held = false;
    await r.fulfill({ contentType: 'application/json', body: JSON.stringify({ stopped: [7], gone: [], say: 'Arrêté : x. Rien n’est parti.' }) }); });
  p.on('request', q => { if (q.url().endsWith('/api/chat') && q.method() === 'POST') chats.push(JSON.parse(q.postData() || '{}')); });
  const turn = async (words, until) => {
    transcript = words;
    await p.evaluate(() => { window.__states = []; window.__said = []; });
    if (await p.getAttribute('#talia-orb', 'data-state') !== 'ecoute') await p.click('#talia-orb');
    await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'ecoute', null, { timeout: 5000 });
    await p.evaluate(() => window.__speak(700));
    await p.waitForFunction(until, null, { timeout: 20000 });
  };
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    await p.evaluate(() => new MutationObserver(() => { const s = document.querySelector('#talia-orb').dataset.state; if (window.__states.at(-1) !== s) window.__states.push(s); })
      .observe(document.querySelector('#talia-orb'), { attributes: true, attributeFilter: ['data-state'] }));

    // something approved aloud is held: Talia says how to cancel it and listens for « stop »
    await turn('oui', () => window.__states.includes('attend') && document.querySelector('#talia-orb').dataset.state === 'ecoute');
    check('talia stop: while an approval is held, Talia waits for « stop » and listens again', (await p.textContent('#talia-state')) !== '' , await p.textContent('#talia-state'));
    await turn('stop', () => window.__said.some(s => s.includes('Rien')) && document.querySelector('#talia-orb').dataset.state === 'veille');
    check('talia stop: the word « stop » goes to the server at once (no chat turn) and Talia says what it cut', stops.length === 1 && !chats.some(c => c.text === 'stop'), JSON.stringify(chats));

    // the Stop button sends the stop too
    await p.click('#talia-orb');
    await p.waitForFunction(() => document.querySelector('#talia-orb').dataset.state === 'ecoute', null, { timeout: 5000 });
    await p.click('#talia-stop');
    await p.waitForTimeout(300);
    check('talia stop: the Stop button sends the stop to the server', stops.length === 2, String(stops.length));

    // mode trajet
    await turn('je conduis', () => window.__said.some(s => /trajet/i.test(s)) && document.querySelector('#talia-orb').dataset.state === 'veille');
    check('talia drive: « je conduis » turns the mode trajet on: checked, cards hidden', await p.isChecked('#talia-drive') && await p.isChecked('#talia-loop')
      && await p.evaluate(() => document.querySelector('#view-talia').classList.contains('driving') && getComputedStyle(document.querySelector('#talia-results')).display === 'none'));
    await turn('statut ?', () => window.__said.length > 0 && document.querySelector('#talia-orb').dataset.state === 'veille');
    check('talia drive: while driving, what is said goes with drive: true', chats.at(-1)?.drive === true && chats.at(-1)?.voice === true, JSON.stringify(chats.at(-1)));
    await turn('je suis arrivé', () => window.__said.length > 0 && document.querySelector('#talia-orb').dataset.state === 'veille');
    check('talia drive: « je suis arrivé » turns it off and asks what waits', !await p.isChecked('#talia-drive') && /attend/i.test(chats.at(-1)?.text || '') && chats.at(-1)?.drive === false, JSON.stringify(chats.at(-1)));

    // 1.118.0 (J1-3): a request that leaves the server, said « oui » aloud, is confirmed with a touch: one button per answer
    await p.route('**/api/chat', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ messages: [{ role: 'assistant', content: 'La demande #9 sort du serveur : confirmez-la.', meta: { spoken: true, confirm: 9 } }] }) }));
    let approved = 0;
    await p.route('**/api/approvals/9/approve', r => { approved++; return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ message: 'Done: mail sent\n\nok', messages: [] }) }); });
    await turn('oui', () => !!document.querySelector('.talia-confirm') && document.querySelector('#talia-orb').dataset.state === 'veille');
    const btns = await p.$$eval('.talia-confirm button', bs => bs.map(b => [b.textContent, b.getBoundingClientRect().height]));
    check('talia classes: after the « oui », the card shows « Toucher pour confirmer #9 » and Refuser, touch-sized (1.223.0)', btns.length === 2 && btns[0][0].includes('Toucher pour confirmer') && btns[0][0].includes('#9') && btns.every(b => b[1] >= 40), JSON.stringify(btns));
    await p.click('.talia-confirm button[data-d=approve]');
    await p.waitForFunction(() => !document.querySelector('.talia-confirm button'), null, { timeout: 5000 });
    check('talia classes: the touch approves it and the card says so', approved === 1 && (await p.textContent('.talia-confirm')).includes('mail sent'));
    // 1.119.0 (J3-5): a session's question read as a card: one button per option, the recommended one in colour
    await p.unroute('**/api/chat');
    await p.route('**/api/chat', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ messages: [{ role: 'assistant', content: 'talixio-backup : Quelle option ? Les options : A, ce soir ; B, table par table.',
      meta: { spoken: true, question: { id: 'claude-code:mig', kind: 'question', options: { A: 'ce soir', B: 'table par table' }, recommended: 'B' } } }] }) }));
    let sent = null;
    await p.route('**/api/agents/s/*/reply', r => { sent = JSON.parse(r.request().postData() || '{}'); return r.fulfill({ contentType: 'application/json', body: '{"listening":"reply"}' }); });
    await turn('lis-moi la question', () => !!document.querySelector('.talia-confirm button[aria-label^="B"]') && window.__states.includes('attend'));
    const opts = await p.$$eval('.talia-answer .talia-confirm button', bs => bs.map(b => [b.querySelector('.talia-opt-k').textContent, b.textContent.includes('table par table'), b.classList.contains('talia-opt-rec'), Math.round(b.getBoundingClientRect().height)]));
    check('talia questions: one full line per option, its letter in a pill and its words, the recommended one marked, and Talia waits for the answer (1.223.0)',
      opts.length === 2 && opts[0][0] === 'A' && !opts[0][2] && opts[1][0] === 'B' && opts[1][1] && opts[1][2] && opts.every(o => o[3] >= 40), JSON.stringify(opts));
    await p.click('#talia-stop');
    await p.click('.talia-answer .talia-confirm button[aria-label^="B"]');
    await p.waitForFunction(() => /: table par table/.test(document.querySelector('.talia-answer .talia-opt-note')?.textContent || '') && document.querySelector('.talia-answer .talia-opt.chosen')?.getAttribute('aria-label').startsWith('B'), null, { timeout: 5000 });
    check('talia questions: a touch sends the letter to the session', sent?.text === 'B', JSON.stringify(sent));
    await p.unroute('**/api/chat');

    // 1.117.0 (J1-7): in the chat, what was said aloud is labelled, without the mark
    await p.evaluate(() => { location.hash = '#chat'; }); await idle(p);
    await p.waitForSelector('#thread .msg.user .chip.spoken', { timeout: 10000 });
    const shown = await p.evaluate(() => {
      const u = [...document.querySelectorAll('#thread .msg.user')].find(x => x.querySelector('.chip.spoken'));
      const a = [...document.querySelectorAll('#thread .msg.assistant')].find(x => x.querySelector('.chip.spoken'));
      return { label: u?.querySelector('.chip.spoken').textContent, bubble: u?.querySelector('.bubble').textContent, answer: a?.querySelector('.chip.spoken').textContent };
    });
    check('talia said aloud: the chat labels the words said aloud « Dit à la voix », without the 🎤 mark, and the answer « Répondu à la voix »',
      shown.label === 'Dit à la voix' && !shown.bubble.includes('🎤') && shown.answer === 'Répondu à la voix', JSON.stringify(shown));

    // 1.122.0 (J2-5): « mode réunion » starts the meeting recorder; 1.221.0: Talia's screen stays, the meeting is transcribed as it goes
    await p.evaluate(() => { location.hash = '#talia'; window.TALIXIO_LIVE_MS = 1200; }); await idle(p);
    const live = [], fin = [];
    await p.route('**/api/recordings/*/live?seq=*', r => { live.push(new URL(r.request().url()).searchParams.get('seq'));
      return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ seq: 0, text: '[00:01] Speaker 1: On garde la salle de Lyon.' }) }); });
    p.on('request', q => { if (/\/api\/recordings\/[a-f0-9]+\/finish$/.test(q.url())) fin.push(JSON.parse(q.postData() || '{}')); });
    await turn('mode réunion', () => !document.querySelector('#recorder').hidden);
    check('talia meeting: « mode réunion » says so, starts the recorder, and stays on Talia\'s screen (1.221.0)', await p.evaluate(() => location.hash === '#talia') && (await p.evaluate(() => window.__said.some(s => /réunion/i.test(s)))));
    await p.waitForFunction(() => /salle de Lyon/.test(document.querySelector('#talia-meeting-live')?.textContent || ''), null, { timeout: 15000 });
    check('talia 1.221: pieces of the meeting are sent to be transcribed as it goes, the last line shown under the meeting bar', live.length >= 1 && live[0] === '0', JSON.stringify(live));
    check('talia 1.206: the people in the room are to be told it is recorded, and how it ends', await p.evaluate(() => window.__said.some(s => /enregistrée/.test(s) && /fin de la réunion/.test(s))));
    // 1.206.0 (R253): on Talia's screen, the meeting shows, and « fin de la réunion » ends it
    check('talia 1.206: Talia\'s screen says a meeting is being recorded', await p.isVisible('#talia-meeting'));
    await turn('fin de la réunion', () => window.__said.some(s => /Réunion terminée/.test(s)));
    await p.waitForFunction(() => document.querySelector('#recorder').hidden, null, { timeout: 10000 });
    check('talia 1.206: « fin de la réunion » ends the recording (summarised as with the button)', await p.evaluate(() => document.querySelector('#recorder').hidden) && !await p.isVisible('#talia-meeting'));
    await new Promise(res => setTimeout(res, 800));
    check('talia 1.221: at the end, the server is told how many pieces it transcribed (all of them, or 0 for the whole file)', fin.length === 1 && Number.isInteger(fin[0].live) && fin[0].live >= 0, JSON.stringify(fin));
    await turn('fin de la réunion', () => window.__said.some(s => /Aucune réunion/.test(s)));
    check('talia 1.206: with no meeting recorded, Talia says so', true);
  } finally { await phone.close(); }
};
