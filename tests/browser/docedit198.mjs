// 1.98.0 (docs/design/explorateur.md, task 4.1): the assistant beside the open file proposes a change to it. Its changes are
// shown one by one (removed lines, added lines, the words that differ marked), each accepted or refused; the accepted ones
// go into the editor, unsaved until saved. With the echo model, « replace A with B » is done (src/EchoProvider.php).
import { idle } from './flows.mjs';

const FOLDER = '/Docedit 198';
const HASH = '#library/' + encodeURIComponent('Docedit 198');
const TRIP = '# Trip\n\nWe leave in spring.\nKeep this line.\nBack in spring too.\n';

async function seed(page) {
  return page.evaluate(async ([folder, files]) => {
    const ids = {};
    for (const [n, body] of files) {
      const fd = new FormData(); fd.append('file', new File([body], n)); fd.append('folder', folder);
      const r = await (await fetch('api/files', { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd })).json();
      ids[n] = r.file?.id ?? r.id ?? r.files?.[0]?.id;
    }
    return ids;
  }, [FOLDER, [['Trip.md', TRIP], ['Seasons.csv', 'name,season\nAnn,spring\nBob,summer\n'], ['Plain.txt', 'One spring.\n']]]);
}
const content = page => page.evaluate(() => viewerContent?.());
const open = async (page, id) => {
  await page.evaluate(id => openFile(id), id);
  await page.waitForSelector('#viewer:not([hidden]) #viewer-body', { timeout: 10000 }); await idle(page);
  await page.waitForFunction(() => typeof viewerContent === 'function', null, { timeout: 10000 });
};
const propose = async (page, text, ctrl = false) => {
  const n = await page.$$eval('#viewer-assist .va-edit, #viewer-assist .va-err, #viewer-assist .va-a p', e => e.length);
  await page.fill('#viewer-assist textarea', text);
  if (ctrl) await page.press('#viewer-assist textarea', 'Control+Enter'); else await page.click('#viewer-assist [data-va-propose]');
  await page.waitForFunction(n => document.querySelectorAll('#viewer-assist .va-edit, #viewer-assist .va-err, #viewer-assist .va-a p').length > n, n, { timeout: 10000 });
  await idle(page);
  const i = await page.$$eval('#viewer-assist .va-edit', e => e.length ? e[e.length - 1].dataset.vaEdit : '');
  last = `#viewer-assist .va-edit[data-va-edit="${i}"]`;
};
let last = '#viewer-assist .va-edit'; // the latest proposal, set by propose()

