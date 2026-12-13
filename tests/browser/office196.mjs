// 1.96.0 and 1.97.0 (docs/design/explorateur.md, tasks 3.1 to 3.6): Word, Excel and PowerPoint open in Collabora Online, in the
// reader's first tab. A stand-in Collabora (tests/fakes/collabora.php) answers as the real one: the browser's form posts
// the file's token to it (never in an address), it reads the file over WOPI and saves it as a new version.
import { spawn, execFileSync } from 'node:child_process';
import { join } from 'node:path';
import net from 'node:net';
import { fileURLToPath } from 'node:url';
import { idle } from './flows.mjs';

const FOLDER = '/Office 196';
const HASH = '#library/' + encodeURIComponent('Office 196');
const j = (page, path, body) => page.evaluate(async ([path, body]) => {
  const r = await fetch(path, body === undefined ? { headers: { 'X-Talixio': '1' } } : { method: 'POST', headers: { 'X-Talixio': '1', 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  return { code: r.status, ...(await r.json().catch(() => ({}))) };
}, [path, body]);
const upload = (page, name, b64) => page.evaluate(async ([folder, name, b64]) => {
  const fd = new FormData(); fd.append('file', new File([Uint8Array.from(atob(b64), c => c.charCodeAt(0))], name)); fd.append('folder', folder);
  const r = await (await fetch('api/files', { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd })).json();
  return r.file?.id ?? r.id ?? r.files?.[0]?.id;
}, [FOLDER, name, b64]);
// a tiny but real Word file (written by PHP's ZipArchive: [Content_Types].xml and word/document.xml), as base64
const DOCX = 'UEsDBBQAAgAIAG9WjF2Rzx8FvQAAACkBAAATAAAAW0NvbnRlbnRfVHlwZXNdLnhtbH2QvQ7CMAyEXyXKiqgLAwNqywCswMALWKlbIpofJebv7XEBMTAw2t/d+eRqdXeDulLKNvhaz4pSr5rq+IiUlRCfa31ijkuAbE7kMBchkhfSheSQZUw9RDRn7AnmZbkAEzyT5ymPGbqpNtThZWC1vcv6fUXsWq3fuvFUrTHGwRpkwTBSaKq9lEq2JXXAxDt0ooJbSC20wVycOIv/MVff/nSdhq6zhr7+MS2mYChn63s3FF/i0PrJpwe8ntE8AVBLAwQUAAIACABvVoxdqobheogAAAC3AAAAEQAAAHdvcmQvZG9jdW1lbnQueG1sRY5LDsIwDESvEuUAdWHBIurnElwgpKGt1NiWnVK4PUlZsHnWzNjWdOM7beYVRVfC3l6a1o5Dd7iJwp4iZlNiVHf0dsmZHYCGJSavDXHEkj1Jks9FygwHycRCIaquOKcNrm17g+RXtPXlg6ZPnVwhFXm4L9EoS1k3vHlsOqhupZzkk79L+LcavlBLAQI/AxQAAgAIAG9WjF2Rzx8FvQAAACkBAAATAAAAAAAAAAAAAAC2gQAAAABbQ29udGVudF9UeXBlc10ueG1sUEsBAj8DFAACAAgAb1aMXaqG4XqIAAAAtwAAABEAAAAAAAAAAAAAALaB7gAAAHdvcmQvZG9jdW1lbnQueG1sUEsFBgAAAAACAAIAgAAAAKUBAAAAAA==';

export default async ({ page, base, check, root, data }) => {
  await page.setViewportSize({ width: 1400, height: 900 });
  const port = await new Promise(r => { const s = net.createServer().listen(0, () => { const p = s.address().port; s.close(() => r(p)); }); });
  const fake = spawn('php', ['-S', `127.0.0.1:${port}`, fileURLToPath(new URL('../fakes/collabora.php', import.meta.url))], { stdio: 'ignore' });
  try {
    for (let i = 0; i < 100; i++) { if (await new Promise(r => net.connect(port, '127.0.0.1').on('connect', function () { this.end(); r(true); }).on('error', () => r(false)))) break; await new Promise(r => setTimeout(r, 50)); }
    const coll = `http://127.0.0.1:${port}`;
    await page.goto(`${base}/${HASH}`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
    const id = await upload(page, 'Plan.docx', DOCX), txt = await upload(page, 'Notes.md', btoa('# Notes\n'));
    check('office: a Word file and a note uploaded', !!id && !!txt, `${id} ${txt}`);

    await page.evaluate(() => newFileDialog('/Office 196'));
    check('office: without Collabora, « New » has no Word, Excel nor PowerPoint', !(await page.$('#new-file [name=nf-kind][value=docx]')));
    await page.click('#nf-cancel');
    // not set up: the reader is as before, no editor tab
    await page.evaluate(id => openFile(id), id);
    await page.waitForSelector('#viewer:not([hidden]) #viewer-body', { timeout: 10000 }); await idle(page);
    check('office: without Collabora, no editor tab', !(await page.$('#viewer-body [data-tab=office]')));

    const set = await j(page, 'api/settings', { changes: { TALIXIO_COLLABORA_URL: coll } });
    check('office: Collabora\'s address saved in the settings', set.ok === true, JSON.stringify(set));
    const field = set.groups.flatMap(g => g.fields).find(f => f.key === 'TALIXIO_COLLABORA_URL');
    check('office: the setting is in the Documents group', !!field && set.groups.find(g => g.fields.includes(field)).id === 'documents', JSON.stringify(field));

    // the page's Content-Security-Policy is given with the page: Collabora's address is allowed from the next load
    await page.reload(); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
    const posted = [];
    page.on('request', r => { if (r.url().startsWith(coll)) posted.push({ url: r.url(), method: r.method(), body: r.postData() || '' }); });
    await page.evaluate(id => openFile(id), id);
    await page.waitForSelector('#viewer-body [data-tab=office][aria-selected=true]', { timeout: 10000 });
    check('office: a Word file opens on the « Edit » tab, first', (await page.$$eval('#viewer-body [data-tab]', b => b.map(x => x.dataset.tab)))[0] === 'office'
      && /Modifier|Edit/.test(await page.textContent('#viewer-body [data-tab=office]')));
    const frame = await (await page.waitForSelector('#viewer-body .office-frame', { timeout: 10000 })).contentFrame();
    await frame.waitForSelector('#name', { timeout: 10000 });
    check('office: the editor shows the file, read over WOPI with the right to change it', (await frame.textContent('#name')) === 'Plan.docx'
      && /info 200, content 200, \d+ bytes, write yes, lang (fr|en)$/.test(await frame.textContent('#info')), await frame.textContent('#info'));
    const form = posted.find(p => p.method === 'POST' && p.url.includes('/browser/f4ke/cool.html'));
    check('office: the token is posted by the form, never in the address', !!form && /access_token=[\w-]{40,}/.test(form.body) && /access_token_ttl=\d{13}/.test(form.body)
      && !/access_token/.test(form.url) && /WOPISrc=/.test(form.url), JSON.stringify(form));
    await page.waitForFunction(() => document.querySelector('#viewer-body .office-frame.loaded'), null, { timeout: 10000 });
    check('office: once Collabora says the document is on screen, the reader says how saving works', /nouvelle version|new version/.test(await page.textContent('#office-state')), await page.textContent('#office-state'));
    check('office: the other panes are hidden behind their tabs', await page.$$eval('#viewer-body [data-pane]:not([data-pane=office])', ps => ps.every(p => p.hidden)));
    await page.click('#viewer-body [data-tab]:not([data-tab=office])');
    check('office: another tab hides the editor', await page.$eval('#viewer-body [data-pane=office]', p => p.hidden));
    await page.click('#viewer-body [data-tab=office]');

    // a save from Collabora's side: a new version
    await frame.click('#save');
    await frame.waitForSelector('#result', { timeout: 10000 });
    check('office: saved from Collabora (lock, save, unlock)', /^lock 200 put 200 unlock 200/.test(await frame.textContent('#result')), await frame.textContent('#result'));
    const v = await j(page, `api/files/${id}/versions`);
    check('office: the earlier content is kept as a version', (v.versions || []).length === 1, JSON.stringify(v));

    // 1.107.0: a new version written by the assistant shows in the editor by itself, unless something typed is unsaved
    const assistantWrites = text => execFileSync('php', ['-r', "require '" + join(root, 'src/autoload.php') + "';"
      + `$a=\\Talixio\\App::fromEnv();$t=tempnam(sys_get_temp_dir(),'as');file_put_contents($t,file_get_contents($a->files()->get(${id})['path']).'${text}');$a->files()->replace(${id},$t,'',false,'assistant');`],
      { env: { ...process.env, TALIXIO_DATA_DIR: data, TALIXIO_STORE: join(data, 'store'), TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw' } });
    const mark = () => page.evaluate(() => { const fr = document.querySelector('#viewer-body .office-frame'); fr.dataset.mark = '1'; });
    const sameFrame = () => page.evaluate(() => document.querySelector('#viewer-body .office-frame')?.dataset.mark === '1');
    const beat = async () => { await page.evaluate(() => presenceBeat()); await idle(page); };
    // the frame shows the fake's « Saved » page now: open the file again, as a person would
    await page.evaluate(id => openFile(id), id);
    const frameE = await (await page.waitForSelector('#viewer-body .office-frame', { timeout: 10000 })).contentFrame();
    await frameE.waitForSelector('#type', { timeout: 10000 });
    await page.waitForFunction(() => document.querySelector('#viewer-body .office-frame.loaded'), null, { timeout: 10000 });
    await frameE.waitForFunction(() => document.body.dataset.ready === '1', null, { timeout: 5000 }).catch(() => {});
    check('office: the page tells Collabora it listens (Host_PostmessageReady)', await frameE.evaluate(() => document.body.dataset.ready === '1'));
    await mark(); await beat(); await beat();
    check('office: the editor\'s own save does not reopen it', await sameFrame());
    await frameE.click('#type'); await page.waitForTimeout(100);
    assistantWrites('A'); await beat();
    const note = await page.evaluate(() => document.querySelector('#viewer-presence').hidden ? '' : document.querySelector('#viewer-presence').textContent);
    check('office: with unsaved changes, the assistant\'s version waits: the reader says so, with Reload', await sameFrame() && /(assistant)/i.test(note) && await page.isVisible('#viewer-presence [data-pres-reload]'), note);
    await frameE.click('#clean'); await page.waitForTimeout(100);
    assistantWrites('B'); await beat();
    await page.waitForFunction(() => document.querySelector('#viewer-body .office-frame') && document.querySelector('#viewer-body .office-frame').dataset.mark !== '1', null, { timeout: 10000 }).catch(() => {});
    check('office: nothing unsaved: the assistant\'s version opens in the editor by itself, with a word', !(await sameFrame()) && !!(await page.$('#viewer-body .office-frame'))
      && /(assistant)/i.test(await page.textContent('#toast')), await page.textContent('#toast'));
    const frame2 = await (await page.waitForSelector('#viewer-body .office-frame', { timeout: 10000 })).contentFrame();
    await frame2.waitForSelector('#info', { timeout: 10000 });
    await page.evaluate(() => { document.querySelector('#viewer-body .office-frame').dataset.mark = '1'; });
    await beat();
    check('office: … once, not again at the next beat', await sameFrame());

    // full screen
    await page.click('#viewer-body #viewer-full');
    check('office: full screen works for the editor', await page.$eval('#viewer', e => e.classList.contains('full')));
    // 1.103.0: the editor takes the whole screen but a thin bar with the way out (Esc stays inside Collabora's frame)
    const fsl = await page.evaluate(() => {
      const shown = s => [...document.querySelectorAll(s)].some(e => e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden');
      const fr = document.querySelector('#viewer-body .office-frame').getBoundingClientRect(), out = document.querySelector('#viewer-full');
      return { h: fr.height, top: fr.top, wh: innerHeight, head: shown('#viewer .viewer-head, #viewer .viewer-actions, #viewer-tabs, #viewer-body > .tabs, #viewer-status, #viewer-pii'),
        out: !!out && out.getClientRects().length > 0 && out.getAttribute('aria-pressed') === 'true' };
    });
    check('office: in full screen the editor fills the screen, a thin bar above it to leave', fsl.h >= fsl.wh * 0.9 && fsl.top <= 48 && !fsl.head && fsl.out, JSON.stringify(fsl));
    await page.keyboard.press('Escape');
    check('office: Esc leaves full screen', !(await page.$eval('#viewer', e => e.classList.contains('full'))));

    // a phone: the frame takes the screen's width
    await page.setViewportSize({ width: 390, height: 844 });
    await idle(page);
    const w = await page.$eval('#viewer-body .office-frame', e => e.getBoundingClientRect().width);
    check('office: on a phone the editor takes the width', w > 300 && w <= 390, String(w));
    await page.setViewportSize({ width: 1400, height: 900 });

    // a note is not for Collabora
    await page.evaluate(id => openFile(id), txt); await idle(page);
    check('office: a note keeps its own editor', !(await page.$('#viewer-body [data-tab=office]')) && !!(await page.$('#viewer-body #viewer-edit-box')));

    // 1.97.0 (task 3.6): « New » makes a blank Word, Excel or PowerPoint file, opened in the editor
    await page.evaluate(() => newFileDialog('/Office 196'));
    const kinds = await page.$$eval('#new-file [name=nf-kind]', r => r.map(x => x.value));
    check('office: « New » offers Word, Excel and PowerPoint', ['docx', 'xlsx', 'pptx'].every(k => kinds.includes(k)), kinds.join());
    check('office: … named in French', /Classeur Excel|Excel spreadsheet/.test(await page.textContent('#new-file .nf-kinds')));
    await page.click('#new-file .nf-kind:has(input[value=xlsx])');
    await page.fill('#nf-name', 'Budget');
    await page.click('#nf-create');
    await page.waitForSelector('#viewer.full #viewer-body .office-frame', { timeout: 10000 });
    const nframe = await (await page.$('#viewer-body .office-frame')).contentFrame();
    await nframe.waitForSelector('#name', { timeout: 10000 });
    check('office: the new spreadsheet opens in the editor, in full screen, ready to change', (await nframe.textContent('#name')) === 'Budget.xlsx' && /write yes/.test(await nframe.textContent('#info')), await nframe.textContent('#info'));
    await page.keyboard.press('Escape');

    // opening refused (here as the server says it when the space's level keeps the file on this server): the reader
    // says why, with the preview a click away
    await page.route('**/api/files/*/office', r => r.fulfill({ status: 403, contentType: 'application/json', body: JSON.stringify({ error: 'This space is secret: the file stays on this server.', blocked: true }) }));
    await page.evaluate(id => openFile(id), id);
    await page.waitForFunction(() => /secret/.test(document.querySelector('#office-state')?.textContent || ''), null, { timeout: 10000 });
    check('office: opening refused: the reader says why', /ne peut pas ouvrir|could not open/.test(await page.textContent('#office-state')), await page.textContent('#office-state'));
    const btn = await page.$('#viewer-body .office-host .btn');
    check('office: … with the preview a click away', !!btn);
    if (btn) { await btn.click(); check('office: … the click shows the next tab', await page.$eval('#viewer-body [data-pane=office]', p => p.hidden)); }
    await page.unroute('**/api/files/*/office');

    // Collabora not answering: its discovery is empty, the reader is as before (no editor tab)
    fake.kill(); await new Promise(r => setTimeout(r, 200));
    await j(page, 'api/settings', { changes: { TALIXIO_COLLABORA_URL: `http://127.0.0.1:${port}/other` } });
    await page.evaluate(id => openFile(id), id); await idle(page);
    check('office: Collabora not answering: no editor tab, the reader as before', !(await page.$('#viewer-body [data-tab=office]')) && !(await page.$('#viewer-body .office-pane')));
    // 1.102.1: … and the reader says why, with the address asked
    const down = await page.textContent('#viewer-body .office-down').catch(() => '');
    check('office: … the reader says the editor does not answer, and where it was asked', /does not answer|ne répond pas/.test(down || '') && (down || '').includes(`127.0.0.1:${port}/other`), down);
    await page.evaluate(() => closeViewer?.());
  } finally {
    fake.kill();
    await j(page, 'api/settings', { reset: ['TALIXIO_COLLABORA_URL'] });
  }
};
