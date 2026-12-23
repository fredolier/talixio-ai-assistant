// 1.236.0: « Today », one screen for what waits, the agents at work, the day and its numbers. The requests are answered
// there; a task is ticked and can be put back; a page that does not answer (the team) holds nothing; what an agent wrote
// stays text; and the assistant opens there only on a device where it was asked.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const json = body => ({ contentType: 'application/json', body: JSON.stringify(body) });
  const go = async h => { await p.evaluate(h => { location.hash = h; }, h); await idle(p); };
  let card = 0;
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    check('home 1.236: without a choice the assistant still opens on the chat', await p.evaluate(() => !document.querySelector('#view-chat').hidden));
    card = await p.evaluate(async () => (await post('api/board', { title: 'H1236 task', status: 'todo', due_date: today(), space: 0 })).card.id);

    const now = Math.floor(Date.now() / 1000), mail = i => ({ id: 700 + i, tool: 'mail_send', class: 'B', created: now - 100 + i, args: '{}', args_decoded: { to: 'a@example.org' }, summary: `Send email to a@example.org: "H${i}"\n\nBonjour` });
    let list = [1, 2, 3, 4].map(mail); const done = [];
    await p.route('**/api/approvals', r => r.fulfill(json({ approvals: list, held: [] })));
    await p.route('**/api/approvals/*/approve', r => { const id = +r.request().url().match(/approvals\/(\d+)/)[1]; done.push(id); list = list.filter(x => x.id !== id); return r.fulfill(json({ message: 'ok', messages: [] })); });
    const s = x => ({ agent: 'claude-code', machine: 'pve3', cwd: '/w', last_message: '', question: '', started: now, updated: now, pending: 0, doing: '', stopping: false, job: 0, safety: '', rules: [], listening: true, ...x });
    await p.route('**/api/agents', async r => { const q = await r.fetch(), d = await q.json(); return r.fulfill({ response: q, json: { ...d, usage: { machine: 'pve3', ts: now, five: 10, week: 48, week_reset: now + 1000, elapsed: 60, ahead: false },
      sessions: [s({ id: 'claude-code:h1', project: 'site', state: 'working', column: 'working', doing: 'Edit: <img src=x onerror=alert(1)>' }), s({ id: 'claude-code:h2', project: 'calm', state: 'waiting', column: 'quiet' })] } }); });
    let team = null; await p.route('**/api/team/overview', r => { if (team) return r.fulfill(json({ configured: false })); team = r; }); // the first time, the team does not answer
    await p.evaluate(() => { location.hash = '#home'; }); await p.waitForSelector('#home-agents .hm-agent');
    const first = await p.evaluate(() => ({ rows: document.querySelectorAll('#home-wait .ix-row').length, n: document.querySelector('#home-wait-n').textContent, more: document.querySelector('#home-wait .hm-more')?.textContent, say: document.querySelector('#home-say').textContent,
      agents: [...document.querySelectorAll('#home-agents .hm-agent')].map(x => x.textContent), img: document.querySelectorAll('#view-home img').length, nums: document.querySelector('#home-nums').textContent, task: document.querySelector('#home-day').textContent, current: document.querySelector('.rail a.active')?.dataset.view }));
    check('home 1.236: the page is there while the team does not answer', first.rows === 3 && first.current === 'home', JSON.stringify(first));
    check('home 1.236: three requests, the rest counted, said in a sentence', first.n === '4' && /1 autre demande/.test(first.more) && /4 choses vous attendent/.test(first.say), JSON.stringify(first));
    check('home 1.236: only the agents at work, what they do as text, never as a tag', first.agents.some(a => /site.*<img src=x/s.test(a)) && !first.agents.some(a => /calm/.test(a)) && first.img === 0, JSON.stringify(first.agents));
    check('home 1.236: the plan\'s use and the day\'s task are shown', /48\s%/.test(first.nums) && /60\s%/.test(first.nums) && /H1236 task/.test(first.task), first.nums);
    await team.fulfill(json({ configured: true, agents: [{ name: 'analyste', role: 'chiffres', depth: 1, status: 'working', tokens: 1, silent_s: 5, errors: 0 }, { name: 'dormeur', role: 'x', depth: 1, status: 'idle', tokens: 0, silent_s: 0, errors: 0 }], more: 0 }));
    await p.waitForFunction(() => /analyste/.test(document.querySelector('#home-agents').textContent), null, { timeout: 5000 });
    check('home 1.236: then the team\'s agents at work join them', await p.evaluate(() => !/dormeur/.test(document.querySelector('#home-agents').textContent)));

    await p.click('#home-wait .ix-row [data-a=approve]'); await p.waitForFunction(() => document.querySelector('#home-wait-n').textContent === '3', null, { timeout: 5000 });
    check('home 1.236: a request is approved there, the oldest first, and leaves the list', JSON.stringify(done) === '[701]', JSON.stringify(done));

    await p.evaluate(() => { document.querySelector('#home-day').dataset.same = '1'; document.querySelector('#home-day ul').dataset.same = '1'; return loadHome(); }); await idle(p);
    check('home 1.236: a part that did not change is not drawn again', await p.evaluate(() => document.querySelector('#home-day ul').dataset.same === '1'));
    await p.click(`#home-day [data-done="${card}"]`); await p.waitForFunction(id => !document.querySelector(`#home-day [data-done="${id}"]`), card, { timeout: 5000 });
    const st = () => p.evaluate(async id => (await api(`api/board/${id}`)).card.status, card);
    check('home 1.236: a task ticked is done', await st() === 'done');
    await p.click('#toast .toast-act'); await p.waitForSelector(`#home-day [data-done="${card}"]`, { timeout: 5000 });
    check('home 1.236: « Undo » puts it back as it was', await st() === 'todo');

    for (const [w, h] of [[1024, 768], [412, 891]]) {
      await p.setViewportSize({ width: w, height: h }); await idle(p);
      const fit = await p.evaluate(() => { const v = document.querySelector('#view-home'); return { over: v.scrollWidth - v.clientWidth, small: [...v.querySelectorAll('button, a.btn')].filter(b => b.getClientRects().length && !b.matches('.tck')).filter(b => b.getBoundingClientRect().height < (innerWidth < 760 ? 43.5 : 27.5)).map(b => b.className + b.textContent.slice(0, 20)) }; });
      check(`home 1.236: ${w} px: nothing wider than the page, every target its size`, fit.over <= 1 && fit.small.length === 0, JSON.stringify(fit));
    }
    await p.click('#more-btn');
    check('home 1.236: on a phone it is the first tile of More', await p.evaluate(() => [...document.querySelectorAll('#more-sheet a')].filter(x => x.getClientRects().length)[0].dataset.view === 'home'));
    await p.keyboard.press('Escape');

    await p.setViewportSize({ width: 1440, height: 900 }); await p.check('#home-first');
    const opens = async u => { await p.goto('about:blank'); await p.goto(base + u); await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p); return p.evaluate(() => [...document.querySelectorAll('.view')].find(v => !v.hidden).id); };
    check('home 1.236: chosen on this device, the assistant opens there, installed app included', await opens('/') === 'view-home' && await opens('/?source=app#chat') === 'view-home');
    check('home 1.236: an address that asks for something else is followed', await opens('/#board') === 'view-board' && await opens('/?source=shortcut#chat') === 'view-chat');
    check('home 1.236: no error on the page', errors.length === 0, errors.join(' | '));
  } finally {
    await p.unrouteAll({ behavior: 'ignoreErrors' });
    if (card) await p.evaluate(async id => { try { await post(`api/board/${id}/delete`, {}); } catch {} }, card);
    await ctx.close();
  }
};
