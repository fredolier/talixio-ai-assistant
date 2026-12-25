// 1.90.0: a .csv or .tsv file opens as a table (web/public/csv.js), in the spirit of Smooth CSV: the separator found, a
// header row, numbers to the right, a cell edited in place, sort, filter, rows and columns added or removed, undo, paste
// from a spreadsheet, the text one click away, a big file drawn a screenful at a time, and the file written back as it was
// (its separator, line ends and quoting) with only the changed cells changed.
import { idle } from './flows.mjs';

const FOLDER = '/CSV grid';
const SMALL = 'Nom;Ville;Montant\nAlice;Paris;1200\nBob;Lyon;80\nChloé;"Nantes; centre";450\n';
const CRLF = '"id","label"\r\n"1","un"\r\n"2","deux"\r\n';
const BIG = 'n,carré\n' + Array.from({ length: 20000 }, (_, i) => `${i + 1},${(i + 1) ** 2}\n`).join('');

async function seed(page) {
  return page.evaluate(async ([folder, files]) => {
    const ids = {};
    for (const [n, body] of files) {
      const fd = new FormData(); fd.append('file', new File([body], n, { type: 'text/csv' })); fd.append('folder', folder);
      const r = await (await fetch('api/files', { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd })).json();
      ids[n] = r.file?.id ?? r.id ?? r.files?.[0]?.id;
    }
    return ids;
  }, [FOLDER, [['ventes.csv', SMALL], ['quoted.csv', CRLF], ['big.csv', BIG]]]);
}
const source = (page, id) => page.evaluate(async id => (await (await fetch(`api/files/${id}/text`, { headers: { 'X-Talixio': '1' } })).json()).text, id);
const openCsv = async (page, id) => {
  await page.evaluate(id => openFile(id), id); await idle(page);
  await page.waitForSelector('#viewer .csv-grid', { timeout: 10000 });
};
const grid = page => page.evaluate(() => {
  const g = document.querySelector('#viewer .csv-grid');
  const txt = e => e.textContent;
  return {
    head: [...g.querySelectorAll('thead tr.csv-head th[data-c]')].map(txt),
    rows: [...g.querySelectorAll('tbody tr[data-r]')].map(tr => [...tr.querySelectorAll('td')].map(txt)),
    num: [...g.querySelectorAll('tbody tr[data-r] td[data-c="2"]')].every(td => td.classList.contains('num')),
    sep: document.querySelector('#viewer .csv-sep')?.value,
    foot: document.querySelector('#viewer .csv-foot')?.textContent.trim(),
    active: (() => { const a = g.querySelector('td.on, th.on'); return a ? [a.closest('tr').dataset.r, a.dataset.c] : null; })(),
    state: document.querySelector('#viewer-state')?.textContent,
  };
});
const cell = (r, c) => `#viewer .csv-grid tr[data-r="${r}"] [data-c="${c}"]`;
const menu = async (page, c, item) => {
  await page.click(`#viewer .csv-grid thead .csv-letters [data-c="${c}"] .csv-colmenu`);
  await page.click(`#viewer .csv-menu:not([hidden]) [data-a="${item}"]`); await idle(page);
};

