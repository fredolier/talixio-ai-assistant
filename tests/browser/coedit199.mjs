// 1.99.0 (docs/design/explorateur.md, task 4.2): one person, two windows on the same file. Each sees the other (its
// device, whether it edits), and a change saved from the other; a save made meanwhile merges both versions, and where
// both changed the same lines the person chooses which wins.
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { idle, track } from './flows.mjs';

const FOLDER = '/Coedit 199';
const HASH = '#library/' + encodeURIComponent('Coedit 199');
const TEXT = 'One.\nTwo.\nThree.\n';

const content = page => page.evaluate(() => viewerContent?.());
const open = async (page, id) => {
  await page.evaluate(id => openFile(id), id);
  await page.waitForSelector('#viewer:not([hidden]) #viewer-editor', { state: 'attached', timeout: 10000 }); await idle(page);
  await page.evaluate(() => document.querySelector('#viewer-body [data-tab=edit]')?.click()); // a text file opens on its preview
};
const beat = async page => { await page.evaluate(() => presenceBeat()); await idle(page); };
const presence = page => page.evaluate(() => { const e = document.querySelector('#viewer-presence'); return e.hidden ? '' : e.textContent; });
const edit = (page, text) => page.fill('#viewer-editor', text);
const save = async page => { await page.click('#viewer-save'); await idle(page); };
const saveMd = async page => { await page.evaluate(() => viewerFlush()); await idle(page); }; // 1.229.0: a Markdown page has no Save button
const onDisk = (page, id) => page.evaluate(async id => (await (await fetch(`api/files/${id}/text`, { headers: { 'X-Talixio': '1' } })).json()).text, id);