export default async ({ page, base, check }) => {
  await page.setViewportSize({ width: 1400, height: 900 });
  await page.goto(`${base}/${HASH}`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const ids = await seed(page);
  check('docedit: a note, a table and a text uploaded', !!ids['Trip.md'] && !!ids['Seasons.csv'] && !!ids['Plain.txt'], JSON.stringify(ids));

  await open(page, ids['Trip.md']);
  await page.click('#viewer-assist-btn');
  check('docedit: the assistant beside a note offers « Change » next to « Ask »', await page.isVisible('#viewer-assist [data-va-propose]')
    && /Modifier|Change/.test(await page.textContent('#viewer-assist [data-va-propose]')));
  check('docedit: its hint says the changes are shown to accept or refuse', /accept|accepte/i.test(await page.textContent('#viewer-assist .va-thread')));

  // two changes, the first accepted and the second refused
  await propose(page, 'replace spring with June');
  const hunks = await page.$$(`${last} .va-hunk`);
  check('docedit: the assistant\'s version shown as two changes', hunks.length === 2, String(hunks.length));
  check('docedit: the count is said', /2 (modifications proposées|changes proposed)/.test(await page.textContent(`${last} .va-edit-head`)));
  const marks = await page.$$eval(`${last} .va-hunk:nth-child(2) mark`, m => m.map(x => x.textContent));
  check('docedit: the words that differ are marked, the removed and the added', JSON.stringify(marks) === '["spring","June"]', JSON.stringify(marks));
  check('docedit: the line of each change is given', /(Ligne|Line) 3/.test(await page.textContent(`${last} .va-hunk:nth-child(2) .va-hunk-head`)));
  check('docedit: nothing accepted yet, nothing to apply', await page.isDisabled(`${last} [data-va-apply]`));
  check('docedit: the editor is unchanged while the proposal is read', (await content(page)) === TRIP);
  await page.click(`${last} [data-va-ok="0"]`);
  await page.click(`${last} [data-va-no="1"]`);
  check('docedit: an accepted change and a refused one are marked so', await page.$eval(`${last}`, e => e.querySelectorAll('.va-hunk')[0].classList.contains('ok') && e.querySelectorAll('.va-hunk')[1].classList.contains('no')));
  check('docedit: the buttons say whether they are pressed', (await page.getAttribute(`${last} [data-va-ok="0"]`, 'aria-pressed')) === 'true' && (await page.getAttribute(`${last} [data-va-no="1"]`, 'aria-pressed')) === 'true');
  check('docedit: the focus stays on the button pressed', await page.evaluate(() => document.activeElement?.dataset.vaNo === '1'));
  check('docedit: « apply » counts the accepted ones', /\(1\)/.test(await page.textContent(`${last} [data-va-apply]`)) && !(await page.isDisabled(`${last} [data-va-apply]`)));
  await page.click(`${last} [data-va-apply]`); await idle(page);
  check('docedit: only the accepted change goes into the editor', (await content(page)) === TRIP.replace('spring', 'June'), JSON.stringify(await content(page)));
  check('docedit: the file then has unsaved changes', /Unsaved|non enregistr/i.test(await page.textContent('#viewer-state').catch(() => '')));
  check('docedit: the proposal says what was applied, its buttons gone', /1 .*2/.test(await page.textContent(`${last} .va-edit-head`)) && !(await page.$(`${last} [data-va-apply]`)));
  await page.click('#viewer-save'); await idle(page);
  const saved = await page.evaluate(async id => (await (await fetch(`api/files/${id}/text`, { headers: { 'X-Talixio': '1' } })).json()).text, ids['Trip.md']);
  check('docedit: saved, the file holds the accepted change only', saved === TRIP.replace('spring', 'June'), JSON.stringify(saved));

  // the document changed after the proposal: nothing is applied, the user is told
  await propose(page, 'replace too with also', true);
  check('docedit: Ctrl+Enter proposes a change', (await page.$$(`${last} .va-hunk`)).length === 1);
  await page.evaluate(() => viewerReplace(viewerContent() + 'Typed meanwhile.\n'));
  await page.click(`${last} [data-va-all]`); await idle(page);
  check('docedit: a proposal on an older text is not applied', !(await content(page)).includes('also') && await page.isVisible(`${last} [data-va-apply]`), JSON.stringify(await content(page)));
  await page.click(`${last} [data-va-none]`);
  check('docedit: « refuse all » closes the proposal', /refus/i.test(await page.textContent(`${last} .va-edit-head`)) && !(await page.$(`${last} [data-va-ok]`)));

  // nothing to change
  await propose(page, 'replace nowhere with anywhere');
  check('docedit: no change proposed is said', /aucune modification|no change/i.test(await page.textContent('#viewer-assist .va-thread .va-a:last-child')));

  // a refusal from the server is shown in the panel
  await page.route('**/api/files/*/propose', r => r.fulfill({ status: 403, contentType: 'application/json', body: JSON.stringify({ error: 'Refused at this level.', blocked: true }) }));
  await propose(page, 'replace a with b');
  check('docedit: a refusal is shown under the request', (await page.textContent('#viewer-assist .va-a:last-child .va-err')).includes('Refused at this level.'));
  await page.unroute('**/api/files/*/propose');

  // a table: the change goes into the grid, the text kept as given
  await open(page, ids['Seasons.csv']);
  check('docedit: the panel follows the table, « Change » offered', await page.isVisible('#viewer-assist [data-va-propose]'));
  await propose(page, 'replace summer with winter');
  await page.click(`${last} [data-va-all]`); await idle(page);
  check('docedit: « accept all » puts the change in the table at once', (await content(page)) === 'name,season\nAnn,spring\nBob,winter\n' && await page.isVisible('#viewer-csv'), JSON.stringify(await content(page)));
  check('docedit: the grid shows it', (await page.textContent('#viewer-csv')).includes('winter'));
  await page.click('#viewer-save'); await idle(page);

  // a plain text
  await open(page, ids['Plain.txt']);
  await propose(page, 'replace One with Each');
  await page.click(`${last} [data-va-all]`); await idle(page);
  check('docedit: a plain text changed the same way', (await content(page)) === 'Each spring.\n', JSON.stringify(await content(page)));
  await page.click('#viewer-save'); await idle(page);
  await page.click('#viewer-assist [data-va-close]');
};
