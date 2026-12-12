// 1.92.0 (docs/design/explorateur.md, step 1, first delivery): files open as tabs (the library one first), a tab left with
// unsaved changes keeps them (a dot says so) and gives them back when it is opened again, closing such a tab asks a second
// click, the tabs come back after a reload; full screen from the reader's header or the F key, with the outline of a
// Markdown file and a status bar, Escape leaves it; Ctrl+S saves; the preview pane opens a file in full screen.
import { idle } from './flows.mjs';

const FOLDER = '/Explorer 192';
const HASH = '#library/' + encodeURIComponent('Explorer 192');
const MD = '# Alpha\n\nSome words to count here.\n\n## One\n\nText.\n\n## Two\n\nMore text.\n';

async function seed(page) {
  return page.evaluate(async ([folder, files]) => {
    const ids = {};
    for (const [n, body] of files) {
      const fd = new FormData(); fd.append('file', new File([body], n)); fd.append('folder', folder);
      const r = await (await fetch('api/files', { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd })).json();
      ids[n] = r.file?.id ?? r.id ?? r.files?.[0]?.id;
    }
    return ids;
  }, [FOLDER, [['Alpha.md', MD], ['Beta.txt', 'Beta first line.\n'], ['Gamma.txt', 'Gamma.\n']]]);
}
const source = (page, id) => page.evaluate(async id => (await (await fetch(`api/files/${id}/text`, { headers: { 'X-Talixio': '1' } })).json()).text, id);
const tabs = (page, where) => page.evaluate(where => [...document.querySelectorAll(`${where} .ftab[data-id]`)]
  .map(t => ({ id: +t.dataset.id, cur: t.getAttribute('aria-current') === 'page', dirty: t.classList.contains('dirty'), name: t.querySelector('.ftab-name')?.textContent })), where);
const openById = async (page, id) => { await page.evaluate(id => openFile(id), id); await idle(page); await page.waitForSelector('#viewer:not([hidden])'); };
const edit = async (page, text) => {
  if (!(await page.isVisible('#viewer-editor'))) { await page.click('#viewer-body [data-tab=edit]'); await idle(page); }
  await page.fill('#viewer-editor', text); await page.dispatchEvent('#viewer-editor', 'input'); await idle(page);
};

