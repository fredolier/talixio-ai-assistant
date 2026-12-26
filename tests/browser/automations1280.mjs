// 1.280.0 (docs/design/automations.md): Automations. One list whatever runs them, one of them in full, made from a sentence that
// is understood in fields the person corrects, changed, paused, deleted; a webhook with its secret shown once; the phone.
import { idle, track } from './flows.mjs';

export default async ({ page, base, check, data }) => {
  const ctx = await page.context().browser().newContext({ viewport: { width: 1440, height: 900 }, storageState: await page.context().storageState() });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const row = name => p.locator('.am-row', { hasText: name }), pane = () => p.locator('#am-pane').innerText();
  const save = async () => { await p.click('#af-save'); await p.waitForSelector('#am-pane [data-am=edit]', { timeout: 8000 }); await idle(p); };
  const say = async text => { await p.fill('#af-say', text); await p.press('#af-say', 'Enter'); await p.waitForSelector('.am-card', { timeout: 6000 }); await idle(p); };
  const val = k => p.inputValue(`#af-form [data-k=${k}]`);
  const fresh = async () => { await p.click('#am-new'); await p.waitForSelector('#af-say'); };
  try {
    await p.goto(`${base}/#tasks`); await p.waitForSelector('#am-list > *'); await idle(p);
    // a sentence
    await fresh();
    check('automations 1.280: nothing written: sentences to try and the ready-made ones, nothing to save', await p.locator('.am-idea').count() >= 3 && await p.locator('.am-models button').count() >= 1 && await p.isDisabled('#af-save'));
    await say('Every Monday at 9:00, list my emails without an answer');
    check('automations 1.280: the sentence is understood: when, what', await val('when') === 'week' && await val('days') === '1' && await val('time') === '09:00' && await val('what') === 'List my emails without an answer');
    await p.selectOption('#af-form [data-k=days]', '1-5'); await p.fill('#af-form [data-k=time]', '08:30');
    await p.fill('#af-say', 'Every Tuesday at 9:00, list my late invoices'); await p.waitForFunction(() => /invoices/.test(document.querySelector('#af-form [data-k=what]').value));
    check('automations 1.280: what the person corrected is not changed back by what they write after', await val('days') === '1-5' && await val('time') === '08:30');
    await p.selectOption('#af-form [data-k=quiet]', '1'); await save();
    check('automations 1.280: saved, listed, open beside the list', await row('List my late invoices').getAttribute('aria-current') === 'true' && /On weekdays at 08:30/.test(await row('List my late invoices').innerText()) && /only when there is something new/.test(await pane()), await pane());
    // run, change, pause
    const ran = p.waitForResponse(r => /automations\/t\d+\/run$/.test(r.url())); await p.click('#am-pane [data-am=run]'); await ran; await p.waitForSelector('.am-runs li'); await idle(p);
    check('automations 1.280: run now: what it gave is kept', await p.locator('.am-runs li').count() === 1 && !/Not yet/.test(await row('List my late invoices').innerText()));
    await p.click('#am-pane [data-am=edit]'); await p.fill('#af-form [data-k=title]', 'Late invoices <b>'); await p.selectOption('#af-form [data-k=when]', 'minutes'); await p.fill('#af-form [data-k=n]', '15'); await save();
    check('automations 1.280: changed: its name as text, its rhythm', /Every 15 minutes/.test(await row('Late invoices <b>').innerText()));
    await p.click('#am-pane [data-am=toggle]'); await p.waitForSelector('.am-row.off'); await p.click('#am-filters [data-f=off]');
    check('automations 1.280: paused, and alone under « Paused »', await p.locator('.am-row').count() === 1 && /paused/.test(await row('Late invoices').innerText()));
    await p.click('#am-filters [data-f=all]');
    await p.click('#am-pane [data-am=edit]'); await p.selectOption('#af-form [data-k=when]', 'once'); await p.fill('#af-form [data-k=date]', '2020-01-01'); await p.click('#af-save'); await idle(p);
    check('automations 1.280: a date in the past is refused, the form stays', await p.isVisible('#af-form') && await p.isEnabled('#af-save'));
    await p.click('#af-cancel'); await p.waitForSelector('#am-pane [data-am=edit]');
    // a page, then a webhook
    await fresh(); await say('Tell me if my site goes down');
    check('automations 1.280: a site that goes down is watched: its address is asked', await val('when') === 'page' && await val('url') === '');
    await p.fill('#af-form [data-k=url]', 'site.example'); await save();
    check('automations 1.280: a page watched costs nothing and says what it sees', /As soon as the page stops answering/.test(await row('site.example').innerText()) && /Free/.test(await pane()));
    await fresh(); await p.fill('#af-say', 'When the nightly backup calls'); await p.press('#af-say', 'Enter'); await p.waitForSelector('.am-card'); await p.selectOption('#af-form [data-k=when]', 'webhook');
    await p.click('.am-card summary'); await p.fill('#af-form [data-k=title]', 'Nightly backup'); await p.fill('#af-form [data-k=filter]', 'status = failed'); await save();
    const sec = await p.locator('.am-kv code').allTextContents();
    check('automations 1.280: a webhook gives its address and its secret, once', /\/api\/watch\/[a-f0-9]{32}$/.test(sec[0]) && /^[a-f0-9]{48}$/.test(sec[1]), JSON.stringify(sec));
    await p.click('#am-pane [data-am=hide]'); await p.waitForFunction(() => !document.querySelector('.am-secret'));
    const code = await p.evaluate(async ([url, secret]) => {
      const body = '{"status":"failed","name":"nightly"}';
      const key = await crypto.subtle.importKey('raw', new TextEncoder().encode(secret), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
      const mac = [...new Uint8Array(await crypto.subtle.sign('HMAC', key, new TextEncoder().encode(body)))].map(b => b.toString(16).padStart(2, '0')).join('');
      return (await fetch(new URL(url).pathname, { method: 'POST', body, headers: { 'X-Talixio-Signature': 'sha256=' + mac } })).status;
    }, sec);
    await p.evaluate(() => loadTasks()); await p.waitForSelector('.am-runs li'); await idle(p);
    check('automations 1.280: a signed call is taken and shown among its last times', code === 200 && /failed · nightly/.test(await pane()), String(code));
    check('automations 1.280: reading one that called leaves the assistant its name', await p.evaluate(async () => state.status.name === (await api('api/status')).name));
    // the regular check
    if (await p.evaluate(() => AM.models.includes('checks'))) {
      await fresh(); await p.click('[data-model=checks]'); await p.fill('#af-form [data-k=what]', '- a client without an answer'); await p.fill('#af-form [data-k=each]', '20'); await save();
      check('automations 1.280: the regular check is one of the list', /Regular check[\s\S]*Every 20 minutes/.test(await row('Regular check').innerText()));
    }
    // the phone: one at a time, the back button closes
    await p.setViewportSize({ width: 390, height: 844 }); await p.evaluate(() => { location.hash = '#tasks'; }); await p.waitForFunction(() => document.querySelector('#am-pane').hidden);
    await row('Nightly backup').click(); await p.waitForSelector('#am-pane .pj-back'); await idle(p);
    const over = await p.evaluate(() => { const v = document.querySelector('#view-tasks'), a = document.querySelector('#am-pane').getBoundingClientRect(), m = v.getBoundingClientRect(); return { sw: v.scrollWidth - v.clientWidth, full: Math.abs(a.width - m.width) < 2 && Math.abs(a.height - m.height) < 2 }; });
    check('automations 1.280: on a phone it takes the page', over.sw <= 1 && over.full, JSON.stringify(over));
    await p.goBack(); await p.waitForFunction(() => document.querySelector('#am-pane').hidden);
    check('automations 1.280: ... and the back button leads to the list', await row('Nightly backup').isVisible());
    // a notice whose text holds an address (a page that stopped answering) is one link, with its text in it
    await p.goto(`${base}/#notifications`); await p.waitForSelector('#notif-list .notif'); await idle(p);
    const said = await p.evaluate(() => [...document.querySelectorAll('#notif-list .notif')].map(li => ({ text: li.textContent, links: li.querySelectorAll('a').length, in: li.querySelector('a').contains(li.querySelector('.notif-body')) })).filter(n => /https:\/\/site\.example/.test(n.text)));
    check('automations 1.280: a notice with an address in its text stays one link', said.length > 0 && said.every(n => n.links === 1 && n.in), JSON.stringify(said));
    await p.goto(`${base}/#tasks`); await p.waitForSelector('.am-row'); await idle(p);
    // deleted
    p.on('dialog', d => d.accept());
    for (const name of ['Nightly backup', 'site.example', 'Late invoices', 'Regular check']) if (await row(name).count()) {
      await row(name).first().click(); await p.waitForSelector('#am-pane [data-am=delete]', { state: 'attached' }); await idle(p); await p.click('#am-pane details > summary'); await p.click('#am-pane [data-am=delete]');
      await p.waitForFunction(n => ![...document.querySelectorAll('.am-row')].some(r => r.textContent.includes(n)), name);
    }
    check('automations 1.280: deleted, gone from the list', await row('Nightly backup').count() === 0);
    await p.evaluate(() => { location.hash = '#tasks/t9999'; }); await p.waitForFunction(() => location.hash === '#tasks');
    check('automations 1.280: one that is gone leads back to the list', true);
    check('automations 1.280: no error in the page', errors.length === 0, errors.join(' | '));
  } finally { await ctx.close(); }
};
