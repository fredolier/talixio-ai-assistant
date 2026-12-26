// 1.268.0: To handle → My agent team → The team's version: off, a newer one, the button, the master away while it installs, the result.
import { idle } from './flows.mjs';

export default async ({ page, check }) => {
  let held = 0, looks = 0;
  let answer = { configured: true, supported: false }; let asked = 0;
  const json = (r, body, status = 200) => r.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
  const at = { version: '0.66.0', supported: true, configured: true, mode: 'button', available: '0.67.0', asked: false, check_error: '', checked_at: 1766600000, can_check: null, last: null };
  await page.route('**/api/team', r => json(r, { configured: true, approvals: [], missions: [], library: null }));
  await page.route('**/api/team/{audit,grants,teams}', r => json(r, { error: 'not here' }, 502));
  await page.route('**/api/team/update', r => {
    if (r.request().method() === 'POST') { asked++; return json(r, { asked: true }); }
    return answer ? json(r, answer) : json(r, { error: 'cannot be reached' }, 502);
  });
  await page.route('**/api/team/update/hold', r => { held++; return json(r, { holding: true }); });
  await page.route('**/api/team/update/check', r => { looks++; return json(r, { checking: true }); });
  const again = async a => { answer = a; await page.evaluate(() => teamUpdateLoad(true)); await idle(page); return page.textContent('#team-update'); };
  try {
    await page.evaluate(() => { location.hash = '#inbox'; }); await idle(page);
    await page.click('#inbox-tab-team'); await page.waitForSelector('#team-update p');
    check('team update: an older team is updated by hand, said', /0\.66\.0/.test(await page.textContent('#team-update')) && !(await page.$('#team-update-go')));
    check('team update: off until allowed on its machine, no button', /fleet-auto button/.test(await again({ ...at, mode: 'off', available: '' })) && !(await page.$('#team-update-go')));
    const text = await again({ ...at, last: { state: 'failed', from: '0.65.0', to: '0.66.0', at: 1, detail: '<b>no answer</b>' } });
    check('team update: a newer version, the last one\'s failure and its reason as plain text', /0\.67\.0/.test(text) && text.includes('<b>no answer</b>') && await page.isVisible('#team-update-go'), text);

    // 1.269.0: announced a day before, and stopped
    const soon = await again({ ...at, mode: 'auto', planned_at: 1766700000 });
    check('team update: a version announced says from when, and can be stopped', /2025/.test(soon) && await page.isVisible('#team-update-hold'), soon);
    const older = await again({ ...at, mode: 'auto', available: '0.68.0', planned: '0.67.0', planned_at: 1766700000 });
    check('team update: the version that is coming is named when it is not the latest', /0\.68\.0/.test(older) && /0\.67\.0/.test(older), older);
    await page.click('#team-update-hold'); await idle(page);
    check('team update: stopped once, still installable by hand', held === 1 && !(await page.$('#team-update-hold')) && await page.isVisible('#team-update-go'));

    // 1.272.0: first on the page; the last look always said, and one now when the team can be asked
    check('team update: the version comes first on the page', await page.evaluate(() => $('#team-more .team-h').id) === 'team-h-version');
    const known = await again({ ...at, available: '' });
    check('team update: nothing new: the version and the last look are said, no button for an older team', /0\.66\.0/.test(known) && /2025/.test(known) && !(await page.$('#team-update-check')), known);
    await again({ ...at, available: '', can_check: false });
    check('team update: looked just now, not again yet', await page.isDisabled('#team-update-check'));
    await again({ ...at, available: '', can_check: true });
    await page.click('#team-update-check'); await idle(page);
    check('team update: a look asked for once, said while it lasts', looks === 1 && await page.isDisabled('#team-update-check') && !/2025/.test(await page.textContent('#team-update')));
    const found = await again({ ...at, checked_at: 1766700000, can_check: false });
    check('team update: what it found', /0\.67\.0/.test(found) && /2025/.test(found) && await page.isVisible('#team-update-go'), found);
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
  } finally {
    await page.unroute('**/api/team/update/check'); await page.unroute('**/api/team/update/hold'); await page.unroute('**/api/team/update'); await page.unroute('**/api/team/{audit,grants,teams}'); await page.unroute('**/api/team');
    await page.evaluate(() => { TU.info = null; IX.team = false; IX.tab = 'all'; location.hash = '#chat'; }); await idle(page);
  }
};
