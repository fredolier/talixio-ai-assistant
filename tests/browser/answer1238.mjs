// 1.238.0: an agent's question answered where it is listed: one of its options in one touch, or in your words, in the row;
// the answer goes to the question that was shown, never to one asked since.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const json = body => ({ contentType: 'application/json', body: JSON.stringify(body) });
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    const asks = await p.evaluate(() => [
      'La page est prête. Je la mets en ligne ?\nA) Oui\nB) Attendre lundi\n\nRecommandation : B', 'On garde quoi ?\n- **A)** le <img src=x> cache\n- **B)** la base (recommandé)',
      'Fait :\n1. les tests\n2. la doc', 'Je fais lequel ?\n1. les tests\n2. la doc', 'Terminé : la PR est ouverte.'].map(abAsk));
    check('answer 1.238: the question apart from its options, the one the agent recommends', asks[0].ask === 'La page est prête. Je la mets en ligne ?' && asks[0].opts.length === 2 && asks[0].best === 'B' && asks[1].best === 'B' && asks[1].ask === 'On garde quoi ?', JSON.stringify(asks.slice(0, 2)));
    check('answer 1.238: a numbered report is not a choice, a numbered question is', asks[2].opts.length === 0 && asks[3].opts.length === 2 && asks[4].opts.length === 0, JSON.stringify(asks.slice(2)));

    const now = Math.floor(Date.now() / 1000), sent = [];
    const s = x => ({ agent: 'claude-code', machine: 'pve3', cwd: '/w', state: 'waiting', column: 'need', question: '', started: now, updated: now, pending: 0, doing: '', stopping: false, job: 0, safety: '', rules: [], listening: true, ...x });
    let list = [s({ id: 'claude-code:q1', seq: 7, project: 'site', last_message: 'Je la mets en ligne ?\nA) Oui <img src=x onerror=alert(1)>\nB) Attendre lundi\nRecommandation : B' }), s({ id: 'claude-code:q2', seq: 3, project: 'doc', last_message: 'Quel titre veux-tu ?' })];
    await p.route('**/api/agents', async r => { const q = await r.fetch(), d = await q.json(); return r.fulfill({ response: q, json: { ...d, sessions: list } }); });
    await p.route('**/api/agents/s/*/reply', r => { const id = decodeURIComponent(r.request().url().match(/s\/([^/]+)\/reply/)[1]); sent.push([id, r.request().postDataJSON()]); list = list.filter(x => x.id !== id); return r.fulfill(json({ listening: true })); });
    await p.evaluate(() => { location.hash = '#inbox'; }); await p.waitForSelector('#inbox-list [data-id="claude-code:q1"] .ix-opts');
    const row = i => `#inbox-list [data-id="claude-code:q${i}"]`;
    check('answer 1.238: an option is text, never a tag; the recommended one is said', await p.evaluate(r => !document.querySelector(r + ' img') && /<img/.test(document.querySelector(r + ' .ix-opts').textContent) && /recommandé/i.test(document.querySelector(r + ' .best').textContent), row(1)));
    await p.click(row(2) + ' [data-a=write]'); await p.keyboard.type('Le bon titre');
    await p.evaluate(() => loadInbox()); await idle(p);
    check('answer 1.238: what is being written stays when the list is drawn again', await p.inputValue(row(2) + ' textarea') === 'Le bon titre');
    await p.setViewportSize({ width: 412, height: 891 }); await idle(p);
    const fit = await p.evaluate(() => { const v = document.querySelector('#view-inbox'); return { over: v.scrollWidth - v.clientWidth, small: [...v.querySelectorAll('.ix-opts button, .ix-write button, .ix-acts button')].filter(b => b.getClientRects().length && b.getBoundingClientRect().height < 44).length }; });
    check('answer 1.238: on a phone, nothing wider than the page, 44 px targets', fit.over <= 1 && fit.small === 0, JSON.stringify(fit));
    await p.setViewportSize({ width: 1440, height: 900 });
    await p.click(row(1) + ' [data-say]:nth-child(2)'); await p.waitForSelector(row(1), { state: 'detached', timeout: 5000 });
    check('answer 1.238: one touch answers, for the question that was shown', JSON.stringify(sent[0]) === '["claude-code:q1",{"text":"B) Attendre lundi","seq":7}]', JSON.stringify(sent));
    check('answer 1.238: answered from there, without leaving the page', await p.evaluate(() => location.hash) === '#inbox' && await p.inputValue(row(2) + ' textarea') === 'Le bon titre');
    await p.evaluate(() => { location.hash = '#home'; }); await p.waitForSelector('#home-wait .ix-write textarea');
    await p.click('#home-wait .ix-write [type=submit]'); await p.waitForFunction(() => !document.querySelector('#home-wait .ix-row[data-kind=agent]'), null, { timeout: 5000 });
    check('answer 1.238: in your words, from Today too', JSON.stringify(sent[1]) === '["claude-code:q2",{"text":"Le bon titre","seq":3}]', JSON.stringify(sent));
    check('answer 1.238: no error on the page', errors.length === 0, errors.join(' | '));
  } finally { await p.unrouteAll({ behavior: 'ignoreErrors' }); await ctx.close(); }
};
