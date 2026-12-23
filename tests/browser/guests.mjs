// People invited to folders (docs/design/guests.md): from the folder's menu to their own page, on a computer and on a phone.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'en-US', viewport: { width: 1280, height: 860 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(); const bad = []; p.on('pageerror', e => bad.push(e.message));
  const call = (path, body) => p.evaluate(async ([path, body]) => (await fetch(path, body ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' }, body: JSON.stringify(body) } : { headers: { 'X-Talixio': '1' } })).json(), [path, body]);
  const shot = async (page, name) => { if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/${name}.png` }); };
  const phone = await browser.newContext({ locale: 'fr-FR', viewport: { width: 390, height: 844 }, deviceScaleFactor: process.env.SHOTS ? 2 : 1 });
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p); p.setDefaultTimeout(8000);
    await call('api/library/note', { folder: '/Guests test/Case', name: 'Summary.md', content: '# Summary\n\nWhat was agreed.' });
    const open = async () => { await p.evaluate(() => { location.hash = '#chat'; }); await p.evaluate(() => { location.hash = '#library'; }); await idle(p); await p.evaluate(() => { location.hash = '#library/Guests test/Case'; return loadLibrary(); }); await idle(p); await p.click('#lib-folder-menu'); };
    await open();
    check('guests: off, the folder\'s menu says nothing of them', !(await p.textContent('.row-menu')).includes('Invite someone'));
    await p.keyboard.press('Escape');
    await call('api/settings', { changes: { TALIXIO_GUESTS: '1', TALIXIO_PUBLIC_URL: base } });
    await open();
    await p.click('.row-menu-item:has-text("Invite someone to this folder")');
    await p.waitForSelector('#guests-dialog[open]');
    await p.fill('#gu-name', 'Camille Martin'); await p.fill('#gu-email', 'camille@example.com'); await p.selectOption('#gu-add', '1');
    await p.click('#gu-form button[type=submit]'); await p.waitForSelector('#gu-new input'); await idle(p);
    const link = await p.inputValue('#gu-new input');
    const card = await p.textContent('#gu-list .guest');
    check('guests: inviting shows the link once, and the person in the list', /\/guest\/join\/[\w-]{40,}$/.test(link) && card.includes('Camille Martin') && card.includes('invitation sent') && card.includes('/Guests test/Case'), card);
    await shot(p, 'inviter');

    const g = await phone.newPage(); g.on('pageerror', e => bad.push(e.message)); g.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) bad.push(m.text()); });
    await g.goto(link); await shot(g, 'invitation');
    await g.fill('#password', 'correct horse battery'); await g.fill('#again', 'correct horse battery'); await g.click('button[type=submit]');
    await g.waitForSelector('.files li');
    check('guests: the person chooses a password and finds the folder, in their language', (await g.textContent('h1')).includes('Documents partagés avec vous') && (await g.textContent('.files')).includes('Case'));
    await shot(g, 'accueil-invite');
    await g.click('.files a.btn'); await g.waitForSelector('#files');
    check('guests: the folder shows its document and nothing overflows on a phone', (await g.textContent('.files')).includes('Summary.md') && await g.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    await g.setInputFiles('#files', { name: 'Contract.txt', mimeType: 'text/plain', buffer: Buffer.from('Signed.') });
    await g.click('form.pw button'); await g.waitForSelector('blockquote');
    check('guests: they add a document', (await g.textContent('blockquote')).includes('1 document ajouté') && (await g.textContent('.files')).includes('Contract.txt'));
    await shot(g, 'dossier-invite');
    await g.goto(`${base}/guest/code`); await g.waitForSelector('#qr svg', { timeout: 5000 });
    check('guests: the sign-in code is drawn to scan', await g.isVisible('#qr svg'));
    await shot(g, 'code');

    await p.click('#gu-close'); await p.evaluate(() => { location.hash = '#library/Guests test/Case'; return loadLibrary(); }); await idle(p);
    check('guests: the library says who added it', (await p.textContent('#lib-list, #view-library')).includes('Camille Martin (invited)'));
    await p.evaluate(() => { location.hash = '#library/Guests test'; return loadLibrary(); }); await idle(p);
    check('guests: a folder open to them carries a mark', await p.locator('.lib-folder .shared-mark[title="Open to people invited"]').count() === 1);
    await p.click('#lib-folder-menu'); await p.click('.row-menu-item:has-text("People invited")'); await p.waitForSelector('#gu-list .guest');
    await p.click('#gu-list [data-a=log]'); await p.waitForSelector('#gu-list .sl-log li');
    check('guests: their journal', /chose a password[\s\S]*/.test(await p.textContent('#gu-list .sl-log')) && (await p.textContent('#gu-list .sl-log')).includes('Contract.txt'));
    await shot(p, 'journal');
    await p.click('#gu-list [data-a=more]'); await p.waitForSelector('.row-menu');
    check('guests: the menu of a person opens above the dialog', await p.evaluate(() => { const m = document.querySelector('.row-menu').getBoundingClientRect(); return !!document.elementFromPoint(m.left + m.width / 2, m.top + 20)?.closest('.row-menu'); }));
    await p.click('.row-menu-item:has-text("Stop their access now")'); await idle(p);
    await g.goto(`${base}/guest`);
    check('guests: stopping signs them out at once', await g.isVisible('#password') && (await p.textContent('#gu-list .guest')).includes('stopped'));
    check('guests: no script error', bad.length === 0, bad.join(' | '));
  } finally {
    await call('api/settings', { changes: { TALIXIO_GUESTS: '0', TALIXIO_PUBLIC_URL: '' } }).catch(() => {});
    await call('api/library/folder/delete', { path: '/Guests test', recursive: true }).catch(() => {});
    await phone.close(); await ctx.close();
  }
};