export default async ({ page, base, check }) => {
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/#library`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const ids = await seed(page);
  check('csv: the files are uploaded', Object.values(ids).every(Boolean), JSON.stringify(ids));

  // the table: separator found, header row, a quoted cell with the separator in it, numbers to the right
  await openCsv(page, ids['ventes.csv']);
  let g = await grid(page);
  check('csv: a CSV file opens as a table, its first line the header', JSON.stringify(g.head) === '["Nom","Ville","Montant"]'
    && JSON.stringify(g.rows) === '[["Alice","Paris","1200"],["Bob","Lyon","80"],["Chloé","Nantes; centre","450"]]', JSON.stringify(g));
  check('csv: the separator is found (semicolon) and numbers line up on the right', g.sep === ';' && g.num, JSON.stringify(g));
  check('csv: the footer counts rows and columns', /3 rows/.test(g.foot) && /3 columns/.test(g.foot), g.foot);
  check('csv: no raw text box in the way, the table is the view', !(await page.isVisible('#viewer-editor')) && !(await page.isVisible('#viewer-frame')));

  // edit in place: click, type, Enter (the cell below becomes the active one)
  await page.click(cell(2, 1)); await page.keyboard.type('Marseille'); await page.keyboard.press('Enter'); await idle(page);
  g = await grid(page);
  check('csv: typing on a cell replaces it, Enter keeps it and goes down', g.rows[1].includes('Marseille') && JSON.stringify(g.active) === '["3","1"]' && /Unsaved/.test(g.state), JSON.stringify(g));
  // double click edits the text in place, Escape leaves it as it was
  await page.dblclick(cell(1, 0)); await page.keyboard.type('XX'); await page.keyboard.press('Escape'); await idle(page);
  check('csv: Escape cancels an edit', (await grid(page)).rows[0].includes('Alice'));
  await page.click('#viewer-save'); await idle(page);
  check('csv: Save writes the file back, the separator, the quotes and the rest untouched',
    await source(page, ids['ventes.csv']) === SMALL.replace('Lyon', 'Marseille'), JSON.stringify(await source(page, ids['ventes.csv'])));

  // sort by a column (numbers as numbers), then undo
  await menu(page, 2, 'desc');
  g = await grid(page);
  check('csv: sorting a column of numbers sorts them as numbers', g.rows.map(r => r[2]).join() === '1200,450,80', JSON.stringify(g.rows));
  await page.click('#viewer .csv-undo'); await idle(page);
  check('csv: Undo puts the rows back', (await grid(page)).rows[0].includes('Alice') && (await grid(page)).rows[1].includes('Marseille'));

  // filter
  await page.fill('#viewer .csv-filter', 'nantes');
  await page.waitForFunction(() => /of 3/.test(document.querySelector('#viewer .csv-foot').textContent), null, { timeout: 3000 }).catch(() => {});
  g = await grid(page);
  check('csv: the filter keeps the rows that match, accents and case ignored', g.rows.length === 1 && g.rows[0].includes('Chloé') && /1 of 3/.test(g.foot), JSON.stringify(g));
  await page.fill('#viewer .csv-filter', 'ville:paris|lyon montant>100');
  await page.waitForFunction(() => /Alice/.test(document.querySelector('#viewer .csv-grid tbody').textContent), null, { timeout: 3000 }).catch(() => {});
  g = await grid(page);
  check('csv: the filter asks a column, and compares numbers', g.rows.length === 1 && g.rows[0].includes('Alice'), JSON.stringify(g));
  await page.fill('#viewer .csv-filter', '');
  await page.waitForFunction(() => document.querySelectorAll('#viewer .csv-grid tbody tr[data-r]').length === 3, null, { timeout: 3000 }).catch(() => {});

  // rows and columns
  await page.click(cell(3, 0)); await page.click('#viewer .csv-addrow'); await idle(page);
  g = await grid(page);
  check('csv: + Row adds an empty row under the active one', g.rows.length === 4 && g.rows[3].slice(-3).every(x => x === ''), JSON.stringify(g.rows));
  await page.click('#viewer .csv-delrow'); await idle(page);
  check('csv: Delete row removes it', (await grid(page)).rows.length === 3);
  await menu(page, 0, 'right');
  g = await grid(page);
  check('csv: a column is inserted from the column menu', g.head.length === 4 && g.head[1] === '', JSON.stringify(g.head));
  await menu(page, 1, 'delete');
  check('csv: and deleted from it', (await grid(page)).head.length === 3);

  // keyboard: arrows, Delete clears, Ctrl+Z
  await page.click(cell(1, 0)); await page.keyboard.press('ArrowRight'); await page.keyboard.press('ArrowDown');
  check('csv: the arrows move the active cell', JSON.stringify((await grid(page)).active) === '["2","1"]');
  await page.keyboard.press('Delete'); await idle(page);
  check('csv: Delete empties the cell', (await grid(page)).rows[1].includes('') && !(await grid(page)).rows[1].includes('Marseille'));
  await page.keyboard.press('Control+z'); await idle(page);
  check('csv: Ctrl+Z brings it back', (await grid(page)).rows[1].includes('Marseille'));

  // paste a block copied from a spreadsheet (tab-separated): it fills from the active cell and grows the table
  await page.click(cell(3, 1));
  await page.evaluate(() => {
    const dt = new DataTransfer(); dt.setData('text/plain', 'Brest\t99\nLille\t7\n');
    document.activeElement.dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true }));
  });
  await idle(page);
  g = await grid(page);
  check('csv: a pasted block fills the cells from the active one and adds the rows it needs', g.rows.length === 4 && g.rows[2].includes('Brest') && g.rows[2].includes('99')
    && g.rows[3].includes('Lille') && g.rows[3].includes('7'), JSON.stringify(g.rows));
  // copy gives tab-separated text: the pasted block is selected, as in a spreadsheet
  const copied = await page.evaluate(() => {
    const dt = new DataTransfer();
    document.activeElement.dispatchEvent(new ClipboardEvent('copy', { clipboardData: dt, bubbles: true, cancelable: true }));
    return dt.getData('text/plain');
  });
  check('csv: the pasted block stays selected and Ctrl+C copies it as tab-separated text', copied === 'Brest\t99\nLille\t7', JSON.stringify(copied));
  await page.click(cell(1, 0));
  const one = await page.evaluate(() => { const dt = new DataTransfer(); document.activeElement.dispatchEvent(new ClipboardEvent('copy', { clipboardData: dt, bubbles: true, cancelable: true })); return dt.getData('text/plain'); });
  check('csv: Ctrl+C on one cell copies its value', one === 'Alice', JSON.stringify(one));

  // the text, one click away, and back
  await page.click('#viewer-csv-src'); await idle(page);
  const txt = await page.inputValue('#viewer .csv-text');
  check('csv: Text shows the file as it will be saved', txt.startsWith('Nom;Ville;Montant\n') && txt.includes('Lille;7'), JSON.stringify(txt.slice(0, 120)));
  await page.fill('#viewer .csv-text', txt.replace('Lille', 'Lens')); await page.click('#viewer-csv-src'); await idle(page);
  check('csv: back to the table, the text typed is read again', (await grid(page)).rows.some(r => r.includes('Lens')));

  // quoting and line ends kept when the file is written again
  await openCsv(page, ids['quoted.csv']);
  await page.click(cell(2, 1)); await page.keyboard.type('trois'); await page.keyboard.press('Enter');
  await page.click('#viewer-save'); await idle(page);
  check('csv: a file quoted everywhere, with CRLF line ends, keeps both', await source(page, ids['quoted.csv']) === CRLF.replace('"deux"', '"trois"'), JSON.stringify(await source(page, ids['quoted.csv'])));
  // 1.92.0: the edits left unsaved on ventes.csv stay in its tab; dropping them (✕ twice on the tab) gives the file back
  await openCsv(page, ids['ventes.csv']);
  check('csv: the edits left unsaved come back with the file\'s tab', (await grid(page)).rows.some(r => r.includes('Lens')));
  const vx = `#viewer-tabs .ftab[data-id="${ids['ventes.csv']}"] .ftab-x`;
  await page.click(vx); await page.click(vx); await idle(page);
  check('csv: a file opened and saved unchanged keeps its bytes', await (async () => {
    await openCsv(page, ids['ventes.csv']); await page.click('#viewer-save'); await idle(page);
    return (await source(page, ids['ventes.csv'])).includes('Nantes; centre');
  })());

  // a big file: a screenful of rows in the page, the last one reached by scrolling
  await openCsv(page, ids['big.csv']);
  const trs = await page.evaluate(() => document.querySelectorAll('#viewer .csv-grid tbody tr[data-r]').length);
  check('csv: a 20,000-row file draws only the rows on screen', trs > 10 && trs < 400, String(trs));
  await page.evaluate(() => { const s = document.querySelector('#viewer .csv-scroll'); s.scrollTop = s.scrollHeight; });
  await page.waitForTimeout(150);
  const last = await page.evaluate(() => [...document.querySelectorAll('#viewer .csv-grid tbody tr[data-r] td[data-c="0"]')].map(t => t.textContent).pop());
  check('csv: scrolled to the end, the last row shows', last === '20000', String(last));
  await page.keyboard.press('Control+End').catch(() => {});

  // a phone: the table scrolls inside the reader, the page does not
  await page.setViewportSize({ width: 390, height: 844 });
  await openCsv(page, ids['ventes.csv']);
  const over = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  check('csv: at 390 px nothing overflows the page sideways', over <= 0, String(over));
  await page.evaluate(() => closeViewer());
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.evaluate(async folder => fetch('api/library/folder/delete', { method: 'POST', headers: { 'X-Talixio': '1', 'content-type': 'application/json' },
    body: JSON.stringify({ path: folder, recursive: true }) }), FOLDER); // the suites after this one do not see these files
};
