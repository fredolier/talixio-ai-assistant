// 1.325.0 (docs/design/ui-audit.md): the pages of Agents, simpler. The board's bar keeps New session, which goes to the agent
// team when no machine listens; the rest is in Options. Roles says what a role is when there is none of the person's own.
import { abSet, idle, track } from './flows.mjs';

const json = body => ({ status: 200, contentType: 'application/json', body: JSON.stringify(body) });
const role = (name, more = {}) => ({ name, version: 1, description: `What ${name} does`, tier: 'deep', runs: 0, acceptance: null, cases: 0, series: [], overlap: [], specialization: '', protected: false, published: false, trend: 'new', ...more });

export default async ({ page, base, check }) => {
  const ctx = await page.context().browser().newContext({ viewport: { width: 1280, height: 860 }, storageState: await page.context().storageState() });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  let team = { configured: true, agents: [], waiting: 0 }, roles = [role('assessor', { protected: true })];
  await p.route('**/api/agents?*', r => r.fulfill(json({ rev: 1, sessions: [], jobs: [], machines: [], goals: [] })));
  await p.route('**/api/agents', r => r.fulfill(json({ rev: 1, sessions: [], jobs: [], machines: [], goals: [] })));
  await p.route('**/api/team/overview', r => r.fulfill(json(team)));
  await p.route('**/api/team/update', r => r.fulfill(json({ configured: true, supported: false })));
  await p.route('**/api/team/dev', r => r.fulfill(json({ configured: team.configured, developments: [], projects: ['shop'], max: 3 })));
  await p.route('**/api/roles', r => r.fulfill(json({ roles, overlaps: [], archived: [] })));
  try {
    await p.goto(`${base}/#agents`); await p.waitForSelector('#ab-team:not([hidden])'); await idle(p);
    check('agents 1.325: with an agent team, an empty board offers work, not a machine to connect', await p.isVisible('#ab-empty [data-pane-open=ab-new]') && !await p.$('#ab-empty [data-pane-open=ab-setup]'));
    check('agents 1.325: the board stays inside the window', await p.evaluate(() => document.querySelector('#ab-main').getBoundingClientRect().bottom <= innerHeight));
    await p.click('#ab-new-btn'); await idle(p);
    check('agents 1.325: New session opens the team\'s form when no machine listens', await p.isVisible('#pdev-form [name=project]') && await p.isHidden('#ab-new') && await p.evaluate(() => document.activeElement?.name) === 'project');
    await p.click('#ab-new-btn'); await idle(p);
    check('agents 1.325: ... asked again, the form stays', await p.isVisible('#pdev-form [name=project]'));
    await abSet(p); await p.click('#ab-connect'); await idle(p);
    check('agents 1.325: Options holds Connect a machine, and shuts once it is chosen', await p.isVisible('#ab-setup') && await p.isHidden('#ab-set-menu'));
    await p.evaluate(() => { location.hash = '#agents/roles'; }); await p.waitForSelector('.prole-built'); await idle(p);
    check('agents 1.325: no role of the person\'s own: the page says so, the assistant\'s is folded', /No role yet/.test(await p.textContent('.pspec-grid')) && !await p.isVisible('[data-role-select=assessor]'));
    await p.click('.prole-built > summary');
    check('agents 1.325: ... and can be looked at', await p.isVisible('[data-role-select=assessor]') && await p.isVisible('#prole-detail [data-role-eval=assessor]'));
    roles = [role('assessor', { protected: true }), role('meeting-notes')]; await p.evaluate(() => { pilotRoles._sel = null; return pilotRoles(); }); await idle(p);
    check('agents 1.325: with one of the person\'s own, the map, and theirs opened first', !await p.$('.prole-built') && await p.getAttribute('[data-role-select=meeting-notes]', 'aria-pressed') === 'true');
    team = { configured: false }; await p.evaluate(() => { AB.offered = true; location.hash = '#agents'; abTeam(true); }); await p.waitForSelector('#ab-team', { state: 'hidden' }); await p.evaluate(() => abToolClose()); await idle(p);
    check('agents 1.325: without a team, a machine to connect is offered', await p.isVisible('#ab-empty [data-pane-open=ab-setup]'));
    await p.click('#ab-new-btn'); await idle(p);
    check('agents 1.325: ... and New session says what is missing', await p.isVisible('#ab-new-none'));
    check('agents 1.325: no error on the page', errors.length === 0, errors.join(' | '));
  } finally { await ctx.close(); }
};
