// 1.93.0 (docs/design/explorateur.md, step 1, second delivery): a file's ⋯ menu has Edit, Full screen, Open in a new tab,
// Versions, the favourites and Duplicate; favourites and recent files sit in the tree (kept on the server); Ctrl+P opens a
// file by name, recent ones first, with what the server finds by name and in the content and a line that creates a file;
// « New file » makes a note, a table or a text (or a note drafted by the assistant) and opens it in full screen; the
// assistant beside the open file answers about it, with Copy and Insert at the end.
import { idle } from './flows.mjs';

const FOLDER = '/Explorer 193';
const HASH = '#library/' + encodeURIComponent('Explorer 193');

async function seed(page) {
  return page.evaluate(async ([folder, files]) => {
    const ids = {};
    for (const [n, body] of files) {
      const fd = new FormData(); fd.append('file', new File([body], n)); fd.append('folder', folder);
      const r = await (await fetch('api/files', { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd })).json();
      ids[n] = r.file?.id ?? r.id ?? r.files?.[0]?.id;
    }
    return ids;
  }, [FOLDER, [['Orchard.md', '# Orchard\n\nApples and pears.\n'], ['Plain.txt', 'Plain.\n']]]);
}
const j = (page, path, body) => page.evaluate(async ([path, body]) => (await fetch(path, body === undefined ? { headers: { 'X-Talixio': '1' } }
  : { method: 'POST', headers: { 'X-Talixio': '1', 'Content-Type': 'application/json' }, body: JSON.stringify(body) })).json(), [path, body]);
const rowMenu = async (page, id) => {
  await page.click(`#lib-list .lib-row[data-id="${id}"] .kebab`); await page.waitForSelector('.row-menu');
  return page.$$eval('.row-menu .row-menu-item', els => els.map(e => e.textContent.trim()));
};
const pick = async (page, label) => { await page.click(`.row-menu .row-menu-item:text-is("${label}")`); await idle(page); };
const closeAll = page => page.evaluate(() => { for (const d of document.querySelectorAll('dialog[open]')) d.close(); if (!document.querySelector('#viewer').hidden) closeViewer(); });

