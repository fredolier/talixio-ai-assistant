// 1.208.0 (J3-2): my agent team on the Agents board: one line (agents, today's tokens, what
// waits), hidden while no team is connected; 1.317.0: it opens Agents → My team, whose agents, decisions and folds are tried here.
import { idle } from './flows.mjs';

const OVERVIEW = { configured: true, master: 'master', agents: [{ name: 'lead', role: 'code/lead', depth: 1, status: 'working', tokens: 4000, silent_s: 5, errors: 0 },
  { name: 'scout', role: 'inventory/scout', depth: 2, status: 'disconnected', tokens: 300, silent_s: 7300, errors: 2 }],
  more: 0, working: 1, gone: 1, tokens_today: 12000, missions_open: 1, waiting: 2, reached: true };

const json = body => ({ status: 200, contentType: 'application/json', body: JSON.stringify(body) });

export default async ({ page, check }) => {
  let answer = { configured: false };
  await page.route('**/api/team/overview', r => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(answer) }));
  await page.route('**/api/team', r => r.fulfill(json({ configured: true, approvals: [], missions: [], library: null })));
  await page.route('**/api/team/audit', r => r.fulfill(json({ configured: true, audit: { summary: 'fine', agents: [] }, improvements: [{ id: 7, target: 'role:code/lead', agent: 'scout', state: 'proposed', proposal: '<b>run the tests</b>', evidence: 'two branches', created: 1766600000 }], models: { routes: [], default: '' } })));
  await page.route('**/api/team/{grants,teams,update}', r => r.fulfill({ ...json({ error: 'not here' }), status: 502 }));
  try {
    await page.evaluate(() => { location.hash = '#agents'; }); await idle(page);
    check('team strip: hidden while the team is not connected', await page.evaluate(() => document.querySelector('#ab-team').hidden));
    answer = OVERVIEW;
    await page.evaluate(() => abTeam(true)); await page.waitForSelector('#ab-team:not([hidden])', { timeout: 5000 });
    const sum = await page.textContent('#ab-team');
    check('team line: the summary counts agents, today\'s tokens and what waits', /2 agents/.test(sum) && /12[\s\u202f,.]?000/.test(sum) && /(2 vous attendent|2 wait for you)/.test(sum)
      && await page.evaluate(() => document.querySelector('#ab-team').classList.contains('warn')), sum);
    await page.click('#ab-team'); await page.waitForSelector('#team-page .ab-team-list li'); await idle(page);
    const items = await page.evaluate(() => [...document.querySelectorAll('#team-page .ab-team-list li')].map(li => ({ text: li.textContent.replace(/\s+/g, ' ').trim(), pad: parseFloat(getComputedStyle(li).paddingLeft) })));
    check('team page: each agent with its state, indented by depth', items.length === 2 && /lead/.test(items[0].text) && /(Ne répond plus|Not answering)/.test(items[1].text)
      && /(muet depuis 2 h|silent 2 h)/.test(items[1].text) && items[1].pad > items[0].pad, JSON.stringify(items));
    check('team page: what waits for a yes is said, and leads to To handle', await page.getAttribute('.team-asks a', 'href') === '#inbox');
    // 1.317.0: an agent's suggestion is decided here, once; what an agent wrote stays text; a fold stays open; what is typed is kept
    const sent = []; await page.route('**/api/team/improvements/7', r => { sent.push(r.request().postDataJSON()); return r.fulfill(json({ ok: true })); });
    check('team page: a suggestion is shown as text', (await page.textContent('.team-asks .team-item')).includes('<b>run the tests</b>') && !await page.$('.team-asks .team-item b b'));
    await page.click('#team-f-library > summary'); await page.fill('#team-grant [name=name]', 'assistant/archivist');
    await page.evaluate(() => teamPageRender());
    check('team page: what is being typed is kept when news comes', await page.inputValue('#team-grant [name=name]') === 'assistant/archivist');
    await page.click('.team-asks [data-a=accept]'); await idle(page);
    check('team page: accepted once, and the fold is still open', JSON.stringify(sent) === '[{"decision":"accept"}]' && await page.evaluate(() => document.querySelector('#team-f-library').open), JSON.stringify(sent));
    answer = { configured: false }; await page.evaluate(() => { AT.at = 0; return loadAgentsPage(); }); await idle(page);
    check('team page: no team, the page says how to connect one', await page.getAttribute('#team-page a.btn', 'href') === '#settings/accounts' && await page.isHidden('#team-version'));
  } finally {
    for (const p of ['/overview', '', '/audit', '/{grants,teams,update}', '/improvements/7']) await page.unroute('**/api/team' + p);
    await page.evaluate(() => { AB.team = null; AB.teamAt = 0; AT.overview = null; AT.at = 0; AT.open.clear(); TU.info = null; location.hash = '#chat'; }); await idle(page);
  }
};
