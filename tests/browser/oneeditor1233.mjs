// 1.233.0: one Markdown editor everywhere: a task's description and a memory file have the library's editor, small, with the
// text given back as it was when nothing changed; three appearances of a page, kept on the device and followed by the exports.
import { idle } from './flows.mjs';

const BODY = 'Call *Sam*.\n\n* one\n* two\n\n> [!TIP]\n> Ask for ==the price==.\n\n- [ ] book';

export default async ({ page, base, check }) => {
  await page.setViewportSize({ width: 1400, height: 900 });
  await page.goto(`${base}/#board`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const say = s => page.evaluate(s => t(s), s);

  // ---- a task ----
  const id = await page.evaluate(async body => { const r = await post('api/board', { title: 'One editor', body, status: 'todo' }); return (r.card || r).id; }, BODY);
  const card = () => page.evaluate(async id => (await api(`api/board/${id}`)).card.body, id);
  const openTask = async () => { await page.evaluate(id => openCard(id), id); await page.waitForSelector('#card-dialog[open] #cd-rte .ProseMirror', { timeout: 10000 }); await idle(page); };
  const inside = sel => page.$eval(sel, e => { const r = e.getBoundingClientRect(), d = e.closest('dialog').getBoundingClientRect(); return r.width > 0 && r.left >= d.left - 1 && r.right <= d.right + 1 && r.top >= 0 && r.bottom <= innerHeight + 1; });
  await openTask();
  check('task: the description is shown as a page: list, call-out, check box', await page.$$eval('#cd-rte .ProseMirror li', l => l.length) === 3 && await page.$eval('#cd-rte .ProseMirror', e => e.textContent.includes('the price') && !e.textContent.includes('==')));
  check('task: it has a name for screen readers', await page.getAttribute('#cd-rte .ProseMirror', 'aria-label') === await say('Description'));
  check('task: no form inside the form', await page.$$eval('#card-form form', f => f.length) === 0);
  await page.click('#card-form [type=submit]'); await idle(page);
  check('task: saved without a change, the text is the same to the letter', await card() === BODY, await card());
  await openTask();
  await page.click('#cd-rte .ProseMirror > p'); await page.waitForTimeout(200); await page.keyboard.press('End'); await page.keyboard.press('Enter'); await page.keyboard.type('/');
  await page.waitForSelector('#cd-rte .mde-slash:not([hidden])');
  check('task: the « / » list opens and stays in the window', await inside('#cd-rte .mde-slash'));
  await page.keyboard.press('Escape'); await page.waitForTimeout(200);
  check('task: Escape closes the list, not the task', await page.isHidden('#cd-rte .mde-slash') && await page.isVisible('#card-dialog'));
  await page.keyboard.press('Backspace'); await page.keyboard.type('Then write.');
  await page.click('#cd-rte .mde-tools [data-tool=link]'); await page.waitForSelector('#cd-rte .mde-linkform');
  check('task: the link form fits in the window', await inside('#cd-rte .mde-linkform'));
  await page.fill('#cd-rte .mde-linkform input[name=href], #cd-rte .mde-linkform input[type=url]', 'https://example.org/a').catch(() => {});
  await page.keyboard.press('Escape'); await page.waitForTimeout(200);
  check('task: Escape closes the link form, not the task', await page.isVisible('#card-dialog') && !await page.isVisible('#cd-rte .mde-linkform'));
  await page.click('#card-form [type=submit]'); await idle(page);
  check('task: only what was typed changed', await card() === BODY.replace('Call *Sam*.', 'Call *Sam*.\n\nThen write.'), await card());
  await openTask(); await page.click('#cd-rte .md-acts button'); await page.waitForSelector('#cd-rte .md-src');
  check('task: its Markdown is one button away', (await page.inputValue('#cd-rte .md-src')).trim() === await card());
  await page.fill('#cd-rte .md-src', 'Raw **text**'); await page.click('#card-form [type=submit]'); await idle(page);
  check('task: the source typed is saved', await card() === 'Raw **text**', await card());
  await page.evaluate(() => { document.querySelector('#card-dialog').close(); openCard(null, { title: 'New one' }); }); await page.waitForSelector('#cd-rte .ProseMirror p', { timeout: 10000 });
  check('task: a new one opens empty, with a word of help', await page.evaluate(() => cardRte.value) === '' && !!await page.getAttribute('#cd-rte .ProseMirror p', 'data-hint'));
  await page.keyboard.press('Escape');
  // two tasks opened one after the other: the second text wins
  const two = await page.evaluate(async id => { cardRte.value = 'first'; cardRte.value = 'second'; await new Promise(r => setTimeout(r, 1500)); return [cardRte.value, document.querySelectorAll('#cd-rte .ProseMirror').length, document.querySelector('#cd-rte .ProseMirror').textContent]; }, id);
  check('task: a text given while the editor loads replaces the one before', JSON.stringify(two) === '["second",1,"second"]', JSON.stringify(two));

  // ---- the memory ----
  const had = await page.evaluate(async () => { const m = await api('api/memory'); return m; });
  await page.evaluate(() => { location.hash = '#memory'; }); await idle(page);
  await page.evaluate(() => loadMemoryTab()); await page.waitForSelector('#mem-editor .ProseMirror', { state: 'attached', timeout: 10000 });
  const mem = await page.evaluate(() => ({ same: memField.value === (state.memFiles[state.memFile] ?? ''), dirty: !!state.memInfo.dirty }));
  check('memory: a file opens in the editor, unchanged', mem.same && !mem.dirty && !!had, JSON.stringify(mem));
  check('memory: the old text box is gone', await page.$$eval('textarea#mem-editor', e => e.length) === 0);

  // ---- the appearances ----
  const note = await page.evaluate(async () => (await post('api/library/note', { folder: '/One editor', name: 'Look.md', content: '# Look\n\n## Part\n\nSome text.\n' })).file.id);
  await page.evaluate(() => { location.hash = '#library'; }); await page.evaluate(id => openFile(id), note);
  await page.waitForSelector('#viewer .ProseMirror', { timeout: 10000 }); await idle(page);
  const style = () => page.$eval('#viewer .ProseMirror', e => { const c = getComputedStyle(e); return { size: parseFloat(c.fontSize), serif: /Georgia/.test(c.fontFamily) }; });
  const pick = async label => { await page.click('#viewer-mode'); await page.waitForSelector('.row-menu'); await page.click(`.row-menu [role=menuitemradio]:has-text("${await say(label)}")`); };
  const std = await style(); await pick('Report'); const rep = await style(); await pick('Dense'); const dense = await style();
  check('look: « report » is in a book face, « dense » is smaller', !std.serif && rep.serif && !dense.serif && dense.size < std.size, JSON.stringify([std, rep, dense]));
  await page.click('#viewer-mode');
  check('look: the one in use is marked', (await page.textContent('.row-menu [aria-checked=true]')).trim() === await say('Dense')); await page.keyboard.press('Escape');
  check('look: it is not written in the file', await page.evaluate(() => viewerContent()) === '# Look\n\n## Part\n\nSome text.\n');
  await page.reload(); await page.waitForSelector('#shell:not([hidden])'); await page.evaluate(id => openFile(id), note); await page.waitForSelector('#viewer .ProseMirror', { timeout: 10000 });
  check('look: kept after a reload', (await style()).size === dense.size);
  await page.evaluate(() => mdLookSet(''));

  // ---- without the engine: plain text, nothing lost ----
  await page.evaluate(() => { milkdownLib = Promise.reject(new Error('no engine')); milkdownLib.catch(() => {}); });
  await page.evaluate(id => openCard(id), id); await page.waitForSelector('#cd-rte .md-src', { timeout: 10000 });
  check('no engine: the task is edited as plain text', await page.inputValue('#cd-rte .md-src') === 'Raw **text**');
  await page.fill('#cd-rte .md-src', 'Plain'); await page.click('#card-form [type=submit]'); await idle(page);
  check('no engine: and saved', await card() === 'Plain', await card());
  await page.evaluate(() => { milkdownLib = null; });
};
