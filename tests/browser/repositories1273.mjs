// 1.273.0: Pilotage → Agents → « + Git repository »: the list, a search, opened after a yes, closed, what the team's settings hold.
import { idle } from './flows.mjs';

export default async ({ page, check }) => {
  const json = (r, body, status = 200) => r.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
  const row = (path, forge, state, more = {}) => ({ name: path.split('/').pop(), path, address: `https://${forge}/${path}`, forge, state, via: '', locked: false, active: '2026-12-25', ...more });
  const list = [row('acme/site', 'github.com', 'open'), row('acme/tools/cards', 'gitlab.com', 'new', { via: 'anki' }), row('acme/<b>x', 'gitlab.com', 'new'), row('acme/theirs', 'github.com', 'client', { locked: true })];
  const sent = []; let down = false, yes = false; const asked = [];
  const onDialog = d => { asked.push(d.message()); return yes ? d.accept() : d.dismiss(); };
  // the suite's own handler answers dialogs too: only ours for the time of this one
  const others = page.listeners('dialog'); others.forEach(l => page.off('dialog', l)); page.on('dialog', onDialog);
  await page.route('**/api/team/overview', r => json(r, { configured: true, agents: [] }));
  await page.route('**/api/team/repositories', r => {
    if (down) return json(r, { error: 'cannot be reached' }, 502);
    if (r.request().method() !== 'POST') return json(r, { configured: true, repositories: list, silent: [{ forge: 'git.example.org', reason: 'answered 401' }] });
    const b = r.request().postDataJSON(); sent.push(b); list.find(x => x.address === b.address).state = b.state; return json(r, b);
  });
  const rowOf = path => page.locator('.rp-row', { has: page.locator(`b:text-is("${path}")`) });
  try {
    await page.evaluate(() => { location.hash = '#pilotage'; }); await idle(page);
    await page.click('#ptab-agents'); await page.evaluate(() => abTeam(true));
    await page.click('#ab-repos-btn'); await page.waitForSelector('.rp-row');
    check('repositories: every one listed, a hostile name as text, a forge that is silent said', await page.locator('.rp-row').count() === 4 && await page.locator('.rp-row b b').count() === 0 && (await page.textContent('#ab-repos-body')).includes('git.example.org'));
    check('repositories: what the team\'s settings hold has no button', await rowOf('acme/theirs').locator('button').count() === 0);
    await page.fill('#ab-repos-q', 'cards');
    check('repositories: found by a word, wherever it is hosted', await page.locator('.rp-row').count() === 1);
    await rowOf('acme/tools/cards').locator('[data-rp=open]').click(); await idle(page);
    check('repositories: opening asks first, and says whose token serves it', sent.length === 0 && asked.length === 1 && asked[0].includes('anki'), asked.join());
    yes = true;
    await rowOf('acme/tools/cards').locator('[data-rp=open]').click(); await rowOf('acme/tools/cards').locator('[data-rp=closed]').waitFor();
    check('repositories: opened after the yes', JSON.stringify(sent) === JSON.stringify([{ address: 'https://gitlab.com/acme/tools/cards', state: 'open' }]));
    await rowOf('acme/tools/cards').locator('[data-rp=client]').click(); await rowOf('acme/tools/cards').locator('[data-rp=open]').waitFor();
    check('repositories: given to a client without a question', sent[1]?.state === 'client' && asked.length === 2);
    down = true; await page.evaluate(() => rpLoad()); await page.waitForSelector('[data-rp-again]');
    check('repositories: a team that does not answer is said, with a way to ask again', (await page.textContent('#ab-repos-body')).includes('cannot be reached'));
  } finally {
    page.off('dialog', onDialog); others.forEach(l => page.on('dialog', l));
    await page.unroute('**/api/team/repositories'); await page.unroute('**/api/team/overview');
    await page.evaluate(() => { RP.list = null; RP.q = ''; $('#ab-repos-q').value = ''; abToolClose(); $('#ab-repos-btn').hidden = $('#ab-team').hidden = true; AB.teamAt = 0; location.hash = '#chat'; }); await idle(page);
  }
};
