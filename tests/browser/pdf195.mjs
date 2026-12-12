// 1.95.0 (docs/design/explorateur.md, step 2, tasks 2.4 to 2.6): the PDF reader's « Pages »: a card per page, turned,
// moved (buttons or drag and drop), removed, pages added from another PDF (of the library or of this computer); saved
// in the browser with pdf-lib (loaded only then) as a new version of the file, the annotations following their pages,
// or written into them when asked. The server reads the new content again (tests/more/pdf_save.php checks the text).
import { idle } from './flows.mjs';
import { makePdf } from './pdf.mjs';

const FOLDER = '/PDF 195';
const HASH = '#library/' + encodeURIComponent('PDF 195');
const PDF = makePdf([['Alpha page', 'The first page.'], ['Beta page', 'The second page.'], ['Gamma page', 'The third page.']]);
const ANNEX = makePdf([['Annex sheet', 'Kept apart.']]);
const EXTRA = makePdf([['Delta sheet', 'From the computer.'], ['Epsilon sheet', 'From the computer too.']]);

const j = (page, path, body) => page.evaluate(async ([path, body]) => {
  const r = await fetch(path, body === undefined ? { headers: { 'X-Talixio': '1' } } : { method: 'POST', headers: { 'X-Talixio': '1', 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  return { code: r.status, ...(await r.json().catch(() => ({}))) };
}, [path, body]);
const upload = (page, name, body) => page.evaluate(async ([folder, name, body]) => {
  const fd = new FormData(); fd.append('file', new File([body], name, { type: 'application/pdf' })); fd.append('folder', folder);
  const r = await (await fetch('api/files', { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd })).json();
  return r.file?.id ?? r.id ?? r.files?.[0]?.id;
}, [FOLDER, name, body]);
/** The text of each page of the file as it is now (PDF.js in the page, from the server's copy). */
const pageTexts = (page, id) => page.evaluate(async id => {
  const P = await import(new URL(`${PDFJS}/pdf.min.mjs`, document.baseURI).href);
  const bytes = new Uint8Array(await (await fetch(`api/files/${id}/file/x.pdf?t=${Date.now()}`)).arrayBuffer());
  const task = P.getDocument({ data: bytes }), d = await task.promise, out = [];
  for (let i = 1; i <= d.numPages; i++) { const p = await d.getPage(i); out.push({ text: (await p.getTextContent()).items.map(x => x.str).join(' '), rotate: p.rotate, annots: (await p.getAnnotations()).map(a => a.subtype) }); }
  await task.destroy(); return out;
}, id);
const cards = page => page.$$eval('#viewer .pdfv-card .pdfv-card-label', els => els.map(e => e.textContent.replace(/\s+/g, ' ').trim()));

export default async ({ page, base, check }) => {
  await page.setViewportSize({ width: 1400, height: 900 });
  const reqs = [];
  page.on('request', r => reqs.push(r.url()));
  await page.goto(`${base}/${HASH}`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const id = await upload(page, 'Report.pdf', PDF), annex = await upload(page, 'Annex.pdf', ANNEX);
  check('pdf pages: two PDFs uploaded', !!id && !!annex, `${id} ${annex}`);
  const base1 = `api/files/${id}/annotations`;
  const hl = await j(page, base1, { type: 'highlight', page: 1, color: 'yellow', quote: 'Alpha page', data: { rects: [[0.1, 0.05, 0.3, 0.04]] }, comment: 'Check alpha' });
  const nt = await j(page, base1, { type: 'note', page: 2, data: { x: 0.5, y: 0.5 }, comment: 'On beta' });
  const ink = await j(page, base1, { type: 'ink', page: 3, color: 'red', data: { width: 2, paths: [[[0.1, 0.2], [0.4, 0.3]]] } });
  check('pdf pages: three annotations made', !!(hl.item?.id && nt.item?.id && ink.item?.id), JSON.stringify([hl, nt, ink]));
  await page.evaluate(() => loadLibrary()); await idle(page);

  await page.evaluate(i => openFile(i), id);
  await page.waitForSelector('#viewer .pdfv .pdfv-page.drawn', { timeout: 15000 });
  check('pdf pages: pdf-lib is not loaded to read a PDF', !reqs.some(u => /pdf-lib/.test(u)));
  await page.click('#viewer .pdfv-bar [data-a=organize]');
  await page.waitForSelector('#viewer .pdfv-org:not([hidden]) .pdfv-card .pdfv-card-img canvas', { timeout: 10000 });
  check('pdf pages: Pages shows a card per page with its image, the reader set aside', (await cards(page)).length === 3
    && await page.isHidden('#viewer .pdfv-main') && /3/.test(await page.textContent('#viewer .pdfv-org-count')), JSON.stringify(await cards(page)));

  // Cancel without a change closes at once; with one, asks once more
  await page.click('#viewer .pdfv-org [data-o=cancel]');
  check('pdf pages: Cancel without a change goes back to the reader', await page.isHidden('#viewer .pdfv-org') && await page.isVisible('#viewer .pdfv-main'));
  await page.click('#viewer .pdfv-bar [data-a=organize]');
  await page.waitForSelector('#viewer .pdfv-card');
  await page.click('#viewer .pdfv-card:nth-child(1) [data-c=right]');
  await page.click('#viewer .pdfv-org [data-o=cancel]');
  check('pdf pages: with a change, Cancel asks once more', /Discard|Abandonner/.test(await page.textContent('#viewer .pdfv-org [data-o=cancel]')) && await page.isVisible('#viewer .pdfv-org'));
  await page.click('#viewer .pdfv-org [data-o=cancel]');
  check('pdf pages: … and then discards them', await page.isHidden('#viewer .pdfv-org'));

  // the operations: page 3 turned right and moved first (drag and drop), page 2 removed, page 1 later
  await page.click('#viewer .pdfv-bar [data-a=organize]');
  await page.waitForSelector('#viewer .pdfv-card .pdfv-card-img canvas');
  await page.click('#viewer .pdfv-card:nth-child(3) [data-c=right]');
  const lab = await cards(page);
  check('pdf pages: a turned page says by how much', /90°/.test(lab[2]), JSON.stringify(lab));
  await page.dragAndDrop('#viewer .pdfv-card:nth-child(3)', '#viewer .pdfv-card:nth-child(1)', { targetPosition: { x: 4, y: 40 } });
  let now = await cards(page);
  check('pdf pages: a page dragged before another moves there, its former place said', /^Page 1 was page 3|^Page 1 ex-page 3/.test(now[0]), JSON.stringify(now));
  await page.click('#viewer .pdfv-card:nth-child(3) [data-c=remove]');
  now = await cards(page);
  check('pdf pages: Remove takes a page out', now.length === 2 && !now.some(t => /page 2\b/.test(t) && /was|ex-/.test(t)), JSON.stringify(now));
  check('pdf pages: the first card cannot move earlier, the last cannot move later', await page.isDisabled('#viewer .pdfv-card:nth-child(1) [data-c=earlier]') && await page.isDisabled('#viewer .pdfv-card:last-child [data-c=later]'));

  // pages added: one PDF of the library (the picker), one of this computer
  await page.click('#viewer .pdfv-org [data-o=add-lib]');
  await page.waitForSelector('#pick-pdf[open]');
  await page.fill('#pick-pdf input', 'Annex');
  await page.waitForSelector('#pick-pdf [role=option]:has-text("Annex.pdf")', { timeout: 5000 });
  check('pdf pages: the picker offers the PDFs of the library, not the file itself', !(await page.textContent('#pick-pdf .command-list')).includes('Report.pdf'));
  await page.click('#pick-pdf [role=option]:has-text("Annex.pdf")');
  await page.waitForFunction(() => document.querySelectorAll('#viewer .pdfv-card').length === 3, null, { timeout: 5000 });
  now = await cards(page);
  check('pdf pages: a PDF of the library adds its pages at the end, named', /Annex\.pdf/.test(now[2]) && await page.$('#viewer .pdfv-card.added') !== null, JSON.stringify(now));
  await page.setInputFiles('#viewer .pdfv-org input[type=file]', { name: 'Extra.pdf', mimeType: 'application/pdf', buffer: Buffer.from(EXTRA, 'latin1') });
  await page.waitForFunction(() => document.querySelectorAll('#viewer .pdfv-card').length === 5, null, { timeout: 5000 });
  check('pdf pages: a PDF of this computer adds its pages too', /Extra\.pdf/.test((await cards(page))[4]));
  await page.click('#viewer .pdfv-card:nth-child(5) [data-c=remove]');
  await page.setInputFiles('#viewer .pdfv-org input[type=file]', { name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('hello') });
  await page.waitForSelector('#toast:not([hidden])', { timeout: 3000 }).catch(() => {});
  check('pdf pages: a file that is not a PDF is refused', (await cards(page)).length === 4 && /PDF/.test(await page.textContent('#toast').catch(() => '')));

  // save
  check('pdf pages: annotations not resolved offer to be written into the pages', await page.$('#viewer .pdfv-org [data-o=burn]') !== null);
  const saved = page.waitForResponse(r => r.url().endsWith(`/api/files/${id}/pdf-save`));
  await page.click('#viewer .pdfv-org [data-o=save]');
  const sv = await (await saved).json();
  await page.waitForSelector('#viewer .pdfv-org', { state: 'hidden', timeout: 15000 });
  await page.waitForSelector('#viewer .pdfv .pdfv-page.drawn', { timeout: 15000 });
  check('pdf pages: pdf-lib is loaded from the server once a save starts', reqs.some(u => u.endsWith('/vendor/pdf-lib-1.17.1/pdf-lib.esm.min.js')));
  const v = await j(page, `api/files/${id}/versions`);
  check('pdf pages: the save is a new version, the earlier content kept', v.versions?.length === 1, JSON.stringify(v));
  let texts = await pageTexts(page, id);
  check('pdf pages: the new PDF has the pages in the new order, turned, with the added ones',
    texts.length === 4 && /Gamma/.test(texts[0].text) && texts[0].rotate === 90 && /Alpha/.test(texts[1].text) && /Annex/.test(texts[2].text) && /Delta/.test(texts[3].text)
    && !texts.some(t => /Beta/.test(t.text)), JSON.stringify(texts));
  check('pdf pages: the reader shows it at once', await page.$$eval('#viewer .pdfv-page', e => e.length) === 4);
  let list = await j(page, base1);
  const ink2 = list.items?.find(a => a.type === 'ink'), hl2 = list.items?.find(a => a.type === 'highlight');
  check('pdf pages: the annotations follow their pages (turned with them), the removed page\'s stay behind', list.items?.length === 2
    && ink2?.page === 1 && Math.abs(ink2.data.paths[0][0][0] - 0.8) < 0.01 && Math.abs(ink2.data.paths[0][0][1] - 0.1) < 0.01
    && hl2?.page === 2 && hl2.comments?.[0]?.body === 'Check alpha' && list.older === 3, JSON.stringify(list));
  await page.waitForSelector('#viewer .pdfv-page[data-page="2"] .pdfv-hl', { state: 'attached', timeout: 5000 }).catch(() => {});
  check('pdf pages: … and are drawn there', await page.$('#viewer .pdfv-page[data-page="2"] .pdfv-hl') !== null);
  // the server reads the new content again (its text, index and masking: tests/more/pdf_save.php follows it there)
  check('pdf pages: the new content is queued to be read and indexed again', sv.file?.status === 'pending' && sv.pages === 4 && sv.carried === 2, JSON.stringify(sv));

  // written into the pages: drawn in the PDF, the comment a PDF note, nothing carried
  await page.click('#viewer .pdfv-bar [data-a=organize]');
  await page.waitForSelector('#viewer .pdfv-card');
  await page.check('#viewer .pdfv-org [data-o=burn]');
  await page.click('#viewer .pdfv-org [data-o=save]');
  await page.waitForSelector('#viewer .pdfv-org', { state: 'hidden', timeout: 15000 });
  texts = await pageTexts(page, id);
  list = await j(page, base1);
  check('pdf pages: written into the pages, the threads become PDF notes and nothing is carried', texts[1].annots.includes('Text') && list.items?.length === 0 && list.older >= 2,
    JSON.stringify({ texts, list }));
  check('pdf pages: a third version', (await j(page, `api/files/${id}/versions`)).versions?.length === 2);

  // a read-only reader has no Pages
  const ro = await page.evaluate(async i => {
    const box = document.createElement('div'); document.querySelector('#viewer-body').prepend(box);
    const v = await TalixioPdf.open(box, { base: PDFJS, url: new URL(fileUrl(lib.file), document.baseURI).href, id: i, readonly: true, api, post, toast, icon, upload: postForm });
    const out = !!box.querySelector('[data-a=organize]'); v.destroy(); box.remove(); return out;
  }, id);
  check('pdf pages: read-only, no Pages', !ro);

  // a phone: the cards and their buttons are big enough to touch
  await page.setViewportSize({ width: 390, height: 844 });
  await page.click('#viewer .pdfv-bar [data-a=organize]');
  await page.waitForSelector('#viewer .pdfv-card');
  const small = await page.$$eval('#viewer .pdfv-org button:not([hidden]), #viewer .pdfv-org-foot label', els => els.filter(e => e.offsetParent && (e.offsetHeight < 40 || e.offsetWidth < 40)).map(e => e.outerHTML.slice(0, 80)));
  const over = await page.$eval('#viewer .pdfv-org', e => e.scrollWidth - e.clientWidth);
  check('pdf pages: on a phone, every target is 40 px or more and nothing spills sideways', small.length === 0 && over <= 1, JSON.stringify({ small, over }));
  await page.click('#viewer .pdfv-org [data-o=cancel]');
  await page.setViewportSize({ width: 1400, height: 900 });

  await page.evaluate(() => closeViewer()); await idle(page);
  for (const f of [id, annex]) await j(page, `api/files/${f}/delete`, {});
  check('pdf pages: clean up', true);
};