export default async ({ page, base, check, root, data }) => {
  await page.setViewportSize({ width: 1400, height: 900 });
  await page.goto(`${base}/${HASH}`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const id = await page.evaluate(async ([folder, body]) => {
    const fd = new FormData(); fd.append('file', new File([body], 'Shared.txt')); fd.append('folder', folder);
    const r = await (await fetch('api/files', { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd })).json();
    return r.file?.id ?? r.files?.[0]?.id;
  }, [FOLDER, TEXT]);
  check('coedit: a text file uploaded', !!id);
  const ctx = await page.context().browser().newContext({ storageState: await page.context().storageState() }); // the second window: the same person, signed in
  await ctx.addInitScript(track);
  const b = await ctx.newPage();
  await b.setViewportSize({ width: 1400, height: 900 });
  await b.goto(`${base}/${HASH}`); await b.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(b);

  await open(page, id);
  check('coedit: alone on the file, no presence line', (await presence(page)) === '');
  await open(b, id);
  await beat(page);
  check('coedit: window A sees window B, named by its browser and system', /(Ouvert aussi sur|Also open on) Chrome (sur|on) Linux/.test(await presence(page)), await presence(page));
  await edit(b, 'One, by B.\nTwo.\nThree.\n'); await idle(b);
  await beat(page);
  check('coedit: … and that B is editing', /(en cours de modification|editing)/.test(await presence(page)), await presence(page));

  // B saves; A, unchanged, is told and reloads
  await save(b);
  check('coedit: B saves', /Enregistr|Saved/.test(await b.textContent('#viewer-state')));
  await beat(page);
  check('coedit: A is told the file changed elsewhere, with a Reload button', /(Modifié ailleurs|Changed elsewhere)/.test(await presence(page)) && await page.isVisible('#viewer-presence [data-pres-reload]'), await presence(page));
  await page.click('#viewer-presence [data-pres-reload]'); await page.waitForFunction(() => viewerContent?.() === 'One, by B.\nTwo.\nThree.\n', null, { timeout: 10000 }); await idle(page);
  check('coedit: Reload gives B\'s version, and the notice goes', (await content(page)) === 'One, by B.\nTwo.\nThree.\n' && !/(Modifié ailleurs|Changed elsewhere)/.test(await presence(page)));

  // both change different lines: A's save merges, nothing to choose
  await edit(page, 'One, by B.\nTwo.\nThree, by A.\n'); await idle(page);
  await edit(b, 'One, by B again.\nTwo.\nThree.\n'); await save(b);
  await beat(page);
  check('coedit: A, with unsaved changes, is told saving will merge (no Reload)', /(fusionnera|merge)/.test(await presence(page)) && !(await page.isVisible('#viewer-presence [data-pres-reload]')), await presence(page));
  await save(page);
  check('coedit: A\'s save, refused by the server, merges both versions in the editor', (await content(page)) === 'One, by B again.\nTwo.\nThree, by A.\n', JSON.stringify(await content(page)));
  check('coedit: … unsaved, A is asked to check it, nothing was asked', /(Fusionné|Merged)/.test(await page.textContent('#viewer-state')) && !(await page.isVisible('#merge-dialog'))
    && (await onDisk(page, id)) === 'One, by B again.\nTwo.\nThree.\n');
  await save(page);
  check('coedit: A saves the merge: it goes through', (await onDisk(page, id)) === 'One, by B again.\nTwo.\nThree, by A.\n' && /Enregistr|Saved/.test(await page.textContent('#viewer-state')));

  // both change the same line: B chooses
  await open(b, id); // B reloads (unchanged), then edits
  await edit(page, 'One, by B again.\nTwo, by A.\nThree, by A.\n'); await idle(page); await save(page);
  await edit(b, 'One, by B again.\nTwo, by B.\nThree, by A.\nFour, by B.\n'); await idle(b);
  await b.click('#viewer-save'); await b.waitForSelector('#merge-dialog[open]', { timeout: 10000 });
  check('coedit: changes to the same lines: B is asked which version wins there, the place counted', /\b1\b/.test(await b.textContent('#merge-text')) && await b.isVisible('#merge-dialog button[value=theirs]'), await b.textContent('#merge-text'));
  await b.click('#merge-dialog button[value=""]'); await idle(b);
  check('coedit: Cancel leaves B\'s text as it was, unsaved', (await content(b)) === 'One, by B again.\nTwo, by B.\nThree, by A.\nFour, by B.\n' && (await onDisk(b, id)).includes('Two, by A.'));
  await b.click('#viewer-save'); await b.waitForSelector('#merge-dialog[open]', { timeout: 10000 });
  await b.click('#merge-dialog button[value=theirs]'); await idle(b);
  check('coedit: « the other version » wins on that line; B\'s other change is kept', (await content(b)) === 'One, by B again.\nTwo, by A.\nThree, by A.\nFour, by B.\n', JSON.stringify(await content(b)));
  await save(b);
  check('coedit: B saves the merge', (await onDisk(b, id)) === 'One, by B again.\nTwo, by A.\nThree, by A.\nFour, by B.\n');

  // a Markdown note in the visual editor: different paragraphs changed, merged
  const md = await page.evaluate(async folder => (await (await fetch('api/library/note', { method: 'POST', headers: { 'X-Talixio': '1', 'Content-Type': 'application/json' },
    body: JSON.stringify({ folder, name: 'Shared.md', content: '# Notes\n\nFirst.\n\nSecond.\n' }) })).json()).file.id, FOLDER);
  const openMd = async p => { await p.evaluate(id => openFile(id), md); await p.waitForSelector('#viewer:not([hidden]) #viewer-rte .ProseMirror', { state: 'attached', timeout: 15000 }); await idle(p); };
  await openMd(page); await openMd(b);
  const mdA = await content(page);
  await page.evaluate(t => viewerReplace(t), mdA.replace('Second.', 'Second, by A.')); await idle(page);
  await b.evaluate(t => viewerReplace(t), mdA.replace('First.', 'First, by B.')); await idle(b); await saveMd(b);
  await saveMd(page);
  // whichever saved first by itself, the other's paragraph comes in
  await page.waitForFunction(() => { const x = viewerContent(); return x.includes('First, by B.') && x.includes('Second, by A.'); }, null, { timeout: 15000 }).catch(() => {});
  const merged = await content(page);
  check('coedit: Markdown in the visual editor: both paragraphs merged, nothing asked', merged.includes('First, by B.') && merged.includes('Second, by A.') && !(await page.isVisible('#merge-dialog')), JSON.stringify(merged));
  await saveMd(page);
  check('coedit: … and saved', (await onDisk(page, md)).includes('First, by B.') && (await onDisk(page, md)).includes('Second, by A.'));

  // 1.99.1 (review): a Windows file (\r\n) merges as well; the editor's own line ends kept
  const crlf = await page.evaluate(async folder => { const fd = new FormData(); fd.append('file', new File(['intro\r\nline2\r\nline3\r\nline4\r\n'], 'Windows.txt')); fd.append('folder', folder);
    const r = await (await fetch('api/files', { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd })).json(); return r.file?.id ?? r.files?.[0]?.id; }, FOLDER);
  await open(page, crlf); await open(b, crlf);
  await edit(page, 'intro\nline2\nline3\nline4 by A\n'); await idle(page);
  await edit(b, 'intro by B\nline2\nline3\nline4\n'); await idle(b); await save(b);
  await save(page);
  check('coedit: a file with Windows line ends merges, nothing asked', (await content(page)) === 'intro by B\nline2\nline3\nline4 by A\n' && !(await page.isVisible('#merge-dialog')), JSON.stringify(await content(page)));

  // 1.99.1: the same file opened again keeps its unsaved changes
  await page.evaluate(id => openFile(id), crlf); await idle(page);
  check('coedit: the file shown, opened again, keeps its unsaved text', (await content(page)) === 'intro by B\nline2\nline3\nline4 by A\n', JSON.stringify(await content(page)));
  await save(page);

  // 1.99.1: what is typed while a save is on its way stays unsaved
  await page.route('**/api/library/note', async r => { await new Promise(ok => setTimeout(ok, 700)); await r.fallback().catch(() => {}); });
  await edit(page, 'intro by B\nline2 saved\nline3\nline4 by A\n');
  await page.click('#viewer-save'); await page.waitForTimeout(150);
  await page.fill('#viewer-editor', 'intro by B\nline2 saved\nline3 typed during the save\nline4 by A\n');
  await page.waitForTimeout(900); await idle(page); await page.unroute('**/api/library/note');
  check('coedit: typed during a save: still marked unsaved, the tab too', !/^(Enregistré|Saved)$/.test(await page.textContent('#viewer-state')) && await page.evaluate(id => !!ftabOf(id)?.dirty, crlf)
    && (await onDisk(page, crlf)).includes('line2 saved') && !(await onDisk(page, crlf)).includes('typed during'));
  await save(page);

  // 1.99.1: Escape in the merge dialog closes the dialog, not the file
  await edit(b, 'intro\nline2 by B\nline3\nline4\n'); await idle(b);
  await b.click('#viewer-save'); await b.waitForSelector('#merge-dialog[open]', { timeout: 10000 });
  await b.keyboard.press('Escape'); await idle(b);
  check('coedit: Escape in the dialog leaves the file open', !(await b.isVisible('#merge-dialog')) && await b.isVisible('#viewer') && (await content(b)) === 'intro\nline2 by B\nline3\nline4\n');

  // 1.99.1: a file asked for, then another before it came: the second is shown
  await page.route(`**/api/files/${id}/text`, async r => { await new Promise(ok => setTimeout(ok, 600)); await r.fallback().catch(() => {}); });
  await page.evaluate(id => { openFile(id); }, id); await page.waitForTimeout(50);
  await page.evaluate(id => openFile(id), md); await page.waitForTimeout(900); await idle(page);
  await page.unroute(`**/api/files/${id}/text`);
  check('coedit: the file asked for last is the one shown', await page.evaluate(() => lib.file?.name) === 'Shared.md', await page.evaluate(() => lib.file?.name));

  // B closes the file: A sees it at once
  await b.evaluate(() => closeViewer()); await idle(b);
  await page.waitForTimeout(300); await beat(page);
  check('coedit: a window that closes the file is gone from the others', !/(Ouvert aussi|Also open)/.test(await presence(page)), await presence(page));
  await ctx.close();

  // 1.107.0: a new version written by the assistant (its command, a version of the open file) shows by itself when nothing
  // is unsaved; with unsaved changes, as before, saving will merge
  const assistantWrites = text => execFileSync('php', ['-r', "require '" + join(root, 'src/autoload.php') + "';"
    + `$a=\\Talixio\\App::fromEnv();$t=tempnam(sys_get_temp_dir(),'as');file_put_contents($t,"${text}");$a->files()->replace(${id},$t,'text/plain',false,'assistant');`],
    { env: { ...process.env, TALIXIO_DATA_DIR: data, TALIXIO_STORE: join(data, 'store'), TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw' } });
  await open(page, id);
  assistantWrites('Filled by the assistant.\\n'); await beat(page);
  await page.waitForFunction(() => viewerContent?.() === 'Filled by the assistant.\n', null, { timeout: 10000 }).catch(() => {});
  check('coedit: the assistant\'s new version shows by itself, the Edit tab kept, with a word', (await content(page)) === 'Filled by the assistant.\n'
    && await page.evaluate(() => !!document.querySelector('#viewer-body [data-tab=edit][aria-selected=true]')) && /(assistant)/i.test(await page.textContent('#toast')), JSON.stringify(await content(page)));
  await edit(page, 'Mine, not saved.\n'); await idle(page);
  assistantWrites('Second by the assistant.\\n'); await beat(page);
  check('coedit: with unsaved changes it waits: saving will merge', (await content(page)) === 'Mine, not saved.\n' && /(fusionnera|merge)/.test(await presence(page)), await presence(page));
  await page.evaluate(() => { const t = ftabOf(lib.file.id); if (t) { t.dirty = false; t.draft = null; } });
  await page.evaluate(() => closeViewer());
};
