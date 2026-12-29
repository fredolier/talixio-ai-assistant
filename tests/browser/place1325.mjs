// 1.325.1: what is being read does not move. News, an answer that is being written, a question answered: the screen keeps its
// place unless one reads the end, and a button leads to what came.
import { idle, track } from './flows.mjs';

const NOW = Math.floor(Date.now() / 1000);
const mission = x => ({ kind: 'goal', state: 'wait', word: 'Question', queued: false, asks: 'answer', project: '', space: 0, agent: 'Agent', started: NOW - 600, ended: 0, at: NOW - 60, steps: [], done: 0, of: 0, note: 'Laquelle ?',
  documents: [], cost: null, cap: 0, estimated: false, ask: { why: 'Laquelle ?', text: '' }, session: null, open: '', link: '', can: { stop: true }, ...x });

export default async ({ browser, base, check }) => {
  for (const [size, viewport] of [['phone', { width: 390, height: 780 }], ['computer', { width: 1440, height: 800 }]]) {
    const ctx = await browser.newContext({ locale: 'fr-FR', viewport }); await ctx.addInitScript(track);
    const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
    const ok = (name, pass, more) => check(`place, ${size}: ${name}`, pass, more);
    let list = [];
    try {
      await p.route('**/api/projects', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ missions: list, projects: [], now: NOW }) }));
      await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
      if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
      await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
      const frames = () => p.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
      const say = (n, x = {}) => p.evaluate(([n, x]) => { for (let i = 0; i < n; i++) appendMessages([{ id: state.lastId + 1, role: 'assistant', channel: 'web', ts: Date.now() / 1000, content: `Ligne ${state.lastId}. ${'mot '.repeat(60)}`, files: [], ...x }], true); }, [n, x]);
      const at = sel => p.evaluate(sel => document.querySelector(sel).getBoundingClientRect().top - (document.querySelector(sel).closest('#pj-point') || document.querySelector('#thread')).getBoundingClientRect().top, sel);
      const end = () => p.evaluate(() => { const t = document.querySelector('#thread'); return Math.round(t.scrollHeight - t.scrollTop - t.clientHeight); });
      const to = async top => { await p.evaluate(top => { const t = document.querySelector('#thread'); t.style.scrollBehavior = 'auto'; t.scrollTop = top; t.style.scrollBehavior = ''; }, top); await frames(); };
      const seen = () => p.evaluate(() => { const t = document.querySelector('#thread').getBoundingClientRect(); return document.querySelector('#thread').contains(document.elementFromPoint(t.left + t.width / 2, t.top + 60)) && [...document.querySelectorAll('#thread > .msg')].find(m => m.getBoundingClientRect().bottom > t.top + 60).dataset.id; });

      // the chat
      await p.evaluate(() => { location.hash = '#chat'; }); await idle(p); await say(12); await frames();
      ok('who reads the end follows', await end() < 2 && await p.isHidden('#th-down'));
      await to(500); const id = await seen(), was = await at(`[data-id="${id}"]`);
      await say(1); await frames();
      ok('a new message does not move what is read, and says it came', Math.abs(await at(`[data-id="${id}"]`) - was) < 1.5 && await p.isVisible('#th-down button'));
      await p.click('#th-down button'); await frames();
      ok('the button leads to it, then goes', await end() < 2 && await p.isHidden('#th-down'));
      // an answer that is being written, while one goes back up
      let send; const held = new Promise(r => { send = r; });
      await p.route('**/api/chat*', async r => { await held; await r.continue(); });
      await p.fill('#input', 'Une question'); await p.press('#input', 'Enter'); if (!await p.locator('.typing').count()) await p.click('#send');
      await p.waitForSelector('.typing'); await frames(); ok('what one sends is shown', await end() < 2);
      await to(500); const back = await at(`[data-id="${id}"]`); send(); await p.waitForFunction(() => !document.querySelector('.typing, .cursor')); await idle(p); await frames();
      ok('an answer that arrives does not pull down who went back up', Math.abs(await at(`[data-id="${id}"]`) - back) < 1.5 && await p.isVisible('#th-down button'));

      // Projects: three questions; the first is answered while the second is read
      list = ['a', 'b', 'c', 'd', 'e'].map(k => mission({ id: `goal-${k}`, title: `Mission ${k}` }));
      await p.evaluate(() => { location.hash = '#projects/point'; }); await p.waitForSelector('#pj-brief .pj-ask'); await idle(p); await frames();
      const top = await at('#pj-brief'); ok('Projects opens on where everything stands', top >= 0 && top < 40, String(top));
      const mark = '[data-mark="goal-c"]';
      await p.evaluate(m => { const t = document.querySelector('#pj-point'), e = document.querySelector(m); t.style.scrollBehavior = 'auto'; t.scrollTop += e.getBoundingClientRect().top - t.getBoundingClientRect().top - 20; t.style.scrollBehavior = ''; }, mark); await frames();
      const c = await at(mark); list = list.filter(m => m.id !== 'goal-a'); await p.evaluate(() => pjLoad()); await idle(p); await frames();
      ok('a question answered higher up leaves without moving the one that is read', Math.abs(await at(mark) - c) < 1.5, `${c} → ${await at(mark)}`);
      list.push(mission({ id: 'goal-f', title: 'Mission f', at: NOW }));
      await say(1, { channel: 'mission', content: '[Mission f](#projects/m/goal-f) vous pose une question.', meta: { missions: ['goal-f'] } }); await p.waitForSelector('[data-mark="goal-f"]', { state: 'attached' }); await idle(p); await frames();
      ok('news does not move the question that is read', Math.abs(await at(mark) - c) < 1.5, `${c} → ${await at(mark)}`);
      await p.fill(`${mark} textarea`, 'La deuxième'); const w = await at(mark);
      list = list.filter(m => m.id !== 'goal-b'); await p.evaluate(() => pjLoad()); await idle(p); await frames();
      ok('an answer being written stays, with its words', Math.abs(await at(mark) - w) < 1.5 && await p.inputValue(`${mark} textarea`) === 'La deuxième');
      const wide = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth); ok('nothing overflows', wide <= 0);
      ok('no error in the page', !errors.length, errors.join(' | '));
    } finally { await ctx.close(); }
  }
};
