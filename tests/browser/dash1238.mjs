// 1.238.0: a dashboard composed from ready blocks: chosen in a dialog, ready without an approval, changed in place, its
// frame drawn from the figures; a service that is not connected cannot be ticked.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  let id = 0;
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#apps'; }); await idle(p);
    await p.click('#apps-dash'); await p.waitForSelector('.dash-dialog[open]');
    const box = n => `.dash-dialog input[value=${n}]`;
    check('dash 1.238: without Dolibarr, its blocks cannot be ticked, and say so', await p.isDisabled(box('invoices')) && /non connecté/.test(await p.locator('.dash-dialog label', { has: p.locator('[value=invoices]') }).textContent()));
    await p.fill('#dash-title', 'D1238 <b>x</b>');
    for (const n of ['spending', 'tasks', 'agents']) await p.check(box(n));
    await p.uncheck(box('spending')); await p.check(box('spending'));
    const order = await p.evaluate(() => Object.fromEntries([...document.querySelectorAll('.dash-dialog input:checked')].map(i => [i.value, i.closest('label').querySelector('.count').textContent])));
    check('dash 1.238: the order is the one of the ticks', JSON.stringify([order.tasks, order.agents, order.spending]) === '["1","2","3"]', JSON.stringify(order));
    await p.click('.dash-dialog [type=submit]'); await p.waitForFunction(() => /^#apps\/\d+/.test(location.hash), null, { timeout: 5000 });
    id = await p.evaluate(() => +location.hash.match(/\d+/)[0]);
    const app = () => p.evaluate(async id => (await api(`api/apps/${id}`)), id);
    const a = await app(), row = a.app || a;
    check('dash 1.238: made, ready at once, its blocks in that order', row.status === 'approved' && row.sources.map(s => s.what).join() === 'tasks,agents,spending', JSON.stringify(row.sources));
    const frame = async () => { for (let i = 0; i < 50; i++) { for (const f of p.frames()) if (f !== p.mainFrame() && await f.locator('[data-block]').count().catch(() => 0)) return f; await p.waitForTimeout(100); } };
    let f = await frame(); await f.waitForSelector('[data-block=tasks] .stat', { timeout: 10000 }); await f.waitForSelector('[data-block=spending] .stat', { timeout: 10000 });
    const seen = await f.evaluate(() => ({ h1: document.querySelector('h1').textContent, stats: document.querySelectorAll('[data-block=tasks] .stat').length, title: document.querySelector('[data-block=tasks] h2').textContent }));
    check('dash 1.238: drawn from the figures, the title as text', seen.h1 === 'D1238 <b>x</b>' && seen.stats === 4 && seen.title === 'Tâches', JSON.stringify(seen));

    await p.click('#app-blocks'); await p.waitForSelector('.dash-dialog[open]');
    check('dash 1.238: changing it starts from what it holds', await p.inputValue('#dash-title') === 'D1238 <b>x</b>' && await p.locator('.dash-dialog input:checked').count() === 3);
    await p.uncheck(box('agents')); await p.check(box('routines')); await p.click('.dash-dialog [type=submit]'); await p.waitForSelector('.dash-dialog', { state: 'detached' }); await idle(p);
    const b = await app(), now = b.app || b;
    check('dash 1.238: changed in place, no second app, no approval', now.sources.map(s => s.what).join() === 'tasks,spending,routines' && now.status === 'approved', JSON.stringify(now.sources));

    await p.evaluate(() => { location.hash = '#apps'; }); await idle(p); await p.setViewportSize({ width: 412, height: 891 }); await idle(p);
    await p.click('#apps-dash'); await p.waitForSelector('.dash-dialog[open]');
    const fit = await p.evaluate(() => { const d = document.querySelector('.dash-dialog'), r = d.getBoundingClientRect(); return { over: d.scrollWidth - d.clientWidth, right: r.right, small: [...d.querySelectorAll('label, button')].filter(x => x.querySelector('[type=checkbox]') && x.getBoundingClientRect().height < 40).length }; });
    check('dash 1.238: on a phone the dialog fits and its lines are easy to touch', fit.over <= 1 && fit.right <= 412 && fit.small === 0, JSON.stringify(fit));
    await p.keyboard.press('Escape');
    check('dash 1.238: no error on the page', errors.length === 0, errors.join(' | '));
  } finally {
    if (id) await p.evaluate(async id => { try { await api(`api/apps/${id}/delete`, { method: 'POST' }); } catch {} }, id);
    await ctx.close();
  }
};
