// 1.224.0: Talia's lists (lot 4 of docs/design/talia/presence.md): « For you » and « Objectives » open on Talia's screen;
// « For you » is one list (request, question, gesture); « Objectives » shows where each is, with Stop; the « fait » sound
// and vibration come only when an action is really done; vibrations follow the sounds' grammar and can be turned off.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 390, height: 844 } });
  await ctx.addInitScript(track);
  await ctx.addInitScript(() => { window.__buzz = []; navigator.vibrate = p => { window.__buzz.push(p.join(',')); return true; }; });
  const p = await ctx.newPage();
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    const items = [
      { kind: 'question', at: 1, question: { id: 'claude-code:q', kind: 'question', project: 'agriswap', say: 'agriswap : Le champ ? Les options : Garder ; Retirer.', options: { A: 'Garder', B: 'Retirer' }, recommended: 'A' } },
      { kind: 'gesture', at: 2, gesture: { id: 5, kind: 'merge', title: 'Fusionner la PR 12', command: 'gh pr merge 12', machine: '', project: '', link: '', source: '', due: 0, on: '' } },
      { kind: 'approval', at: 3, approval: { id: 9, what: 'Send an email to paul@example.com: Devis', detail: 'Bonjour Paul.', how: 'b', hold: 10 } }];
    await p.route('**/api/talia/todo', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ items }) }));
    let approved = 0, stopped = 0;
    await p.route('**/api/approvals/9/approve', r => { approved++; return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ message: 'Done: mail sent', messages: [] }) }); });
    await p.route('**/api/agents', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ goals: [
      { id: 3, title: 'Tests verts sur demo', project: 'demo', machine: 'pve3', state: 'working', active: true, runs: 2, max_runs: 6, result: [{ ok: true }, { ok: false }], why: '' },
      { id: 2, title: 'Doc à jour', project: 'site', machine: 'pve3', state: 'done', active: false, runs: 1, max_runs: 3, result: [], why: '' }] }) }));
    await p.route('**/api/jobs?brief=1', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ directives: [{ id: 1, title: 'Plan LinkedIn', status: 'running', workers: [{ status: 'done' }, { status: 'running' }] }], jobs: [] }) }));
    await p.route('**/api/agents/goals/3/stop', r => { stopped++; return r.fulfill({ contentType: 'application/json', body: '{"ok":true}' }); });
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);

    await p.waitForFunction(() => document.querySelector('#talia-todo-n').textContent === '3', null, { timeout: 5000 });
    await p.click('#talia-todo');
    await p.waitForSelector('#talia-list:not([hidden]) .talia-todo-item', { timeout: 5000 });
    const todo = await p.evaluate(() => ({ hash: location.hash, head: document.querySelector('#talia-list-h').textContent, kinds: [...document.querySelectorAll('#talia-list .talia-todo-item')].map(a => a.dataset.kind),
      opts: document.querySelectorAll('#talia-list .talia-opt').length, cmd: document.querySelector('#talia-list .talia-gesture-cmd')?.textContent, dashed: getComputedStyle(document.querySelector('#talia-list .talia-only-you')).borderTopStyle,
      how: document.querySelector('#talia-list .talia-how')?.textContent, expanded: document.querySelector('#talia-todo').getAttribute('aria-expanded'), focus: document.activeElement?.id,
      all: document.querySelector('#talia-list-all').textContent }));
    check('lists 1.224: « À toi » opens on Talia\'s screen, one list, the oldest first: question, gesture, request',
      todo.hash === '#talia' && todo.head === 'À toi' && JSON.stringify(todo.kinds) === '["question","gesture","approval"]' && todo.expanded === 'true' && todo.focus === 'talia-list-h', JSON.stringify(todo));
    check('lists 1.224: each as it is answered: options on lines, the gesture dashed with its command, the request with how to say yes',
      todo.opts === 2 && todo.cmd === 'gh pr merge 12' && todo.dashed === 'dashed' && todo.how === 'Dis oui, puis touche la carte' && todo.all === 'Tout dans « À traiter »', JSON.stringify(todo));
    await p.evaluate(() => { window.__buzz = []; });
    await p.click('#talia-list .talia-decide [data-d=approve]');
    await p.waitForFunction(() => /mail sent/.test(document.querySelector('#talia-list .talia-decide .talia-confirm').textContent), null, { timeout: 5000 });
    check('lists 1.224: approved, the « fait » vibration (one short and firm), only once the server said so', approved === 1 && await p.evaluate(() => window.__buzz.includes('45') && talia.buzzed === 'fait'));
    const about = await p.evaluate(() => { const all = [...document.querySelectorAll('#talia-list .talia-todo-item')], many = taliaAbout(); all.slice(1).forEach(a => a.remove()); const one = taliaAbout(); all[0].dataset.turn = '7'; taliaAbout(); const turn = talia.aboutTurn; return [many, one, turn]; });
    check('lists 1.321: the one thing open beside Talia goes with the sentence, with the turn it shows; among several, none', JSON.stringify(about) === '["","question:claude-code:q","7"]', JSON.stringify(about));
    await p.keyboard.press('Escape');
    check('lists 1.224: Escape closes the list and gives the focus back to « À toi »', await p.evaluate(() => document.querySelector('#talia-list').hidden && document.activeElement?.id === 'talia-todo'));

    await p.click('#talia-goals');
    await p.waitForSelector('#talia-list:not([hidden]) .talia-goal', { timeout: 5000 });
    const goals = await p.evaluate(() => ({ head: document.querySelector('#talia-list-h').textContent, n: document.querySelectorAll('#talia-list .talia-goal').length,
      first: document.querySelector('#talia-list .talia-goal').textContent, stops: document.querySelectorAll('#talia-list .talia-goal button').length, team: /Une équipe de rôles · 1 sur 2/.test(document.querySelector('#talia-list').textContent) }));
    check('lists 1.224: « Objectifs » lists where each is (state, run, checks), the team\'s objectives too, Stop on the one that runs',
      goals.head === 'Objectifs' && goals.n === 3 && /tour 2 sur 6/.test(goals.first) && /1 vérifications sur 2/.test(goals.first) && goals.stops === 1 && goals.team, JSON.stringify(goals));
    await p.click('#talia-list .talia-goal button');
    await p.waitForFunction(() => /Arrêté/.test(document.querySelector('#talia-list .talia-goal').textContent), null, { timeout: 5000 });
    check('lists 1.224: Stop stops that objective', stopped === 1);
    await p.click('#talia-goals');
    check('lists 1.224: the same button closes it', await p.evaluate(() => document.querySelector('#talia-list').hidden));

    const buzz = await p.evaluate(() => { window.__buzz = []; taliaSet('ecoute'); taliaSet('attend'); taliaSet('erreur'); taliaSet('veille');
      const a = [...window.__buzz]; document.querySelector('#talia-buzz').checked = false; window.__buzz = []; taliaSet('ecoute'); taliaSet('veille'); return { a, off: window.__buzz.length }; });
    check('lists 1.224: vibrations: one short to listen, two short for your turn, one long for an error; none when turned off',
      JSON.stringify(buzz.a) === '["25","25,90,25","320"]' && buzz.off === 0, JSON.stringify(buzz));
  } finally { await ctx.close(); }
};
