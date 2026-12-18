// 1.203.0 (J3-2): my agent team on the Agents board: a strip with its agents (indented by depth), today's tokens, what
// waits for the person, a link to Inbox → My agent team; hidden while the team is not connected.
import { idle } from './flows.mjs';

const OVERVIEW = { configured: true, master: 'master', agents: [{ name: 'lead', role: 'code/lead', depth: 1, status: 'working', tokens: 4000, silent_s: 5, errors: 0 },
  { name: 'scout', role: 'inventory/scout', depth: 2, status: 'disconnected', tokens: 300, silent_s: 7300, errors: 2 }],
  more: 0, working: 1, gone: 1, tokens_today: 12000, missions_open: 1, waiting: 2, reached: true };

export default async ({ page, check }) => {
  let answer = { configured: false };
  await page.route('**/api/team/overview', r => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(answer) }));
  try {
    await page.evaluate(() => { location.hash = '#pilotage'; }); await idle(page);
    await page.evaluate(() => showPilotTab('agents')); await idle(page);
    check('team strip: hidden while the team is not connected', await page.evaluate(() => document.querySelector('#ab-team').hidden));
    answer = OVERVIEW;
    await page.evaluate(() => abTeam(true)); await page.waitForSelector('#ab-team:not([hidden])', { timeout: 5000 });
    await page.evaluate(() => { document.querySelector('#ab-team').open = true; });
    const r = await page.evaluate(() => ({ sum: document.querySelector('#ab-team-sum').textContent, warn: document.querySelector('#ab-team').classList.contains('warn'),
      items: [...document.querySelectorAll('.ab-team-list li')].map(li => ({ text: li.textContent.replace(/\s+/g, ' ').trim(), pad: parseFloat(getComputedStyle(li).paddingLeft) })) }));
    check('team strip: the summary counts agents, today\'s tokens and what waits', /2 agents/.test(r.sum) && /12[\s\u202f,.]?000/.test(r.sum) && /(2 vous attendent|2 wait for you)/.test(r.sum) && r.warn, JSON.stringify(r));
    check('team strip: each agent with its state, indented by depth', r.items.length === 2 && /lead/.test(r.items[0].text) && /(Ne répond plus|Not answering)/.test(r.items[1].text)
      && /(muet depuis 2 h|silent 2 h)/.test(r.items[1].text) && r.items[1].pad > r.items[0].pad, JSON.stringify(r.items));
    await page.click('[data-ab-team-open]'); await idle(page);
    check('team strip: the link opens the inbox', await page.evaluate(() => location.hash.startsWith('#inbox')));
  } finally {
    await page.unroute('**/api/team/overview');
    await page.evaluate(() => { location.hash = '#chat'; }); await idle(page);
  }
};
