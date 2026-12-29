// 1.326.0: one conversation per agent, on the real server: sessions report as their hook does (agent1326.php), the person answers on
// the page, and what the session receives is read back. A question, a form (choice, boxes, yes or no, words), a permission, a report
// to read, a message over several lines, a stopped session reopened; the red count in the menu and the dot of each agent follow.
import { execFileSync, spawn } from 'node:child_process';
import { mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os'; import { join } from 'node:path';
import { idle, track } from './flows.mjs';
import { answers, cleared, freePort, startWeb } from './server.mjs';

export default async ({ browser, root, check }) => {
  const data = mkdtempSync(join(tmpdir(), 'talixio-agent-')), port = await freePort(), base = `http://127.0.0.1:${port}`;
  const env = { ...process.env, TALIXIO_DATA_DIR: data, TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw', TALIXIO_NOTIFY: 'none', TALIXIO_EMBEDDINGS: 'off' };
  const srv = startWeb(root, port, data, env); await answers(port);
  const agent = (what, x) => JSON.parse(execFileSync('php', [join(root, 'tests/browser/agent1326.php'), what, JSON.stringify(x)], { env }).toString());
  const got = id => agent('queued', { id, cwd: '' }).map(c => (c.kind === 'reply' ? '' : c.kind + ' ') + c.text);
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 } }); await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const ok = (name, pass, more) => check(`one agent: ${name}`, pass, more === undefined ? '' : typeof more === 'string' ? more : JSON.stringify(more));
  const shot = async name => { if (process.env.SHOTS) await p.screenshot({ path: `${process.env.SHOTS}/${name}.png` }); };
  const wait = (f, x) => p.waitForFunction(f, x, { timeout: 8000 });
  const until = async f => { for (let i = 0; i < 60; i++) { await again(); if (await p.evaluate(f)) return; await p.waitForTimeout(100); } throw new Error(`never came: ${f}`); };
  const again = async () => { await p.evaluate(async () => { AB.rev = -1; await pjLoad(); if (PJ.agent) await abRefresh(); await refreshStatus(); }); await idle(p); };
  const count = () => p.evaluate(() => { const b = document.querySelector('.rail .nav a[data-view=projects] .pj-wait-n'); return b.hidden ? 0 : +b.textContent; });
  const dots = () => p.evaluate(() => [...document.querySelectorAll('#pj-groups .pj-row:has(.pj-dot) .pj-name')].map(x => x.textContent).sort().join());
  const open = async name => { await p.click(`#pj-groups .pj-row:has(.pj-name:text-is("${name}"))`); await wait(n => document.querySelector('.pj-agent-who h2')?.textContent === n && !!document.querySelector('#pj-agent .ab-dock'), name); await idle(p); };
  const S = (id, more) => ({ id, cwd: '/fleet/' + id, ...more });
  let hook;
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#password'); await p.fill('#password', 'pw'); await p.press('#password', 'Enter'); await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    ok('nothing waits: no red count', await count() === 0);
    agent('turn', S('auditeur', { prompt: 'Vérifie la sauvegarde', say: 'La correction est prête.\n```\ngit log -3\n```\nQUESTION: Je publie la correction de la sauvegarde ?\nA) Oui, maintenant (recommandé)\nB) Attendre demain', question: 'Je publie la correction de la sauvegarde ?',
      read: { asks: [{ ask: 'Je publie la correction de la sauvegarde ?', options: [{ say: 'Oui, maintenant', of: 'A' }, { say: 'Attendre demain', of: 'B' }] }] } }));
    agent('turn', S('vitrine', { prompt: 'Refais la page d’accueil', say: 'J’ai deux versions de la page d’accueil.\n1. Quelle version garder, la claire avec la photo ou la sombre avec la vidéo ?\n2. Que mettre dans le menu : Services, Contact, Blog ?\n3. Afficher les prix ? Oui ou non.\n4. Quelle phrase d’accueil ?', read: { asks: [
      { ask: 'Quelle version garder ?', options: [{ say: 'La claire, avec la photo', of: '', best: true }, { say: 'La sombre, avec la vidéo', of: '' }] },
      { ask: 'Que mettre dans le menu ?', many: true, options: [{ say: 'Services', of: '', best: true }, { say: 'Contact', of: '', best: true }, { say: 'Blog', of: '' }] },
      { ask: 'Afficher les prix ?', options: [{ say: 'Oui', of: '' }, { say: 'Non', of: '' }] },
      { ask: 'Quelle phrase d’accueil ?', options: [] }] } }));
    agent('turn', S('veille', { prompt: 'Compare trois offres', say: 'Trois offres comparées, le tableau est prêt.', read: { kind: 'next', asks: [] } }));
    agent('work', S('anki', { say: 'Écris les tests de l’import' }));
    agent('turn', S('boutique', { prompt: 'Corrige le panier', say: 'Le panier est corrigé.', read: { kind: 'next', asks: [] } })); agent('stop', { id: 'fleet:boutique', cwd: '' });
    await p.evaluate(() => { location.hash = '#projects'; }); await p.waitForSelector('#pj-groups .pj-row'); await again();
    const list = await p.evaluate(() => [...document.querySelectorAll('#pj-groups section:not(.pj-rooms)')].map(s => s.querySelector('h3 span').textContent + ' : ' + [...s.querySelectorAll('.pj-name')].map(x => x.textContent).sort().join()));
    ok('the list, what waits first', JSON.stringify(list) === JSON.stringify(['Attendent votre réponse · 2 : auditeur,vitrine', 'À lire · 1 : veille', 'Travaillent · 1 : anki', 'Arrêtés ou terminés · 1 : boutique']), list);
    ok('two wait: 2 in the menu, a dot on each of them and on no other', await count() === 2 && await dots() === 'auditeur,vitrine', [await count(), await dots()]);
    ok('its line says what it asks', /Je publie la correction/.test(await p.textContent('.pj-row:has(.pj-name:text-is("auditeur")) .pj-where')));
    await shot('pc-point');

    // a question with choices
    await open('auditeur'); await shot('pc-question');
    const q = await p.evaluate(() => ({ state: document.querySelector('.pj-agent-who .pj-state').textContent, ask: document.querySelector('.ab-ask').textContent, to: document.querySelector('.ab-to').textContent, code: document.querySelector('.ab-code')?.open, own: document.querySelector('#thread').getClientRects().length, box: document.querySelector('#composer').getClientRects().length }));
    ok('its own conversation: its question, who one writes to, nothing of the assistant’s', /Attend votre réponse/.test(q.state) && /Je publie/.test(q.ask) && /Vous écrivez à auditeur/.test(q.to) && q.own === 0 && q.box === 0, q);
    ok('its commands are folded', q.code === false && /rien à faire de votre côté/.test(await p.textContent('.ab-code summary')));
    await p.click('#pj-all'); await p.waitForSelector('#thread', { state: 'visible' }); await again();
    ok('opened and left without an answer, it still waits', await count() === 2 && await dots() === 'auditeur,vitrine', [await count(), await dots()]);
    ok('the conversation with the assistant holds no status', await p.evaluate(() => !document.querySelector('#thread #pj-brief') && document.querySelector('#pj-point').hidden));
    await open('auditeur'); await p.click('.ab-ask button:has-text("Oui, maintenant")'); await wait(() => document.querySelectorAll('.pj-dot').length === 1); await again();
    ok('the choice reaches the session, once', got('fleet:auditeur').length === 1 && /Oui, maintenant|^A\b/.test(got('fleet:auditeur')[0]), got('fleet:auditeur'));
    ok('answered: its dot goes, the count goes down, it is at work', await count() === 1 && await dots() === 'vitrine' && /Travaille/.test(await p.textContent('.pj-agent-who .pj-state')), [await count(), await dots(), await p.textContent('.pj-agent-who')]);

    // the form
    await p.click('.pj-next'); await wait(() => document.querySelector('.pj-agent-who h2').textContent === 'vitrine' && document.querySelector('#pj-agent .ask-form')); await idle(p);
    const F = '#pj-agent .ask-form', form = await p.evaluate(F => { const f = document.querySelector(F); return { n: f.querySelectorAll('.ask-q').length, on: f.querySelectorAll('input:checked').length, yn: f.querySelectorAll('.ask-yn .ask-o').length, off: f.querySelector('[type=submit]').disabled, note: f.querySelector('.ask-foot p').textContent, state: document.querySelector('.pj-agent-who .pj-state').textContent }; }, F);
    ok('« next » leads to the form: four questions, the advice ticked, what is left is said', form.n === 4 && form.on === 3 && form.yn === 2 && form.off && /2 questions/.test(form.note) && /Attend 4 réponses/.test(form.state), form);
    await shot('pc-form');
    await p.locator(F + ' .ask-q').nth(1).getByText('Contact').click(); await p.locator(F + ' .ask-q').nth(1).getByText('Blog').click();
    await p.locator(F + ' .ask-yn').getByText('Non').click(); await p.locator(F + ' textarea').last().fill('Votre site, prêt en une semaine.\nOn s’occupe de tout.');
    await p.click('.pj-row:has(.pj-name:text-is("anki"))'); await wait(() => document.querySelector('.pj-agent-who h2').textContent === 'anki'); await open('vitrine');
    ok('another agent read meanwhile: what was ticked and written is still there', /une semaine/.test(await p.locator(F + ' textarea').last().inputValue()) && await p.isEnabled(F + ' [type=submit]'));
    await p.click(F + ' [type=submit]'); await wait(() => !document.querySelector('.pj-dot')); await again();
    const sent = got('fleet:vitrine').join('\n---\n');
    ok('the answers reach the session, each with its question, lines kept', got('fleet:vitrine').length === 1 && /La claire, avec la photo/.test(sent) && /Services/.test(sent) && /Blog/.test(sent) && !/Contact/.test(sent) && /prix \?\n→ Non/.test(sent) && /une semaine\.\nOn s’occupe de tout/.test(sent), sent);
    ok('nothing waits any more', await count() === 0 && await dots() === '');

    // a report is only to be read
    await open('veille'); await again();
    ok('a report has no question, and opening it is reading it', await p.locator('#pj-agent .ab-ask').count() === 0 && !/À lire/.test(await p.textContent('#pj-groups')), await p.textContent('#pj-groups'));
    await p.fill('#ab-reply', 'Merci.'); await open('anki');
    ok('what is being written to one is not shown to another', await p.inputValue('#ab-reply') === '');
    await p.fill('#ab-reply', 'Deux choses :'); await p.press('#ab-reply', 'Shift+Enter'); await p.type('#ab-reply', '- le bouton plus grand'); await p.press('#ab-reply', 'Shift+Enter'); await p.type('#ab-reply', '- le nombre de cartes'); await shot('pc-message'); await p.press('#ab-reply', 'Enter');
    await wait(() => document.querySelector('#ab-reply').value === '');
    ok('a message over several lines arrives as it was written', JSON.stringify(got('fleet:anki')) === JSON.stringify(['Deux choses :\n- le bouton plus grand\n- le nombre de cartes']), got('fleet:anki'));
    await open('veille'); ok('and it is found again on the way back', await p.inputValue('#ab-reply') === 'Merci.' && got('fleet:veille').length === 0);
    agent('turn', S('veille', { prompt: 'Et le prix ?', say: 'Le prix est de 40 €.', read: { kind: 'next', asks: [] } })); await open('anki'); await open('veille');
    ok('what came since the last visit is marked', await p.locator('.ab-since').count() === 1 && /40 €/.test(await p.evaluate(() => document.querySelector('.ab-since').nextElementSibling.parentElement.lastElementChild.textContent)));

    // a real hook that waits: a permission, then an answer in one's own words
    const script = await p.evaluate(() => fetch('api/agents/hook.sh?machine=portable').then(r => r.text())), sh = join(data, 'hook.sh'); writeFileSync(sh, script);
    const run = (mode, ev) => new Promise(res => {
      hook = spawn('sh', [sh, mode], { env: { ...process.env, TALIXIO_WAIT: '25' } }); let out = '', err = '';
      hook.stdout.on('data', d => { out += d; }); hook.stderr.on('data', d => { err += d; }); hook.on('close', code => res({ code, out, err }));
      hook.stdin.end(JSON.stringify({ session_id: 'cc1', cwd: '/work/caisse', ...ev }));
    });
    await run('event', { hook_event_name: 'UserPromptSubmit', prompt: 'Répare la caisse' });
    const perm = run('permission', { hook_event_name: 'PermissionRequest', tool_name: 'Bash', tool_input: { command: 'rm -rf dist' } });
    await until(() => !!(document.querySelector('.pj-dot')));
    ok('a permission waits too: its dot, its count', await count() === 1 && await dots() === 'caisse' && /Demande votre permission/.test(await p.textContent('.pj-row.wait .pj-where')), await dots());
    await open('caisse'); await shot('pc-permission'); await p.click('#pj-agent .ab-perm [data-abact=deny]'); const no = await perm;
    ok('« Deny » reaches the session that waits', JSON.parse(no.out || '{}').hookSpecificOutput?.decision?.behavior === 'deny', no);
    const turn = run('reply', { hook_event_name: 'Stop', last_assistant_message: 'La caisse est réparée. Quel jour faut-il l’installer ?' });
    await until(() => !!(document.querySelector('#pj-agent .ab-ask .ab-own'))); await idle(p);
    ok('a question without choices: said as one, answered in the box', /Quel jour/.test(await p.textContent('.ab-own')));
    await p.fill('#ab-reply', 'Lundi matin.\nPas avant 9 h.'); await p.click('#pj-agent [data-abact=send]'); const said = await turn;
    ok('the words reach the session that waits, both lines', said.code === 2 && /Lundi matin\.\nPas avant 9 h\./.test(said.err), said);
    // a picture it sends is touched in its conversation: it opens over it, larger if wanted, and closing it leaves one where one was
    const png = join(data, 'accueil.png'); writeFileSync(png, await p.screenshot()); execFileSync('sh', [sh, 'send', png, 'cc1'], { env: process.env });
    await until(() => !!document.querySelector('#pj-agent .ab-shot')); await p.click('#pj-agent .ab-shot'); await p.waitForFunction(() => document.querySelector('.ask-full-pic img')?.naturalWidth > 0);
    await shot('pc-picture'); await p.click('.ask-full [data-f=in]'); ok('a picture it sent opens full screen and is made larger', await p.evaluate(() => document.querySelector('.ask-full-pic').scrollWidth > innerWidth && location.hash.startsWith('#projects/m/')));
    await p.keyboard.press('Escape'); await p.waitForFunction(() => !document.querySelector('.ask-full')); ok('closed, its conversation is still there', await p.isVisible('#pj-agent #ab-reply'));
    const late = run('reply', { hook_event_name: 'Stop', last_assistant_message: 'C’est noté pour lundi. Autre chose ?' });
    await until(() => !!(/Autre chose/.test(document.querySelector('#pj-agent .ab-own')?.textContent || ''))); await idle(p);
    await p.click('.ab-waits [data-abact=seen]'); await again();
    ok('« nothing to answer »: it no longer waits, and nothing was sent', await count() === 0 && await dots() === '' && got('claude-code:cc1').length === 2, got('claude-code:cc1'));
    hook.kill(); await late;

    // stopped: it reads nothing, so there is nowhere to write; reopened, it goes on
    await open('boutique'); const over = await p.evaluate(() => ({ box: !!document.querySelector('#pj-agent #ab-reply'), text: document.querySelector('#pj-agent .ab-dock').textContent, state: document.querySelector('.pj-agent-who .pj-state').textContent }));
    ok('a stopped session: said, no box to write to it, a new one to go on', !over.box && /ne lira pas de message/.test(over.text) && /nouvelle session/.test(over.text) && /Arrêté/.test(over.state), over); await shot('pc-stopped');
    agent('turn', { id: 'cc2', agent: 'claude-code', cwd: '/work/lettre', machine: 'portable', prompt: 'Écris la lettre', say: 'La lettre est écrite.', read: { kind: 'next', asks: [] } });
    await run('event', { session_id: 'cc2', cwd: '/work/lettre', hook_event_name: 'SessionEnd', reason: 'exit' }); await again(); await open('lettre');
    ok('an ended one can be reopened', !(await p.locator('#pj-agent #ab-reply').count()) && await p.isVisible('#pj-agent [data-abact=reopen]')); await shot('pc-reopen');
    await p.click('#pj-agent [data-abact=reopen]'); await wait(() => /n.écoute pas|not listening/.test(document.querySelector('#toast').textContent));
    ok('its machine does not listen: said, and the button is still there', await p.isEnabled('#pj-agent [data-abact=reopen]'));
    agent('next', { machine: 'portable', id: '', cwd: '' }); await p.click('#pj-agent [data-abact=reopen]'); await p.waitForSelector('#pj-agent #ab-reply'); await idle(p);
    await p.fill('#ab-reply', 'Ajoute la date.'); await p.click('#pj-agent [data-abact=send]'); await wait(() => document.querySelector('#ab-reply').value === '');
    const next = agent('next', { machine: 'portable', id: '', cwd: '' });
    ok('reopened, its machine goes on with that very session and what was written', next[0] === 200 && /^resume\n\d+\n\/work\/lettre\ncc2\nAjoute la date\.$/.test(next[1]), next);

    // details, the agents' own page, and a phone
    await p.click('.pj-agent-bar [data-g=details]'); await p.waitForSelector('#pj-pane h3');
    ok('its details open beside its conversation', await p.isVisible('#pj-agent .ab-dock') && await p.evaluate(() => location.hash.endsWith('/details'))); await shot('pc-details');
    await p.click('#pj-pane .pj-x'); await wait(() => document.querySelector('#pj-pane').hidden); ok('and close without leaving it', await p.isVisible('#pj-agent .ab-dock'));
    await p.evaluate(() => { location.hash = '#agents'; }); await idle(p); await p.waitForSelector('#ab-cols .ab-card'); await p.click('#ab-cols .ab-card:has-text("anki")'); await p.waitForSelector('#ab-main #ab-detail .ab-dock');
    ok('Agents has its conversation back', await p.isVisible('#ab-main #ab-reply'));
    agent('turn', S('vitrine', { say: 'Tout est prêt.\n1. Mettre le site en ligne ?\n2. Quel jour ?', read: { asks: [{ ask: 'Mettre le site en ligne ?', options: [{ say: 'Oui', of: '' }, { say: 'Non', of: '' }] }, { ask: 'Quel jour ?', options: [] }] } }));
    await p.setViewportSize({ width: 412, height: 891 }); await p.evaluate(() => { location.hash = '#projects'; }); await idle(p); await again();
    const tel = await p.evaluate(() => ({ list: document.querySelector('#pj-side').getClientRects().length, mid: document.querySelector('#pj-mid').getClientRects().length, more: document.querySelector('#more-btn .pj-wait-n').textContent, over: document.documentElement.scrollWidth - innerWidth }));
    ok('on a phone: the list first, the red count on More', tel.list === 1 && tel.mid === 0 && tel.more === '1' && tel.over <= 0, tel); await shot('tel-list');
    await open('vitrine'); await p.waitForSelector('#pj-agent .ask-form'); await shot('tel-form');
    const fit = await p.evaluate(() => ({ over: document.documentElement.scrollWidth - innerWidth, low: [...document.querySelectorAll('#pj-agent :is(button,a.btn,.ask-o)')].filter(b => b.getClientRects().length && b.getBoundingClientRect().height < 40).map(b => b.textContent.trim().slice(0, 30)), side: document.querySelector('#pj-side').getClientRects().length }));
    ok('on a phone: the conversation takes the page, nothing overflows, every target its size', fit.over <= 0 && fit.low.length === 0 && fit.side === 0, fit);
    await p.click('.pj-agent-bar .pj-to-list'); await wait(() => document.querySelector('#pj-side').getClientRects().length === 1); ok('and its arrow leads back to the list', await p.evaluate(() => location.hash === '#projects'));
    await p.click('#pj-all'); await p.waitForSelector('#composer', { state: 'visible' }); await shot('tel-assistant'); await p.click('#pj-switch [data-pj=point]'); await p.waitForSelector('#pj-brief .pj-ask'); await shot('tel-point');
    await p.click('.pj-bar:not(.pj-agent-bar) .pj-to-list'); await p.waitForSelector('#pj-side', { state: 'visible' }); ok('the assistant has its line in the list, and where everything stands its own view', await p.isVisible('#pj-side'));
    ok('no error in the page', !errors.length, errors.join(' | '));
  } finally { hook?.kill(); await ctx.close(); await cleared([srv], data); }
};
