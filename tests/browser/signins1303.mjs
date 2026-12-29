// 1.303.0: Agents → « AI sign-ins »: a Google account connected with the password, the maker's page and its code; Claude renewed.
import { idle } from './flows.mjs';

export default async ({ page, check }) => {
  const json = (r, body, status = 200) => r.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
  const list = [{ tool: 'gemini', state: 'none', since: 0, who: '', fault: '' }, { tool: 'claude', state: 'signed', since: 0, who: '', fault: '' }];
  const sent = []; let refuse = true;
  await page.route('**/api/team/overview', r => json(r, { configured: true, agents: [] }));
  await page.route('**/api/team/sign-ins', r => {
    if (r.request().method() !== 'POST') return json(r, { configured: true, sign_ins: list });
    sent.push(r.request().postDataJSON());
    return refuse ? json(r, { error: 'The current password is wrong.' }, 403) : json(r, { tool: 'gemini', state: 'waiting', address: 'https://accounts.google.com/o/oauth2/auth?a=1' });
  });
  await page.route('**/api/team/sign-ins/code', r => {
    const b = r.request().postDataJSON(); sent.push(b);
    if (b.code === 'late') return json(r, { tool: 'gemini', state: 'over', why: 'This sign-in is over: <b>start again.' });
    if (b.code === '1') { Object.assign(list[0], { state: 'signed', since: 1798000000, who: 'me@example.com' }); return json(r, list[0]); }
    return json(r, { tool: 'gemini', state: 'choice', asked: 'Select a plan: <b>1. Pro' });
  });
  await page.route('**/api/team/sign-ins/forget', r => { sent.push(r.request().postDataJSON()); Object.assign(list[0], { state: 'none', since: 0, who: '' }); return json(r, { ok: true }); });
  const rows = page.locator('#si-list .rp-row'), code = '4/0Persons-own_code';
  try {
    await page.evaluate(() => { location.hash = '#agents'; }); await idle(page);
    await page.evaluate(() => abTeam(true));
    await page.click('#ab-signs-btn'); await rows.first().waitFor();
    const said = await rows.allTextContents();
    check('sign-ins: Google to connect, Claude to renew and never to remove from here', said.length === 2 && said[0].includes('Connect Google') && said[1].includes('Renew') && await page.locator('[data-si=forget]').count() === 0, said.join('|'));
    await rows.nth(0).locator('[data-si=begin]').click();
    check('sign-ins: what Google may keep is said before anything', await page.isVisible('#si-note') && await page.isHidden('#si-code-row') && await page.isHidden('#si-open'));
    const how = await page.textContent('#si-how');
    check('sign-ins: the password asked is Talixio\'s, and the maker\'s page comes next (1.323.1)', await page.isVisible('#si-how') && how.includes('Talixio never sees your Google password') && how.includes('a button opens its page at the next step') && (await page.textContent('#si-go')).includes('Prepare the page of Google'), how);
    await page.fill('#si-pw', 'nope'); await page.click('#si-go'); await page.waitForFunction(() => $('#si-state').textContent.includes('password'));
    refuse = false; await page.fill('#si-pw', 'pw'); await page.click('#si-go'); await page.locator('#si-open').waitFor();
    check('sign-ins: the maker\'s page, in a tab of its own, then its code', await page.getAttribute('#si-open', 'href') === 'https://accounts.google.com/o/oauth2/auth?a=1' && await page.getAttribute('#si-open', 'target') === '_blank'
      && await page.isVisible('#si-code') && await page.isHidden('#si-pw-row') && await page.isHidden('#si-how') && await page.inputValue('#si-pw') === '');
    await page.fill('#si-code', 'late'); await page.click('#si-go'); await page.waitForFunction(() => $('#si-state').textContent.includes('is over'));
    check('sign-ins: refused, the form is back at its start with what to do (1.323.1)', await page.isVisible('#si-pw') && await page.isHidden('#si-code-row') && await page.isHidden('#si-open') && await page.locator('#si-state b').count() === 0);
    await page.fill('#si-pw', 'pw'); await page.click('#si-go'); await page.locator('#si-open').waitFor(); sent.splice(1, 2);
    await page.fill('#si-code', ` ${code} `); await page.click('#si-go'); await page.waitForFunction(() => $('#si-for').textContent.includes('Select a plan'));
    check('sign-ins: what the tool asks next is shown as text, and answered', await page.locator('#si-for b').count() === 0 && await page.inputValue('#si-code') === '' && !(await page.content()).includes(code));
    await page.fill('#si-code', '1'); await page.click('#si-go'); await page.waitForFunction(() => $('#si-form').hidden && $('#si-list').textContent.includes('me@example.com'));
    check('sign-ins: sent as typed, each once', JSON.stringify(sent.slice(1)) === JSON.stringify([{ tool: 'gemini', password: 'pw' }, { tool: 'gemini', code }, { tool: 'gemini', code: '1' }]), JSON.stringify(sent));
    await page.click('[data-si=forget]'); await page.fill('#si-pw', 'pw'); await page.click('#si-go'); await page.waitForFunction(() => $('#si-form').hidden && $('#si-list').textContent.includes('Not connected'));
    check('sign-ins: disconnected with the password', JSON.stringify(sent.at(-1)) === JSON.stringify({ tool: 'gemini', password: 'pw' }));
    list[1].state = 'none'; await page.evaluate(() => siLoad()); await page.waitForFunction(() => $('#si-list').textContent.includes('sessions machine'));
    check('sign-ins: Claude\'s first one is not offered here', await rows.nth(1).locator('button').count() === 0);
  } finally {
    for (const p of ['overview', 'sign-ins', 'sign-ins/code', 'sign-ins/forget']) await page.unroute(`**/api/team/${p}`);
    await page.evaluate(() => { SI.list = null; siForm(''); abToolClose(); $('#ab-repos-btn').hidden = $('#ab-signs-btn').hidden = $('#ab-team').hidden = true; AB.teamAt = 0; location.hash = '#chat'; }); await idle(page);
  }
};
