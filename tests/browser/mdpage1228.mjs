// 1.228.0: a Markdown file is one page, read and written at the same place: no View and Edit tabs, a reading view, find and
// replace, the outline beside the page, and on a phone the tools under the page.
import { idle } from './flows.mjs';

const DOC = '# Garden\n\nThe pear tree. A PEAR, two pears.\n\n- [ ] Water\n\n## Spring\n\n' + 'Sow the beans in rows.\n\n'.repeat(40) + '## Autumn\n\nPick the pears. See [the plan](https://example.org/plan).\n';

export default async ({ page, base, check }) => {
  await page.setViewportSize({ width: 1400, height: 900 });
  await page.goto(`${base}/#library`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  await page.evaluate(() => { try { for (const k of Object.keys(localStorage)) if (k.endsWith('talixio.lib.plan')) localStorage.removeItem(k); } catch {} });
  const ids = [];
  const note = async (name, content) => { const id = await page.evaluate(async ([name, content]) => (await post('api/library/note', { folder: '/Mdpage 1228', name, content })).file.id, [name, content]); ids.push(id); return id; };
  const open = async id => { await page.evaluate(id => openFile(id), id); await page.waitForSelector('#viewer .ProseMirror', { timeout: 10000 }); await idle(page); };
  const value = () => page.evaluate(() => viewerContent());
  const count = () => page.textContent('#viewer .mde-count');
  const menu = async n => { await page.click('#viewer-mode'); await page.click(`.row-menu .row-menu-item:nth-child(${n})`); };
  const editable = () => page.evaluate(() => document.querySelector('#viewer .ProseMirror').isContentEditable);
  const outline = () => page.$$eval('#viewer-outline:not([hidden]) a', L => L.map(a => a.textContent));

  // ---- one page ----
  const id = await note('Garden.md', DOC);
  await open(id);
  check('mdpage: a note opens on its page, with no View and Edit tabs and no frame', await page.isVisible('#viewer .ProseMirror h1') && !(await page.$('#viewer-body [data-tab]')) && !(await page.$('#viewer-frame')));
  check('mdpage: on a computer it is ready to be written, one bar above it', await editable() && await page.isVisible('#viewer .mde-tools') && await page.isVisible('#viewer-save') && await page.isHidden('#viewer-write'));
  check('mdpage: opening it changes nothing', (await value()) === DOC && !(await page.evaluate(id => ftabOf(id).dirty, id)));

  // ---- the outline, without full screen ----
  check('mdpage: the outline is beside the page', JSON.stringify(await outline()) === '["Garden","Spring","Autumn"]', JSON.stringify(await outline()));
  await page.click('#viewer-outline a[data-h="2"]');
  await page.waitForFunction(() => document.querySelector('#viewer-outline a[aria-current]')?.textContent === 'Autumn', null, { timeout: 5000 }).catch(() => {});
  check('mdpage: a heading chosen comes into view and is the one marked', (await page.textContent('#viewer-outline a[aria-current]')) === 'Autumn' && await page.evaluate(() => {
    const h = [...document.querySelectorAll('#viewer .ProseMirror h2')].pop().getBoundingClientRect(), p = document.querySelector('#viewer .mde-page').getBoundingClientRect(); return h.top >= p.top - 1 && h.bottom <= p.bottom; }));
  await page.click('#viewer-plan');
  check('mdpage: its button puts it away', await page.isHidden('#viewer-outline') && (await page.getAttribute('#viewer-plan', 'aria-pressed')) === 'false');
  await open(id);
  check('mdpage: and the choice is kept', await page.isHidden('#viewer-outline'));
  await page.click('#viewer-plan');

  // ---- find and replace ----
  await page.click('#viewer .ProseMirror h1'); await page.keyboard.press('Control+f'); await page.keyboard.type('pear');
  check('mdpage: Ctrl+F searches the page, the first match shown', (await count()) === await page.evaluate(() => t('{i} of {n}', { i: 1, n: 4 })) && (await page.textContent('#viewer .ProseMirror-active-search-match')) === 'pear', await count());
  check('mdpage: searching is not a change', (await value()) === DOC && !(await page.evaluate(id => ftabOf(id).dirty, id)));
  await page.keyboard.press('Shift+Enter');
  check('mdpage: Shift+Enter goes back, around to the last', (await count()) === await page.evaluate(() => t('{i} of {n}', { i: 4, n: 4 })), await count());
  check('mdpage: … which is scrolled into view', await page.evaluate(() => { const m = document.querySelector('#viewer .ProseMirror-active-search-match').getBoundingClientRect(), p = document.querySelector('#viewer .mde-page').getBoundingClientRect(); return m.top >= p.top && m.bottom <= p.bottom; }));
  await page.click('#viewer .mde-find [data-f=case]'); await page.fill('#viewer .mde-find [name=q]', 'PEAR');
  check('mdpage: the case can be matched', (await page.$$('#viewer .mde-doc :is(.ProseMirror-search-match,.ProseMirror-active-search-match)')).length === 1);
  await page.fill('#viewer .mde-find [name=r]', 'quince'); await page.click('#viewer .mde-find [data-f=replaceNext]');
  check('mdpage: Replace changes that one', (await value()) === DOC.replace('PEAR', 'quince'), (await value()).slice(0, 60));
  await page.click('#viewer .mde-find [data-f=case]'); await page.fill('#viewer .mde-find [name=q]', 'pears'); await page.fill('#viewer .mde-find [name=r]', 'a.b*'); await page.click('#viewer .mde-find [data-f=replaceAll]');
  check('mdpage: Replace all changes them all, the text taken as it is', /two a\.b\\?\*\./.test(await value()) && /Pick the a\.b\\?\*\./.test(await value()) && (await count()) === await page.evaluate(() => t('{n} replaced', { n: 2 })), await count());
  await page.fill('#viewer .mde-find [name=q]', 'zebra');
  check('mdpage: nothing found is said, its buttons off', (await count()) === await page.evaluate(() => t('No match')) && await page.isDisabled('#viewer .mde-find [data-f=findNext]'));
  await page.keyboard.press('Escape');
  check('mdpage: Escape closes the search only', await page.isHidden('#viewer .mde-find') && await page.isVisible('#viewer') && await page.evaluate(() => document.activeElement.classList.contains('ProseMirror')));
  await page.keyboard.press('Control+z'); await page.keyboard.press('Control+z'); await page.waitForTimeout(50);

  // ---- the reading view ----
  await page.click('#viewer-save'); await page.waitForFunction(() => /Saved|Enregistré/.test(document.querySelector('#viewer-state').textContent), null, { timeout: 10000 });
  await menu(1);
  check('mdpage: the reading view takes the tools away', !(await editable()) && await page.isHidden('#viewer .mde-tools') && await page.isHidden('#viewer-save') && await page.isVisible('#viewer-write'));
  const before = await value();
  await page.click('#viewer .ProseMirror h1'); await page.keyboard.type('zzz'); await page.keyboard.press('Control+b');
  check('mdpage: nothing can be typed in it', (await value()) === before);
  await page.click('#viewer .mde-tick:not([hidden])');
  check('mdpage: a box can still be ticked, and saved', /- \[x\] Water/.test(await value()) && await page.isVisible('#viewer-save'));
  await page.keyboard.press('Control+f');
  check('mdpage: it can be searched, not replaced', await page.isVisible('#viewer .mde-find [name=q]') && await page.isHidden('#viewer .mde-replace'));
  await page.keyboard.press('Escape');
  await page.click('#viewer-save'); await page.waitForFunction(() => document.querySelector('#viewer-save').hidden, null, { timeout: 10000 });
  await open(id);
  check('mdpage: the file reopens as it was left, in reading', !(await editable()));
  await page.click('#viewer-write');
  check('mdpage: Edit gives the tools and the caret', await editable() && await page.isVisible('#viewer .mde-tools') && await page.evaluate(() => document.activeElement.classList.contains('ProseMirror')));

  // ---- the source ----
  await menu(2); await page.waitForSelector('#viewer .md-src:not([hidden])');
  check('mdpage: the Markdown is in the menu, its page and tools away', (await page.inputValue('#viewer .md-src')) === await value() && await page.isHidden('#viewer .mde-tools') && await page.isHidden('#viewer .ProseMirror'));
  await menu(1); await page.waitForSelector('#viewer .ProseMirror');

  // ---- a phone: opened to read, the tools under the page ----
  await page.evaluate(id => { closeViewer(); ftabRemove(id); }, id);
  await page.setViewportSize({ width: 390, height: 844 }); await open(id);
  check('mdpage: a phone opens it to read', !(await editable()) && await page.isVisible('#viewer-write') && await page.isHidden('#viewer-outline'));
  await page.click('#viewer-write'); await page.waitForTimeout(100);
  const at = await page.evaluate(() => { const r = s => document.querySelector(s).getBoundingClientRect(); return { page: r('#viewer .mde-page').bottom, tools: r('#viewer .mde-tools').top, end: innerHeight - r('#viewer .md-tools').bottom, acts: r('#viewer .md-acts').bottom, top: r('#viewer .mde-page').top }; });
  check('mdpage: while writing, the tools are under the page, at the bottom of the screen', at.tools >= at.page - 1 && at.end < 12 && at.acts <= at.top + 1, JSON.stringify(at));
  await page.click('#viewer-plan'); await page.waitForSelector('#viewer-outline:not([hidden])');
  await page.click('#viewer-outline a[data-h="1"]');
  check('mdpage: the outline comes over the page and goes once a heading is chosen', await page.isHidden('#viewer-outline'));

  await page.evaluate(async ids => { closeViewer(); for (const id of ids) { ftabRemove(id); await post(`api/files/${id}/delete`, {}); } renderFtabs(); }, ids);
  await page.setViewportSize({ width: 1400, height: 900 });
};
