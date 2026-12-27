// 1.309.0: several questions of an agent on one form: in To handle, in the session's pane and in Talia; sent once, kept through a redraw.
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
    const now = Math.floor(Date.now() / 1000), sent = []; let refuse = true, gone = false;
    const form = [{ ask: 'Quels paquets de cartes en premier ?', many: false, options: { A: 'Les plus utilisés <img src=x>', B: 'Tous d’un coup' }, recommended: ['A'] },
      { ask: 'Que faut-il garder ?', many: true, options: { A: 'Les images', B: 'Les sons', C: 'Les brouillons' }, recommended: ['A', 'B'] },
      { ask: 'Supprimer les anciens paquets ?', many: false, options: { A: 'Oui, les supprimer', B: 'Non' }, recommended: [] },
      { ask: 'Quel nom pour l’application ?', many: false, options: {}, recommended: [] }];
    const plain = { ask: form[0].ask, options: { '1A': 'x', '1B': 'y' }, recommended: '1A', step: 1, of: 4, own: false, form };
    const s = () => ({ id: 'fleet:s1', seq: 5, agent: 'fleet', machine: 'server', cwd: '/fleet/cartes', project: 'cartes', state: 'waiting', column: 'need', asks: true, question: '', last_message: 'x', started: now, updated: now,
      pending: 0, doing: '', stopping: false, job: 0, safety: '', rules: [], listening: true, plain });
    await p.route('**/api/agents', async r => { const q = await r.fetch(), d = await q.json(); return r.fulfill({ response: q, json: { ...d, sessions: gone ? [] : [s()] } }); });
    await p.route('**/api/agents/s/*/thread', r => r.fulfill(json({ session: s(), events: [], suggestion: null, judge: [] })));
    await p.route('**/api/agents/s/*/seen', r => r.fulfill(json({ ok: true })));
    await p.route('**/api/talia/todo', r => r.fulfill(json({ items: gone ? [] : [{ kind: 'question', at: now, question: { id: 'fleet:s1', seq: 5, kind: 'question', project: 'cartes', ask: 'x', say: 'Lu à voix haute', options: plain.options, recommended: '1A', form } }] })));
    await p.route('**/api/agents/s/*/form', r => { sent.push(r.request().postDataJSON()); if (refuse) return r.fulfill({ status: 400, ...json({ error: 'Cette session a avancé.' }) }); gone = true; return r.fulfill(json({ listening: true })); });
    await p.evaluate(() => { location.hash = '#inbox'; }); const f = '#inbox-list .ask-form'; await p.waitForSelector(f);
    const seen = await p.evaluate(r => { const e = document.querySelector(r), v = document.querySelector('#view-inbox'); return { q: e.querySelectorAll('.ask-q').length, on: [...e.querySelectorAll('input:checked')].map(x => x.value).join(''), img: !!e.querySelector('img'), off: e.querySelector('[type=submit]').disabled,
      note: e.querySelector('.ask-foot p').textContent, over: v.scrollWidth - v.clientWidth, low: [...e.querySelectorAll('label,button')].filter(x => x.getBoundingClientRect().height < 44).length }; }, f);
    check('form 1.309: every question on one form, the advice ticked, nothing serious ticked, sent only once complete', seen.q === 4 && seen.on === 'AAB' && !seen.img && seen.off && /2 questions/.test(seen.note) && seen.over <= 1 && seen.low === 0, JSON.stringify(seen));
    await shot('form-inbox');
    await p.locator(f + ' .ask-q').nth(2).getByText('Autre chose').click(); await p.locator(f + ' textarea').nth(2).fill('dans un mois');
    await p.locator(f + ' .ask-q').nth(1).getByText('Les sons').click(); await p.locator(f + ' textarea').nth(3).fill('Cartable');
    await p.evaluate(() => loadInbox()); await p.waitForSelector(f);
    check('form 1.309: a redraw keeps what is ticked and written', await p.locator(f + ' textarea').nth(3).inputValue() === 'Cartable' && await p.locator(f + ' input:checked').count() === 3 && await p.locator(f + ' [type=submit]').isEnabled());
    await p.click(f + ' [type=submit]'); await p.waitForFunction(r => /avancé/.test(document.querySelector(r + ' .ask-foot p')?.textContent || ''), f);
    check('form 1.309: refused, it says why and keeps the answers', await p.locator(f + ' textarea').nth(3).inputValue() === 'Cartable' && await p.locator(f + ' [type=submit]').isEnabled());
    await p.evaluate(() => inboxOpenAgent('fleet:s1')); await p.waitForSelector('.ab-plain .ask-form');
    check('form 1.309: the session shows the same form, as it was', await p.locator('.ab-plain textarea').nth(3).inputValue() === 'Cartable' && await p.locator('.ab-plain').getByText('4 questions pour vous').count() === 1);
    await shot('form-pane');
    refuse = false; await p.evaluate(() => { location.hash = '#talia'; }); await p.waitForSelector('#talia-todo', { state: 'visible' }); await p.click('#talia-todo'); await p.waitForSelector('#talia-list .ask-form');
    check('form 1.309: Talia shows it, without the text read aloud', !(await p.locator('#talia-list').textContent()).includes('Lu à voix haute'));
    await shot('form-talia');
    await p.locator('#talia-list .ask-form [type=submit]').click(); await p.waitForFunction(() => !document.querySelector('#talia-list .ask-form'), null, { timeout: 5000 });
    check('form 1.309: all go in one message, once', sent.length === 2 && JSON.stringify(sent[1]) === JSON.stringify({ seq: 5, answers: [{ keys: ['A'], text: '' }, { keys: ['A'], text: '' }, { keys: [], text: 'dans un mois' }, { keys: [], text: 'Cartable' }] }), JSON.stringify(sent));
    check('form 1.309: no error on the page', errors.length === 0, errors.join(' | '));
  } finally { await p.unrouteAll({ behavior: 'ignoreErrors' }); await ctx.close(); }
};
