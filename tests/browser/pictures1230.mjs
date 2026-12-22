// 1.230.0: pictures in a Markdown page (from the device, pasted, dropped, from the library), their description, and what the page
// becomes outside: a Word or PDF file, an answer in the chat, a shared link. Nothing is asked for on another server.
import { readFileSync } from 'node:fs';
import { idle } from './flows.mjs';

const FOLDER = '/Pictures 1230';

export default async ({ page, base, browser, check }) => {
  await page.setViewportSize({ width: 1400, height: 900 });
  await page.goto(`${base}/#library`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const outside = []; page.on('request', r => { if (/pictures\.invalid/.test(r.url())) outside.push(r.url()); });
  const note = (name, content) => page.evaluate(async ([folder, name, content]) => (await post('api/library/note', { folder, name, content })).file.id, [FOLDER, name, content]);
  const open = async id => { await page.evaluate(id => openFile(id), id); await page.waitForSelector('#viewer .ProseMirror', { timeout: 10000 }); await idle(page); };
  const disk = id => page.evaluate(async id => (await api(`api/files/${id}/text`)).text, id);
  const clean = id => page.waitForFunction(id => { const x = ftabOf(id); return x && !x.dirty; }, id, { timeout: 15000 });
  const say = (s, v) => page.evaluate(([s, v]) => t(s, v), [s, v]);
  const png = Buffer.from(await page.evaluate(() => { const c = document.createElement('canvas'); c.width = 320; c.height = 200; const x = c.getContext('2d'); x.fillStyle = 'teal'; x.fillRect(0, 0, 320, 200); return c.toDataURL('image/png').split(',')[1]; }), 'base64');
  const shown = n => page.waitForFunction(n => { const L = [...document.querySelectorAll('#viewer .ProseMirror .md-img img')]; return L.length === n && L.every(i => i.complete && i.naturalWidth); }, n, { timeout: 10000 }).then(() => true, () => false);

  // ---- from the device, with the button ----
  const id = await note('Trip.md', '# Trip\n\nFirst day.\n\nSecond day.\n');
  await open(id);
  await page.click('#viewer .ProseMirror p'); await page.keyboard.press('End'); await page.keyboard.press('Enter');
  await page.click('#viewer [data-tool=picture]');
  const [chooser] = await Promise.all([page.waitForEvent('filechooser'), page.click(`#viewer .mde-menu .menu-item:has-text("${await say('From this device')}")`)]);
  await chooser.setFiles({ name: 'Harbour [old].png', mimeType: 'image/png', buffer: png });
  check('pictures: one taken from the device shows in the page', await shown(1)); await clean(id);
  const text = await disk(id), pic = +text.match(/!\[Harbour old\]\(\/files\/(\d+)\)/)?.[1];
  check('pictures: the file names it where the caret was, by its number', text === `# Trip\n\nFirst day.\n\n![Harbour old](/files/${pic})\n\nSecond day.\n`, text);
  check('pictures: it is kept beside the page, in « Images »', (await page.evaluate(async id => (await api(`api/files/${id}/text`)).file.folder, pic)) === FOLDER + '/Images');

  // ---- its bar: described, removed ----
  await page.click('#viewer .ProseMirror .md-img img');
  await page.click('#viewer .mde-pic [data-l=edit]'); await page.fill('#viewer .mde-menu input', 'The harbour at noon'); await page.keyboard.press('Enter'); await clean(id);
  check('pictures: its description is changed from its bar', (await disk(id)).includes(`![The harbour at noon](/files/${pic})`), await disk(id));

  // ---- pasted, while one types ----
  const slow = async r => { await new Promise(ok => setTimeout(ok, 600)); await r.fallback(); };
  await page.route('**/api/files', slow);
  await page.click('#viewer .ProseMirror > p:last-of-type'); await page.keyboard.press('End');
  const give = (type, x = {}) => page.evaluate(([type, b64, x]) => { // a real DataTransfer, as the browser gives it
    const d = new DataTransfer(), el = document.querySelector('#viewer .ProseMirror'); d.items.add(new File([Uint8Array.from(atob(b64), c => c.charCodeAt(0))], 'image.png', { type: 'image/png' }));
    if (x.text) d.setData('text/plain', x.text);
    const r = [...el.querySelectorAll(':scope > p')].find(p => /First day/.test(p.textContent)).getBoundingClientRect();
    el.dispatchEvent(type === 'paste' ? new ClipboardEvent('paste', { clipboardData: d, bubbles: true, cancelable: true }) : new DragEvent('drop', { dataTransfer: d, bubbles: true, cancelable: true, clientX: r.left + 2, clientY: r.top + r.height / 2 }));
  }, [type, png.toString('base64'), x]);
  await give('paste');
  check('pictures: while it is sent, the page says so', await page.isVisible('#viewer .ProseMirror .md-img-none'));
  await page.keyboard.press('Control+Home'); await page.keyboard.type('Our ');
  const two = await shown(2); await page.unroute('**/api/files', slow); await clean(id);
  const after = await disk(id);
  check('pictures: a pasted one goes where it was pasted, though one typed elsewhere meanwhile', two && /^# Our Trip\n/.test(after) && /Second day\.!\[[^\]]+\]\(\/files\/\d+\)\n$/.test(after), after);
  await give('drop'); await shown(3); await clean(id);
  check('pictures: a dropped one goes where it is dropped, and not into the folder behind', /!\[[^\]]+\]\(\/files\/\d+\)First day\./.test(await disk(id)), await disk(id));
  await page.route('**/api/files', r => r.fulfill({ status: 413, contentType: 'application/json', body: '{"error":"File too large."}' }));
  await give('paste'); await page.waitForFunction(() => !document.querySelector('#viewer .ProseMirror .md-img-none'), null, { timeout: 5000 });
  check('pictures: one that cannot be sent is said, and leaves nothing in the page', (await page.textContent('#toast')).includes(await say('File too large.')) && await shown(3));
  await page.unroute('**/api/files');
  await page.click('#viewer .ProseMirror .md-img img >> nth=0'); await page.click('#viewer .mde-pic [data-l=off]'); await clean(id);
  check('pictures: one is removed from its bar', await shown(2));

  // ---- from the library ----
  await page.click('#viewer .ProseMirror > p:last-of-type'); await page.keyboard.press('End'); await page.keyboard.press('Enter');
  await page.keyboard.type('/' + (await say('Picture')).toLowerCase()); await page.keyboard.press('Enter');
  await page.click(`#viewer .mde-menu .menu-item:has-text("${await say('From the library')}")`);
  await page.waitForSelector('dialog[open] input'); await page.keyboard.type('Harbour');
  await page.waitForSelector('dialog[open] [role=option]:has-text("Harbour")', { timeout: 8000 }); await page.waitForTimeout(150); await page.keyboard.press('Enter');
  const three = await shown(3); await clean(id);
  check('pictures: « / » then the library: a picture already there is shown, not copied', three && new RegExp(`\\(/files/${pic}\\)\n$`).test(await disk(id)), await disk(id));
  const gone = await note('Gone.md', '![Lost](/files/999999)\n'); await open(gone); await page.waitForSelector('#viewer .ProseMirror .md-img-none', { timeout: 5000 }).catch(() => {});
  check('pictures: one that is no longer there is said', (await page.textContent('#viewer .ProseMirror')).includes(await say('Picture not found')));

  // ---- a Word or PDF file ----
  await open(id);
  const exported = async label => {
    await page.click('#viewer-mode');
    const [d] = await Promise.all([page.waitForEvent('download', { timeout: 60000 }), page.click(`.row-menu :text-is("${label}")`)]);
    return [d.suggestedFilename(), readFileSync(await d.path()).subarray(0, 4).toString('latin1')];
  };
  if (await page.evaluate(async id => { try { await post(`api/files/${id}/export/pdf`, {}); return true; } catch (e) { return !/LibreOffice/.test(e.message); } }, id)) {
    check('pictures: the page is exported to PDF', JSON.stringify(await exported(await say('Export to PDF'))) === '["Trip.pdf","%PDF"]');
    check('pictures: the page is exported to Word', JSON.stringify(await exported(await say('Export to Word'))) === '["Trip.docx","PK\\u0003\\u0004"]');
  } else {
    await page.click('#viewer-mode'); await page.click(`.row-menu :text-is("${await say('Export to PDF')}")`); await page.waitForFunction(() => /LibreOffice/.test(document.querySelector('#toast').textContent), null, { timeout: 8000 }).catch(() => {});
    check('pictures: without LibreOffice, the page says what is missing', /LibreOffice/.test(await page.textContent('#toast')));
  }

  // ---- an answer in the chat ----
  const html = src => page.evaluate(src => md(src), src);
  const chat = await html(`==Seen== and <u>said</u>, a == b, x==y && z==w.[^a]\n\n> [!WARNING]\n> Careful, **you**.\n\n![Harbour](/files/${pic})\n\n![Far](https://pictures.invalid/x.png)\n\n[^a]: The note.`);
  check('pictures: the chat shows highlights and underline, and leaves comparisons alone', chat.includes('<mark>Seen</mark> and <u>said</u>, a == b, x==y &amp;&amp; z==w.<sup>1</sup>'), chat);
  check('pictures: … a call-out and a note at the foot', chat.includes('<div class="callout" data-kind="warning">') && chat.includes('Careful, <strong>you</strong>') && /<ol class="notes"><li>The note\.<\/li><\/ol>$/.test(chat), chat);
  check('pictures: … a picture of the library, and never one kept elsewhere', chat.includes(`<img src="api/files/${pic}" alt="Harbour"`) && !/<img[^>]*invalid/.test(chat), chat);
  const bad = await html(`![x" onerror="alert(1)](/files/${pic}) <u onclick="x">a</u> ![\`a\`<img src=x>](/files/${pic})`);
  check('pictures: nothing in the words around a picture becomes a tag', await page.evaluate(h => { const d = new DOMParser().parseFromString(h, 'text/html'); return d.images.length === 2 && ![...d.querySelectorAll('*')].some(e => [...e.attributes].some(a => /^on/.test(a.name))); }, bad), bad);

  check('pictures: every kind of call-out is laid out in the answer (a class shared with something else hid one)', await page.evaluate(() => {
    const b = document.createElement('div'); b.className = 'bubble'; b.innerHTML = md(['NOTE', 'TIP', 'IMPORTANT', 'WARNING', 'CAUTION'].map(k => `> [!${k}]\n> Words\n`).join('\n')); document.body.append(b);
    const L = [...b.querySelectorAll('.callout')].map(x => getComputedStyle(x)), ok = L.length === 5 && L.every(c => c.position === 'static' && c.color === L[0].color && c.fontSize === L[0].fontSize); b.remove(); return ok; }));

  // ---- a shared link ----
  const url = await page.evaluate(async id => (await post('api/shares', { file: id })).share?.url, id);
  const token = url?.split('/s/')[1], ctx = await browser.newContext(), out = await ctx.newPage();
  await out.goto(`${base}/s/${token}/view/${id}`);
  check('pictures: someone with the link sees them in the page', await out.evaluate(() => { const L = [...document.images]; return L.length === 3 && L.every(i => i.src.startsWith('data:image/') && i.naturalWidth > 0); }), String(url));
  await ctx.close();
  check('pictures: nothing was asked for on another server', outside.length === 0, outside.join(' '));
  await page.evaluate(() => { for (const t of [...ftabs.list]) ftabRemove(t.id); renderFtabs(); closeViewer(); }); await idle(page);
};
