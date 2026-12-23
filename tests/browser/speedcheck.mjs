// Settings → Speed: the server's figures beside those of the version before, measured on a click, copied; and the agents'
// board asks « anything new since revision N? » instead of taking everything again.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1280, height: 860 }, permissions: ['clipboard-read', 'clipboard-write'] });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  try {
    await p.goto(`${base}/#settings`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#speed-open', { state: 'visible', timeout: 10000 }); await idle(p);
    await p.click('#speed-open'); await p.waitForSelector('#speed:not([hidden])'); await idle(p);
    check('speed: before any measure, one line says so', /Pas encore mesurée/.test(await p.textContent('#speed-say')) && !await p.isVisible('#speed-rows'), await p.textContent('#speed-say'));
    await p.click('#speed-run'); await p.waitForSelector('#speed-rows tbody tr', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('#speed-run').disabled);
    const rows = await p.$$eval('#speed-rows tbody tr', x => x.map(r => [...r.children].map(c => c.textContent)));
    check('speed: the figures, in French, with a verdict in words', rows.length >= 8 && rows.every(r => / (ms|s)$/.test(r[1]) && ['Rapide', 'Lent', 'Trop lent'].includes(r[3])) && rows.some(r => r[0] === 'Les dossiers de la bibliothèque'), JSON.stringify(rows));
    check('speed: this device too', rows.some(r => r[0] === 'Une demande vide depuis cet appareil'));
    await p.click('#speed-copy');
    check('speed: the figures are copied as text', /^Talixio \d+\.\d+\.\d+, .*\n- /.test(await p.evaluate(() => navigator.clipboard.readText())));
    await p.setViewportSize({ width: 390, height: 844 }); await idle(p);
    check('speed: nothing runs past a phone\'s edge', await p.evaluate(() => { const b = document.querySelector('#speed'); return b.scrollWidth <= b.clientWidth + 1 && document.documentElement.scrollWidth <= innerWidth; }));
    await p.setViewportSize({ width: 1280, height: 860 });
    const asked = []; p.on('response', async r => { if (/\/api\/agents(\?|$)/.test(r.url())) asked.push([r.url(), await r.text().catch(() => '')]); });
    await p.evaluate(() => { location.hash = '#pilotage'; }); await idle(p);
    await p.evaluate(async () => { AB.rev = -1; await abRefresh(); await abRefresh(); }); await idle(p);
    const last = asked.at(-1);
    check('agents: a board already shown is not sent again', /\?rev=\d+$/.test(last?.[0] || '') && JSON.parse(last[1]).same === true, JSON.stringify(last?.[0]));
    check('speed: no error in the page', errors.length === 0, errors.join(' | '));
  } finally { await ctx.close(); }
};
