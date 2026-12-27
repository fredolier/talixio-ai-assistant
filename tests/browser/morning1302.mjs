// 1.302.0: the morning in Projects. What was done alone since the evening, numbers first; each answer given in the person's
// place, with the way to its session; what an agent wrote stays text; nothing in a project's conversation nor after noon.
import { idle, track } from './flows.mjs';

const NOW = Math.floor(Date.now() / 1000);
export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const json = body => ({ status: 200, contentType: 'application/json', body: JSON.stringify(body) });
  let morning = { since: NOW - 40000, done: [{ ts: NOW - 900, id: 'job-1', title: 'Une étude', project: '' }],
    answered: [{ ts: NOW - 800, session: 'claude-code:p', name: 'boutique', question: 'Quel <img src=x onerror=alert(1)> nom ?', answer: 'Le nom <b>court</b>' }, { ts: NOW - 850, session: 'claude-code:q', name: 'site', question: 'On continue ?', answer: 'Oui' }],
    merged: [{ ts: NOW - 700, session: 'boutique', branch: 'main', url: 'https://github.com/x/y/pull/1' }] };
  const mission = { id: 'job-1', kind: 'job', state: 'work', word: 'En cours', queued: false, asks: '', project: 'site', space: 0, agent: 'Agent', title: 'Une étude', started: NOW - 600, ended: 0, at: NOW - 60, steps: [], done: 0, of: 0, note: '', documents: [], cost: null, cap: 0, estimated: false, ask: null, session: null, open: '', link: '', can: {} };
  const again = async () => { await p.evaluate(() => { MP.at = 0; return pjLoad(); }); await idle(p); };
  try {
    await p.route('**/api/projects', r => r.fulfill(json({ missions: [mission], projects: ['site'], now: NOW })));
    await p.route('**/api/projects/morning', r => r.fulfill(json({ morning })));
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#projects'; }); await p.waitForSelector('.pj-night'); await idle(p);
    const said = await p.evaluate(() => ({ h: document.querySelector('.pj-night h4').textContent, n: [...document.querySelectorAll('.pj-night-n li')].map(x => x.textContent.trim()).join(' | '), open: document.querySelector('.pj-night details').open }));
    check('morning: what was done alone, in numbers', /sans vous/.test(said.h) && said.n === '1 mission finie | 2 questions réglées pour vous | 1 fusion faite' && !said.open, JSON.stringify(said));
    await p.click('.pj-night summary');
    const list = await p.evaluate(() => ({ n: document.querySelectorAll('.pj-night-list li').length, tags: document.querySelectorAll('.pj-night-list :is(img,p b)').length, a: document.querySelector('.pj-night-said').textContent, url: document.querySelector('.pj-night-list a').href }));
    check('morning: each answer given is there, as text', list.n === 3 && list.tags === 0 && /Le nom <b>court<\/b>/.test(list.a) && list.url.endsWith('/pull/1'), JSON.stringify(list));
    morning = { ...morning, done: [] }; await again();
    check('morning: brought up to date, what was unfolded stays so', await p.evaluate(() => document.querySelector('.pj-night details').open && document.querySelectorAll('.pj-night-n li').length === 2));
    await p.setViewportSize({ width: 390, height: 844 }); await idle(p);
    check('morning: it holds on a phone', await p.evaluate(() => { const b = document.querySelector('.pj-night'); return b.scrollWidth <= b.clientWidth && document.documentElement.scrollWidth <= innerWidth; }));
    await p.setViewportSize({ width: 1440, height: 900 });
    morning = null; await again();
    check('morning: nothing of it in the afternoon', await p.locator('.pj-night').count() === 0);
    morning = { since: 0, done: [], answered: [], merged: [] }; await again();
    check('morning: a night without anything says nothing', await p.locator('.pj-night-n').count() === 0);
    morning = { ...morning, answered: [{ ts: NOW, session: 'claude-code:p', name: 'boutique', question: 'Quel nom ?', answer: 'Court' }] }; await again();
    await p.evaluate(() => { document.querySelector('.pj-night details').open = true; }); await p.click('.pj-night-list button'); await idle(p);
    check('morning: « Correct » goes to the session', await p.evaluate(() => location.hash.startsWith('#agents')), await p.evaluate(() => location.hash));
    check('morning: no error in the page', errors.length === 0, errors.join(' | '));
  } finally { await ctx.close(); }
};
