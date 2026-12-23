// 1.227.0: the Markdown editor's own engine and tools (web/public/mdedit.js over vendor/milkdown-*.js). What each tool writes
// in the file, only the changed blocks written again, and every document of the repository opened and left as it was.
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
const DOC = `# Offer

A short text to **format** here.

* star one
* star two

> [!NOTE]
> Valid until *January*.

| Step | Days |
|---|--:|
| Audit | 2 |

Some ==marked== and <u>underlined</u> words, a == b.

- [ ] Call back
- [x] Read

\`\`\`js
let a = 1;
\`\`\`
`;
export default async ({ browser, page, base, root, check }) => {
  const idle = p => p.waitForLoadState('networkidle').catch(() => {});
  await page.setViewportSize({ width: 1400, height: 900 });
  await page.goto(`${base}/#library`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const ids = [];
  const open = async (name, content) => {
    const id = await page.evaluate(async ([name, content]) => (await post('api/library/note', { folder: '/Mdengine 1227', name, content })).file.id, [name, content]);
    ids.push(id);
    await page.evaluate(id => openFile(id), id);
    await page.waitForSelector('#viewer .ProseMirror', { state: 'attached', timeout: 10000 }); await idle(page);
    await page.waitForSelector('#viewer .ProseMirror', { timeout: 5000 });
    return id;
  };
  const value = () => page.evaluate(() => viewerContent());
  const tool = k => page.click(`#viewer .mde-tools [data-tool=${k}]`);
  /** Selects $words in the text, as a double click or a drag would. */
  const select = words => page.evaluate(words => {
    const pm = document.querySelector('#viewer .ProseMirror'), w = document.createTreeWalker(pm, NodeFilter.SHOW_TEXT); pm.focus();
    while (w.nextNode()) { const at = w.currentNode.data.indexOf(words); if (at >= 0) { getSelection().setBaseAndExtent(w.currentNode, at, w.currentNode, at + words.length); return true; } }
    return false;
  }, words).then(async ok => { await page.waitForTimeout(60); return ok; });
  const caretAfter = async words => { await select(words); await page.keyboard.press('ArrowRight'); };
  const has = (name, text, want) => check(name, text.includes(want), JSON.stringify(text));

  // ---- a file with a block of code in a language opens on the page, and is not touched by that ----
  await open('Tools.md', DOC);
  const bare = await page.evaluate(async () => { const out = []; for (const x of ['', '\n', '>']) { const b = document.createElement('div'); document.body.append(b); try { const e = await makeMdEditor(b, x); out.push(e.value === x && !!b.querySelector('.ProseMirror p')); await e.destroy(); } catch (e) { out.push(e.message); } b.remove(); } return out; });
  check('mdengine: an empty file, or an empty quote, opens on an empty paragraph', bare.every(x => x === true), JSON.stringify(bare));
  check('mdengine: the file opens on the page, not on its source', await page.isVisible('#viewer .ProseMirror h1') && await page.isHidden('#viewer .md-src'));
  check('mdengine: opening it changes nothing', (await value()) === DOC);
  const seen = await page.evaluate(() => { const q = s => document.querySelector('#viewer .ProseMirror ' + s); return [q('mark')?.textContent, q('u')?.textContent, q('.mde-callout')?.dataset.callout, document.querySelectorAll('#viewer .ProseMirror .mde-tick:not([hidden])').length, q('mark + *')?.tagName]; });
  check('mdengine: highlight, underline, call-out and check boxes are shown', seen[0] === 'marked' && seen[1] === 'underlined' && seen[2] === 'NOTE' && seen[3] === 2, JSON.stringify(seen));

  // ---- one word changed: the other blocks keep their characters (the star bullets, the narrow table) ----
  await select('format'); await page.waitForSelector('#viewer .mde-bubble:not([hidden])');
  check('mdengine: a selection shows its bubble', await page.isVisible('#viewer .mde-bubble [data-tool=bold]'));
  check('mdengine: the bar shows what is on', (await page.getAttribute('#viewer .mde-tools [data-tool=bold]', 'aria-pressed')) === 'true');
  await tool('bold');
  check('mdengine: only the changed line is written again', (await value()) === DOC.replace('**format**', 'format'), JSON.stringify(await value()));
  await tool('undo');
  check('mdengine: Undo gives the file back as it was', (await value()) === DOC);
  await tool('redo'); await tool('undo');

  // ---- the marks ----
  await select('short'); await tool('underline'); await select('text'); await page.keyboard.press('Control+Shift+h');
  has('mdengine: underline and highlight are written', await value(), 'A <u>short</u> ==text== to **format** here.');
  await select('here'); await tool('strike'); await select('to'); await tool('italic');
  has('mdengine: strikethrough and italic too', await value(), '==text== *to* **format** ~~here~~.');
  await caretAfter('words'); await page.keyboard.type(' and ==new== one');
  has('mdengine: typing ==words== highlights them', await value(), 'words and ==new== one, a == b.');
  check('mdengine: … as a mark', (await page.$$eval('#viewer .ProseMirror mark', e => e.map(x => x.textContent))).includes('new'));

  // ---- styles, lists, blocks ----
  await caretAfter('Offer'); await tool('style');
  check('mdengine: the style menu ticks the current one', (await page.textContent('#viewer .mde-menu [aria-checked=true]')).trim() === await page.evaluate(() => t('Heading 1')));
  await page.click('#viewer .mde-menu .menu-item:nth-child(3)');
  has('mdengine: a style is applied', await value(), '## Offer\n');
  await page.click('#viewer .mde-tick:not([hidden])');
  has('mdengine: a check box is ticked on the page', await value(), '- [x] Call back');
  await page.click('#viewer .mde-kind'); await page.click('#viewer .mde-menu .menu-item:nth-child(4)');
  has('mdengine: a call-out changes kind', await value(), '> [!WARNING]\n> Valid until *January*.');

  // ---- the table ----
  await page.click('#viewer .ProseMirror td'); await page.waitForSelector('#viewer .mde-tbar:not([hidden])');
  await page.click('#viewer .mde-tbar [data-tool=t0]'); await page.click('#viewer .mde-tbar [data-tool=t3]');
  check('mdengine: a row is added, a column centred', /\| +Step +\| +Days \|\n\| :-+: \| +-+: \|\n\| +Audit +\| +2 \|\n\| +\| +\|\n/.test(await value()), JSON.stringify(await value()));
  await page.click('#viewer .ProseMirror tr:nth-child(2) td'); await page.click('#viewer .mde-tbar [data-tool=t5]');
  const off = await page.$$eval('#viewer .mde-menu .menu-item', e => e.map(b => +b.disabled).join(''));
  check('mdengine: a table offers to move and delete, never above its head', off === '1010000', off);
  await page.click('#viewer .mde-menu .menu-item:nth-child(2)');
  check('mdengine: a row is moved down', /-+: \|\n\| +\| +\|\n\| +Audit/.test(await value()), JSON.stringify(await value()));

  // ---- the bar is reached with the Tab key, past Undo when it is off ----
  const stop = await page.evaluate(() => [...document.querySelectorAll('#viewer .mde-tools button')].filter(b => b.tabIndex === 0 && !b.disabled).length);
  check('mdengine: the bar is one stop of the Tab key', stop === 1, String(stop));

  // ---- links ----
  await select('until'); await page.keyboard.press('Control+k'); await page.waitForSelector('#viewer .mde-linkform');
  await page.fill('#viewer .mde-linkform input', 'javascript:alert(1)'); await page.keyboard.press('Enter');
  check('mdengine: a link that would run a script is refused', await page.isVisible('#viewer .mde-linkform') && !/javascript/.test(await value()));
  await page.fill('#viewer .mde-linkform input', 'example.org/a'); await page.keyboard.press('Enter');
  has('mdengine: a link is written, https:// added', await value(), '[until](https://example.org/a)');
  await select('until'); await page.keyboard.press('ArrowLeft'); await page.keyboard.press('ArrowRight'); await page.waitForSelector('#viewer .mde-link:not([hidden])');
  await page.click('#viewer .mde-link [data-l=off]');
  has('mdengine: and removed', await value(), 'Valid until *January*.');
  const urls = await page.evaluate(() => ['data:text/html,x', 'vbscript:x', '//evil.example', 'mailto:a@b.c', '/files/3', 'localhost', 'a b.c'].map(TalixioMd.address));
  check('mdengine: which addresses a link takes', JSON.stringify(urls) === JSON.stringify([null, null, null, 'mailto:a@b.c', '/files/3', null, null]), JSON.stringify(urls));

  // ---- the end of the page, and « / » ----
  await page.evaluate(() => { const p = document.querySelector('#viewer .mde-page'); p.scrollTop = p.scrollHeight; });
  const pm = await page.locator('#viewer .ProseMirror').boundingBox(), pg = await page.locator('#viewer .mde-page').boundingBox();
  await page.mouse.click(pm.x + 80, Math.min(pm.y + pm.height, pg.y + pg.height) - 8);
  await page.keyboard.type('/'); await page.waitForSelector('#viewer .mde-slash:not([hidden])');
  const all = await page.$$eval('#viewer .mde-slash .menu-item', e => e.length);
  await page.keyboard.type((await page.evaluate(() => t('Call-out'))).slice(0, 4).toLowerCase()); await page.waitForTimeout(60);
  check('mdengine: « / » under a block of code offers the blocks, typing narrows them', all === 13 && await page.$$eval('#viewer .mde-slash .menu-item', e => e.length) === 1);
  await page.keyboard.press('Enter'); await page.keyboard.type('Careful');
  has('mdengine: the block chosen is written, the « / » is gone', await value(), '```\n\n> [!NOTE]\n> Careful\n');
  await page.keyboard.press('Enter'); await page.keyboard.press('Enter'); await page.keyboard.press('Enter');
  check('mdengine: empty lines leave no tag in the file', !/<br/.test(await value()), JSON.stringify((await value()).slice(-60)));

  // ---- saved, and shown in the browser's own tab (Open in a new tab) ----
  await page.keyboard.press('Control+s'); await page.waitForFunction(() => /Saved|Enregistré/.test(document.querySelector('#viewer-state').textContent), null, { timeout: 10000 });
  const web = await page.evaluate(async () => { const d = new DOMParser().parseFromString((await api(`api/files/${lib.file.id}/preview`)).html, 'text/html'); return ['.callout', 'mark', 'u'].map(s => [d.querySelectorAll(s).length, d.querySelector(s)?.textContent]); });
  check('mdengine: the page opened in a new tab shows them too', web[0][0] === 2 && web[1][1] === 'text' && web[2][1] === 'short', JSON.stringify(web));

  // ---- Windows line ends are kept ----
  await open('Lines.md', '# A\r\n\r\nOne\r\n\r\nTwo\r\n'); await caretAfter('Two'); await page.keyboard.type('!');
  check('mdengine: Windows line ends are kept', (await value()) === '# A\r\n\r\nOne\r\n\r\nTwo!\r\n', JSON.stringify(await value()));

  // ---- a phone: one bar, fingers' size ----
  await page.setViewportSize({ width: 390, height: 844 }); await page.waitForTimeout(100);
  const bar = await page.evaluate(() => { const b = document.querySelector('#viewer .mde-tools'), k = [...b.querySelectorAll('button')].filter(x => x.offsetParent).map(x => x.getBoundingClientRect()); return { h: b.offsetHeight, min: Math.min(...k.map(r => Math.min(r.width, r.height))), wide: document.documentElement.scrollWidth }; });
  check('mdengine: on a phone the tools are one line, 44 px each', bar.h < 60 && bar.min >= 44 && bar.wide <= 390, JSON.stringify(bar));
  await page.setViewportSize({ width: 1400, height: 900 });

  await page.evaluate(async ids => { closeViewer(); for (const id of ids) { ftabRemove(id); await post(`api/files/${id}/delete`, {}); } renderFtabs(); }, ids);

  // ---- every document of the repository: opened, one word added, the rest of the file as it was ----
  const walk = d => readdirSync(d, { withFileTypes: true }).flatMap(e => e.isDirectory() ? walk(join(d, e.name)) : /\.md$/.test(e.name) ? [join(d, e.name)] : []);
  const docs = [...walk(join(root, 'docs', 'faq')), ...walk(join(root, 'docs', 'design')).filter(f => !/node_modules/.test(f)), join(root, 'README.md')].map(f => [f.slice(root.length + 1), readFileSync(f, 'utf8').replace(/\r/g, '')]);
  const other = await browser.newContext({ storageState: await page.context().storageState() }), own = await other.newPage(); // not the measured page: faster
  await own.goto(`${base}/#library`); await own.waitForSelector('#shell:not([hidden])', { timeout: 10000 });
  const res = await own.evaluate(async docs => {
    const M = await loadMilkdown(), box = document.createElement('div'), bad = []; box.style.cssText = 'position:fixed;left:-2000px;width:700px;height:600px'; document.body.append(box);
    for (const [name, text] of docs) {
      const body = text.slice(mdFront(text).length), e = await TalixioMd.create(M, box, body), L = [];
      if (e.markdown !== body) bad.push(name + ': changed by opening it');
      e.view.state.doc.forEach((n, p) => { if (n.type.name === 'paragraph' && n.textContent) L.push(p + n.nodeSize - 1); });
      if (L.length) {
        const doc = e.view.state.tr.insertText('ZZZ', L[L.length >> 1]); e.view.dispatch(doc);
        const a = body.split('\n'), b = e.markdown.split('\n');
        let i = 0, j = 0; while (i < a.length && a[i] === b[i]) i++; while (j < a.length - i && a[a.length - 1 - j] === b[b.length - 1 - j]) j++;
        const was = a.slice(i, a.length - j), blank = was.findIndex((l, k) => k && !l.trim()); // what changed holds in one block
        if (blank >= 0) bad.push(`${name}: ${was.length} lines written again`);
        const words = s => (s.match(/[\p{L}\p{N}]+/gu) || []).join(' ');
        if (words(e.markdown.replace('ZZZ', '')) !== words(body)) bad.push(name + ': words changed');
      }
      await e.destroy();
    }
    box.remove(); return bad;
  }, docs);
  await other.close();
  check(`mdengine: ${docs.length} documents opened and edited, the rest of each file untouched`, docs.length > 80 && res.length === 0, res.slice(0, 8).join(' | '));
};
