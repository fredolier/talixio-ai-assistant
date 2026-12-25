// 1.277.0: Pilotage → Agents → « + Git repository » → « Git access »: whose each token is, one given with the password, refused, removed.
import { idle } from './flows.mjs';

export default async ({ page, check }) => {
  const json = (r, body, status = 200) => r.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
  const day = n => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);
  const row = (forge, more = {}) => ({ forge, project: '', who: '', until: '', scopes: '', fault: '', given: false, ...more });
  const list = [row('github.com', { who: 'acme', until: day(10) }), row('gitlab.com', { who: 'acme-lab', project: 'anki' }), row('gitlab.com', { fault: 'no token' }), row('git.example.org', { fault: 'answered 401 <b>', given: true })];
  const sent = []; let refuse = true;
  await page.route('**/api/team/overview', r => json(r, { configured: true, agents: [] }));
  await page.route('**/api/team/repositories', r => json(r, { configured: true, repositories: [], silent: [] }));
  await page.route('**/api/team/git-tokens', r => {
    if (r.request().method() !== 'POST') return json(r, { configured: true, tokens: list });
    const b = r.request().postDataJSON(); sent.push(b);
    if (refuse) return json(r, { error: 'The current password is wrong.' }, 403);
    Object.assign(list[2], { who: 'acme-lab', fault: '', given: true }); return json(r, list[2]);
  });
  await page.route('**/api/team/git-tokens/remove', r => { sent.push(r.request().postDataJSON()); list[2] = row('gitlab.com', { fault: 'no token' }); return json(r, { ok: true }); });
  const rows = page.locator('#gt-list .rp-row'), token = 'glpat-0123456789_abcdef';
  try {
    await page.evaluate(() => { location.hash = '#pilotage'; }); await idle(page);
    await page.click('#ptab-agents'); await page.evaluate(() => abTeam(true));
    await page.click('#ab-repos-btn'); await page.click('#ab-tokens-git summary'); await rows.first().waitFor();
    const said = await rows.allTextContents();
    check('git tokens: whose each one is, one that ends soon, one of a project alone, one missing, one refused, as text', said.length === 4 && /acme.*make a new one/s.test(said[0]) && said[1].includes('anki') && said[2].includes('No token') && said[3].includes('<b>') && await page.locator('#gt-list .rp-row b b').count() === 0, said.join('|'));
    check('git tokens: a project\'s own is not changed from here, and only one given from here is removed', await rows.nth(1).locator('button').count() === 0 && await page.locator('[data-gt=remove]').count() === 1);
    await rows.nth(2).locator('[data-gt=give]').click();
    check('git tokens: a masked field, where to make one', await page.getAttribute('#gt-token', 'type') === 'password' && (await page.getAttribute('#gt-how a', 'href')).startsWith('https://gitlab.com/'));
    await page.fill('#gt-token', token); await page.fill('#gt-pw', 'nope'); await page.click('#gt-go');
    await page.waitForFunction(() => $('#gt-state').textContent.includes('password'));
    check('git tokens: a wrong password is said, and asked again', await page.inputValue('#gt-pw') === '' && !await page.isHidden('#gt-form'));
    refuse = false; await page.fill('#gt-pw', 'pw'); await page.click('#gt-go'); await page.waitForFunction(() => $('#gt-form').hidden);
    check('git tokens: sent with the password, then forgotten by the page', JSON.stringify(sent[1]) === JSON.stringify({ forge: 'gitlab.com', password: 'pw', token }) && await page.inputValue('#gt-token') === '' && await page.inputValue('#gt-pw') === '' && !(await page.content()).includes(token));
    await page.waitForFunction(() => document.querySelectorAll('[data-gt=remove]').length === 2);
    await rows.nth(2).locator('[data-gt=remove]').click();
    check('git tokens: removing asks the password alone', await page.isHidden('#gt-token-row') && await page.isHidden('#gt-how'));
    await page.fill('#gt-pw', 'pw'); await page.click('#gt-go'); await page.waitForFunction(() => $('#gt-form').hidden);
    check('git tokens: removed', JSON.stringify(sent[2]) === JSON.stringify({ forge: 'gitlab.com', password: 'pw' }));
  } finally {
    for (const p of ['overview', 'repositories', 'git-tokens', 'git-tokens/remove']) await page.unroute(`**/api/team/${p}`);
    await page.evaluate(() => { GT.list = null; $('#ab-tokens-git').open = false; RP.list = null; abToolClose(); $('#ab-repos-btn').hidden = $('#ab-team').hidden = true; AB.teamAt = 0; location.hash = '#chat'; }); await idle(page);
  }
};
