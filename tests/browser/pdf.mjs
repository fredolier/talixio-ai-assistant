// 1.94.0 (docs/design/explorateur.md, step 2, tasks 2.1 to 2.3): a PDF opens in the reader drawn by PDF.js (loaded only
// then): its pages, zoom and fit to width, find with the matches marked, thumbnails; annotations kept beside the file:
// a highlight made from a text selection, a note, a drawing, each with its thread of comments, and the comments panel
// that lists them all (resolve, reopen, delete). A read-only PDF (/FAQ-like) shows them without the tools.
import { idle } from './flows.mjs';

const FOLDER = '/PDF 194';
const HASH = '#library/' + encodeURIComponent('PDF 194');

/** A small PDF of a few A4 pages of text (Helvetica, a standard font), written by hand: no library. */
export function makePdf(pages) {
  const objs = [];
  const add = s => { objs.push(s); return objs.length; };
  const font = add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>');
  const pagesId = objs.length + 1 + pages.length * 2; // after the pages and their contents
  const kids = [];
  for (const lines of pages) {
    const text = lines.map((l, i) => `BT /F1 16 Tf 72 ${770 - i * 28} Td (${l.replace(/[()\\]/g, '\\$&')}) Tj ET`).join('\n');
    const c = add(`<< /Length ${text.length} >>\nstream\n${text}\nendstream`);
    kids.push(add(`<< /Type /Page /Parent ${pagesId} 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 ${font} 0 R >> >> /Contents ${c} 0 R >>`));
  }
  add(`<< /Type /Pages /Kids [${kids.map(k => `${k} 0 R`).join(' ')}] /Count ${kids.length} >>`);
  const cat = add(`<< /Type /Catalog /Pages ${pagesId} 0 R >>`);
  let out = '%PDF-1.4\n'; const offs = [];
  objs.forEach((o, i) => { offs.push(out.length); out += `${i + 1} 0 obj\n${o}\nendobj\n`; });
  const x = out.length;
  out += `xref\n0 ${objs.length + 1}\n0000000000 65535 f \n${offs.map(n => String(n).padStart(10, '0') + ' 00000 n \n').join('')}`;
  out += `trailer\n<< /Size ${objs.length + 1} /Root ${cat} 0 R >>\nstartxref\n${x}\n%%EOF\n`;
  return out;
}
const PDF = makePdf([
  ['Orchard report', 'The orchard has apples and pears.', 'Apples are picked in autumn.'],
  ['Second page', 'Pears ripen after apples.', 'The cellar keeps them cool.'],
  ['Third page', 'The word zephyrine is only here.', 'And apples once more.'],
]);

