// 1.235.0: fewer gestures and nothing out of reach. The library's recent changes one click away, with what was not opened
// since; approval cards that keep their buttons whatever their number (before: three requests on a phone hid them all),
// said in the person's language; several approved at once from a list that is read first, the sensitive ones left out;
// on a phone, Talia's light steps aside from a button and More is a sheet of tiles; a routine's hours in words.
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check, root, data }) => {
  const php = code => execFileSync('php', ['-r', "require '" + join(root, 'src/autoload.php') + "';$a=\\Talixio\\App::fromEnv();" + code],
    { env: { ...process.env, TALIXIO_DATA_DIR: data, TALIXIO_STORE: join(data, 'store'), TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw', TALIXIO_NOTIFY: 'none' } }).toString();
  const id = +php("$r=$a->library()->saveNote('/C1235','Changed by the assistant.md','# one');$i=(int)$r['id'];$a->store->q(\"UPDATE files SET changed_by='assistant', change='changed', changed=?, seen=NULL WHERE id=?\",[time(),$i]);"
    + "$t=$a->store->addTask('C1235 routine','x','0 9 * * 1',time()+86400);echo $i;");
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 412, height: 891 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage();
  const go = async h => { await p.evaluate(h => { location.hash = h; }, h); await idle(p); };
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);

    // the approvals, answered by the page: three easy ones and a command
    const mail = i => ({ id: 900 + i, tool: 'mail_send', class: 'B', created: 1, args: '{}', args_decoded: { to: `c${i}@example.org` }, summary: `Send email to c${i}@example.org: "Facture ${i}"\n\nBonjour,\nla facture ${i}.` });
    let list = [mail(1), mail(2), mail(3), { id: 904, tool: 'shell_run', class: 'C', created: 1, args: '{}', args_decoded: { command: 'ls' }, summary: 'Run ls' }], fail = 0; const done = [];
    await p.route('**/api/approvals', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ approvals: list, held: [] }) }));
    await p.route('**/api/approvals/*/approve', r => {
      const id = +r.request().url().match(/approvals\/(\d+)/)[1];
      if (id === fail) return r.fulfill({ status: 500, contentType: 'application/json', body: '{"error":"no mail server"}' });
      done.push(id); list = list.filter(x => x.id !== id); return r.fulfill({ contentType: 'application/json', body: '{"message":"ok","messages":[]}' });
    });
    await go('#chat'); await p.evaluate(() => loadApprovals()); await p.waitForSelector('#approvals .approval:nth-child(4)');
    const cards = await p.evaluate(() => [...document.querySelectorAll('#approvals .approval')].map(c => { const r = c.getBoundingClientRect();
      return { cut: c.scrollHeight - c.clientHeight, out: [...c.querySelectorAll('.approval-actions button')].some(b => b.getBoundingClientRect().bottom > r.bottom + 1), title: c.querySelector('.what').firstChild.textContent, body: c.querySelector('.what-body')?.textContent }; }));
    check('comfort 1.235: four requests on a phone: no card is cut, every button is inside its card', cards.length === 4 && cards.every(c => c.cut <= 1 && !c.out), JSON.stringify(cards));
    check('comfort 1.235: an email\'s request in French, the address and the subject as they are, its text apart', cards[0].title === 'Envoyer un e-mail à c1@example.org: "Facture 1"' && /la facture 1/.test(cards[0].body), JSON.stringify(cards[0]));
    const texts = await p.evaluate(() => [{ summary: 'Run board_add: title "Call"' }, { summary: 'Run unknown_tool: x 1' }, { summary: 'Send email to a@b.c (reply to email uid 12), cc d@e.f: "Hi"' }, { summary: '<img src=x>' }].map(a => apText(a).title));
    check('comfort 1.235: a known action is named, an unknown one stays as written, the copy (cc) is never dropped', JSON.stringify(texts) === JSON.stringify(['Ajouter une tâche : "Call"', 'Run unknown_tool: x 1', 'Envoyer un e-mail à a@b.c (une réponse), cc d@e.f: "Hi"', '<img src=x>']), JSON.stringify(texts));

    await go('#inbox'); await p.waitForSelector('#inbox-bulk:not([hidden]) [data-b=open]');
    await p.click('#inbox-bulk [data-b=open]');
    const bulk = await p.evaluate(() => ({ n: document.querySelectorAll('#inbox-bulk li').length, text: document.querySelector('#inbox-bulk').textContent }));
    check('comfort 1.235: « approve them together » lists what will be done first, without the command, and nothing is approved yet', bulk.n === 3 && !/Run ls/.test(bulk.text) && /une par une/.test(bulk.text) && done.length === 0, JSON.stringify(bulk));
    fail = 902; await p.click('#inbox-bulk [data-b=yes]'); await p.waitForFunction(() => /no mail server/.test(document.body.textContent)); await idle(p);
    check('comfort 1.235: the first failure stops there', JSON.stringify(done) === '[901]' && list.length === 3, JSON.stringify(done));
    fail = 0; await p.click('#inbox-bulk [data-b=open]'); await p.click('#inbox-bulk [data-b=yes]'); await p.waitForSelector('#inbox-bulk', { state: 'hidden' }); await idle(p);
    check('comfort 1.235: the listed ones are approved in order, the command still waits', JSON.stringify(done) === '[901,902,903]' && list.length === 1 && list[0].id === 904, JSON.stringify(done));

    // Talia's light over a button: put one under it, then take it away
    await go('#people');
    const tuck = async on => { await p.evaluate(on => { document.querySelector('#t1235')?.remove(); if (!on) return; const m = document.querySelector('#talia-mini'), b = document.createElement('button'); b.id = 't1235'; b.textContent = 'x';
      b.style.cssText = `position:fixed;left:${m.offsetLeft - 60}px;top:${m.offsetTop}px;width:110px;height:44px`; document.querySelector('main').append(b); }, on);
      return p.waitForFunction(on => document.querySelector('#talia-mini').classList.contains('tucked') === on, on, { timeout: 3000 }).then(() => true, () => false); };
    check('comfort 1.235: on a phone Talia\'s light steps aside from a button, and comes back', await tuck(true) && await tuck(false));
    await p.click('#more-btn');
    const more = await p.evaluate(() => { const a = [...document.querySelectorAll('#more-sheet a')].filter(x => x.getClientRects().length); return { n: a.length, icons: a.every(x => x.querySelector('svg.i')), row: new Set(a.slice(0, 3).map(x => Math.round(x.getBoundingClientRect().top))).size, first: a.slice(0, 2).map(x => x.textContent).join(), light: document.querySelector('#talia-mini').getClientRects().length }; });
    check('comfort 1.235: More is a sheet of tiles, three a row, each with its icon, Today then Talia first, her light out of the way', more.n === 11 && more.icons && more.row === 1 && more.first === "Aujourd'hui,Talia" && more.light === 0, JSON.stringify(more));
    await p.keyboard.press('Escape');

    await go('#tasks'); const when = await p.evaluate(() => [...document.querySelectorAll('#tasks .task')].find(x => /C1235/.test(x.textContent))?.querySelector('.when').textContent);
    check('comfort 1.235: a routine\'s hours in words', /Chaque lundi à 09:00/.test(when || ''), when);
    const crons = await p.evaluate(() => ['0 8 * * *', '5 7 * * 1-5', '0 9 1 * *', '*/5 * * * *', '0 9 1 * 1'].map(c => { const d = document.createElement('div'); d.innerHTML = cronHtml(c); return d.textContent; }));
    check('comfort 1.235: every day, weekdays, a day of the month; another pattern stays as written', /Tous les jours à 08:00/.test(crons[0]) && /En semaine à 07:05/.test(crons[1]) && /Le 1 du mois à 09:00/.test(crons[2]) && /\*\/5/.test(crons[3]) && /0 9 1 \* 1/.test(crons[4]), JSON.stringify(crons));

    // the recent changes, one click from the toolbar (phone and PC) and from the tree (PC)
    await go('#library');
    const n = await p.evaluate(() => ({ badge: +document.querySelector('#lib-changes b').textContent, name: document.querySelector('#lib-changes').getAttribute('aria-label'), seen: !!document.querySelector('#lib-changes').getClientRects().length }));
    check('comfort 1.235: the library\'s bar shows « Recent changes » on a phone, with the number not opened since', n.seen && n.badge >= 1 && /Modifications récentes · \d+ pas encore/.test(n.name), JSON.stringify(n));
    await p.click('#lib-changes'); await p.waitForSelector('#recent-dialog[open] .recent-item');
    await p.click('#recent-range [data-h="168"]'); await idle(p);
    check('comfort 1.235: one click opens them, the change by the assistant marked', await p.evaluate(() => [...document.querySelectorAll('#recent-list .unseen')].some(x => /Changed by the assistant/.test(x.textContent))));
    await p.click(`#recent-list [data-ack="${id}"]`); await idle(p);
    await p.waitForFunction(b => (+document.querySelector('#lib-changes b').textContent || 0) === b - 1, n.badge, { timeout: 5000 }).catch(() => {});
    check('comfort 1.235: acknowledged, it leaves the count', await p.evaluate(b => (+document.querySelector('#lib-changes b').textContent || 0) === b - 1, n.badge));
    await p.click('#recent-close'); await p.setViewportSize({ width: 1440, height: 900 }); await p.reload(); await p.waitForSelector('#lib-tree [data-changes]', { timeout: 10000 }); await idle(p);
    await p.click('#lib-tree [data-changes]'); await p.waitForSelector('#recent-dialog[open]');
    check('comfort 1.235: the tree opens them too, on the period chosen last time', await p.evaluate(() => document.querySelector('#recent-range [data-h="168"]').getAttribute('aria-pressed') === 'true'));
  } finally {
    php(`$a->store->q("DELETE FROM tasks WHERE title='C1235 routine'");$a->library()->deleteFolder('/C1235',true);`);
    await ctx.close();
  }
};
