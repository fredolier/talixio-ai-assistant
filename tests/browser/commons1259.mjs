// 1.259.0: the firm's common library, end to end: the container that holds it and the assistants of three colleagues, each a real
// server. The manager opens folders, a colleague adds and writes, two write in the same text, one may only read.
import { spawnSync } from 'node:child_process';
import { createHmac, randomBytes } from 'node:crypto';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { idle, track } from './flows.mjs';
import { answers, freePort, startWeb } from './server.mjs';

export default async ({ browser, root, check }) => {
  const shots = process.env.COMMONS_SHOTS, dir = mkdtempSync(join(tmpdir(), 'commons-')), secret = randomBytes(32).toString('hex'), made = 1766500000, servers = [], errors = [];
  const people = [{ id: 'ann', name: 'Ann Roy', manager: true, created: made }, { id: 'bob', name: 'Bob Lee', manager: false, created: made }, { id: 'cyd', name: 'Cyd Fox', manager: false, created: made }];
  const env = d => ({ PATH: process.env.PATH, HOME: d, TALIXIO_DATA_DIR: d, TALIXIO_PROVIDER: 'echo', TALIXIO_EMBEDDINGS: 'off', TALIXIO_NOTIFY: 'none', PHP_CLI_SERVER_WORKERS: '4' });
  const start = async (id, more) => { const d = mkdtempSync(join(dir, id)), port = await freePort(); servers.push(startWeb(root, port, d, { ...env(d), ...more })); await answers(port); return [d, `http://127.0.0.1:${port}`]; };
  try {
    const [libDir, libUrl] = await start('lib', { TALIXIO_COMMONS_SERVES: secret });
    const told = list => spawnSync('php', [join(root, 'bin/talixio'), 'commons-people', JSON.stringify({ people: list })], { env: { ...env(libDir), TALIXIO_COMMONS_SERVES: secret } }).status;
    check('commons 1.259: the library is told of the people', told(people) === 0);
    const enter = async (id, name, opts = {}) => {
      const [, url] = await start(id, { TALIXIO_WEB_PASSWORD: 'pw', TALIXIO_INSTANCE: id, TALIXIO_PERSON_NAME: name, TALIXIO_THEME_ORG: 'Cabinet Durand', TALIXIO_COMMONS_URL: libUrl, TALIXIO_COMMONS_KEY: createHmac('sha256', secret).update(`commons:${id}:${made}`).digest('hex') });
      const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1280, height: 860 }, deviceScaleFactor: shots ? 2 : 1, ...opts });
      await ctx.addInitScript(track);
      const p = await ctx.newPage(); p.setDefaultTimeout(8000); p.on('pageerror', e => errors.push(`${id}: ${e.message}`)); p.on('dialog', d => d.accept().catch(() => {}));
      await p.goto(url + '/'); await p.waitForSelector('#login:not([hidden])'); await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]');
      await p.waitForSelector('#shell:not([hidden])'); await p.waitForFunction(() => state.status && state.spaces?.length); await idle(p);
      return p;
    };
    const ann = await enter('ann', 'Ann Roy'), bob = await enter('bob', 'Bob Lee'), cyd = await enter('cyd', 'Cyd Fox', { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });
    const snap = async (p, n) => { if (shots) await p.screenshot({ path: `${shots}/${n}.png` }); };
    const go = async (p, hash) => { await p.evaluate(h => { if (location.hash === h) route(); else location.hash = h; }, hash); await idle(p); };
    const rows = p => p.$$eval('#comm-list .comm-row .name b', x => x.map(e => e.textContent));
    const row = (p, name) => p.locator('#comm-list .comm-row', { hasText: name });
    const menu = async (p, name, label) => { await row(p, name).locator('.kebab').click(); await p.locator('.row-menu .row-menu-item', { hasText: label }).click(); };
    const ok = async p => { await p.click('#comm-form button[type=submit]'); await idle(p); };

    // from the documents to the firm's
    await go(ann, '#library');
    check('commons 1.259: the library has two sides, the firm\'s under its name', await ann.isVisible('#view-library .comm-where') && (await ann.textContent('#view-library .comm-where')).includes('Bibliothèque de Cabinet Durand'), await ann.textContent('#view-library .comm-where'));
    await ann.click('#view-library .comm-where [data-go=commons]'); await ann.waitForSelector('#view-commons:not([hidden]) .placeholder');
    check('commons 1.259: empty, it says where to start', (await ann.textContent('#comm-list')).includes('Commencez par un dossier'), await ann.textContent('#comm-list'));
    const make = async (name, everyone, given = {}, level = 'internal') => {
      await go(ann, '#commons'); await ann.click('#comm-add'); await ann.fill('#comm-form [name=name]', name); await ann.selectOption('#comm-form [name=everyone]', everyone); await ann.selectOption('#comm-form [name=level]', level);
      for (const [id, may] of Object.entries(given)) await ann.selectOption(`#comm-form [name="p:${id}"]`, may);
      if (name === 'Associés') await snap(ann, 'droits');
      await ok(ann);
    };
    await make('Modèles', 'read'); await make('Dossiers', 'edit'); await make('Associés', 'none', { bob: 'read' }, 'confidential');
    check('commons 1.259: the manager made three folders', (await rows(ann)).length === 3, JSON.stringify(await rows(ann)));
    await go(bob, '#commons'); await go(cyd, '#commons');
    check('commons 1.259: each sees those open to them', (await rows(bob)).join() === 'Associés,Dossiers,Modèles' && (await rows(cyd)).join() === 'Dossiers,Modèles', JSON.stringify([await rows(bob), await rows(cyd)]));
    check('commons 1.259: a colleague neither makes nor manages them', !await bob.isVisible('#comm-add') && !await bob.isVisible('#comm-more') && !await row(bob, 'Dossiers').locator('.kebab').count());

    // a document added, a note written
    await row(bob, 'Dossiers').click(); await bob.waitForFunction(() => COMM.folder === '/Dossiers'); await idle(bob);
    writeFileSync(join(dir, 'Bail.txt'), 'Un bail commercial de neuf ans.'); writeFileSync(join(dir, 'page.html'), '<script>top.stolen=1</script><p>Une page.</p>');
    await bob.setInputFiles('#comm-upload', [join(dir, 'Bail.txt'), join(dir, 'page.html')]); await bob.waitForFunction(() => document.querySelectorAll('#comm-list [data-doc]').length === 2);
    await bob.click('#comm-add'); await bob.locator('.row-menu .row-menu-item', { hasText: 'Nouvelle note' }).click(); await bob.fill('#comm-form [name=name]', 'Point du lundi'); await ok(bob);
    await bob.waitForSelector('#comm-body [contenteditable=true]'); await bob.click('#comm-body [contenteditable=true]'); await bob.keyboard.type('Relancer le greffe.');
    await bob.waitForFunction(() => document.querySelector('#comm-state').textContent === '· enregistré');
    const doc = await bob.evaluate(() => commDoc.f.id);
    check('commons 1.259: a note saves by itself', await cyd.evaluate(id => commGet('text/' + id).then(r => r.text.trim()), doc) === 'Relancer le greffe.');
    await bob.click('.comm-head [href*=commons]'); await bob.waitForSelector('#comm-list [data-doc]'); await idle(bob); // closed: what was typed is found

    // on a phone, a colleague finds it, and sees who writes
    await cyd.fill('#comm-q', 'greffe'); await cyd.press('#comm-q', 'Enter'); await cyd.waitForSelector('#comm-list [data-doc]');
    check('commons 1.259: found by what it says', (await rows(cyd)).join() === 'Point du lundi.md', JSON.stringify(await rows(cyd)));
    await snap(cyd, 'telephone-recherche');
    await go(bob, '#commons/doc/' + doc); await bob.waitForSelector('#comm-edit'); await bob.click('#comm-edit'); await bob.waitForSelector('#comm-body [contenteditable=true]'); await idle(bob);
    await row(cyd, 'Point du lundi').click(); await cyd.waitForSelector('#comm-others:not([hidden])');
    check('commons 1.259: a colleague who writes is named', (await cyd.textContent('#comm-others')).includes('Bob Lee'), await cyd.textContent('#comm-others'));
    await snap(cyd, 'telephone-document'); await snap(bob, 'document');
    check('commons 1.259: it fits the phone', await cyd.evaluate(() => document.documentElement.scrollWidth <= innerWidth));

    // two at once: neither is lost
    await cyd.click('#comm-edit'); await cyd.waitForSelector('#comm-body [contenteditable=true]');
    await cyd.click('#comm-body [contenteditable=true]'); await cyd.keyboard.type('Appeler le client. '); await cyd.evaluate(() => { commDoc.rev = 'older'; });
    await cyd.waitForSelector('#comm-dialog[open]');
    check('commons 1.259: the second to save is asked, not refused in silence', (await cyd.textContent('#comm-form')).includes('modifié « Point du lundi.md » entre-temps'), await cyd.textContent('#comm-form'));
    await snap(cyd, 'telephone-conflit'); await ok(cyd); await cyd.waitForFunction(() => commDoc && !commDoc.held && !document.querySelector('#comm-dialog').open);
    await go(cyd, '#commons/in/%2FDossiers');
    check('commons 1.259: both texts are there', (await rows(cyd)).includes('Point du lundi (version de Cyd Fox).md') && (await rows(cyd)).includes('Point du lundi.md'), JSON.stringify(await rows(cyd)));

    // the network cut, then the right taken back: what was typed is kept, tried again, or handed back
    const typed = async word => { await go(bob, '#commons/doc/' + doc); await bob.waitForSelector('#comm-edit'); await bob.click('#comm-edit'); await bob.click('#comm-body [contenteditable=true]'); await bob.keyboard.type(word); };
    const text = () => ann.evaluate(id => commGet('text/' + id).then(r => r.text), doc);
    await typed('Coupure. '); await bob.route('**/api/commons/note', r => r.abort()); await go(bob, '#commons/in/%2FDossiers');
    check('commons 1.259: the network cut, the text waits', await bob.evaluate(() => commLeft.size === 1) && !(await text()).includes('Coupure'));
    await bob.unroute('**/api/commons/note'); await bob.waitForFunction(() => commLeft.size === 0, null, { timeout: 12000 });
    check('commons 1.259: and is saved when it is back, the page left', (await text()).includes('Coupure'), await text());
    await typed('Refus. '); await bob.route('**/api/commons/note', r => r.fulfill({ status: 403, contentType: 'application/json', body: '{"error":"You can read this folder, not change it."}' })); await go(bob, '#commons/in/%2FDossiers');
    await bob.waitForSelector('#comm-dialog[open] textarea');
    check('commons 1.259: refused for good, the text is handed back', (await bob.inputValue('#comm-form textarea')).includes('Refus') && (await bob.textContent('#comm-form')).includes('pas pu être enregistré'), await bob.textContent('#comm-form'));
    await bob.click('#comm-form [data-a=other]'); await bob.unroute('**/api/commons/note'); // the dialog says it closed a moment after the press
    check('commons 1.259: and nothing more is tried', await bob.waitForFunction(() => commLeft.size === 0).then(() => true, () => false));

    // what one may only read, and a page of a colleague's
    const files = await bob.evaluate(() => commGet('list', { folder: '/Dossiers' }).then(l => Object.fromEntries(l.files.map(f => [f.name, f.id]))));
    await go(cyd, '#commons/doc/' + files['page.html']); await cyd.waitForSelector('#comm-body textarea');
    check('commons 1.259: a colleague\'s page is shown as text', await cyd.evaluate(() => top.stolen === undefined && document.querySelector('#comm-body textarea').value.includes('<script>')));
    await ann.evaluate(() => commDo('note', { folder: '/Modèles', name: 'Lettre', text: '# Lettre\n\nMadame, Monsieur,' })); await go(bob, '#commons/in/' + encodeURIComponent('/Modèles')); await row(bob, 'Lettre').click(); await bob.waitForSelector('#comm-body .md-visual');
    check('commons 1.259: a template is read, not changed', !await bob.isVisible('#comm-edit') && !await bob.locator('#comm-body [contenteditable=true]').count());
    await bob.click('#comm-menu'); await bob.locator('.row-menu .row-menu-item', { hasText: 'Copier dans mes documents' }).click(); await ok(bob);
    check('commons 1.259: and copied to one\'s own', await bob.evaluate(async () => (await api('api/library?folder=/Inbox')).files.some(f => f.name === 'Lettre.md')));

    // one's own, put there
    await bob.evaluate(() => api('api/library/note', { method: 'POST', body: { folder: '/', name: 'Mienne.md', content: 'À partager.' } })); await go(bob, '#library'); await bob.waitForSelector('#lib-list .lib-row[data-id]');
    await bob.locator('#lib-list .lib-row', { hasText: 'Mienne' }).locator('.kebab').click(); await bob.locator('.row-menu .row-menu-item', { hasText: 'Mettre dans la bibliothèque commune' }).click();
    await bob.waitForSelector('#comm-form [data-path]'); check('commons 1.259: only where one may write', (await bob.$$eval('#comm-form [data-path]', b => b.map(x => x.dataset.path))).join() === '/Dossiers');
    await bob.click('#comm-form [data-path]'); await bob.waitForFunction(() => document.querySelector('#comm-form [type=submit]:not([disabled])')); await snap(bob, 'mettre'); await ok(bob); await go(bob, '#commons/in/%2FDossiers');
    check('commons 1.259: a document of one\'s own is put there', (await rows(bob)).includes('Mienne.md') && await bob.evaluate(async () => (await commGet('text/' + COMM.list.files.find(f => f.name === 'Mienne.md').id)).text) === 'À partager.', JSON.stringify(await rows(bob))); await snap(bob, 'dossier');

    // moved, renamed, deleted, brought back; the journal
    await bob.click('#comm-add'); await bob.locator('.row-menu .row-menu-item', { hasText: 'Nouveau dossier' }).click(); await bob.fill('#comm-form [name=name]', 'Dupont'); await ok(bob);
    await menu(bob, 'Bail', 'Déplacer'); await bob.waitForSelector('#comm-form [data-path]'); await bob.click('#comm-form [data-path$=Dupont]'); await bob.waitForFunction(() => document.querySelector('#comm-form b').textContent.endsWith('Dupont')); await ok(bob);
    await menu(bob, 'Mienne', 'Renommer'); await bob.fill('#comm-form [name=name]', 'Commune.md'); await ok(bob);
    check('commons 1.259: moved and renamed', (await rows(bob)).includes('Commune.md') && !(await rows(bob)).includes('Bail.txt') && (await rows(bob)).includes('Dupont'), JSON.stringify(await rows(bob)));
    await menu(bob, 'Commune', 'Supprimer'); await bob.waitForFunction(() => !document.querySelector('#comm-list').textContent.includes('Commune.md'));
    await go(ann, '#commons'); await ann.click('#comm-more'); await ann.locator('.row-menu .row-menu-item', { hasText: 'Corbeille' }).click(); await ann.waitForSelector('#comm-form [data-i]'); await ann.click('#comm-form [data-i]'); await ann.waitForFunction(() => !document.querySelector('#comm-form [data-i]')); await ok(ann);
    await go(ann, '#commons/in/%2FDossiers'); check('commons 1.259: the manager brings it back', (await rows(ann)).includes('Commune.md'));
    await ann.click('#comm-more'); await ann.locator('.row-menu .row-menu-item', { hasText: 'Journal' }).click(); await ann.waitForSelector('#comm-form .comm-lines li');
    check('commons 1.259: and reads who did what', /Bob Lee.*a supprimé.*Commune\.md/s.test(await ann.textContent('#comm-form')), (await ann.textContent('#comm-form')).slice(0, 300)); await snap(ann, 'journal'); await ok(ann);
    await go(ann, '#commons'); await snap(ann, 'accueil');

    // rights taken back, someone gone
    await menu(ann, 'Dossiers', 'Qui peut l\'ouvrir'); await ann.selectOption('#comm-form [name=everyone]', 'read'); await ok(ann); await go(bob, '#commons/in/%2FDossiers');
    check('commons 1.259: a right taken back shows at once', !await bob.isVisible('#comm-add'));
    told(people.slice(0, 2)); await go(cyd, '#commons');
    check('commons 1.259: someone gone is told so', (await cyd.textContent('#comm-list')).includes('fermé'), await cyd.textContent('#comm-list'));
    check('commons 1.259: nothing is left in English', !/\b(the|your|folder|document is|Add|New)\b/.test(await ann.evaluate(() => document.querySelector('#view-commons').innerText)));
    check('commons 1.259: no error in the pages', errors.length === 0, errors.join(' | '));
  } finally { for (const s of servers) s.kill(); for (const c of browser.contexts().slice(1)) await c.close(); rmSync(dir, { recursive: true, force: true }); }
};