const j = (page, path, body) => page.evaluate(async ([path, body]) => {
  const r = await fetch(path, body === undefined ? { headers: { 'X-Talixio': '1' } } : { method: 'POST', headers: { 'X-Talixio': '1', 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  return { code: r.status, ...(await r.json().catch(() => ({}))) };
}, [path, body]);

export default async ({ page, base, check }) => {
  await page.setViewportSize({ width: 1400, height: 900 });
  const reqs = [];
  page.on('request', r => reqs.push(r.url()));
  await page.goto(`${base}/${HASH}`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  check('pdf: PDF.js is not loaded before a PDF opens', !reqs.some(u => /pdfjs|pdfview\.js/.test(u)), reqs.filter(u => /pdf/.test(u)).join(' '));
  const id = await page.evaluate(async ([folder, body]) => {
    const fd = new FormData(); fd.append('file', new File([body], 'Orchard.pdf', { type: 'application/pdf' })); fd.append('folder', folder);
    const r = await (await fetch('api/files', { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd })).json();
    return r.file?.id ?? r.id ?? r.files?.[0]?.id;
  }, [FOLDER, PDF]);
  check('pdf: the PDF is uploaded', !!id, String(id));
  await page.evaluate(() => loadLibrary()); await idle(page);

  // ---- 2.1 the reader ----
  await page.evaluate(i => openFile(i), id);
  await page.waitForSelector('#viewer .pdfv .pdfv-page.drawn .textLayer span', { timeout: 15000 });
  check('pdf: PDF.js is loaded from the server once a PDF opens', reqs.some(u => u.endsWith('/vendor/pdfjs-6.5.438/pdf.min.mjs')) && reqs.some(u => u.endsWith('/pdfview.js')),
    reqs.filter(u => /pdf/.test(u)).join(' '));
  const pages = await page.$$eval('#viewer .pdfv-page', els => els.map(e => ({ w: e.offsetWidth, h: e.offsetHeight })));
  check('pdf: three pages, A4 shaped, the server page images replaced', pages.length === 3 && Math.abs(pages[0].h / pages[0].w - 842 / 595) < 0.02
    && await page.$('#viewer #pdf-pages') === null, JSON.stringify(pages));
  const text = await page.$eval('#viewer .pdfv-page[data-page="1"] .textLayer', e => e.textContent);
  check('pdf: the page has its text layer (text can be selected)', text.includes('The orchard has apples and pears.'), text);
  check('pdf: page 1 of 3 in the bar', await page.inputValue('#viewer .pdfv-pageno input') === '1' && (await page.textContent('#viewer .pdfv-pageno')).includes('/ 3'));
  // zoom
  const w0 = pages[0].w, z0 = await page.textContent('#viewer .pdfv-zoom');
  await page.click('#viewer .pdfv-bar [data-a=in]');
  const w1 = await page.$eval('#viewer .pdfv-page', e => e.offsetWidth), z1 = await page.textContent('#viewer .pdfv-zoom');
  check('pdf: zoom in makes the pages larger, and says by how much', w1 > w0 && z1 !== z0 && /^\d+%$/.test(z1) && await page.getAttribute('#viewer .pdfv-zoom', 'aria-pressed') === 'false', `${w0} ${z0} → ${w1} ${z1}`);
  await page.click('#viewer .pdfv-bar [data-a=out]'); await page.click('#viewer .pdfv-bar [data-a=out]');
  const w2 = await page.$eval('#viewer .pdfv-page', e => e.offsetWidth);
  check('pdf: zoom out makes them smaller', w2 < w1, `${w1} → ${w2}`);
  await page.click('#viewer .pdfv-zoom');
  const w3 = await page.$eval('#viewer .pdfv-page', e => e.offsetWidth), sw = await page.$eval('#viewer .pdfv-scroll', e => e.clientWidth);
  check('pdf: fit to width fills the reader', Math.abs(w3 - (sw - 32)) <= 2 && await page.getAttribute('#viewer .pdfv-zoom', 'aria-pressed') === 'true', `${w3} vs ${sw}`);
  // thumbnails
  await page.click('#viewer .pdfv-bar [data-a=thumbs]');
  await page.waitForSelector('#viewer .pdfv-thumb .pdfv-tc canvas', { timeout: 10000 });
  check('pdf: thumbnails, one per page, the current one marked', await page.$$eval('#viewer .pdfv-thumb', e => e.length) === 3 && await page.$('#viewer .pdfv-thumb[data-page="1"][aria-current]') !== null);
  await page.click('#viewer .pdfv-thumb[data-page="3"]');
  await page.waitForFunction(() => document.querySelector('#viewer .pdfv-pageno input').value === '3');
  check('pdf: a thumbnail goes to its page', await page.$('#viewer .pdfv-thumb[data-page="3"][aria-current]') !== null);
  await page.click('#viewer .pdfv-bar [data-a=thumbs]');
  check('pdf: the thumbnails close again', await page.isHidden('#viewer .pdfv-thumbs'));
  // find
  await page.fill('#viewer .pdfv-find input', 'apples'); await page.press('#viewer .pdfv-find input', 'Enter');
  await page.waitForFunction(() => /of/.test(document.querySelector('#viewer .pdfv-count').textContent));
  const cnt = await page.textContent('#viewer .pdfv-count');
  check('pdf: find counts the matches in the whole document', /\b4\b/.test(cnt), cnt);
  await page.waitForSelector('#viewer .pdfv-page .textLayer .pdfv-hit.current');
  check('pdf: the matches are marked in the page, the current one apart', await page.$$eval('#viewer .textLayer .pdfv-hit', e => e.length) >= 2);
  await page.fill('#viewer .pdfv-find input', 'zephyrine'); await page.press('#viewer .pdfv-find input', 'Enter');
  await page.waitForFunction(() => document.querySelector('#viewer .pdfv-pageno input').value === '3', null, { timeout: 5000 }).catch(() => {});
  check('pdf: find goes to the page of the match', await page.inputValue('#viewer .pdfv-pageno input') === '3' && /1\D+1/.test(await page.textContent('#viewer .pdfv-count')));
  await page.fill('#viewer .pdfv-find input', 'nothingsuch'); await page.press('#viewer .pdfv-find input', 'Enter');
  await page.waitForFunction(() => document.querySelector('#viewer .pdfv-count').textContent.length > 0 && !/…/.test(document.querySelector('#viewer .pdfv-count').textContent));
  check('pdf: no match says so', /No match|Aucun/.test(await page.textContent('#viewer .pdfv-count')));
  await page.fill('#viewer .pdfv-find input', ''); await page.press('#viewer .pdfv-find input', 'Enter');
  await page.fill('#viewer .pdfv-pageno input', '1'); await page.press('#viewer .pdfv-pageno input', 'Enter');
  await page.waitForTimeout(200);

  // ---- 2.2 annotations: a highlight from a selection ----
  const sel = await page.evaluate(() => {
    const span = [...document.querySelectorAll('#viewer .pdfv-page[data-page="1"] .textLayer span')].find(s => s.textContent.includes('The orchard has apples'));
    const r = document.createRange(); r.selectNodeContents(span); const s = getSelection(); s.removeAllRanges(); s.addRange(r);
    const b = span.getBoundingClientRect(); return { x: b.right - 2, y: b.top + b.height / 2 };
  });
  await page.mouse.move(sel.x, sel.y); await page.mouse.down(); await page.mouse.up();
  await page.evaluate(() => { // the mouse cleared the selection: select again, then let the reader see the end of it
    const span = [...document.querySelectorAll('#viewer .pdfv-page[data-page="1"] .textLayer span')].find(s => s.textContent.includes('The orchard has apples'));
    const r = document.createRange(); r.selectNodeContents(span); const s = getSelection(); s.removeAllRanges(); s.addRange(r);
    span.dispatchEvent(new MouseEvent('mouseup', { bubbles: true }));
  });
  await page.waitForSelector('#viewer .pdfv-selmenu:not([hidden])', { timeout: 3000 });
  check('pdf: selecting text offers Highlight and Comment', (await page.textContent('#viewer .pdfv-selmenu')).includes('Highlight'));
  await page.click('#viewer .pdfv-colors [data-color=green]');
  await page.evaluate(() => { // the click on the colour cleared it again
    const span = [...document.querySelectorAll('#viewer .pdfv-page[data-page="1"] .textLayer span')].find(s => s.textContent.includes('The orchard has apples'));
    const r = document.createRange(); r.selectNodeContents(span); const s = getSelection(); s.removeAllRanges(); s.addRange(r);
    span.dispatchEvent(new MouseEvent('mouseup', { bubbles: true }));
  });
  await page.waitForSelector('#viewer .pdfv-selmenu:not([hidden])');
  await page.click('#viewer .pdfv-selmenu [data-a=hlc]');
  await page.waitForSelector('#viewer .pdfv-page[data-page="1"] .pdfv-hl.c-green');
  await page.waitForSelector('#viewer .pdfv-pop:not([hidden]) textarea');
  let list = await j(page, `api/files/${id}/annotations`);
  const h = list.items?.[0];
  check('pdf: Comment highlights the selection in the chosen colour, kept on the server with the words it covers',
    list.items?.length === 1 && h.type === 'highlight' && h.color === 'green' && h.page === 1 && h.quote === 'The orchard has apples and pears.' && h.data.rects.length === 1
    && h.data.rects[0].every(v => v >= 0 && v <= 1), JSON.stringify(list));
  check('pdf: … and opens its thread, the comment box ready', await page.evaluate(() => document.activeElement?.matches('#viewer .pdfv-pop textarea')));
  await page.fill('#viewer .pdfv-pop textarea', 'Check the pear count.');
  await page.click('#viewer .pdfv-pop [type=submit]');
  await page.waitForSelector('#viewer .pdfv-pop .pdfv-comments li');
  check('pdf: the comment joins the thread', (await page.textContent('#viewer .pdfv-pop .pdfv-comments')).includes('Check the pear count.'));
  await page.fill('#viewer .pdfv-pop textarea', 'Done: 40 pears.');
  await page.press('#viewer .pdfv-pop textarea', 'Control+Enter');
  await page.waitForFunction(() => document.querySelectorAll('#viewer .pdfv-pop .pdfv-comments li').length === 2);
  check('pdf: a reply (Ctrl+Enter) follows it', true);
  await page.keyboard.press('Escape');
  check('pdf: Escape closes the thread, the reader stays open', await page.isHidden('#viewer .pdfv-pop') && await page.isVisible('#viewer'));
  check('pdf: the highlight marks the page under the words', await page.$eval('#viewer .pdfv-page[data-page="1"] .pdfv-hl', e => e.classList.contains('has-c')));

  // a note
  await page.click('#viewer .pdfv-tools [data-tool=note]');
  const pg2 = await page.$eval('#viewer .pdfv-page[data-page="1"]', e => { const r = e.getBoundingClientRect(); return { x: r.left + r.width * 0.8, y: r.top + r.height * 0.3 }; });
  await page.mouse.click(pg2.x, pg2.y);
  await page.waitForSelector('#viewer .pdfv-pop:not([hidden]) textarea');
  check('pdf: with the note tool, a click on the page opens a new note', (await page.textContent('#viewer .pdfv-pop .pdfv-kind')).includes('Note'));
  await page.fill('#viewer .pdfv-pop textarea', 'Ask Marie about the cellar.');
  await page.click('#viewer .pdfv-pop [type=submit]');
  await page.waitForSelector('#viewer .pdfv-page[data-page="1"] .pdfv-pin');
  list = await j(page, `api/files/${id}/annotations`);
  const note = list.items.find(a => a.type === 'note');
  check('pdf: the note is kept where it was clicked, with its text', note && Math.abs(note.data.x - 0.8) < 0.02 && Math.abs(note.data.y - 0.3) < 0.02 && note.comments[0]?.body === 'Ask Marie about the cellar.', JSON.stringify(note));
  await page.keyboard.press('Escape');

  // a drawing
  await page.click('#viewer .pdfv-tools [data-tool=ink]');
  await page.click('#viewer .pdfv-tools [data-color=red]');
  const d0 = await page.$eval('#viewer .pdfv-page[data-page="1"]', e => { const r = e.getBoundingClientRect(); return { x: r.left + r.width * 0.2, y: r.top + r.height * 0.22, w: r.width }; });
  await page.mouse.move(d0.x, d0.y); await page.mouse.down();
  for (let i = 1; i <= 10; i++) await page.mouse.move(d0.x + i * d0.w * 0.03, d0.y + (i % 2 ? 10 : -10));
  await page.mouse.up();
  await page.waitForSelector('#viewer .pdfv-page[data-page="1"] .pdfv-ink.c-red', { state: 'attached' });
  list = await j(page, `api/files/${id}/annotations`);
  const ink = list.items.find(a => a.type === 'ink');
  check('pdf: with the pen, a stroke is drawn and kept, in red', ink && ink.color === 'red' && ink.data.paths[0].length >= 5, JSON.stringify(ink));
  await page.click('#viewer .pdfv-tools [data-tool=select]');

  // ---- 2.3 the comments panel ----
  check('pdf: the bar counts the open annotations', (await page.textContent('#viewer .pdfv-bar [data-a=comments] .pdfv-n')) === '3');
  await page.click('#viewer .pdfv-bar [data-a=comments]');
  await page.waitForSelector('#viewer .pdfv-side:not([hidden]) .pdfv-item');
  const items = await page.$$eval('#viewer .pdfv-side .pdfv-item', els => els.map(e => e.textContent.replace(/\s+/g, ' ').trim()));
  check('pdf: the panel lists every annotation, by page, with its comments', items.length === 3 && items.some(t => t.includes('The orchard has apples') && t.includes('Check the pear count.'))
    && items.some(t => t.includes('Ask Marie')) && (await page.textContent('#viewer .pdfv-side h5')).includes('1'), JSON.stringify(items));
  await page.click('#viewer .pdfv-side .pdfv-item:has-text("Ask Marie")');
  await page.waitForSelector('#viewer .pdfv-pop:not([hidden])');
  check('pdf: an item opens its thread', (await page.textContent('#viewer .pdfv-pop')).includes('Ask Marie about the cellar.'));
  await page.click('#viewer .pdfv-pop [data-p=resolve]');
  await page.waitForFunction(() => document.querySelectorAll('#viewer .pdfv-side .pdfv-item').length === 2);
  check('pdf: Resolve takes it out of the list and the count', (await page.textContent('#viewer .pdfv-bar .pdfv-n')) === '2' && await page.isHidden('#viewer .pdfv-pop'));
  await page.check('#viewer .pdfv-side [data-s=resolved]');
  await page.waitForSelector('#viewer .pdfv-side .pdfv-item.resolved');
  check('pdf: Show resolved brings it back, marked', (await page.textContent('#viewer .pdfv-side .pdfv-item.resolved')).includes('Resolved'));
  await page.click('#viewer .pdfv-side .pdfv-item.resolved');
  await page.click('#viewer .pdfv-pop [data-p=resolve]');
  await page.waitForFunction(() => !document.querySelector('#viewer .pdfv-side .pdfv-item.resolved'));
  check('pdf: Reopen puts it back', (await page.textContent('#viewer .pdfv-bar .pdfv-n')) === '3');
  // 1.104.0: a comment is edited in its thread (pencil, Save), marked edited, on the server too
  await page.click('#viewer .pdfv-side .pdfv-item:has-text("The orchard has apples")');
  await page.click('#viewer .pdfv-pop .pdfv-comments li:first-child [data-p=edit]');
  await page.fill('#viewer .pdfv-pop .pdfv-comments li:first-child textarea', 'Check the pear count twice.');
  await page.click('#viewer .pdfv-pop .pdfv-comments li:first-child [data-p=save]');
  await page.waitForFunction(() => /twice/.test(document.querySelector('#viewer .pdfv-pop .pdfv-comments')?.textContent || ''));
  list = await j(page, `api/files/${id}/annotations`);
  const edited = list.items.flatMap(a => a.comments).find(c => c.body === 'Check the pear count twice.');
  check('pdf: a comment is edited in its thread, marked edited, kept on the server', !!edited?.edited && /edited/i.test(await page.textContent('#viewer .pdfv-pop .pdfv-comments li:first-child'))
    && (await page.textContent('#viewer .pdfv-side')).includes('twice'), JSON.stringify(list.items.map(a => a.comments)));
  await page.keyboard.press('Escape');
  // delete: a comment, then the drawing (asks once more)
  await page.click('#viewer .pdfv-side .pdfv-item:has-text("The orchard has apples")');
  await page.click('#viewer .pdfv-pop .pdfv-comments li:first-child [data-p=uncomment]');
  await page.waitForFunction(() => document.querySelectorAll('#viewer .pdfv-pop .pdfv-comments li').length === 1);
  check('pdf: a comment can be deleted', !(await page.textContent('#viewer .pdfv-pop')).includes('Check the pear count.'));
  await page.keyboard.press('Escape');
  await page.click('#viewer .pdfv-side .pdfv-item:has-text("Drawing")');
  await page.click('#viewer .pdfv-pop [data-p=delete]');
  check('pdf: Delete asks once more', /for good/.test(await page.textContent('#viewer .pdfv-pop [data-p=delete]')));
  await page.click('#viewer .pdfv-pop [data-p=delete]');
  await page.waitForFunction(() => !document.querySelector('#viewer .pdfv-ink'));
  list = await j(page, `api/files/${id}/annotations`);
  check('pdf: the drawing is gone, on the server too', list.items.length === 2 && !list.items.some(a => a.type === 'ink'));

  // reopened: the annotations come back
  await page.evaluate(() => closeViewer());
  await page.evaluate(i => openFile(i), id);
  await page.waitForSelector('#viewer .pdfv-page[data-page="1"] .pdfv-hl.c-green', { timeout: 15000 });
  check('pdf: reopened, the file shows its annotations again', await page.$('#viewer .pdfv-page[data-page="1"] .pdfv-pin') !== null);
  // 1.104.0: the comments panel deletes an annotation from its list (a bin on each, asks once more)
  await j(page, `api/files/${id}/annotations`, { type: 'note', page: 1, color: 'pink', data: { x: 0.8, y: 0.8 }, comment: 'Temporary note' });
  await page.evaluate(() => closeViewer());
  await page.evaluate(i => openFile(i), id);
  await page.waitForSelector('#viewer .pdfv-page[data-page="1"] .pdfv-pin.c-pink', { timeout: 15000 });
  await page.click('#viewer .pdfv-bar [data-a=comments]');
  const bin = '#viewer .pdfv-side .pdfv-item-row:has-text("Temporary note") [data-s=delete]';
  await page.waitForSelector(bin);
  await page.click(bin);
  check('pdf: the bin in the comments panel asks once more', /for good/.test(await page.getAttribute(bin, 'aria-label') || '') && await page.isHidden('#viewer .pdfv-pop'));
  await page.click(bin);
  await page.waitForFunction(() => !document.querySelector('#viewer .pdfv-pin.c-pink'));
  list = await j(page, `api/files/${id}/annotations`);
  check('pdf: deleted from the comments panel, on the page and on the server too', list.items.length === 2 && !(await page.textContent('#viewer .pdfv-side')).includes('Temporary note')
    && !list.items.some(a => a.comments.some(c => c.body === 'Temporary note')), JSON.stringify(list.items.map(a => a.type)));

  // a cited page opens there
  await page.evaluate(() => closeViewer());
  await page.evaluate(i => openFile(i, { page: 2 }), id);
  await page.waitForSelector('#viewer .pdfv-page[data-page="2"].flash', { timeout: 15000 });
  check('pdf: a citation opens the reader on its page', await page.inputValue('#viewer .pdfv-pageno input') === '2');

  // read-only (/FAQ): the annotations are shown, the tools and the reply box are not
  const ro = await page.evaluate(async i => {
    const box = document.createElement('div'); document.querySelector('#viewer-body').prepend(box);
    const v = await TalixioPdf.open(box, { base: PDFJS, url: new URL(fileUrl(lib.file), document.baseURI).href, id: i, readonly: true, api, post, toast, icon });
    await new Promise(r => setTimeout(r, 300));
    box.querySelector('.pdfv-hl')?.click();
    const out = { tools: !!box.querySelector('.pdfv-tools'), hl: !!box.querySelector('.pdfv-hl'), reply: !!box.querySelector('.pdfv-pop textarea'), thread: box.querySelector('.pdfv-pop')?.textContent || '' };
    v.destroy(); box.remove(); return out;
  }, id);
  check('pdf: read-only, the annotations and their threads are shown without the tools or a reply box', !ro.tools && ro.hl && !ro.reply && ro.thread.includes('Done: 40 pears.'), JSON.stringify(ro));
  await page.evaluate(() => closeViewer()); await idle(page);
  const f = await j(page, `api/files/${id}/delete`, {});
  check('pdf: clean up', f.code === 200, JSON.stringify(f));
};