export default async ({ page, base, check }) => {
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/${HASH}`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const ids = await seed(page);
  // a note is indexed as it is saved (an upload waits for the reader), so its words are found at once
  ids['Quarry.txt'] = (await j(page, 'api/library/note', { folder: FOLDER, name: 'Quarry.txt', content: 'The word zephyrine lives inside this file.\n' })).file?.id;
  const [O, Q, P] = [ids['Orchard.md'], ids['Quarry.txt'], ids['Plain.txt']];
  check('explorer 193: the files are uploaded', Object.values(ids).every(Boolean), JSON.stringify(ids));
  await page.evaluate(() => loadLibrary()); await idle(page);

  // the ⋯ menu
  let items = await rowMenu(page, O);
  const want = ['Open', 'Edit', 'Full screen', 'Open in a new tab', 'Versions', 'Add to the favourites', 'Rename', 'Duplicate', 'Download', 'Delete'];
  check('explorer 193: the ⋯ menu of a note has open, edit, full screen, new tab, versions, favourites, duplicate', want.every(w => items.includes(w)), JSON.stringify(items));
  const tab = await page.$eval('.row-menu .row-menu-item:text-is("Open in a new tab")', a => ({ href: a.getAttribute('href'), target: a.target }));
  check('explorer 193: « open in a new tab » is a link to the preview, in a new tab', /^preview\/\d+\//.test(tab.href || '') && tab.target === '_blank', JSON.stringify(tab));
  await pick(page, 'Edit');
  check('explorer 193: « edit » opens the note ready to write', (await page.textContent('#viewer-name')) === 'Orchard.md'
    && await page.isVisible('#viewer .mde-tools') && await page.evaluate(() => document.activeElement?.classList.contains('ProseMirror')));
  await closeAll(page); await idle(page);
  await rowMenu(page, P); await pick(page, 'Full screen');
  check('explorer 193: « full screen » opens the file in full screen', (await page.textContent('#viewer-name')) === 'Plain.txt' && await page.evaluate(() => document.querySelector('#viewer').classList.contains('full')));
  await closeAll(page); await idle(page);

  // versions: none yet says so; once replaced, the reader opens with its versions unfolded
  await rowMenu(page, P); await pick(page, 'Versions');
  const vt = await page.textContent('#toast').catch(() => '');
  check('explorer 193: « versions » of a file never replaced says there is none', /No earlier version/.test(vt) && await page.isHidden('#viewer'), vt);
  await j(page, 'api/library/note', { id: P, folder: FOLDER, name: 'Plain.txt', content: 'Plain, second.\n' });
  await rowMenu(page, P); await pick(page, 'Versions');
  await page.waitForFunction(() => document.querySelector('#viewer-versions')?.open, null, { timeout: 4000 }).catch(() => {});
  check('explorer 193: « versions » opens the file with its versions unfolded', await page.evaluate(() => !!document.querySelector('#viewer-versions')?.open));
  await closeAll(page); await idle(page);

  // duplicate
  await rowMenu(page, O); await pick(page, 'Duplicate');
  await page.waitForFunction(() => [...document.querySelectorAll('#lib-list .lib-row .name b')].filter(b => /^Orchard/.test(b.textContent)).length === 2, null, { timeout: 4000 }).catch(() => {});
  const names = await page.$$eval('#lib-list .lib-row .name b', els => els.map(e => e.textContent));
  check('explorer 193: « duplicate » makes a copy beside it, under a free name', names.filter(n => /^Orchard.*\.md$/.test(n)).length === 2, JSON.stringify(names));

  // favourites: a file added from the menu shows in the tree, opens from there, and is kept on the server
  await rowMenu(page, Q); await pick(page, 'Add to the favourites');
  check('explorer 193: a file added to the favourites shows in the tree', await page.isVisible(`.tree-pins.tree-favs a[data-open-file="${Q}"]`),
    await page.evaluate(q => JSON.stringify({ favs: lib.favs, html: document.querySelector(`.tree-pins.tree-favs a[data-open-file="${q}"]`)?.outerHTML, nav: getComputedStyle(document.querySelector('#lib-tree') || document.body).display, w: innerWidth }), Q));
  const favs = await j(page, 'api/library/favs');
  check('explorer 193: the favourite is kept on the server', (favs.items || []).some(x => x.id === Q), JSON.stringify(favs));
  items = await rowMenu(page, Q);
  check('explorer 193: its menu now offers to remove it', items.includes('Remove from the favourites'), JSON.stringify(items));
  await page.keyboard.press('Escape'); await page.evaluate(() => closeRowMenu?.());
  await page.click(`.tree-pins.tree-favs a[data-open-file="${Q}"]`); await idle(page);
  check('explorer 193: a favourite opens from the tree', (await page.textContent('#viewer-name').catch(() => '')) === 'Quarry.txt');
  await closeAll(page); await idle(page);
  await page.click(`.tree-favs [data-unfav="${Q}"]`); await idle(page);
  check('explorer 193: removed from the tree, it is no longer a favourite', !(await page.isVisible(`.tree-pins.tree-favs a[data-open-file="${Q}"]`)) && !((await j(page, 'api/library/favs')).items || []).some(x => x.id === Q));

  // recent files: the files opened, last first, in the tree and on the server
  const rec = await j(page, 'api/library/recents');
  check('explorer 193: the files opened are the recent files, the last one first', rec.items?.[0]?.id === Q && rec.items.some(x => x.id === P) && rec.items.some(x => x.id === O), JSON.stringify(rec.items?.map(x => x.name)));
  check('explorer 193: the tree lists the recent files', await page.isVisible(`.tree-recents a[data-open-file="${Q}"]`));

  // Ctrl+P
  await page.evaluate(() => document.activeElement?.blur()); // not a click: it opened the file under it, which could come first in the list
  await page.keyboard.press('Control+p');
  await page.waitForSelector('#quick-open[open]', { timeout: 3000 }).catch(() => {});
  const first = await page.$$eval('#quick-open [role=option]:not([hidden]) .command-text', els => els.map(e => e.textContent));
  check('explorer 193: Ctrl+P opens « open a file », the recent files first', await page.isVisible('#quick-open') && first[0] === 'Quarry.txt', JSON.stringify(first));
  await page.fill('#quick-open input', 'zephyrine');
  await page.waitForSelector(`#quick-open [data-dyn] [data-id="text:${Q}"], #quick-open [data-id="file:${Q}"]:not([hidden])`, { timeout: 4000 }).catch(() => {});
  await page.waitForSelector('#quick-open [data-dyn] [data-id="create"]', { timeout: 4000 }).catch(() => {});
  const inText = await page.$$eval('#quick-open [data-dyn] [role=option]', els => els.map(e => e.dataset.id));
  check('explorer 193: Ctrl+P finds a file by a word inside it', inText.includes(`text:${Q}`), JSON.stringify(inText));
  check('explorer 193: Ctrl+P offers to create a file with the name typed', inText.includes('create'), JSON.stringify(inText));
  await page.fill('#quick-open input', 'Orchard');
  await page.waitForFunction(() => /Orchard/.test(document.querySelector('#quick-open [data-id="create"]')?.textContent || ''), null, { timeout: 4000 }).catch(() => {});
  const byName = await page.$$eval('#quick-open [role=option]:not([hidden]) .command-text', els => els.map(e => e.textContent));
  check('explorer 193: Ctrl+P finds the files by name, the copy too', byName.filter(n => /^Orchard/.test(n)).length === 2, JSON.stringify(byName));
  await page.keyboard.press('Enter'); await idle(page);
  check('explorer 193: Enter opens the file chosen', /^Orchard/.test(await page.textContent('#viewer-name').catch(() => '')) && await page.isHidden('#quick-open'));
  await closeAll(page); await idle(page);
  await page.click('#lib-list'); await page.keyboard.press('Control+p'); await page.waitForSelector('#quick-open[open]');
  await page.fill('#quick-open input', 'Fresh idea');
  await page.waitForSelector('#quick-open [data-id="create"]', { timeout: 4000 }).catch(() => {});
  await page.click('#quick-open [data-id="create"]'); await idle(page);
  check('explorer 193: « create » opens « new file » with the name typed', await page.isVisible('#new-file') && (await page.inputValue('#nf-name')) === 'Fresh idea');
  await closeAll(page); await idle(page);

  // New file: a table, a text, a note drafted by the assistant; each opens in full screen
  const make = async (kind, name, ask) => {
    await page.evaluate(f => newFileDialog(f), FOLDER); await page.waitForSelector('#new-file[open]');
    await page.click(`#new-file .nf-kind:has(input[value=${kind}])`);
    await page.fill('#nf-name', name);
    if (ask) await page.fill('#nf-ask', ask);
    await page.click('#nf-create');
    await page.waitForFunction(n => document.querySelector('#viewer-name')?.textContent === n, name.includes('.') ? name : `${name}.${kind === 'ai' ? 'md' : kind}`, { timeout: 8000 }).catch(() => {});
    await idle(page);
    return { name: await page.textContent('#viewer-name').catch(() => ''), full: await page.evaluate(() => document.querySelector('#viewer').classList.contains('full')), id: await page.evaluate(() => lib.file?.id) };
  };
  await page.evaluate(() => newFileDialog()); await page.waitForSelector('#new-file[open]');
  const kinds = await page.$$eval('#new-file [name=nf-kind]', els => els.map(e => e.value));
  check('explorer 193: « new file » offers a note, a table, a text and a note drafted by the assistant', JSON.stringify(kinds) === '["md","csv","txt","ai"]', JSON.stringify(kinds));
  await page.click('#new-file .nf-kind:has(input[value=ai])');
  check('explorer 193: the assistant kind asks what the note should say', await page.isVisible('#nf-ask'));
  await closeAll(page); await idle(page);
  const tb = await make('csv', 'Budget');
  check('explorer 193: a new table opens in full screen, as a table', tb.name === 'Budget.csv' && tb.full && await page.isVisible('#viewer-csv'), JSON.stringify(tb));
  await closeAll(page); await idle(page);
  const tx = await make('txt', 'Memo');
  check('explorer 193: a new text opens in full screen, ready to write', tx.name === 'Memo.txt' && tx.full && (await page.getAttribute('#viewer-body [data-tab=edit]', 'aria-selected')) === 'true', JSON.stringify(tx));
  await closeAll(page); await idle(page);
  const ai = await make('ai', 'Draft', 'three ideas for the garden');
  const aiText = ai.id ? (await j(page, `api/files/${ai.id}/text`)).text : '';
  check('explorer 193: a note drafted by the assistant is made from its answer and opens in full screen', ai.name === 'Draft.md' && ai.full && /three ideas for the garden/.test(aiText || ''), JSON.stringify({ ai, aiText }));
  await closeAll(page); await idle(page);

  // the assistant beside the file
  await page.evaluate(id => openFile(id), O); await idle(page); await page.waitForSelector('#viewer:not([hidden])');
  check('explorer 193: the reader has an « assistant » button, the panel closed', await page.isVisible('#viewer-assist-btn') && await page.isHidden('#viewer-assist'));
  await page.click('#viewer-assist-btn');
  check('explorer 193: the button opens the assistant beside the file', await page.isVisible('#viewer-assist textarea') && (await page.getAttribute('#viewer-assist-btn', 'aria-pressed')) === 'true');
  await page.fill('#viewer-assist textarea', 'Summarise this file');
  await page.keyboard.press('Enter');
  await page.waitForSelector('#viewer-assist .va-text', { timeout: 8000 }).catch(() => {});
  const answer = await page.textContent('#viewer-assist .va-text').catch(() => '');
  check('explorer 193: the assistant answers under the question', /Summarise this file/.test(answer) && (await page.textContent('#viewer-assist .va-q')) === 'Summarise this file', answer);
  check('explorer 193: the answer has Copy and Insert at the end', await page.isVisible('#viewer-assist [data-va-copy]') && await page.isVisible('#viewer-assist [data-va-insert]'));
  await page.click('#viewer-assist [data-va-insert]'); await idle(page);
  const ed = await page.evaluate(() => viewerContent?.() || '');
  check('explorer 193: « insert at the end » adds the answer after the text', ed.startsWith('# Orchard') && /Summarise this file/.test(ed.slice(ed.indexOf('pears'))), ed.slice(0, 200));
  await page.waitForFunction(id => !ftabOf(id).dirty, O, { timeout: 10000 });
  check('explorer 193: the page saves it by itself, the text before is an earlier version', (await j(page, `api/files/${O}/text`)).text === ed && (await j(page, `api/files/${O}/versions`)).versions.length === 1);
  // a CSV answer is not inserted (no Insert at the end on a table)
  await page.evaluate(id => openFile(id), tb.id); await idle(page);
  check('explorer 193: the panel follows the file opened, its thread its own', await page.isVisible('#viewer-assist') && !(await page.isVisible('#viewer-assist .va-q')));
  await page.click('#viewer-assist [data-va-close]');
  check('explorer 193: the panel closes', await page.isHidden('#viewer-assist') && (await page.getAttribute('#viewer-assist-btn', 'aria-pressed')) === 'false');
  // leave no draft behind for the next suites
  await page.evaluate(() => { for (const t of [...ftabs.list]) ftabRemove(t.id); renderFtabs(); }); await closeAll(page); await idle(page);
};
