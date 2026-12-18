// 1.139.0 (J3-10): the Activity page shows the week's indicators (your decisions, the checks, your votes, the gestures),
// each with « nothing yet » when there is nothing to count.
import { idle } from './flows.mjs';

export default async ({ page, check }) => {
  try {
    await page.evaluate(() => { location.hash = '#activity'; }); await idle(page);
    await page.waitForSelector('#indicator-table tbody tr', { timeout: 5000 });
    const r = await page.evaluate(() => ({ rows: document.querySelectorAll('#indicator-table tbody tr').length, head: document.querySelector('#indicators h3').textContent,
      cells: [...document.querySelectorAll('#indicator-table tbody td:nth-child(2)')].map(td => td.textContent.trim()) }));
    check('indicators: four rates on the Activity page, under their title', r.rows === 4 && /Indicateurs|Indicators/.test(r.head), JSON.stringify(r));
    check('indicators: each a rate or « nothing yet »', r.cells.every(c => /%|rien encore|nothing yet/.test(c)), JSON.stringify(r.cells));
  } finally {
    await page.evaluate(() => { location.hash = '#chat'; }); await idle(page);
  }
};
