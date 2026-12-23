// 1.232.0: the assistant's changes shown in the Markdown page itself: the words taken out struck through, the new ones beside
// them, each change accepted or refused in the text or from the bar above; asked for the whole page or for the words selected.
// With the echo model, « replace A with B » is done, and a passage is put in capitals otherwise (src/Model/EchoProvider.php).
import { idle } from './flows.mjs';

const FOLDER = '/Propose 1232';
const TRIP = '# Trip\n\nWe leave in *spring* with Ann.\n\n- Pack in spring\n- Lock the door\n\n| When | What |\n| :--- | :--- |\n| spring | Boat |\n\n> [!NOTE]\n> Back in spring too.\n\nThe end.\n';

export default async ({ page, base, check }) => {
  await page.setViewportSize({ width: 1400, height: 900 });
  await page.goto(`${base}/#library`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const say = (s, v) => page.evaluate(([s, v]) => t(s, v), [s, v]);
  const make = (name, content) => page.evaluate(async ([folder, name, content]) => (await post('api/library/note', { folder, name, content })).file.id, [FOLDER, name, content]);
  const open = async id => { await page.evaluate(id => openFile(id), id); await page.waitForSelector('#viewer .ProseMirror', { timeout: 10000 }); await idle(page); };
  const now = () => page.evaluate(() => viewerContent());
  const shown = n => page.waitForFunction(n => new Set([...document.querySelectorAll('#viewer [data-change]')].map(e => e.dataset.change)).size === n, n, { timeout: 10000 }).then(() => true, () => false);
  const ask = async text => { await page.click('#viewer .mde-tools [data-tool=ai]'); await page.fill('#viewer .mde-ask textarea', text); await page.keyboard.press('Enter'); };
  const bar = k => page.click(`#viewer .mde-review [data-r=${k}]`);
  /** Selects words of the page, as a mouse does. */
  const select = words => page.evaluate(words => {
    const w = document.createTreeWalker(document.querySelector('#viewer .ProseMirror'), NodeFilter.SHOW_TEXT); let n; while ((n = w.nextNode()) && !n.data.includes(words));
    const r = document.createRange(), i = n.data.indexOf(words); r.setStart(n, i); r.setEnd(n, i + words.length); document.querySelector('#viewer .ProseMirror').focus(); getSelection().removeAllRanges(); getSelection().addRange(r);
  }, words);

  // ---- the whole page ----
  const id = await make('Trip.md', TRIP); await open(id);
  await page.click('#viewer .ProseMirror > p:last-of-type');
  await ask('replace spring with June');
  check('propose: each change is shown where it is: a paragraph, a list, a table, a call-out', await shown(4), await page.textContent('#viewer .ProseMirror'));
  check('propose: the word taken out is struck through, the new one beside it', JSON.stringify(await page.$$eval('#viewer .ProseMirror > p .mde-old, #viewer .ProseMirror > p ins', e => e.map(x => x.textContent))) === '["spring","June"]');
  check('propose: the new word keeps its italic', await page.$eval('#viewer .ProseMirror > p ins', e => !!e.querySelector('em')));
  check('propose: nothing is in the text yet, nothing is saved', (await now()) === TRIP && !(await page.evaluate(id => ftabOf(id)?.dirty, id)));
  check('propose: the bar counts them', (await page.textContent('#viewer .mde-review [role=status]')) === await say('Change {n} of {total}', { n: 1, total: 4 }));
  await page.click('#viewer .ProseMirror > p .mde-verdict [data-v=yes]');
  check('propose: one accepted in the text goes in, the others wait', await shown(3) && (await now()) === TRIP.replace('*spring*', '*June*'), await now());
  await bar('next'); await bar('no');
  check('propose: one refused from the bar goes away', await shown(2) && !(await now()).includes('| June'), await now());
  await page.click('#viewer .ProseMirror > p:last-of-type'); await page.keyboard.press('End'); await page.keyboard.type(' Bye.');
  check('propose: one can type meanwhile, the changes stay in place', await shown(2));
  await bar('all');
  const after = TRIP.replace('*spring*', '*June*').replace('Pack in spring', 'Pack in June').replace('Back in spring', 'Back in June').replace('The end.', 'The end. Bye.');
  check('propose: « accept all » puts the rest in, and what was refused stays as it was', await shown(0) && (await now()) === after, await now());
  check('propose: the bar goes, the result is said', await page.isHidden('#viewer .mde-review') && (await page.textContent('#toast')).includes(await say('{n} of {total} changes accepted.', { n: 3, total: 4 })), await page.textContent('#toast'));
  await page.click('#viewer .ProseMirror > p:last-of-type'); await page.keyboard.press('Control+z');
  check('propose: Undo takes « accept all » back at once', (await now()).includes('Pack in spring') && (await now()).includes('Back in spring'));
  await page.keyboard.press('Control+Shift+z');
  await page.waitForFunction(id => !ftabOf(id).dirty, id, { timeout: 15000 });
  check('propose: the page saves itself, with the accepted changes', (await page.evaluate(async id => (await api(`api/files/${id}/text`)).text, id)) === after);

  // ---- the words selected ----
  let sent = null; page.on('request', r => { if (/\/propose$/.test(r.url())) sent = r.postDataJSON(); });
  await select('with Ann'); await page.click('#viewer .mde-bubble [data-tool=ai]');
  check('propose: a selection has its own request, with ready-made ones', (await page.textContent('#viewer .mde-ask label')).includes(await say('What to change in the selection')) && (await page.$$('#viewer .mde-quick button')).length === 4);
  await page.click('#viewer .mde-quick button >> nth=0');
  check('propose: only those words change', await shown(1) && sent?.passage === 'with Ann' && (await page.$eval('#viewer .ProseMirror > p', p => p.textContent)).includes('WITH ANN'), JSON.stringify(sent?.passage));
  await bar('yes'); check('propose: … and the rest of the sentence stays', (await now()).includes('We leave in *June* WITH ANN.'), await now());
  await page.evaluate(() => { const L = document.querySelectorAll('#viewer .ProseMirror li'), r = document.createRange(); r.setStart(L[0].querySelector('p').firstChild, 2); r.setEnd(L[1].querySelector('p').firstChild, 4); document.querySelector('#viewer .ProseMirror').focus(); getSelection().removeAllRanges(); getSelection().addRange(r); });
  await page.waitForTimeout(100); await ask('replace door with window');
  check('propose: a selection over several blocks is asked for whole', await shown(1) && sent.passage === '- Pack in June\n- Lock the door', JSON.stringify(sent.passage));
  await bar('none'); check('propose: refused, the page is as it was', await shown(0) && (await now()).includes('- Lock the door'));

  // ---- while the assistant writes ----
  let free; const held = new Promise(ok => { free = ok; });
  const slow = async r => { await held; await r.fallback().catch(() => {}); }; await page.route('**/propose', slow);
  await select('The end'); await page.click('#viewer .mde-bubble [data-tool=ai]'); await page.click('#viewer .mde-quick button >> nth=0');
  check('propose: while it writes, the page says so and marks the words', await page.isVisible('#viewer .mde-review [data-r=stop]') && (await page.textContent('#viewer .mde-asked')) === 'The end');
  await page.click('#viewer .ProseMirror h1'); await page.waitForTimeout(150); await page.keyboard.press('Home'); await page.waitForTimeout(150); await page.keyboard.type('My ');
  free(); check('propose: typed elsewhere meanwhile, the change still finds its words', await shown(1)); await bar('yes');
  check('propose: … and only them', /^# My Trip\n/.test(await now()) && (await now()).endsWith('\nTHE END. Bye.\n'), await now());
  await page.unroute('**/propose', slow);
  await page.route('**/propose', async r => { await new Promise(ok => setTimeout(ok, 500)); await r.fallback().catch(() => {}); });
  await ask('replace Boat with Ferry'); await page.click('#viewer .ProseMirror > p:last-of-type'); await page.waitForTimeout(50); await page.keyboard.press('End'); await page.keyboard.type(' So long.');
  check('propose: the whole page asked for, what is typed meanwhile stays', await shown(1) && (await now()).includes('So long.') && (await page.textContent('#viewer .mde-new')).includes('Ferry'), await page.textContent('#viewer .mde-page')); await bar('none');
  await ask('replace Boat with Train'); await page.click('#viewer .mde-review [data-r=stop]'); await page.waitForTimeout(700);
  check('propose: cancelled, nothing comes', await shown(0) && await page.isHidden('#viewer .mde-review')); await page.unroute('**/propose');

  // ---- what a change may bring: nothing is loaded, nothing runs ----
  const out = []; page.on('request', r => { if (/pictures\.invalid/.test(r.url())) out.push(r.url()); });
  await page.route('**/propose', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ content: '# My Trip\n\n![x](https://pictures.invalid/seen.png)\n\n<img src="https://pictures.invalid/raw.png" onerror="window.__ran=1">\n\nA new line.\n', changed: true, model: 'x' }) }));
  await ask('anything'); await page.waitForSelector('#viewer .mde-new'); await page.waitForTimeout(300);
  check('propose: a picture from another site in a change is not asked for', out.length === 0 && !(await page.evaluate(() => window.__ran)), out.join(' '));
  check('propose: a page rewritten shows the old blocks and the new ones', (await page.$$('#viewer .mde-old.block')).length > 0 && (await page.textContent('#viewer .mde-new.block')).includes('A new line.'));
  await bar('none'); await page.unroute('**/propose');
  await page.route('**/propose', r => r.fulfill({ status: 403, contentType: 'application/json', body: JSON.stringify({ error: 'Refused at this level.' }) }));
  await ask('anything'); await page.waitForFunction(() => document.querySelector('#toast').textContent.includes('Refused at this level.'), null, { timeout: 5000 }).catch(() => {});
  check('propose: a refusal is said, the page free again', (await page.textContent('#toast')).includes('Refused at this level.') && await page.isHidden('#viewer .mde-review')); await page.unroute('**/propose');

  // ---- from the panel beside the page ----
  await page.click('#viewer-assist-btn'); await page.fill('#viewer-assist textarea', 'replace Boat with Train'); await page.click('#viewer-assist [data-va-propose]');
  check('propose: a change asked for in the panel shows in the page too', await shown(1) && (await page.textContent('#viewer-assist .va-edit')).includes(await say('1 change proposed, shown in the page: accept or refuse it there.')), await page.textContent('#viewer-assist .va-thread') + (await now()));
  await bar('yes'); check('propose: the panel says what became of it', (await now()).includes('| spring | Train |') && (await page.textContent('#viewer-assist .va-edit')).includes(await say('{n} of {total} changes accepted.', { n: 1, total: 1 })), await now());
  await page.click('#viewer-assist [data-va-close]');

  // ---- on a phone ----
  await page.setViewportSize({ width: 390, height: 800 }); await page.waitForTimeout(200);
  await ask('replace in with at'); await shown(5);
  await page.click('#viewer .mde-new >> nth=-1');
  check('propose: on a phone, a change touched is the one the bar speaks of', (await page.textContent('#viewer .mde-review [role=status]')) === await say('Change {n} of {total}', { n: 5, total: 5 }), await page.textContent('#viewer .mde-review'));
  check('propose: on a phone, the bar and its buttons fit', await page.$$eval('#viewer .mde-review button', b => b.every(x => { const r = x.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth && r.height >= 40; })));
  await bar('none'); await page.setViewportSize({ width: 1400, height: 900 });
  await page.evaluate(() => { for (const t of [...ftabs.list]) ftabRemove(t.id); renderFtabs(); closeViewer(); }); await idle(page);
};
