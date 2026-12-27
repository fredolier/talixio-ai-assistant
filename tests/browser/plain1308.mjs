// 1.308.0: an agent's question in everyday words, one at a time: in To handle and in the session's own pane; what the person
// touches is a key, the server knows the words it stands for.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 412, height: 891 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const json = body => ({ contentType: 'application/json', body: JSON.stringify(body) });
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    const now = Math.floor(Date.now() / 1000), sent = [];
    const asks = [{ ask: 'Quels paquets de cartes en premier ?', options: { '1A': 'Les plus utilisés <img src=x>', '1B': 'Tous d’un coup' }, recommended: '1A', step: 1, of: 2, own: false },
      { ask: 'Un thème sombre ?', options: { '2A': 'Oui', '2B': 'Non' }, recommended: '2A', step: 2, of: 2, own: false }];
    let step = 0, gone = false;
    const s = () => ({ id: 'fleet:s1', seq: 5, agent: 'fleet', machine: 'server', cwd: '/fleet/cartes', project: 'cartes', state: 'waiting', column: 'need', question: '', last_message: 'GATE_5 blocked, see `lru_cap`.\nA) x\nB) y', started: now, updated: now,
      pending: 0, doing: '', stopping: false, job: 0, safety: '', rules: [], listening: true, plain: asks[step] });
    await p.route('**/api/agents', async r => { const q = await r.fetch(), d = await q.json(); return r.fulfill({ response: q, json: { ...d, sessions: gone ? [] : [s()] } }); });
    await p.route('**/api/agents/s/*/thread', r => r.fulfill(json({ session: s(), events: [], suggestion: null, judge: [] })));
    await p.route('**/api/agents/s/*/seen', r => r.fulfill(json({ ok: true })));
    await p.route('**/api/agents/s/*/reply', r => { sent.push(r.request().postDataJSON()); const next = step === 0; if (next) step = 1; else gone = true; return r.fulfill(json({ listening: true, next })); });
    await p.evaluate(() => { location.hash = '#inbox'; }); const row = '#inbox-list [data-id="fleet:s1"]'; await p.waitForSelector(row + ' .ix-opts');
    const seen = await p.evaluate(r => ({ text: document.querySelector(r).textContent, img: !!document.querySelector(r + ' img'), over: document.querySelector('#view-inbox').scrollWidth - document.querySelector('#view-inbox').clientWidth }), row);
    check('plain 1.308: To handle asks in everyday words, and says there are two', /Question 1 sur 2\. Quels paquets/.test(seen.text) && !/GATE_5|lru_cap/.test(seen.text) && !seen.img && seen.over <= 1, JSON.stringify(seen));
    if (process.env.SHOTS) await p.screenshot({ path: `${process.env.SHOTS}/plain-inbox.png` });
    await p.click(row + ' .best'); await p.waitForFunction(r => /Un thème sombre/.test(document.querySelector(r)?.textContent || ''), row, { timeout: 5000 });
    check('plain 1.308: a touch sends the key, and the next question takes its place', JSON.stringify(sent) === '[{"text":"1A","seq":5}]', JSON.stringify(sent));
    await p.evaluate(() => inboxOpenAgent('fleet:s1')); await p.waitForSelector('.ab-plain .ix-opts');
    const pane = await p.evaluate(() => { const b = document.querySelector('.ab-plain'); return { text: b.textContent, low: [...b.querySelectorAll('button')].filter(x => x.getBoundingClientRect().height < 44).length, tech: !!document.querySelector('.ab-opts') }; });
    check('plain 1.308: the session shows it above its thread\'s reply, without the technical choices', /Un thème sombre/.test(pane.text) && pane.low === 0 && !pane.tech, JSON.stringify(pane));
    if (process.env.SHOTS) await p.screenshot({ path: `${process.env.SHOTS}/plain-pane.png` });
    await p.fill('#ab-reply', 'Tout en bleu'); await p.click('.ab-compose [data-abact=send]'); await p.waitForFunction(() => !document.querySelector('#ab-reply')?.value, null, { timeout: 5000 });
    check('plain 1.308: words written under the thread go as they are, whole', JSON.stringify(sent[1]) === '{"text":"Tout en bleu","whole":true}', JSON.stringify(sent));
    check('plain 1.308: no error on the page', errors.length === 0, errors.join(' | '));
  } finally { await p.unrouteAll({ behavior: 'ignoreErrors' }); await ctx.close(); }
};
