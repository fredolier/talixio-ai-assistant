// 1.130.0 (S-5): the quota register on the Activity page: providers by call type, a limit added for a provider, the
// background limit and the objectives' share of the Claude plan's week, saved and shown again.
import { idle } from './flows.mjs';

export default async ({ page, check }) => {
  try {
    await page.evaluate(() => { location.hash = '#activity'; }); await idle(page);
    await page.waitForSelector('#quota-table tbody tr', { timeout: 5000 });
    const opts = await page.$$eval('#quota-add option', os => os.map(o => o.value));
    check('quotas: the providers can be given a limit (the plan is counted in % of its week)', opts.includes('mistral') && opts.includes('anthropic') && !opts.includes('max'), JSON.stringify(opts));
    await page.selectOption('#quota-add', 'mistral');
    await page.fill('#quota-table tr[data-p="mistral"] input', '5');
    await page.fill('#quota-background', '12');
    await page.fill('#quota-objectives', '60');
    await page.click('#quota-form button[type=submit]'); await idle(page);
    await page.evaluate(() => { location.hash = '#chat'; }); await idle(page);
    await page.evaluate(() => { location.hash = '#activity'; }); await idle(page);
    await page.waitForSelector('#quota-table tr[data-p="mistral"]', { timeout: 5000 });
    const r = await page.evaluate(() => ({ lim: document.querySelector('#quota-table tr[data-p="mistral"] input').value, name: document.querySelector('#quota-table tr[data-p="mistral"] td').textContent,
      bg: document.querySelector('#quota-background').value, obj: document.querySelector('#quota-objectives').value, max: document.querySelector('#quota-max').textContent,
      head: [...document.querySelectorAll('#quota-table th')].map(th => th.textContent) }));
    check('quotas: saved and shown again', r.lim === '5' && r.name === 'Mistral AI' && r.bg === '12' && r.obj === '60', JSON.stringify(r));
    check('quotas: the plan\'s line says no reading yet', /pas encore de relevé|no reading yet/.test(r.max), r.max);
    await page.evaluate(() => post('api/quotas', { provider: {}, type: {}, objectives_week: 0 }));
  } finally {
    await page.evaluate(() => { location.hash = '#chat'; }); await idle(page);
  }
};
