// 1.229.0: a Markdown page saves itself. One version kept per session; a connection lost, or a server that refuses, is said and
// tried again; the text goes with the page when it is left; two windows on the same file end with both texts, the caret in place.
import { idle, track } from './flows.mjs';

const FOLDER = '/Autosave 1229';

export default async ({ page, base, check }) => {
  await page.setViewportSize({ width: 1400, height: 900 });
  await page.goto(`${base}/#library`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const ids = [];
  const note = async (name, content) => { const id = await page.evaluate(async ([folder, name, content]) => (await post('api/library/note', { folder, name, content })).file.id, [FOLDER, name, content]); ids.push(id); return id; };
  const open = async (id, p = page) => { await p.evaluate(id => openFile(id), id); await p.waitForSelector('#viewer .ProseMirror', { timeout: 10000 }); await idle(p); };
  const disk = id => page.evaluate(async id => (await api(`api/files/${id}/text`)).text, id);
  const versions = id => page.evaluate(async id => (await api(`api/files/${id}/versions`)).versions.length, id);
  const clean = (id, p = page) => p.waitForFunction(id => { const x = ftabOf(id); return x && !x.dirty; }, id, { timeout: 15000 });
  const endOf = async (sel, p = page) => { await p.click(`#viewer .ProseMirror ${sel}`); await p.keyboard.press('End'); };
  const state = (p = page) => p.textContent('#viewer-state');
  const say = s => page.evaluate(s => t(s), s);
  const saves = []; page.on('request', r => { if (/api\/library\/note$/.test(r.url())) saves.push(r.postDataJSON()); });

  // ---- typed, saved ----
  const id = await note('Log.md', '# Log\n\nFirst line.\n');
  await open(id); saves.length = 0;
  check('autosave: a Markdown page has no Save button', !(await page.$('#viewer-save')) && saves.length === 0);
  await endOf('p'); await page.keyboard.type(' More words here.', { delay: 20 });
  await clean(id);
  check('autosave: what is typed is saved by itself, once the typing stops', (await disk(id)) === '# Log\n\nFirst line. More words here.\n' && saves.length === 1, JSON.stringify([await disk(id), saves.length]));
  check('autosave: the page says so', (await state()) === await say('Saved'), await state());
  await page.keyboard.type(' Again.'); await clean(id); await page.keyboard.type(' And again.'); await clean(id);
  check('autosave: one version for the whole session, the text before it', await versions(id) === 1 && saves.length === 3, String(await versions(id)));
  await page.keyboard.type(' Now.'); await page.keyboard.press('Control+s'); await page.waitForFunction(id => !ftabOf(id).dirty, id, { timeout: 700 }).catch(() => {});
  check('autosave: Ctrl+S saves at once', (await disk(id)).endsWith('And again. Now.\n'));

  // ---- left at once ----
  await page.keyboard.type(' Leaving.'); await page.click('#viewer-close'); await page.waitForFunction(id => !ftabOf(id), id, { timeout: 5000 }).catch(() => {});
  check('autosave: closed right after a key, the last words are saved and the tab goes', (await disk(id)).endsWith(' Leaving.\n') && await page.evaluate(id => !ftabOf(id), id), await disk(id));
  const found = async q => page.evaluate(async q => (await api(`api/library/search?q=${encodeURIComponent(q)}&folder=%2F&mode=quick`)).results.map(r => r.id), q);
  for (let i = 0; i < 20 && !(await found('Leaving')).includes(id); i++) await page.waitForTimeout(150);
  check('autosave: the search knows the new words once the page is closed', (await found('Leaving')).includes(id));
  await open(id); await endOf('p'); await page.keyboard.type(' Next session.'); await clean(id);
  check('autosave: another session keeps another version', await versions(id) === 2, String(await versions(id)));

  // ---- the connection lost, then back ----
  const cut = r => (r.request().method() === 'POST' ? r.abort() : r.continue());
  await page.route('**/api/library/note', cut);
  await page.keyboard.type(' Offline.'); await page.waitForFunction(id => ftabOf(id).failed, id, { timeout: 8000 });
  check('autosave: a save that fails is said, and the tab shows its dot', (await state()) === await say('Not saved') && await page.$eval(`#lib-tabs .ftab[data-id="${id}"]`, e => e.classList.contains('dirty')), await state());
  await page.unroute('**/api/library/note', cut);
  await clean(id);
  check('autosave: it is saved once the connection is back, with nothing to do', (await disk(id)).endsWith(' Offline.\n') && !(await page.evaluate(id => ftabOf(id).failed, id)));

  // ---- a box ticked while reading ----
  const list = await note('List.md', '- [ ] Bread\n- [ ] Milk\n');
  await open(list); await page.evaluate(() => viewerEd.write(false));
  await page.click('#viewer .mde-tick >> nth=1'); await clean(list);
  check('autosave: a box ticked while reading is saved', (await disk(list)) === '- [ ] Bread\n- [x] Milk\n', await disk(list));

  // ---- two windows on the same page ----
  const two = await note('Two.md', '# Two\n\nAlpha.\n\nBeta.\n\nGamma.\n');
  const ctx = await page.context().browser().newContext({ storageState: await page.context().storageState(), viewport: { width: 1200, height: 800 } }), b = (await ctx.addInitScript(track), await ctx.newPage());
  await b.goto(`${base}/#library`); await b.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(b);
  await open(two); await open(two, b);
  await endOf('p >> nth=0', b); // B's caret, after « Alpha. »
  await endOf('p >> nth=2'); await page.keyboard.type(' From A.'); await clean(two);
  await b.evaluate(() => presenceBeat()); await b.waitForFunction(() => viewerContent().includes('From A.'), null, { timeout: 8000 }).catch(() => {});
  check('autosave: a window with nothing unsaved takes the other\'s text by itself', (await b.evaluate(() => viewerContent())).endsWith('Gamma. From A.\n') && await b.isHidden('#viewer-presence .vp-changed'));
  await b.keyboard.type(' From B.'); await clean(two, b);
  check('autosave: … its caret where it was', (await disk(two)) === '# Two\n\nAlpha. From B.\n\nBeta.\n\nGamma. From A.\n', JSON.stringify(await disk(two)));
  await page.keyboard.type(' A again.'); // A has not seen B's text yet: refused, then merged
  await page.waitForFunction(() => viewerContent().includes('From B.'), null, { timeout: 15000 }).catch(() => {}); await clean(two);
  check('autosave: both changed: merged and saved, without a question', (await disk(two)) === '# Two\n\nAlpha. From B.\n\nBeta.\n\nGamma. From A. A again.\n', JSON.stringify(await disk(two)));
  await page.keyboard.type(' Still here.'); await clean(two);
  check('autosave: the caret stays in place after a merge', (await disk(two)).endsWith(' A again. Still here.\n'), JSON.stringify(await disk(two)));
  await ctx.close();

  await page.evaluate(async ids => { closeViewer(); for (const id of ids) { ftabRemove(id); await post(`api/files/${id}/delete`, {}); } renderFtabs(); }, ids);
};
