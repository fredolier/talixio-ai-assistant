// 1.248.0: the manager's page: called after the firm or by the profession's word; nobody else has it; each change asks for the
// sign-in code; what waits, what was done and what is refused are said in the person's language.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const shots = process.env.COLLEAGUES_SHOTS;
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1280, height: 860 }, deviceScaleFactor: shots ? 2 : 1 });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const snap = async n => { if (shots) await p.screenshot({ path: `${shots}/${n}.png` }); };
  const mia = { id: 'mia', name: 'Mia Durand', email: 'mia@firm.example', manager: true, suspended: false, since: 1, sent: null };
  const noe = { id: 'noe', name: 'Noé Petit', email: 'noe@firm.example', manager: false, suspended: false, since: 1, sent: 1766500000 };
  let who = false, page = { ready: true, seats: 3, mail: true, code: 'app', open: false, people: [noe, mia, { ...noe, id: 'lea', name: '<b>Léa</b>', suspended: true, sent: null }], waiting: [], last: null };
  const sent = []; let refuse = null;
  await p.route('**/api/status', async r => { const x = await r.fetch(); const j = await x.json(); if (x.ok()) j.colleagues = who; await r.fulfill({ response: x, json: j }); });
  const mailed = []; let noMail = null;
  await p.route('**/api/colleagues/code', async r => { mailed.push(r.request().postDataJSON()); await r.fulfill(noMail ? { status: 403, json: { error: noMail } } : { json: { sent: 'm•••@firm.example' } }); });
  await p.route('**/api/colleagues', async r => {
    if (r.request().method() === 'POST') { const b = r.request().postDataJSON(); sent.push(b); if (refuse) { await r.fulfill({ status: 403, json: { error: refuse } }); return; } page = { ...page, waiting: [{ id: 'a'.repeat(16), at: 1, ...b }] }; }
    await r.fulfill({ json: page });
  });
  const again = async x => { page = { ...page, ...x }; await p.evaluate(() => loadColleagues()); await idle(p); };
  const text = s => p.evaluate(s => document.querySelector(s).textContent.trim(), s);
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])'); await p.waitForFunction(() => state.status && state.spaces?.length); await idle(p);
    await p.click('#account-btn'); check('colleagues 1.248: anyone else has no such page', !await p.evaluate(() => !!document.querySelector('#account-menu [data-go=colleagues]'))); await p.keyboard.press('Escape');
    await p.evaluate(() => { location.hash = '#colleagues'; }); await p.waitForFunction(() => location.hash === '#chat'); check('colleagues 1.248: nor by its address', !await p.isVisible('#view-colleagues'));

    who = true; await p.evaluate(() => refreshStatus()); await p.click('#account-btn');
    check('colleagues 1.248: without a firm\'s name, a plain one', await text('#account-menu [data-go=colleagues] .ai-label') === 'Mon organisation');
    await p.keyboard.press('Escape'); await p.evaluate(() => { document.documentElement.dataset.org = 'Cabinet Durand'; return refreshStatus(); }); await p.click('#account-btn'); await snap('menu');
    await p.click('#account-menu [data-go=colleagues]'); await p.waitForSelector('#coll-list .coll-row'); await idle(p);
    check('colleagues 1.248: the page carries the firm\'s name and the places used', await text('#coll-title') === 'Cabinet Durand' && await text('#coll-places') === '2 places utilisées sur 3', await text('#coll-places'));
    const rows = await p.evaluate(() => [...document.querySelectorAll('.coll-row')].map(r => [r.querySelector('b').textContent, r.querySelectorAll('button').length, r.querySelector('.coll-state').textContent]));
    check('colleagues 1.248: the manager first and untouchable, the suspended last, a name never read as HTML', rows[0][0] === 'Mia Durand' && rows[0][1] === 0 && rows[1][1] === 2 && /lien envoyé/.test(rows[1][2]) && rows[2][0] === '<b>Léa</b>' && rows[2][2] === 'accès suspendu' && rows[2][1] === 1, JSON.stringify(rows));
    const english = await p.evaluate(() => [...document.querySelectorAll('#view-colleagues button, #view-colleagues p, #coll-dialog label, #coll-dialog button')].map(e => e.textContent.trim()).filter(x => /\b(the|access|Send|Suspend|Reopen|Cancel|Add|name|address|code \()\b/.test(x)));
    check('colleagues 1.248: all of it in French', english.length === 0, JSON.stringify(english)); await snap('page');

    await p.click('#coll-add'); await p.fill('#coll-name', 'Zoé Martin'); await p.fill('#coll-email', 'zoe@firm.example'); await snap('ajouter');
    await p.click('#coll-go'); check('colleagues 1.248: nothing leaves without the code', sent.length === 0 && await p.isVisible('#coll-dialog'));
    refuse = 'Wrong code.'; await p.fill('#coll-code', '000000'); await p.click('#coll-go'); await p.waitForFunction(() => document.querySelector('#coll-err').textContent); 
    check('colleagues 1.248: a wrong code is said, what was typed stays', await p.inputValue('#coll-name') === 'Zoé Martin' && await p.inputValue('#coll-code') === '' && await text('#coll-err') !== 'Wrong code.', await text('#coll-err'));
    refuse = null; await p.fill('#coll-code', '123456'); await p.click('#coll-go'); await p.waitForSelector('#coll-dialog', { state: 'hidden' });
    check('colleagues 1.248: sent with the code and the language; it shows as being prepared', sent[1].do === 'add' && sent[1].code === '123456' && sent[1].lang === 'fr' && /en préparation/.test(await text('#coll-list')), JSON.stringify(sent[1]));
    page = { ...page, waiting: [], people: [...page.people, { ...noe, id: 'zoe-martin', name: 'Zoé Martin' }], last: { do: 'add', name: 'Zoé Martin', answer: 'ok' } };
    await p.waitForFunction(() => /Zoé Martin a été/.test(document.querySelector('#coll-last').textContent), null, { timeout: 8000 }); await idle(p);
    check('colleagues 1.248: the page follows by itself; full, nobody more can be added', await p.isDisabled('#coll-add') && /Toutes les places/.test(await text('#coll-notes'))); await snap('complet');
    for (const [kind, id] of [['suspend', 'noe'], ['access', 'noe'], ['resume', 'lea']]) {
      await p.click(`[data-coll=${kind}][data-who=${id}]`); const ask = await text('#coll-dlg-title'); if (kind === 'suspend') await snap('suspendre');
      check(`colleagues 1.248: ${kind} names the person and asks no more than the code`, /Noé Petit|Léa/.test(ask) && !await p.isVisible('#coll-name'), ask); await p.click('#coll-cancel');
    }
    await again({ last: { do: 'access', name: 'Noé Petit', answer: 'later' } }); check('colleagues 1.248: a refusal of the server is a sentence', /trop souvent/.test(await text('#coll-last')));
    await again({ mail: false, last: null }); check('colleagues 1.248: without emails, only suspend and reopen', !await p.$('[data-coll=access]') && await p.isDisabled('#coll-add') && /e-mails/.test(await text('#coll-notes')));
    await again({ code: '' }); check('colleagues 1.248: without two-step sign-in, only the way to turn it on', await p.evaluate(() => [...document.querySelectorAll('#coll-list button')].every(b => b.disabled) && !!document.querySelector('#coll-notes a[href="#settings/security"]')));
    await again({ ready: false, people: [], code: 'app' }); check('colleagues 1.248: before the server answered, it says so', /se prépare/.test(await text('#coll-places')) && !await p.isVisible('#coll-add'));
    // 1.254.0: no authenticator app, but the code by email: the password, the code, then the page stays open ten minutes
    await again({ ready: true, mail: true, code: 'mail', open: false, people: [mia, noe], waiting: [] });
    check('colleagues 1.254: with the code by email the page is there to use', !await p.isDisabled('#coll-add') && await text('#coll-notes') === '');
    const n = sent.length; await again({ people: [mia] }); check('colleagues 1.254: one place is said as one', await text('#coll-places') === '1 place utilisée sur 3'); await again({ people: [mia, noe] }); await p.click('[data-coll=suspend][data-who=noe]');
    check('colleagues 1.254: it asks for the password first', await p.isVisible('#coll-pw') && !await p.isVisible('#coll-code') && !await p.isVisible('#coll-again') && await text('#coll-go') === 'M’envoyer un code', await text('#coll-go')); await snap('mot-de-passe');
    noMail = 'The current password is wrong.'; await p.fill('#coll-pw', 'nope'); await p.click('#coll-go'); await p.waitForFunction(() => document.querySelector('#coll-err').textContent);
    check('colleagues 1.254: a wrong password stays there', await p.isVisible('#coll-pw') && !await p.isVisible('#coll-code'));
    noMail = null; await p.fill('#coll-pw', 'pw'); await p.click('#coll-go'); await p.waitForSelector('#coll-code', { state: 'visible' }); await snap('code-par-mail');
    check('colleagues 1.254: then for the code, said to be sent where', /m•••@firm\.example/.test(await text('label[for=coll-code]')) && !await p.isVisible('#coll-pw') && await text('#coll-err') === '' && await text('#coll-go') === 'Suspendre' && sent.length === n && mailed.at(-1).password === 'pw');
    await p.click('#coll-again'); await p.waitForFunction(() => !document.querySelector('#coll-go').disabled); check('colleagues 1.254: another code can be asked for', mailed.length === 3);
    page = { ...page, open: true }; await p.fill('#coll-code', '123456'); await p.click('#coll-go'); await p.waitForSelector('#coll-dialog', { state: 'hidden' });
    check('colleagues 1.254: sent with it', sent.at(-1).code === '123456' && sent.at(-1).do === 'suspend' && !('password' in sent.at(-1)));
    await again({ waiting: [] }); await p.click('[data-coll=access][data-who=noe]'); check('colleagues 1.254: the next change asks for nothing more', !await p.isVisible('#coll-pw') && !await p.isVisible('#coll-code'));
    refuse = 'Wrong code.'; await p.click('#coll-go'); await p.waitForSelector('#coll-pw', { state: 'visible' }); check('colleagues 1.254: the ten minutes over, the password again', !await p.isVisible('#coll-code')); refuse = null; await p.click('#coll-cancel');
    await p.setViewportSize({ width: 412, height: 891 }); await again({ ready: true, mail: true, people: [mia, noe, { ...noe, id: 'lea', name: 'Léa Bernard-Desmoulins de la Tour', suspended: true }] });
    const over = await p.evaluate(() => { const v = document.querySelector('#view-colleagues'); return v.scrollWidth - v.clientWidth; }); check('colleagues 1.248: 412 px: nothing wider than the page', over <= 1, String(over)); await snap('telephone');
    await p.click('#more-btn'); check('colleagues 1.248: on a phone it is under More', await p.isVisible('#more-colleagues') && await text('#more-colleagues') === 'Cabinet Durand');
    who = false; await p.evaluate(() => refreshStatus()); check('colleagues 1.248: and there for the manager only', !await p.isVisible('#more-colleagues'));
    check('colleagues 1.248: no error in the page', errors.length === 0, errors.join(' | '));
  } finally { await ctx.close(); }
};
