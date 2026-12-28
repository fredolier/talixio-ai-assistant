// 1.305.0: « What I cannot do yet » in Projects. Folded, what was asked stays text; one touch prepares or takes off; without a
// repository, the way to choose one; nothing in a project's conversation; it holds on a phone.
import { idle, track } from './flows.mjs';

const NOW = Math.floor(Date.now() / 1000);
export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = [], posts = []; p.on('pageerror', e => errors.push(e.message));
  const json = body => ({ status: 200, contentType: 'application/json', body: JSON.stringify(body) });
  const gap = (id, state, more = {}) => ({ id, asked: 'Imprime <img src=x onerror=alert(1)>', missing: 'no <b>printer</b> tool', times: 1, updated: NOW, clean: true, state, why: '', space: 0, works: [], ...more });
  let page = { gaps: [gap(1, 'noted', { times: 3 }), gap(2, 'ready', { works: [{ repository: 'demo', state: 'ready', mission: 'goal-1', session: 's' }, { repository: 'fl<b>eet', state: 'failed', mission: '', session: '' }] })], repositories: ['demo'], team: true, auto: false };
  const again = async () => { await p.evaluate(() => { GP.at = 0; return pjLoad(); }); await idle(p); };
  try {
    await p.route('**/api/projects', r => r.fulfill(json({ missions: [], projects: [], now: NOW })));
    await p.route('**/api/projects/gaps', r => r.fulfill(json(page)));
    await p.route('**/api/projects/gaps/repositories', r => { if (r.request().method() === 'POST') { posts.push(r.request().postData()); return r.fulfill(json({ say: 'ok' })); }
      return r.fulfill(json({ choices: [{ name: 'my-assistant', chosen: true }, { name: 'fl<b>eet', chosen: false }] })); });
    await p.route('**/api/projects/gaps/*/*', r => { posts.push(new URL(r.request().url()).pathname); return r.fulfill(json({ say: 'ok' })); });
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#projects'; }); await p.waitForSelector('.pj-gaps'); await idle(p);
    check('gaps: folded, with its count, even with no mission', await p.evaluate(() => { const d = document.querySelector('.pj-gaps details'); return !d.open && /pas encore faire \(2\)/.test(d.querySelector('summary').textContent); }));
    await p.click('.pj-gaps summary');
    const seen = await p.evaluate(() => ({ tags: document.querySelectorAll('.pj-gaps :is(img,p b)').length, text: document.querySelector('.pj-gaps').innerText, prepare: document.querySelectorAll('.pj-gaps [data-act=prepare]').length, work: document.querySelector('.pj-gap-works a')?.getAttribute('href') }));
    check('gaps: what was asked stays text; what is ready leads to its work', seen.tags === 0 && /demandé 3 fois/.test(seen.text) && /Prêt à regarder/.test(seen.text) && seen.prepare === 2 && /Réessayer/.test(seen.text) && /Arrêtée avant la fin/.test(seen.text) && seen.work === '#projects/m/goal-1', JSON.stringify(seen));
    await p.setViewportSize({ width: 390, height: 844 }); await idle(p);
    check('gaps: it holds on a phone', await p.evaluate(() => { const b = document.querySelector('.pj-gaps'); return b.scrollWidth <= b.clientWidth && document.documentElement.scrollWidth <= innerWidth; }));
    await p.setViewportSize({ width: 1440, height: 900 }); await idle(p);
    await p.click('.pj-gaps [data-act=prepare]'); await idle(p); await p.click('.pj-gaps li:nth-child(2) [data-act=drop]'); await idle(p);
    check('gaps: prepared, taken off', posts.join() === '/api/projects/gaps/1/prepare,/api/projects/gaps/2/drop', posts.join());
    await p.click('.pj-gaps [data-where]'); await p.waitForSelector('.pj-gap-where input');
    check('gaps: where they are prepared can be changed', await p.evaluate(() => document.querySelectorAll('.pj-gap-where input').length === 2 && !document.querySelector('.pj-gap-where label b')));
    page = { ...page, repositories: [] }; await p.evaluate(() => { GP.open = null; }); await again(); await p.waitForSelector('.pj-gap-where input');
    check('gaps: none chosen: unfolded, it asks where, and prepares nothing', await p.evaluate(() => document.querySelector('.pj-gaps details').open && !document.querySelector('.pj-gaps [data-act=prepare]') && document.querySelector('.pj-gap-where input').checked));
    posts.length = 0; await p.check('.pj-gap-where label:nth-of-type(2) input'); await p.click('.pj-gap-where button'); await idle(p);
    check('gaps: the choice is sent', posts[0] === JSON.stringify({ names: ['my-assistant', 'fl<b>eet'] }), posts.join());
    page = { ...page, team: false }; await p.evaluate(() => { GP.open = null; }); await again();
    check('gaps: without an agent team it asks nothing', await p.evaluate(() => !document.querySelector('.pj-gaps details').open && document.querySelector('.pj-gap-where').hidden));
    page = { ...page, gaps: [] }; await again();
    check('gaps: nothing noted, nothing shown', await p.locator('.pj-gaps').count() === 0);
    check('gaps: no error in the page', errors.length === 0, errors.join(' | '));
  } finally { await ctx.close(); }
};
