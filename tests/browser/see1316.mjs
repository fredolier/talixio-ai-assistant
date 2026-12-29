// 1.316.0: what there is to decide: the list under the question, and the agent's own message and files behind a button.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 412, height: 891 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const json = body => ({ contentType: 'application/json', body: JSON.stringify(body) });
  const shot = async name => { if (process.env.SHOTS) await p.screenshot({ path: `${process.env.SHOTS}/${name}.png` }); };
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    const now = Math.floor(Date.now() / 1000), points = ['Retirer des consignes les explications devenues inutiles', 'Des commandes justes du premier coup <b>x</b>'], options = { A: 'Toute la liste', B: 'Seulement les suppressions' };
    const plain = { ask: 'Approuves-tu toute la liste des simplifications ?', options, recommended: 'A', step: 1, of: 1, own: false, form: null, points, see: true, context: 'Le ménage des consignes est prêt. Il attend votre accord.' };
    const s = { id: 'fleet:s1', seq: 5, agent: 'fleet', machine: 'server', cwd: '/fleet/outils', project: 'outils', state: 'waiting', column: 'need', asks: true, question: '', last_message: 'x', started: now, updated: now,
      pending: 0, doing: '', stopping: false, job: 0, safety: '', rules: [], listening: true, plain, see: true };
    let moved = false, pics = [];
    await p.route('**/api/files/95/**', r => r.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="2400"><rect width="1200" height="2400" fill="teal"/></svg>' }));
    await p.route('**/api/agents', async r => { const q = await r.fetch(), d = await q.json(); return r.fulfill({ response: q, json: { ...d, sessions: [s] } }); });
    await p.route('**/api/agents/s/*/material', r => moved ? r.fulfill({ status: 404, ...json({ error: 'Elle a avancé depuis.' }) })
      : r.fulfill(json({ text: '## Dix-sept points\n\nLa **liste** entière <img src=x onerror=alert(1)>', before: '', files: [{ file: 93, name: 'liste', look: 'text', text: '1. Un point', v: 'a' }, { file: 94, name: 'dossier', look: 'open', text: '', v: 'b' }, ...pics] })));
    await p.evaluate(() => { location.hash = '#inbox'; }); const row = '#inbox-list .ix-row:has(.ask-see)'; await p.waitForSelector(row);
    const seen = await p.evaluate(r => { const e = document.querySelector(r), v = document.querySelector('#view-inbox'); return { points: [...e.querySelectorAll('.ask-points li')].map(x => x.textContent), b: e.querySelector('.ask-points b') !== null, say: e.querySelector('.ask-see').textContent, why: e.querySelector('.ask-context').textContent, cut: [...e.querySelectorAll('.ask-context,.ix-sub')].some(x => x.scrollHeight > x.clientHeight + 1), ask: e.querySelector('.ix-sub').textContent,
      h: e.querySelector('.ask-see').getBoundingClientRect().height, over: v.scrollWidth - v.clientWidth }; }, row);
    check('to decide 1.316: the list is under the question, and a button gives the rest', JSON.stringify(seen.points) === JSON.stringify(points) && !seen.b && seen.why === plain.context && seen.ask === plain.ask && !seen.cut && seen.say === 'Voir ce qui est à décider' && seen.h >= 44 && seen.over <= 1, JSON.stringify(seen));
    await shot('see-card'); await p.click(row + ' .ask-see'); await p.waitForSelector('.ask-full[open] .ask-see-body');
    const all = await p.evaluate(() => { const d = document.querySelector('.ask-full'); return { h: [...d.querySelectorAll('section>h3')].map(x => x.textContent), img: d.querySelector('img') !== null, bold: d.querySelector('strong')?.textContent, open: d.querySelector('a.btn')?.getAttribute('href'), w: d.scrollWidth - d.clientWidth }; });
    check('to decide 1.316: read whole: the files, then the message, nothing of it run', JSON.stringify(all.h) === JSON.stringify(['liste', 'dossier', 'Son message']) && !all.img && all.bold === 'liste' && all.open === '#file/94' && all.w <= 1, JSON.stringify(all));
    await shot('see-whole'); await p.keyboard.press('Escape'); await p.waitForFunction(() => !document.querySelector('.ask-full'));
    // 1.326.0: a picture there opens over it, made larger, and closing it comes back to what is read
    pics = [{ file: 95, name: 'maquette.png', look: 'image', text: '', v: 'c' }]; await p.click(row + ' .ask-see'); await p.click('.ask-see-body .ask-pic'); await p.waitForSelector('.ask-full-pic img');
    await p.waitForFunction(() => document.querySelector('.ask-full-pic img').naturalWidth > 0); const wide = () => p.evaluate(() => document.querySelector('.ask-full-pic img').getBoundingClientRect().width); const w0 = await wide(); await shot('see-picture');
    await p.dblclick('.ask-full-pic img'); const w1 = await wide(); await p.click('.ask-full [data-f=in]');
    check('to decide 1.326: a picture opens full screen and is made larger', w0 > 400 && w1 >= w0 * 1.9 && await wide() > w1 && !(await p.$('.ask-full [data-f=ok]')) && await p.evaluate(() => document.querySelector('.ask-full-pic').scrollWidth > innerWidth), [w0, w1, await wide()].join());
    await p.click('.ask-full:has(.ask-full-pic) [data-f=close]'); await p.waitForFunction(() => document.querySelectorAll('.ask-full').length === 1); check('to decide 1.326: closed, what was read is still there', await p.isVisible('.ask-see-body') && await p.locator('.ask-full').count() === 1); await p.keyboard.press('Escape'); await p.waitForFunction(() => !document.querySelector('.ask-full'));
    moved = true; await p.click(row + ' .ask-see'); await p.waitForFunction(() => document.body.textContent.includes('Elle a avancé depuis.'));
    check('to decide 1.316: moved on since: it is said, nothing opens', !(await p.$('.ask-full')) && !(await p.isDisabled(row + ' .ask-see')));
    moved = false; const talia = await p.evaluate(async q => { const c = document.createElement('div'); taliaOptions(c, q); return [c.querySelectorAll('.ask-points li').length, !!c.querySelector('.ask-see'), c.querySelectorAll('.talia-opt').length]; }, { id: s.id, seq: 5, kind: 'question', ...plain });
    check('to decide 1.316: the same on Talia\'s card', talia.join() === '2,true,2', talia.join());
    check('to decide 1.316: no error on the page', errors.length === 0, errors.join(' | '));
  } finally { await p.unrouteAll({ behavior: 'ignoreErrors' }); await ctx.close(); }
};
