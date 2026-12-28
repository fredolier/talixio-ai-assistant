// 1.315.0: « Let them all go on alone » in Projects. From two open agents up; the names stay text; what is typed survives a refresh;
// one touch sends, with the project of the conversation; it holds on a phone.
import { idle, track } from './flows.mjs';

const NOW = Math.floor(Date.now() / 1000);
export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = [], posts = []; p.on('pageerror', e => errors.push(e.message));
  const json = body => ({ status: 200, contentType: 'application/json', body: JSON.stringify(body) });
  const mission = (id, project, more = {}) => ({ id: `goalless-${id}`, kind: 'session', title: `Work ${id}`, state: 'work', word: 'En cours', asks: '', project, agent: 'laptop', space: 0, started: NOW - 900, ended: 0, at: NOW - 60,
    steps: [], done: 0, of: 0, note: '', documents: [], cost: null, cap: 0, ask: null, session: null, open: '', link: '', aside: false, queued: false, alone: true, can: { stop: true, correct: true, continue: false, objective: false }, ...more });
  let missions = [mission(1, 'shop')];
  const again = async () => { await p.evaluate(() => pjLoad()); await idle(p); };
  try {
    await p.route('**/api/projects', r => r.fulfill(json({ missions, projects: [], now: NOW })));
    await p.route('**/api/projects/alone', r => { posts.push(r.request().postDataJSON()); return r.fulfill(json({ say: 'ok', sent: [], held: [] })); });
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#projects'; }); await p.waitForSelector('#pj-brief .pj-lines'); await idle(p);
    check('all alone: not for a single agent', await p.locator('.pj-alone').count() === 0);
    missions = [mission(1, 'shop'), mission(2, 'bill <img src=x onerror=alert(1)>'), mission(3, 'tools', { asks: 'permission', alone: false })]; await again();
    check('all alone: folded, one button', await p.evaluate(() => { const d = document.querySelector('.pj-alone'); return !!d && !d.open && /Laisser avancer tous les agents/.test(d.querySelector('summary').textContent); }));
    await p.click('.pj-alone summary');
    const seen = await p.evaluate(() => ({ tags: document.querySelectorAll('.pj-alone img').length, text: document.querySelector('.pj-alone').innerText }));
    check('all alone: who gets it, as text, without the one that asks for a permission', seen.tags === 0 && /shop, bill <img/.test(seen.text) && !/tools/.test(seen.text), JSON.stringify(seen));
    await p.fill('.pj-alone input', 'l’étape 5'); missions = [...missions, mission(4, 'docs'), mission(5, 'store', { state: 'wait', asks: 'answer', alone: false })]; await again();
    check('all alone: an agent more, what was typed is kept and it stays open', await p.evaluate(() => { const d = document.querySelector('.pj-alone'); return d.open && d.querySelector('input').value === 'l’étape 5' && /docs/.test(d.innerText) && !/store/.test(d.innerText); }));
    await p.setViewportSize({ width: 390, height: 844 }); await idle(p);
    check('all alone: it holds on a phone', await p.evaluate(() => { const b = document.querySelector('.pj-alone'); return b.scrollWidth <= b.clientWidth && document.documentElement.scrollWidth <= innerWidth; }));
    await p.setViewportSize({ width: 1440, height: 900 }); await idle(p);
    await p.click('.pj-alone button[type=submit]'); await idle(p);
    check('all alone: sent once, up to where it was said, then folded', JSON.stringify(posts) === JSON.stringify([{ stop: 'l’étape 5', project: '' }]) && await p.evaluate(() => { const d = document.querySelector('.pj-alone'); return !d.open && d.querySelector('input').value === ''; }), JSON.stringify(posts));
    check('all alone: no error in the page', errors.length === 0, errors.join(' | '));
  } finally { await ctx.close(); }
};
