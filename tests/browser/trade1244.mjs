// 1.244.0: the profession. Nothing changes until one is chosen; then the menu, the search, the settings and the words follow;
// a page out of sight still opens by its address; leaving puts all back. And the gauge of the AI left, in plain words.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check, shot }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 }, deviceScaleFactor: process.env.TRADE_SHOTS ? 2 : 1 });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const snap = async n => { if (process.env.TRADE_SHOTS) await p.screenshot({ path: `${process.env.TRADE_SHOTS}/${n}.png` }); };
  const ready = async () => { await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await p.waitForFunction(() => state.status && state.spaces?.length); await idle(p); };
  const go = async h => { await p.evaluate(h => { location.hash = h; }, h); await idle(p); };
  const seen = v => p.evaluate(v => [...document.querySelectorAll(`.rail .nav a[data-view="${v}"]`)].some(a => a.getClientRects().length > 0), v);
  const reloaded = async act => { await p.evaluate(() => { window.__old = 1; }); await act(); await p.waitForFunction(() => !window.__old, null, { timeout: 10000 }); await ready(); };
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await ready();
    const menu = () => p.evaluate(() => [...document.querySelectorAll('.rail .nav a')].filter(a => a.getClientRects().length).map(a => a.dataset.view).join());
    const before = await menu();
    check('trade 1.244: without a profession everything shows, with the usual words', await seen('agents') && await seen('apps') && await p.evaluate(() => t('New space')) === 'Nouvel espace' && await p.evaluate(() => state.status.gauge === null));

    await go('#settings/essentials'); await p.waitForSelector('#trade-form', { state: 'attached' });
    await p.evaluate(() => [...document.querySelectorAll('.set-sec[data-sec=essentials] .set-tabs .tab')].find(b => /Votre métier/.test(b.textContent)).click());
    await p.check('#trade-form [name=trade][value=lawyer]');
    const pre = await p.evaluate(() => ({ change: document.querySelector('.trade-change')?.textContent, apps: document.querySelector('#trade-form [value=apps]').checked, law: document.querySelector('#trade-form [value=law]').checked }));
    check('trade 1.244: before saving, it says what will change', /Inviter des personnes/.test(pre.change) && !pre.apps && pre.law, JSON.stringify(pre));
    await snap('choisir');
    await reloaded(() => p.click('#trade-form [type=submit]'));
    check('trade 1.244: lawyer: the menu keeps what concerns them', !await seen('agents') && !await seen('apps') && await seen('mail') && await seen('library'), await menu());
    check('trade 1.244: lawyer: a space is a matter, people are clients and contacts', await p.evaluate(() => t('New space') === 'Nouvelle affaire' && document.querySelector('.rail .nav a[data-view=people]').textContent.trim() === 'Clients et contacts'));
    await p.waitForSelector('#trade-form'); await snap('metier');
    check('trade 1.244: what is left to do is listed, each with its page', await p.evaluate(() => document.querySelectorAll('.trade-steps a').length >= 3));
    check('trade 1.244: the settings of what is out of sight are too, the others stay', await p.evaluate(() => !document.querySelector('#view-settings .group-card[data-id=infra]') && !document.querySelector('#view-settings .group-card[data-id=trade]') && !!document.querySelector('#view-settings .group-card[data-id=legifrance]')));
    await go('#chat'); await p.keyboard.press('Control+k'); await p.waitForSelector('#palette[open]');
    check('trade 1.244: nor in the search', await p.evaluate(() => { const x = document.querySelector('#palette').textContent; return !/Agents/.test(x) && /Fichiers|Bibliothèque/.test(x); }));
    await p.keyboard.press('Escape');
    await go('#pilotage'); check('trade 1.244: its address, the former one too, still opens it', await p.isVisible('#view-agents'));

    // the gauge
    const g = x => ({ kind: 'included', used: 0.42, state: 'ok', period: 'month', resets: Math.floor(Date.now() / 1000) + 9 * 86400, ends: null, questions: 120, ...x });
    let now = g({}); await p.route('**/api/gauge', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify(now) }));
    await go('#activity'); await p.waitForSelector('.ai-gauge'); let say = await p.textContent('.ai-gauge');
    check('gauge 1.244: how much, how many questions, and when it starts again', /42 %/.test(say) && /environ 120 questions/.test(say) && /repart le/.test(say), say);
    check('gauge 1.244: an AI given with the assistant shows no amount nor limit to set', await p.evaluate(() => ['#budget', '#calib', '#quotas'].every(s => !document.querySelector(s).getClientRects().length)));
    await snap('jauge');
    now = g({ used: 1.3, state: 'over', questions: 0 }); await p.evaluate(() => loadGauge()); say = await p.textContent('.ai-gauge');
    check('gauge 1.244: used up: 100 %, and only when it comes back', /100 %/.test(say) && /Épuisé/.test(say) && !/question/.test(say), say);
    now = g({ kind: 'open', used: null }); await p.evaluate(() => loadGauge());
    check('gauge 1.244: one\'s own key without a limit has no bar', await p.evaluate(() => !document.querySelector('.ai-gauge [role=meter]')));
    await p.evaluate(x => { state.status.gauge = x; }, g({})); await p.evaluate(() => { location.hash = '#home'; }); await p.waitForSelector('#home-nums .hm-num'); await idle(p);
    const nums = await p.textContent('#home-nums');
    check('gauge 1.244: on Today it stands for the amounts, and the agents are out of sight', /42 %/.test(nums) && !/\$/.test(nums) && !/agents/.test(nums) && !await p.isVisible('#home-agents'), nums);
    await snap('aujourdhui');

    // on a phone
    await p.setViewportSize({ width: 412, height: 891 }); await go('#settings/essentials'); await p.waitForSelector('#trade-form'); await idle(p);
    const fit = await p.evaluate(() => { const v = document.querySelector('#view-settings'); return v.scrollWidth - v.clientWidth; });
    check('trade 1.244: 412 px: nothing wider than the page', fit <= 1, String(fit)); await snap('telephone');
    await p.click('#more-btn'); check('trade 1.244: nor in More', await p.evaluate(() => ![...document.querySelectorAll('#more-sheet a')].some(a => a.getClientRects().length && ['agents', 'apps'].includes(a.dataset.view))));
    await p.keyboard.press('Escape'); await p.setViewportSize({ width: 1440, height: 900 });

    await go('#settings/essentials'); await p.waitForSelector('#trade-form'); await p.check('#trade-form [name=trade][value=""]');
    await reloaded(() => p.click('#trade-form [type=submit]'));
    check('trade 1.244: leaving puts the menu and the words back', await menu() === before && await p.evaluate(() => t('New space')) === 'Nouvel espace', await menu());
    check('trade 1.244: no error on the page', errors.length === 0, errors.join(' | '));
  } finally {
    await p.unrouteAll({ behavior: 'ignoreErrors' });
    await p.evaluate(async () => { try { await post('api/trade', { trade: '', off: [] }); } catch {} }).catch(() => {});
    await ctx.close();
  }
};
