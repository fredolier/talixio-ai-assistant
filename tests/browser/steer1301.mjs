// 1.301.0: the agents steered from Projects by voice, on a phone: one touch, the sentence, the answer read aloud, both in the
// conversation; leaving the page stops her; news shows the question itself and what answers it.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'fr-FR' });
  await ctx.addInitScript(track);
  await ctx.addInitScript(() => {
    window.__said = []; window.__mic = null;
    Object.defineProperty(window, 'speechSynthesis', { value: { speak(u) { window.__said.push(u.text); setTimeout(() => u.onend?.(), 30); }, cancel() {}, getVoices: () => [] }, configurable: true });
    navigator.mediaDevices.getUserMedia = async () => {
      const ac = new AudioContext(), o = ac.createOscillator(), g = ac.createGain(), out = ac.createMediaStreamDestination();
      o.frequency.value = 300; g.gain.value = 0; o.connect(g).connect(out); o.start(); window.__mic = g;
      return out.stream;
    };
  });
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const now = Math.floor(Date.now() / 1000); let list = [];
  const state = s => p.waitForFunction(s => document.querySelector('#pj-talk').dataset.state === s, s, { timeout: 15000 });
  // SHOTS=<folder>: the screens, with a voice that rises and falls
  const shot = async name => {
    if (!process.env.SHOTS) return;
    for (const v of [.2, .5, .15, .7, .4, 0, .3, .8, .5, .25, .6, .1]) { await p.evaluate(v => { if (window.__mic) window.__mic.gain.value = v; }, v); await p.waitForTimeout(140); }
    await p.screenshot({ path: `${process.env.SHOTS}/${name}.png` });
  };
  try {
    await p.route('**/api/talia/hear', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ text: 'Où en est-on ?' }) }));
    await p.route('**/api/projects', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ missions: list, projects: ['site'], now }) }));
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.click('#more-btn'); await p.click('#more-sheet a[data-view=projects]'); await p.waitForSelector('#pj-side', { state: 'visible' }); await p.click('#pj-all'); await p.waitForSelector('#pj-talk', { state: 'visible' }); await idle(p);
    const look = await p.evaluate(() => { const b = document.querySelector('#pj-talk').getBoundingClientRect(), bar = document.querySelector('.pj-bar'); return { h: b.height, right: b.right <= innerWidth, text: document.querySelector('#pj-talk').textContent, over: bar.scrollWidth - bar.clientWidth, strip: document.querySelector('#pj-hear').hidden }; });
    check('steer: on a phone, a button to speak, under the thumb, nothing else said', look.h >= 44 && look.right && look.text === 'Parler' && look.over <= 0 && look.strip, JSON.stringify(look));

    await p.click('#pj-talk'); await state('ecoute');
    check('steer: it says that it listens', await p.isVisible('#pj-hear') && await p.getAttribute('#pj-talk', 'aria-pressed') === 'true' && await p.innerText('#pj-talk') === "J'ai fini");
    const flat = () => p.evaluate(() => [...document.querySelectorAll('.vmeter-bars i')].every(b => !b.style.transform));
    const moves = () => p.waitForFunction(() => [...document.querySelectorAll('.vmeter-bars i')].some(b => parseFloat(b.style.transform.slice(7)) > 0.5), null, { timeout: 5000 }).then(() => true, () => false);
    check('voice meter: in the strip of Projects, flat while nothing is said', await p.locator('#pj-hear .vmeter-bars i').count() === 24 && await flat());
    await p.evaluate(() => { window.__mic.gain.value = 0.6; setTimeout(() => { window.__mic.gain.value = 0; }, 700); });
    check('voice meter: it moves with the voice', await moves());
    await shot('parler'); await p.evaluate(() => { window.__mic.gain.value = 0; });
    await p.waitForFunction(() => window.__said.length, null, { timeout: 20000 }); await state('veille');
    check('voice meter: gone once she no longer listens', await p.locator('.vmeter').count() === 0);
    await p.waitForFunction(() => document.querySelectorAll('#view-projects #thread .msg').length >= 2, null, { timeout: 9000 }); await idle(p);
    const done = await p.evaluate(() => ({ said: window.__said, msgs: [...document.querySelectorAll('#view-projects #thread .msg')].map(x => x.textContent), strip: document.querySelector('#pj-hear').hidden, hash: location.hash }));
    check('steer: the answer is read aloud, and both are in the conversation of the page', done.said[0] && done.msgs.some(x => /Où en est-on/.test(x)) && done.msgs.some(x => x.includes(done.said[0].split('.')[0])) && done.strip && done.hash === '#projects/talk', JSON.stringify(done));

    await p.click('#pj-talk'); await state('ecoute');
    await p.evaluate(() => { location.hash = '#board'; }); await idle(p);
    check('steer: leaving the page, she no longer listens', await p.evaluate(() => !talia.rec && !PJ.talking && document.querySelector('#talia-orb').dataset.state === 'veille'));

    await p.evaluate(() => { location.hash = '#projects/point'; }); await p.waitForSelector('#pj-brief'); await idle(p);
    list = [{ id: 'goal-1', kind: 'goal', state: 'wait', word: 'Question', asks: 'answer', project: 'site', title: 'Refaire l’import', note: 'Deux formats <b>?</b>', ask: { why: 'Deux formats <b>?</b>', text: 'Garder les deux' }, space: 0, agent: 'poste', at: now, started: now, ended: 0, steps: [], done: 0, of: 0, documents: [], cost: null, cap: 0, session: null, open: '', link: '', can: { stop: true } }];
    const news = () => p.evaluate(() => appendMessages([{ id: state.lastId + 1, role: 'assistant', channel: 'mission', ts: Date.now() / 1000, content: '[Refaire l’import](#projects/m/goal-1) vous pose une question.', meta: { missions: ['goal-1'] }, files: [] }], true));
    await news(); await p.waitForSelector('#pj-point > #pj-brief .pj-ask form');
    const q = await p.evaluate(() => ({ text: document.querySelector('#pj-brief .pj-ask').textContent, b: !!document.querySelector('#pj-brief .pj-ask b'), hidden: !document.querySelector('#thread .msg-news').open }));
    check('steer: news shows the question itself, as text, with its answer under it', /Deux formats <b>\?<\/b>/.test(q.text) && !q.b && q.hidden, JSON.stringify(q));
    await shot('question');
    await p.fill('#pj-brief .pj-ask textarea', 'le premier'); await news(); await idle(p);
    check('steer: an answer being written is not moved', await p.evaluate(() => document.activeElement.value === 'le premier' && !document.querySelector('#thread #pj-brief')));

    // every other microphone: dictation and the recorder of the chat
    await p.route('**/api/transcribe*', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ text: 'bonjour' }) }));
    await p.evaluate(() => { location.hash = '#chat'; }); await p.waitForSelector('#composer .dictate-btn:visible'); await idle(p);
    await p.click('#composer .dictate-btn'); await p.waitForSelector('.dictating .vmeter');
    check('voice meter: dictation says that it listens, above the buttons', /Je vous écoute/.test(await p.innerText('.dictating')) && await flat()
      && await p.evaluate(() => { const r = document.querySelector('.dictating').getBoundingClientRect(); return r.width > 0 && r.right <= innerWidth && document.documentElement.scrollWidth <= innerWidth; }));
    await p.waitForFunction(() => /Je n'entends rien/.test(document.querySelector('.dictating').textContent), null, { timeout: 8000 });
    check('voice meter: silent for a few seconds, it says that it hears nothing, and nothing moved', await flat());
    await p.evaluate(() => { window.__mic.gain.value = 0.6; });
    check('voice meter: heard again, it moves and says so', await moves() && /Je vous écoute/.test(await p.innerText('.dictating')));
    await shot('dictee');
    await p.click('#composer .dictate-btn'); await p.waitForSelector('.dictating', { state: 'detached' }); await idle(p);
    await p.click('#mic'); await p.waitForSelector('#recorder:not([hidden]) .vmeter'); await p.evaluate(() => { window.__mic.gain.value = 0.6; });
    check('voice meter: the recorder of the chat has it too, within the screen', await moves() && await p.evaluate(() => document.querySelector('#recorder').scrollWidth <= document.querySelector('#recorder').clientWidth));
    await shot('enregistrement');
    await p.click('#rec-cancel'); await p.waitForSelector('.vmeter', { state: 'detached' });
    check('voice meter: cancelled, it is gone', await p.isVisible('#composer'));
    // dropped on the server too, before this page closes: the suites after this one share it
    const kept = () => p.evaluate(async () => (await api('api/recordings')).recordings.length);
    for (let i = 0; i < 50 && await kept(); i++) await p.waitForTimeout(100);
    check('voice meter: cancelled, nothing is kept on the server', await kept() === 0);
    check('steer: no error on the page', errors.length === 0, errors.join(' | '));
  } finally { await ctx.close(); }
};
