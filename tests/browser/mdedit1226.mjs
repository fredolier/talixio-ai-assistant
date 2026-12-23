// 1.226.4: two faults of the Markdown editor. A header of properties is kept as it was when the text changes (it became a
// heading), and a picture kept on another site is asked for only when the person presses its button (opening the file asked
// for it, which told that site the document was read).
import { idle } from './flows.mjs';

const HEAD = '---\ntitle: Essai\ntags: [a, b]\n---\n\n';
const BODY = '# Bonjour\n\n![plan](https://pictures.invalid/plan.png)\n';

export default async ({ page, base, check }) => {
  const asked = [];
  const route = r => { asked.push(r.request().url()); return r.abort(); };
  await page.route('https://pictures.invalid/**', route);
  await page.setViewportSize({ width: 1400, height: 900 });
  await page.goto(`${base}/#library`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const note = (name, content) => page.evaluate(async ([name, content]) => (await post('api/library/note', { folder: '/Mdedit 1226', name, content })).file.id, [name, content]);
  const text = id => page.evaluate(async id => (await api(`api/files/${id}/text`)).text, id);
  /** The ⋯ menu beside the tools: the page or its Markdown (1.228.0). */
  const mode = async () => { await page.click('#viewer-mode'); await page.click('.row-menu .row-menu-item:has(+ .row-menu-sep)'); };
  const id = await note('Header.md', HEAD + BODY);

  await page.evaluate(id => openFile(id), id);
  await page.waitForSelector('#viewer .ProseMirror h1', { state: 'attached', timeout: 10000 }); await idle(page);
  check('mdedit: a file with a header opens on the visual editor', await page.isVisible('#viewer .ProseMirror h1'));
  check('mdedit: the header is shown above the text, not as a heading', /title: Essai/.test(await page.textContent('#viewer .md-front')) && (await page.$$('#viewer .ProseMirror :is(h1,h2)')).length === 1);
  check('mdedit: opening the file changes nothing', (await page.evaluate(() => viewerContent())) === HEAD + BODY);
  await page.waitForTimeout(300);
  check('mdedit: the picture from another site is not asked for', asked.length === 0, asked.join(' '));
  check('mdedit: its button names the site', /pictures\.invalid/.test(await page.textContent('#viewer .md-img-ask')));

  await page.click('#viewer .ProseMirror h1'); await page.keyboard.press('End'); await page.keyboard.type(' !');
  await page.keyboard.press('Control+s');
  await page.waitForFunction(() => /Saved|Enregistré/.test(document.querySelector('#viewer-state').textContent), null, { timeout: 10000 });
  const saved = await text(id);
  check('mdedit: the text changed, the header saved as it was', saved === HEAD + BODY.replace('Bonjour', 'Bonjour !'), JSON.stringify(saved));

  // the source, and back: the header can be changed there
  await mode(); await page.waitForSelector('#viewer .md-src:not([hidden])');
  check('mdedit: the source holds the header', (await page.inputValue('#viewer .md-src')).startsWith(HEAD));
  await page.fill('#viewer .md-src', (HEAD + BODY).replace('Essai', 'Autre'));
  await mode(); await page.waitForSelector('#viewer .md-front');
  check('mdedit: a header changed in the source is the one kept', /title: Autre/.test(await page.textContent('#viewer .md-front')) && (await page.evaluate(() => viewerContent())).startsWith('---\ntitle: Autre\n'));

  await page.click('#viewer .md-img-ask'); await page.waitForSelector('#viewer .md-img :is(img, .md-img-none)', { state: 'attached' });
  await page.waitForTimeout(200);
  check('mdedit: the picture is asked for once its button is pressed', asked.length > 0);
  check('mdedit: the picture\'s Markdown is unchanged', (await page.evaluate(() => viewerContent())).includes('![plan](https://pictures.invalid/plan.png)'));

  // a rule at the top, and text between two rules, are no header
  const none = await page.evaluate(() => [mdFront('---\n\nOne line.\n\n---\n\nTwo'), mdFront('# A\n\n---\na: b\n---\n'), mdFront('---\ntitle: x\n---'), mdFront('---\r\ntitle: x\r\n---\r\nText')]);
  check('mdedit: what is a header and what is not', JSON.stringify(none) === JSON.stringify(['', '', '---\ntitle: x\n---', '---\r\ntitle: x\r\n---\r\n']), JSON.stringify(none));

  await page.evaluate(async id => { closeViewer(); ftabRemove(id); renderFtabs(); await post(`api/files/${id}/delete`, {}); }, id);
  await page.unroute('https://pictures.invalid/**', route);
};