export default async ({ page, base, check }) => {
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/${HASH}`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  await page.evaluate(() => { try { for (const k of Object.keys(localStorage)) if (k.endsWith('talixio.lib.tabs')) localStorage.removeItem(k); } catch {} });
  await page.reload(); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page); // start from no tab (other suites opened files)
  const ids = await seed(page);
  check('explorer: the files are uploaded', Object.values(ids).every(Boolean), JSON.stringify(ids));
  const [A, B, G] = [ids['Alpha.md'], ids['Beta.txt'], ids['Gamma.txt']];
  await page.evaluate(() => loadLibrary()); await idle(page);

  // tabs: each file opened becomes one, the last one opened is the current one; the library is the first tab
  await openById(page, A); await openById(page, B);
  let t = await tabs(page, '#viewer-tabs');
  check('explorer: two files opened, two tabs in the reader, the second current', t.length === 2 && t[0].id === A && t[1].id === B && t[1].cur && !t[0].cur, JSON.stringify(t));
  check('explorer: the tab shows the file name', t[0]?.name === 'Alpha.md' && t[1]?.name === 'Beta.txt', JSON.stringify(t));
  check('explorer: the reader has a tab back to the library', await page.isVisible('#viewer-tabs .ftab-lib'));

  // unsaved changes survive a tab switch
  await edit(page, 'Beta draft, not saved.');
  await page.click(`#viewer-tabs .ftab[data-id="${A}"] .ftab-open`); await idle(page);
  t = await tabs(page, '#viewer-tabs');
  check('explorer: switching tab shows the other file', (await page.textContent('#viewer-name')) === 'Alpha.md' && t[0].cur, JSON.stringify(t));
  check('explorer: the tab left with unsaved changes carries a dot', t[1].dirty && (await page.isVisible(`#viewer-tabs .ftab[data-id="${B}"] .ftab-dot`)), JSON.stringify(t));
  await page.click(`#viewer-tabs .ftab[data-id="${B}"] .ftab-open`); await idle(page);
  check('explorer: back on it, the unsaved text is there, in the editor', (await page.inputValue('#viewer-editor').catch(() => '')) === 'Beta draft, not saved.'
    && /Unsaved/.test(await page.textContent('#viewer-state')), await page.inputValue('#viewer-editor').catch(e => e.message));
  check('explorer: nothing was written to the file meanwhile', (await source(page, B)) === 'Beta first line.\n');

  // Ctrl+S saves
  await page.focus('#viewer-editor'); await page.keyboard.press('Control+s'); await idle(page);
  check('explorer: Ctrl+S saves the file', (await source(page, B)).trim() === 'Beta draft, not saved.' && /Saved/.test(await page.textContent('#viewer-state')), JSON.stringify(await source(page, B)));
  check('explorer: once saved, the dot goes', !(await tabs(page, '#viewer-tabs')).find(x => x.id === B).dirty);

  // the reader's close button: a clean tab goes, a tab with unsaved changes stays with them
  await openById(page, G);
  await page.click('#viewer-close'); await idle(page);
  t = await tabs(page, '#lib-tabs');
  check('explorer: closing the reader on a saved file closes its tab', !t.some(x => x.id === G) && t.length === 2 && await page.isHidden('#viewer'), JSON.stringify(t));
  check('explorer: with the reader closed, the library tab is the current one', await page.evaluate(() => document.querySelector('#lib-tabs .ftab-lib')?.getAttribute('aria-current') === 'page'));
  await openById(page, A); await openById(page, B); await edit(page, 'Second draft.');
  await page.click('#viewer-close'); await idle(page);
  t = await tabs(page, '#lib-tabs');
  check('explorer: closing the reader on unsaved changes keeps the tab, marked', t.find(x => x.id === B)?.dirty === true, JSON.stringify(t));

  // a tab's own ✕: a second click is needed to drop unsaved changes
  await page.click(`#lib-tabs .ftab[data-id="${B}"] .ftab-x`); await idle(page);
  check('explorer: the first ✕ on unsaved changes keeps the tab', (await tabs(page, '#lib-tabs')).some(x => x.id === B));
  await page.click(`#lib-tabs .ftab[data-id="${B}"] .ftab-x`); await idle(page);
  check('explorer: the second ✕ closes it, the file untouched', !(await tabs(page, '#lib-tabs')).some(x => x.id === B) && (await source(page, B)).trim() === 'Beta draft, not saved.');

  // the tabs come back after a reload
  await page.reload(); await page.waitForSelector('#shell:not([hidden])'); await idle(page);
  t = await tabs(page, '#lib-tabs');
  check('explorer: after a reload, the open tabs are back', t.length === 1 && t[0].id === A && t[0].name === 'Alpha.md', JSON.stringify(t));
  await page.click(`#lib-tabs .ftab[data-id="${A}"] .ftab-open`); await idle(page);
  check('explorer: a tab opens its file', (await page.textContent('#viewer-name')) === 'Alpha.md' && await page.isVisible('#viewer'));

  // full screen: the header's button, the outline of a Markdown file, the status bar, Escape
  await page.click('#viewer-fs'); await idle(page);
  check('explorer: the header button puts the reader in full screen', await page.evaluate(() => document.querySelector('#viewer').classList.contains('full')));
  await page.waitForSelector('#viewer-outline:not([hidden]) a', { timeout: 10000 }).catch(() => {});
  const outline = await page.evaluate(() => [...document.querySelectorAll('#viewer-outline a')].map(a => a.textContent.trim()));
  check('explorer: a Markdown file in full screen shows its outline', JSON.stringify(outline) === '["Alpha","One","Two"]', JSON.stringify(outline));
  const status = await page.evaluate(() => [...document.querySelectorAll('#viewer-status span')].map(x => x.textContent).join(' | '));
  check('explorer: the status bar tells the type and the number of words', /Markdown/.test(status) && /\b1[0-9] words\b/.test(status), status);
  await page.keyboard.press('Escape'); await idle(page);
  check('explorer: Escape leaves full screen, the file stays open', await page.evaluate(() => !document.querySelector('#viewer').classList.contains('full')) && await page.isVisible('#viewer'));
  await page.evaluate(() => document.activeElement?.blur()); await page.keyboard.press('f'); await idle(page);
  check('explorer: F puts it back in full screen', await page.evaluate(() => document.querySelector('#viewer').classList.contains('full')));
  check('explorer: in full screen, the tabs show even with one file', await page.isVisible(`#viewer-tabs .ftab[data-id="${A}"]`));
  await page.click('#viewer-tabs .ftab-lib'); await idle(page);
  check('explorer: the library tab goes back to the list, the file tab stays', await page.isHidden('#viewer') && (await tabs(page, '#lib-tabs')).some(x => x.id === A));

  // the preview pane opens a file in full screen
  await page.evaluate(() => { lib.preview = true; libPrevApply(); }); await idle(page);
  await page.click(`#lib-list .lib-row[data-id="${G}"] .name`); await idle(page);
  await page.click('#lib-prev [data-full]'); await idle(page);
  check('explorer: the preview pane opens the file in full screen', (await page.textContent('#viewer-name')) === 'Gamma.txt' && await page.evaluate(() => document.querySelector('#viewer').classList.contains('full')));
  await page.keyboard.press('Escape'); await page.keyboard.press('Escape'); await idle(page);
  await page.evaluate(() => { lib.preview = false; libPrevApply(); try { for (const k of Object.keys(localStorage)) if (k.endsWith('talixio.lib.tabs') || k.endsWith('talixio.lib.preview')) localStorage.removeItem(k); } catch {} });
};
