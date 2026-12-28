// 1.268.0: Agents → My team, its first card: off, a newer one, the button, the master away while it installs, the result.
import { idle } from './flows.mjs';

export default async ({ page, check }) => {
  let held = 0, looks = 0;
  let answer = { configured: true, supported: false }; let asked = 0;
  const json = (r, body, status = 200) => r.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
  const at = { version: '0.66.0', supported: true, configured: true, mode: 'button', available: '0.67.0', asked: false, check_error: '', checked_at: 1766600000, can_check: null, last: null };
  await page.route('**/api/team', r => json(r, { configured: true, approvals: [], missions: [], library: null }));
  await page.route('**/api/team/overview', r => json(r, { configured: true, agents: [] }));
  await page.route('**/api/team/{audit,grants,teams}', r => json(r, { error: 'not here' }, 502));
  await page.route('**/api/team/update', r => {
    if (r.request().method() === 'POST') { asked++; return json(r, { asked: true }); }
    return answer ? json(r, answer) : json(r, { error: 'cannot be reached' }, 502);
  });
  await page.route('**/api/team/update/hold', r => { held++; return json(r, { holding: true }); });
  await page.route('**/api/team/update/check', r => { looks++; return json(r, { checking: true }); });
  const again = async a => { answer = a; await page.evaluate(() => teamUpdateLoad(true)); await idle(page); return page.textContent('#team-update'); };
  try {
    await page.evaluate(() => { location.hash = '#agents/team'; }); await idle(page);
    await page.waitForSelector('#team-update p');
    check('team update: an older team is updated by hand, said', /0\.66\.0/.test(await page.textContent('#team-update')) && !(await page.$('#team-update-go')));
    check('team update: off until allowed on its machine, no button', /fleet-auto button/.test(await again({ ...at, mode: 'off', available: '' })) && !(await page.$('#team-update-go')));
    const text = await again({ ...at, last: { state: 'failed', from: '0.65.0', to: '0.66.0', at: 1, detail: '<b>no answer</b>' } });
    check('team update: a newer version, the last one\'s failure and its reason as plain text', /0\.67\.0/.test(text) && text.includes('<b>no answer</b>') && await page.isVisible('#team-update-go'), text);

    // 1.269.0: announced a day before, and stopped
    const soon = await again({ ...at, mode: 'auto', planned_at: 1766700000 });
    check('team update: a version announced says from when, and can be stopped', / (Dec|déc)/.test(soon) && await page.isVisible('#team-update-hold'), soon);
    const older = await again({ ...at, mode: 'auto', available: '0.68.0', planned: '0.67.0', planned_at: 1766700000 });
    check('team update: the version that is coming is named when it is not the latest', /0\.68\.0/.test(older) && /0\.67\.0/.test(older), older);
    await page.click('#team-update-hold'); await idle(page);
    check('team update: stopped once, still installable by hand', held === 1 && !(await page.$('#team-update-hold')) && await page.isVisible('#team-update-go'));

    // 1.317.0: the version is said on the tab, above the board and in the search; To handle has no tab for a team that asks nothing
    await again(at);
    check('team page: the tab carries a mark for a version to install', await page.textContent('#view-agents .ag-team-news') === '1' && await page.isVisible('#view-agents .ag-team-tab'));
    await page.evaluate(() => { location.hash = '#agents'; }); await idle(page);
    check('team page: a line above the board names the version and opens the page', /0\.67\.0/.test(await page.textContent('#ab-team')) && await page.getAttribute('#ab-team', 'href') === '#agents/team');
    await page.evaluate(() => { location.hash = '#settings/system'; }); await idle(page); await page.evaluate(() => loadUpdate()); await idle(page);
    check('team page: Settings, Updates says it too', /0\.67\.0/.test(await page.textContent('#update-team')) && await page.getAttribute('#update-team a', 'href') === '#agents/team');
    await page.evaluate(() => { location.hash = '#inbox'; }); await idle(page);
    check('team page: nothing asked, no tab in To handle', await page.isHidden('#inbox-tab-team'));
    await page.evaluate(() => { location.hash = '#agents/team'; }); await idle(page);

    // 1.272.0: first on the page; the last look always said, and one now when the team can be asked
    check('team update: the version comes first on the page', await page.evaluate(() => document.querySelector('#ppanel-team > *').id) === 'team-version');
    const known = await again({ ...at, available: '' });
    check('team update: nothing new: the version and the last look are said, no button for an older team', /0\.66\.0/.test(known) && / (Dec|déc)/.test(known) && !(await page.$('#team-update-check')), known);
    await again({ ...at, available: '', can_check: false });
    check('team update: looked just now, not again yet', await page.isDisabled('#team-update-check'));
    await again({ ...at, available: '', can_check: true });
    await page.click('#team-update-check'); await idle(page);
    check('team update: a look asked for once, said while it lasts', looks === 1 && await page.isDisabled('#team-update-check') && !/ (Dec|déc)/.test(await page.textContent('#team-update')));
    const found = await again({ ...at, checked_at: 1766700000, can_check: false });
    check('team update: what it found', /0\.67\.0/.test(found) && / (Dec|déc)/.test(found) && await page.isVisible('#team-update-go'), found);
    await page.evaluate(() => { TU.look = { was: 1766700000, until: 0 }; teamUpdateFollow(); });
    check('team update: a look that never comes back is not waited for', await page.evaluate(() => TU.look === null));

    answer = { ...at, asked: true };
    await page.click('#team-update-go'); await idle(page);
    check('team update: asked once, then followed without a button', asked === 1 && !(await page.$('#team-update-go')) && await page.isVisible('#team-update [role=status]'));
    const away = await again(null);
    check('team update: the team away while it installs is not an error', !away.includes('cannot be reached') && await page.isVisible('#team-update [role=status]'), away);
    const done = await again({ ...at, version: '0.67.0', available: '', last: { state: 'updated', from: '0.66.0', to: '0.67.0', at: 2, detail: '' } });
    check('team update: how it went', /0\.66\.0 → 0\.67\.0/.test(done) && !(await page.$('#team-update-go')), done);
    await page.evaluate(() => { TU.until = 0; });
    check('team update: out of an update, a team that does not answer is said', (await again(null)).includes('cannot be reached'));

    // 1.283.0: the notification that announces a version: its two buttons, in the service worker itself, and the page it opens
    await page.evaluate(() => { IX.tab = 'all'; location.hash = '#chat'; }); await idle(page);
    await page.evaluate(() => { location.hash = '#inbox/team'; }); await idle(page);
    check('team update: the notification opens the team, not the whole list', await page.evaluate(() => location.hash) === '#agents/team' && await page.isVisible('#team-update'));
    const source = await page.evaluate(() => fetch('sw.js').then(r => r.text())); // run here: the page's own policy refuses a script made from text
    const on = {}, shown = [], sent = [], opened = [], waits = [], here = new URL(page.url());
    const self = { registration: { scope: here.origin + '/', showNotification: async (title, o) => { shown.push({ title, ...o }); } }, location: here, navigator: {}, addEventListener: (k, f) => { on[k] = f; },
      clients: { matchAll: async () => [], openWindow: async u => { opened.push(u); } } };
    let reply = async () => new Response(JSON.stringify({ said: 'Stopped.' }));
    new Function('self', 'caches', 'fetch', source)(self, {}, (path, o) => { sent.push({ path, body: o.body, header: o.headers['X-Talixio'] }); return reply(); });
    const fire = async (kind, e) => { on[kind]({ ...e, waitUntil: p => waits.push(p) }); await Promise.all(waits); };
    const button = (id, title) => ({ id, title, path: 'api/team/update/answer', body: { do: id, version: '0.80.0' }, failed: 'Nothing was done.' });
    await fire('push', { data: { json: () => ({ title: 'Version 0.80.0', body: 'Tonight', url: '#inbox/team', buttons: [button('install', 'Install now'), button('stop', 'Do not install it')] }) } });
    const notification = { ...shown[0], close() {} };
    await fire('notificationclick', { action: 'stop', notification });
    reply = async () => new Response('{"error":"unauthorized"}', { status: 401 });
    await fire('notificationclick', { action: 'stop', notification });
    reply = async () => { throw new TypeError('offline'); };
    await fire('notificationclick', { action: 'install', notification });
    await fire('notificationclick', { action: '', notification });
    await fire('push', { data: { json: () => ({ title: 'Hello', body: 'x' }) } });
    const [first, done1, out, off, plain] = shown;
    check('team update: the notification shows its two buttons', first.actions.map(a => a.title).join() === 'Install now,Do not install it' && first.tag !== plain.tag && !plain.actions.length, JSON.stringify(first));
    check('team update: a button sends its answer once, and says what came of it', sent.length === 3 && sent[0].path === '/api/team/update/answer' && sent[0].body === '{"do":"stop","version":"0.80.0"}' && sent[0].header === '1' && done1.body === 'Stopped.' && done1.tag === first.tag, JSON.stringify([sent, shown]));
    check('team update: signed out or offline, the notification says that nothing was done', out.body === 'Nothing was done.' && off.body === 'Nothing was done.');
    check('team update: the notification itself opens the page', opened.length === 1 && opened[0].endsWith('/#inbox/team'));
  } finally {
    await page.unroute('**/api/team/update/check'); await page.unroute('**/api/team/update/hold'); await page.unroute('**/api/team/update'); await page.unroute('**/api/team/{audit,grants,teams}'); await page.unroute('**/api/team/overview'); await page.unroute('**/api/team');
    await page.evaluate(() => { TU.info = null; IX.team = false; AB.team = null; AB.teamAt = 0; AT.overview = null; AT.at = 0; location.hash = '#chat'; }); await idle(page);
  }
};
