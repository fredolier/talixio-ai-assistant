// 1.134.0 (J3-8): Automations → Watchers: a webhook watcher made from the page shows its address and its secret once,
// is listed with its state, gets an event (signed) that shows under Latest events, is paused and deleted.
import { idle } from './flows.mjs';

export default async ({ page, check }) => {
  try {
    await page.evaluate(() => { location.hash = '#tasks'; }); await idle(page);
    await page.click('#view-tasks .au-tabs [data-au-tab="watchers"]'); await idle(page);
    const vis = await page.evaluate(() => ({ list: !!document.querySelector('#watchers')?.offsetParent, tasks: !!document.querySelector('#tasks')?.offsetParent,
      tab: document.querySelector('#view-tasks [data-au-tab="watchers"]').textContent.trim() }));
    check('watchers: the tab shows its page alone', vis.list && !vis.tasks && /Veilleurs|Watchers/.test(vis.tab), JSON.stringify(vis));
    await page.click('#wt-new > summary');
    await page.selectOption('#wt-form select[name=kind]', 'page');
    const shown = await page.evaluate(() => ({ url: !document.querySelector('#wt-form input[name=url]').closest('label').hidden, filter: !document.querySelector('#wt-form textarea[name=filter]').closest('label').hidden }));
    check('watchers: the form shows the fields of the kind chosen', shown.url && !shown.filter, JSON.stringify(shown));
    await page.selectOption('#wt-form select[name=kind]', 'webhook');
    await page.fill('#wt-form input[name=name]', 'Nightly backup');
    await page.fill('#wt-form textarea[name=filter]', 'status = failed');
    await page.click('#wt-form button[type=submit]'); await idle(page);
    await page.waitForSelector('#wt-secret:not([hidden]) code', { timeout: 5000 });
    const sec = await page.evaluate(() => [...document.querySelectorAll('#wt-secret code')].map(c => c.textContent));
    check('watchers: the address and the secret, shown once', /\/api\/watch\/[a-f0-9]{32}$/.test(sec[0]) && /^[a-f0-9]{48}$/.test(sec[1]), JSON.stringify(sec));
    const row = await page.evaluate(() => document.querySelector('#watchers .wt-row')?.textContent || '');
    check('watchers: listed, waiting for its first event, without its secret', /Nightly backup/.test(row) && /premier événement|first event/.test(row) && !row.includes(sec[1]), row);
    // a signed delivery, as the backup would send it
    const code = await page.evaluate(async ([url, secret]) => {
      const body = '{"status":"failed","name":"nightly"}';
      const key = await crypto.subtle.importKey('raw', new TextEncoder().encode(secret), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
      const mac = [...new Uint8Array(await crypto.subtle.sign('HMAC', key, new TextEncoder().encode(body)))].map(b => b.toString(16).padStart(2, '0')).join('');
      return (await fetch(new URL(url).pathname.replace(/^\//, ''), { method: 'POST', body, headers: { 'X-Talixio-Signature': 'sha256=' + mac } })).status;
    }, sec);
    check('watchers: the signed delivery is taken', code === 200, String(code));
    await page.click('#wt-secret [data-a=hide]');
    await page.click('#view-tasks .au-tabs [data-au-tab="sched"]'); await page.click('#view-tasks .au-tabs [data-au-tab="watchers"]'); await idle(page);
    await page.waitForSelector('#wt-events .wt-ev', { timeout: 5000 });
    const ev = await page.evaluate(() => ({ ev: document.querySelector('#wt-events .wt-ev').textContent, row: document.querySelector('#watchers .wt-row').textContent }));
    check('watchers: the event under Latest events, said without a model; the row counts it as new', /failed · nightly/.test(ev.ev) && /1 (nouveau|new)/.test(ev.row), JSON.stringify(ev));
    await page.click('#watchers .wt-row [data-a=toggle]'); await idle(page);
    await page.waitForSelector('#watchers .wt-row.paused', { timeout: 5000 });
    check('watchers: paused from its row', true);
    page.once('dialog', d => d.accept()); // the confirmation of the delete, this one only
    await page.click('#watchers .wt-row [data-a=delete]'); await idle(page);
    await page.waitForSelector('#watchers .au-empty', { timeout: 5000 });
    check('watchers: deleted, the page says there is none', true);
  } finally {
    await page.evaluate(() => { location.hash = '#chat'; }); await idle(page);
  }
};
